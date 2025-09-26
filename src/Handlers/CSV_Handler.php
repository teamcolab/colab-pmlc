<?php
/**
 * CSV Handler Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup\Handlers
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup\Handlers;

/**
 * CSV handler class.
 *
 * Handles CSV file uploads, processing, and downloads.
 *
 * @since 1.0.0
 */
class CSV_Handler {

	/**
	 * Upload directory for CSV files.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $upload_dir;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$upload_info = wp_upload_dir();
		$this->upload_dir = trailingslashit( $upload_info['basedir'] ) . 'pmlc-csv/';

		// Create upload directory if it doesn't exist.
		if ( ! file_exists( $this->upload_dir ) ) {
			wp_mkdir_p( $this->upload_dir );
			$this->create_htaccess_protection();
		}
	}

	/**
	 * Create .htaccess file to protect uploaded CSV files.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function create_htaccess_protection() {
		$htaccess_file = $this->upload_dir . '.htaccess';
		$htaccess_content = "deny from all\n";

		if ( ! file_exists( $htaccess_file ) ) {
			file_put_contents( $htaccess_file, $htaccess_content );
		}
	}

	/**
	 * Process uploaded CSV file.
	 *
	 * @since 1.0.0
	 * @param array $file $_FILES array element.
	 * @return array|WP_Error Processed data or error.
	 */
	public function process_upload( $file ) {
		// Validate file.
		$validation = $this->validate_uploaded_file( $file );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		// Move uploaded file.
		$filename = $this->generate_safe_filename( $file['name'] );
		$filepath = $this->upload_dir . $filename;

		if ( ! move_uploaded_file( $file['tmp_name'], $filepath ) ) {
			return new \WP_Error(
				'upload_failed',
				esc_html__( 'Failed to move uploaded file.', 'colab-pmlc' )
			);
		}

		// Parse CSV.
		$csv_data = $this->parse_csv_file( $filepath );

		// Clean up uploaded file.
		unlink( $filepath );

		return $csv_data;
	}

	/**
	 * Validate uploaded CSV file.
	 *
	 * @since 1.0.0
	 * @param array $file $_FILES array element.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	private function validate_uploaded_file( $file ) {
		// Check for upload errors.
		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			return new \WP_Error(
				'upload_error',
				sprintf(
					/* translators: %d: Upload error code */
					esc_html__( 'File upload error: %d', 'colab-pmlc' ),
					$file['error']
				)
			);
		}

		// Check file size (max 5MB).
		$max_size = 5 * 1024 * 1024; // 5MB.
		if ( $file['size'] > $max_size ) {
			return new \WP_Error(
				'file_too_large',
				esc_html__( 'File size exceeds 5MB limit.', 'colab-pmlc' )
			);
		}

		// Check file type.
		$allowed_types = array( 'text/csv', 'text/plain', 'application/csv' );
		$file_type = wp_check_filetype( $file['name'] );

		if ( ! in_array( $file['type'], $allowed_types, true ) && 'csv' !== $file_type['ext'] ) {
			return new \WP_Error(
				'invalid_file_type',
				esc_html__( 'Invalid file type. Only CSV files are allowed.', 'colab-pmlc' )
			);
		}

		return true;
	}

	/**
	 * Generate safe filename.
	 *
	 * @since 1.0.0
	 * @param string $original_name Original filename.
	 * @return string Safe filename.
	 */
	private function generate_safe_filename( $original_name ) {
		$info = pathinfo( $original_name );
		$name = sanitize_file_name( $info['filename'] );
		$timestamp = time();

		return $name . '_' . $timestamp . '.csv';
	}

	/**
	 * Parse CSV file and extract URL mappings.
	 *
	 * @since 1.0.0
	 * @param string $filepath Path to CSV file.
	 * @return array|WP_Error Array of URL mappings or error.
	 */
	private function parse_csv_file( $filepath ) {
		if ( ! file_exists( $filepath ) || ! is_readable( $filepath ) ) {
			return new \WP_Error(
				'file_not_readable',
				esc_html__( 'CSV file is not readable.', 'colab-pmlc' )
			);
		}

		$handle = fopen( $filepath, 'r' );
		if ( false === $handle ) {
			return new \WP_Error(
				'file_open_failed',
				esc_html__( 'Failed to open CSV file.', 'colab-pmlc' )
			);
		}

		$mappings = array();
		$row_number = 0;
		$header_row = null;

		while ( ( $row = fgetcsv( $handle ) ) !== false ) {
			$row_number++;

			// Skip empty rows.
			if ( empty( array_filter( $row ) ) ) {
				continue;
			}

			// Process header row.
			if ( 1 === $row_number ) {
				$header_row = array_map( 'trim', $row );
				$validation = $this->validate_csv_headers( $header_row );
				if ( is_wp_error( $validation ) ) {
					fclose( $handle );
					return $validation;
				}
				continue;
			}

			// Process data rows.
			if ( count( $row ) < 2 ) {
				continue; // Skip rows with insufficient data.
			}

			$original_url = trim( $row[0] );
			$new_url = trim( $row[1] );

			// Skip rows that don't have values in both columns.
			if ( empty( $original_url ) || empty( $new_url ) ) {
				continue;
			}

			$mappings[ $original_url ] = $new_url;
		}

		fclose( $handle );

		if ( empty( $mappings ) ) {
			return new \WP_Error(
				'no_data',
				esc_html__( 'No valid URL mappings found in CSV file.', 'colab-pmlc' )
			);
		}

		return $mappings;
	}

	/**
	 * Validate CSV headers.
	 *
	 * @since 1.0.0
	 * @param array $headers Header row from CSV.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	private function validate_csv_headers( $headers ) {
		if ( count( $headers ) < 2 ) {
			return new \WP_Error(
				'insufficient_columns',
				esc_html__( 'CSV must have at least 2 columns: Original URL and New URL.', 'colab-pmlc' )
			);
		}

		// Check for expected header names (case-insensitive).
		$first_header = strtolower( $headers[0] );
		$second_header = strtolower( $headers[1] );

		$valid_first_headers = array( 'original url', 'original_url', 'old url', 'old_url', 'from', 'source' );
		$valid_second_headers = array( 'new url', 'new_url', 'replacement url', 'replacement_url', 'to', 'destination' );

		if ( ! in_array( $first_header, $valid_first_headers, true ) ) {
			return new \WP_Error(
				'invalid_first_header',
				sprintf(
					/* translators: %s: Expected header names */
					esc_html__( 'First column should be one of: %s', 'colab-pmlc' ),
					implode( ', ', $valid_first_headers )
				)
			);
		}

		if ( ! in_array( $second_header, $valid_second_headers, true ) ) {
			return new \WP_Error(
				'invalid_second_header',
				sprintf(
					/* translators: %s: Expected header names */
					esc_html__( 'Second column should be one of: %s', 'colab-pmlc' ),
					implode( ', ', $valid_second_headers )
				)
			);
		}

		return true;
	}

	/**
	 * Generate CSV download for results.
	 *
	 * @since 1.0.0
	 * @param array  $results    Results array.
	 * @param string $filename   Download filename.
	 * @return void
	 */
	public function download_results_csv( $results, $filename = null ) {
		if ( null === $filename ) {
			$filename = 'link-cleanup-results-' . gmdate( 'Y-m-d-H-i-s' ) . '.csv';
		}

		// Set headers for download.
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Expires: 0' );

		// Open output stream.
		$output = fopen( 'php://output', 'w' );

		// Add UTF-8 BOM for proper Excel compatibility.
		fwrite( $output, "\xEF\xBB\xBF" );

		// Write headers.
		$headers = array(
			'Table',
			'Column',
			'Row ID',
			'Original String',
			'Replacement String',
			'Content URL',
			'Database Location',
		);
		fputcsv( $output, $headers );

		// Write data rows.
		foreach ( $results as $result ) {
			$row = array(
				$result['table'] ?? '',
				$result['column'] ?? '',
				$result['row_id'] ?? '',
				$result['original_value'] ?? '',
				$result['new_value'] ?? '',
				$result['content_url'] ?? '',
				$this->format_database_location( $result ),
			);
			fputcsv( $output, $row );
		}

		fclose( $output );
		exit;
	}

	/**
	 * Format database location for display.
	 *
	 * @since 1.0.0
	 * @param array $result Result array.
	 * @return string Formatted database location.
	 */
	private function format_database_location( $result ) {
		$table = $result['table'] ?? '';
		$column = $result['column'] ?? '';
		$row_id = $result['row_id'] ?? '';

		return sprintf( '%s.%s (ID: %s)', $table, $column, $row_id );
	}

	/**
	 * Create CSV file for batch processing.
	 *
	 * @since 1.0.0
	 * @param array  $results Results to write.
	 * @param string $batch_id Unique batch identifier.
	 * @return string|false File path or false on failure.
	 */
	public function create_batch_csv( $results, $batch_id ) {
		$filename = 'batch-results-' . $batch_id . '.csv';
		$filepath = $this->upload_dir . $filename;

		$handle = fopen( $filepath, 'w' );
		if ( false === $handle ) {
			return false;
		}

		// Add UTF-8 BOM.
		fwrite( $handle, "\xEF\xBB\xBF" );

		// Write headers.
		$headers = array(
			'Table',
			'Column',
			'Row ID',
			'Original String',
			'Replacement String',
			'Content URL',
			'Database Location',
		);
		fputcsv( $handle, $headers );

		// Write data.
		foreach ( $results as $result ) {
			$row = array(
				$result['table'] ?? '',
				$result['column'] ?? '',
				$result['row_id'] ?? '',
				$result['original_value'] ?? '',
				$result['new_value'] ?? '',
				$result['content_url'] ?? '',
				$this->format_database_location( $result ),
			);
			fputcsv( $handle, $row );
		}

		fclose( $handle );
		return $filepath;
	}

	/**
	 * Combine multiple CSV files into one.
	 *
	 * @since 1.0.0
	 * @param array  $file_paths Array of CSV file paths.
	 * @param string $output_filename Output filename.
	 * @return string|false Combined file path or false on failure.
	 */
	public function combine_csv_files( $file_paths, $output_filename ) {
		$output_path = $this->upload_dir . $output_filename;
		$output_handle = fopen( $output_path, 'w' );

		if ( false === $output_handle ) {
			error_log( 'PMLC Error: Failed to open output file: ' . $output_path );
			return false;
		}

		// Add UTF-8 BOM.
		fwrite( $output_handle, "\xEF\xBB\xBF" );

		$header_written = false;

		foreach ( $file_paths as $file_path ) {
			if ( ! file_exists( $file_path ) ) {
				continue;
			}

			$input_handle = fopen( $file_path, 'r' );
			if ( false === $input_handle ) {
				continue;
			}

			$is_first_row = true;
			while ( ( $row = fgetcsv( $input_handle ) ) !== false ) {
				// Skip header row for subsequent files.
				if ( $is_first_row ) {
					$is_first_row = false;
					if ( $header_written ) {
						continue;
					}
					$header_written = true;
				}

				fputcsv( $output_handle, $row );
			}

			fclose( $input_handle );
		}
		fclose( $output_handle );
		return $output_path;
	}

	/**
	 * Clean up temporary CSV files.
	 *
	 * @since 1.0.0
	 * @param array $file_paths Array of file paths to delete.
	 * @return void
	 */
	public function cleanup_files( $file_paths ) {
		foreach ( $file_paths as $file_path ) {
			if ( file_exists( $file_path ) ) {
				unlink( $file_path );
			}
		}
	}

	/**
	 * Get upload directory path.
	 *
	 * @since 1.0.0
	 * @return string Upload directory path.
	 */
	public function get_upload_dir() {
		return $this->upload_dir;
	}
}
