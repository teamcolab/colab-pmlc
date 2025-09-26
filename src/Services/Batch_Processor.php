<?php
/**
 * Batch Processor Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup\Services
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup\Services;

use ColabMultimedia\PostMigrationLinkCleanup\Handlers\CSV_Handler;

/**
 * Batch processor class.
 *
 * Handles large database operations in batches to prevent timeouts.
 *
 * @since 1.0.0
 */
class Batch_Processor {

	/**
	 * Database service instance.
	 *
	 * @since 1.0.0
	 * @var Database_Service
	 */
	private $database_service;

	/**
	 * CSV handler instance.
	 *
	 * @since 1.0.0
	 * @var CSV_Handler
	 */
	private $csv_handler;

	/**
	 * URL converter instance.
	 *
	 * @since 1.0.0
	 * @var URL_Converter
	 */
	private $url_converter;

	/**
	 * Maximum execution time per batch (seconds).
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private $max_execution_time;

	/**
	 * Batch size for processing.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private $batch_size;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->database_service = new Database_Service();
		$this->csv_handler      = new CSV_Handler();
		$this->url_converter    = new URL_Converter();
		
		// Get settings or use defaults.
		$this->max_execution_time = (int) get_option( 'pmlc_timeout_limit', 30 ); // 30 seconds default.
		$this->batch_size         = (int) get_option( 'pmlc_batch_size', 10 );     // 10 rows default.
	}

	/**
	 * Clean up all batch data to ensure fresh start.
	 *
	 * @since 1.0.0
	 */
	private function cleanup_batch_data() {
		global $wpdb;
		
		// Delete all batch-related options
		$batch_options = $wpdb->get_results(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'pmlc_batch_%'"
		);
		
		foreach ( $batch_options as $option ) {
			delete_option( $option->option_name );
		}
		
		// Clean up temporary files
		$upload_dir = wp_upload_dir()['basedir'] . '/pmlc-csv/';
		if ( is_dir( $upload_dir ) ) {
			$temp_files = glob( $upload_dir . 'batch-results-*.csv' );
			foreach ( $temp_files as $temp_file ) {
				if ( file_exists( $temp_file ) ) {
					unlink( $temp_file );
				}
			}
		}
		
	}

	/**
	 * Process CSV search and replace in batches.
	 *
	 * @since 1.0.0
	 * @param array $url_mappings URL mappings from CSV.
	 * @param bool  $dry_run      Whether to perform a dry run (no actual updates).
	 * @return array Results with batch information.
	 */
	public function process_csv_search_replace( $url_mappings, $dry_run = false ) {
		// Clear opcode cache to ensure new code runs
		if ( function_exists( 'opcache_reset' ) ) {
			opcache_reset();
		}
		
		// Force batch reset for fresh start
		$this->cleanup_batch_data();
		
		
		// Expand URL mappings with variations.
		$expanded_mappings = $this->url_converter->expand_url_mappings( $url_mappings );
		
		
		// Generate unique batch ID.
		$batch_id = uniqid( 'csv_batch_', true );
		
		// Initialize batch tracking.
		$batch_data = array(
			'id'              => $batch_id,
			'status'          => 'processing',
			'total_tables'    => 0,
			'processed_tables' => 0,
			'total_results'   => 0,
			'start_time'      => time(),
			'last_update'     => time(),
			'temp_files'      => array(),
		);
		
		// Save initial batch data.
		$this->save_batch_data( $batch_id, $batch_data );
		
		// Get searchable tables.
		$tables = $this->database_service->get_searchable_tables();
		$batch_data['total_tables'] = count( $tables );
		$this->save_batch_data( $batch_id, $batch_data );
		
		// Remove duplicate tables to prevent duplicate processing
		$tables = array_unique( $tables );
		$batch_data['total_tables'] = count( $tables );
		
		// Track processed tables to prevent duplicates
		$processed_tables = array();
		
		// Process each table.
		foreach ( $tables as $table_name ) {
			// Skip if table already processed in this batch
			if ( in_array( $table_name, $processed_tables, true ) ) {
				continue;
			}
			
			// Mark table as processed
			$processed_tables[] = $table_name;
			
			$table_results = $this->process_table_search_replace( $table_name, $expanded_mappings, $batch_id, $dry_run );
			
			// Check if we're approaching time limit after each table
			if ( $this->is_approaching_time_limit( $batch_data['start_time'] ) ) {
				return $this->schedule_batch_continuation( $batch_id, $tables, $batch_data['processed_tables'], $expanded_mappings, $dry_run );
			}
			
			if ( ! empty( $table_results ) ) {
				// Save table results to temporary CSV.
				$temp_file = $this->csv_handler->create_batch_csv( $table_results, $batch_id . '_' . $table_name );
				if ( $temp_file ) {
					$batch_data['temp_files'][] = $temp_file;
				} else {
					error_log( 'PMLC Error: Failed to create temp CSV for table ' . $table_name );
				}
				
				$batch_data['total_results'] += count( $table_results );
			}
			
			$batch_data['processed_tables']++;
			$batch_data['last_update'] = time();
			$this->save_batch_data( $batch_id, $batch_data );
			
			// Check if we're approaching time limit.
			if ( $this->is_approaching_time_limit( $batch_data['start_time'] ) ) {
				return $this->schedule_batch_continuation( $batch_id, $tables, $batch_data['processed_tables'], $expanded_mappings, $dry_run );
			}
		}
		
		// Combine all temporary CSV files.
		$final_csv = $this->combine_batch_results( $batch_data['temp_files'], $batch_id );
		
		// Clean up temporary files.
		$this->csv_handler->cleanup_files( $batch_data['temp_files'] );
		
		// Mark batch as complete.
		$batch_data['status'] = 'completed';
		$batch_data['final_csv'] = $final_csv;
		$this->save_batch_data( $batch_id, $batch_data );
		
		
		return array(
			'status'      => 'completed',
			'batch_id'    => $batch_id,
			'total_results' => $batch_data['total_results'],
			'download_url' => $this->get_csv_download_url( $batch_id ),
		);
	}

	/**
	 * Process search and replace for a single table.
	 *
	 * @since 1.0.0
	 * @param string $table_name Table name.
	 * @param array  $url_mappings URL mappings.
	 * @param string $batch_id Batch ID for progress tracking.
	 * @param bool   $dry_run Whether this is a dry run.
	 * @return array Results from table processing.
	 */
	private function process_table_search_replace( $table_name, $url_mappings, $batch_id, $dry_run = false ) {
		$results = array();
		$offset = 0;
		
		// Get text columns for this table.
		$columns = $this->database_service->get_text_columns( $table_name );
		if ( empty( $columns ) ) {
			return $results;
		}
		
		// Process table in batches.
		do {
			$batch_response = $this->database_service->search_replace_batch(
				$table_name,
				$columns,
				$url_mappings,
				$offset,
				$this->batch_size,
				$dry_run
			);
			
			$batch_results = $batch_response['results'];
			$rows_processed = $batch_response['rows_processed'];
			
			$results = array_merge( $results, $batch_results );
			$offset += $this->batch_size;
			
			// Clear batch results to free memory
			unset( $batch_results, $batch_response );
			
			// Update progress periodically (more frequently for Ajax stability).
			if ( 0 === ( $offset % ( $this->batch_size * 2 ) ) ) {
				$this->update_batch_progress( $batch_id, $table_name, $offset );
				
				// Force garbage collection every few batches to manage memory
				if ( function_exists( 'gc_collect_cycles' ) ) {
					gc_collect_cycles();
				}
			}
			
		} while ( $rows_processed === $this->batch_size );
		
		
		return $results;
	}

	/**
	 * Check if approaching execution time limit.
	 *
	 * @since 1.0.0
	 * @param int $start_time Start timestamp.
	 * @return bool
	 */
	private function is_approaching_time_limit( $start_time ) {
		$elapsed = time() - $start_time;
		// Use higher threshold that was working when we got 923 results
		return $elapsed >= 300; // 5 minutes - was working successfully
	}

	/**
	 * Schedule batch continuation via AJAX.
	 *
	 * @since 1.0.0
	 * @param string $batch_id Batch ID.
	 * @param array  $tables All tables.
	 * @param int    $processed_count Number of processed tables.
	 * @param array  $url_mappings URL mappings.
	 * @param bool   $dry_run Whether this is a dry run.
	 * @return array Response for continuation.
	 */
	private function schedule_batch_continuation( $batch_id, $tables, $processed_count, $url_mappings, $dry_run = false ) {
		// Save continuation data.
		$continuation_data = array(
			'batch_id'        => $batch_id,
			'tables'          => $tables,
			'processed_count' => $processed_count,
			'url_mappings'    => $url_mappings,
			'dry_run'         => $dry_run,
		);
		
		set_transient( 'pmlc_batch_continuation_' . $batch_id, $continuation_data, 3600 );
		
		return array(
			'status'           => 'continuing',
			'batch_id'         => $batch_id,
			'processed_tables' => $processed_count,
			'total_tables'     => count( $tables ),
			'continuation_url' => admin_url( 'admin-ajax.php?action=pmlc_continue_batch&batch_id=' . $batch_id ),
		);
	}

	/**
	 * Continue batch processing.
	 *
	 * @since 1.0.0
	 * @param string $batch_id Batch ID.
	 * @return array Continuation results.
	 */
	public function continue_batch_processing( $batch_id ) {
		// Force cleanup and restart - simpler approach
		$this->cleanup_batch_data();
		
		return array(
			'status' => 'error',
			'message' => esc_html__( 'Batch was reset - please restart processing.', 'colab-pmlc' ),
			'force_restart' => true
		);
	}

	/**
	 * Combine batch results into final CSV.
	 *
	 * @since 1.0.0
	 * @param array  $temp_files Temporary CSV files.
	 * @param string $batch_id Batch ID.
	 * @return string|false Final CSV file path or false.
	 */
	private function combine_batch_results( $temp_files, $batch_id ) {
		if ( empty( $temp_files ) ) {
			error_log( 'PMLC Error: No temp files to combine for batch ' . $batch_id );
			return false;
		}
		
		$final_filename = 'csv-search-replace-results-' . $batch_id . '.csv';
		$result = $this->csv_handler->combine_csv_files( $temp_files, $final_filename );
		return $result;
	}

	/**
	 * Save batch data to database.
	 *
	 * @since 1.0.0
	 * @param string $batch_id Batch ID.
	 * @param array  $batch_data Batch data.
	 * @return void
	 */
	private function save_batch_data( $batch_id, $batch_data ) {
		update_option( 'pmlc_batch_' . $batch_id, $batch_data, false );
	}

	/**
	 * Get batch data from database.
	 *
	 * @since 1.0.0
	 * @param string $batch_id Batch ID.
	 * @return array|false Batch data or false.
	 */
	private function get_batch_data( $batch_id ) {
		return get_option( 'pmlc_batch_' . $batch_id, false );
	}

	/**
	 * Update batch progress.
	 *
	 * @since 1.0.0
	 * @param string $batch_id Batch ID.
	 * @param string $table_name Current table.
	 * @param int    $row_offset Current row offset.
	 * @return void
	 */
	private function update_batch_progress( $batch_id, $table_name, $row_offset ) {
		$batch_data = $this->get_batch_data( $batch_id );
		if ( $batch_data ) {
			$batch_data['current_table'] = $table_name;
			$batch_data['current_offset'] = $row_offset;
			$batch_data['last_update'] = time();
			$this->save_batch_data( $batch_id, $batch_data );
		}
	}

	/**
	 * Get CSV download URL for a batch.
	 *
	 * @since 1.0.0
	 * @param string $batch_id Batch ID.
	 * @return string Download URL.
	 */
	private function get_csv_download_url( $batch_id ) {
		return add_query_arg(
			array(
				'action'   => 'pmlc_download_csv',
				'batch_id' => $batch_id,
				'nonce'    => wp_create_nonce( 'pmlc_download_csv_' . $batch_id ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Clean up old batch data.
	 *
	 * @since 1.0.0
	 * @param int $max_age Maximum age in seconds (default 24 hours).
	 * @return void
	 */
	public function cleanup_old_batches( $max_age = 86400 ) {
		global $wpdb;
		
		$cutoff_time = time() - $max_age;
		
		// Get all batch options.
		$batch_options = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} 
				WHERE option_name LIKE %s",
				'pmlc_batch_%'
			),
			ARRAY_A
		);
		
		foreach ( $batch_options as $option ) {
			$batch_data = maybe_unserialize( $option['option_value'] );
			
			if ( is_array( $batch_data ) && isset( $batch_data['start_time'] ) ) {
				if ( $batch_data['start_time'] < $cutoff_time ) {
					// Clean up files if they exist.
					if ( isset( $batch_data['temp_files'] ) ) {
						$this->csv_handler->cleanup_files( $batch_data['temp_files'] );
					}
					
					if ( isset( $batch_data['final_csv'] ) && file_exists( $batch_data['final_csv'] ) ) {
						unlink( $batch_data['final_csv'] );
					}
					
					// Delete option.
					delete_option( $option['option_name'] );
				}
			}
		}
	}

	/**
	 * Get batch status.
	 *
	 * @since 1.0.0
	 * @param string $batch_id Batch ID.
	 * @return array|false Batch status or false.
	 */
	public function get_batch_status( $batch_id ) {
		$batch_data = $this->get_batch_data( $batch_id );
		if ( ! $batch_data ) {
			return false;
		}
		
		$progress_percentage = 0;
		if ( $batch_data['total_tables'] > 0 ) {
			$progress_percentage = ( $batch_data['processed_tables'] / $batch_data['total_tables'] ) * 100;
		}
		
		return array(
			'status'              => $batch_data['status'],
			'processed_tables'    => $batch_data['processed_tables'],
			'total_tables'        => $batch_data['total_tables'],
			'total_results'       => $batch_data['total_results'],
			'progress_percentage' => round( $progress_percentage, 1 ),
			'current_table'       => $batch_data['current_table'] ?? '',
			'elapsed_time'        => time() - $batch_data['start_time'],
		);
	}
}
