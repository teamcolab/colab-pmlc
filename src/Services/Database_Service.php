<?php

declare(strict_types=1);

/**
 * Database Service Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup\Services
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup\Services;

/**
 * Database service class.
 *
 * Handles all database operations for the plugin including table discovery,
 * search and replace operations, and batch processing.
 *
 * @since 1.0.0
 */
class Database_Service {

	/**
	 * Cache key for storing table list.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const CACHE_KEY_TABLES = 'pmlc_database_tables';

	/**
	 * Cache expiration time (1 hour).
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private const CACHE_EXPIRATION = 3600;

	/**
	 * Tables to exclude from search/replace operations.
	 *
	 * These tables contain sensitive data or data that should not be modified.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private const EXCLUDED_TABLES = array(
		// WordPress core sensitive tables.
		'users',
		'usermeta',

		// Plugin-specific sensitive tables.
		'redirection_items',        // Redirection plugin.
		'redirection_groups',       // Redirection plugin.
		'redirection_logs',         // Redirection plugin.
		'wfconfig',                 // Wordfence config.
		'wfstatus',                 // Wordfence status.
		'wflogins',                 // Wordfence logins.
		'wfblockediplog',          // Wordfence blocked IPs.
		'wfblocks7',               // Wordfence blocks.
		'wfcrawlers',              // Wordfence crawlers.
		'wffilechanges',           // Wordfence file changes.
		'wffilemods',              // Wordfence file modifications.
		'wfhits',                  // Wordfence hits.
		'wfhoover',                // Wordfence hoover.
		'wfissues',                // Wordfence issues.
		'wfknownfilelist',         // Wordfence known files.
		'wflivetraffichuman',      // Wordfence traffic.
		'wflocs',                  // Wordfence locations.
		'wfls_settings',           // Wordfence Login Security.
		'wfnotifications',         // Wordfence notifications.
		'wfpendingissues',         // Wordfence pending issues.
		'wfreversecache',          // Wordfence reverse cache.
		'wfscanners',              // Wordfence scanners.
		'wfsnippets',              // Wordfence snippets.
		'wfstatus',                // Wordfence status.
		'wftrafficrates',          // Wordfence traffic rates.
		'wfwafblocks',             // Wordfence WAF blocks.
		'limit_login_lockouts',    // Limit Login Attempts.
		'stream',                  // Stream plugin logs.
		'actionscheduler_actions', // Action Scheduler.
		'actionscheduler_claims',  // Action Scheduler.
		'actionscheduler_groups',  // Action Scheduler.
		'actionscheduler_logs',    // Action Scheduler.

		// Cache and temporary tables.
		'w3tc_cdn_queue',          // W3 Total Cache.
		'w3tc_minify',             // W3 Total Cache.
		'litespeed_optimizer',     // LiteSpeed Cache.
		'litespeed_crawler',       // LiteSpeed Cache.
		'litespeed_crawler_blacklist', // LiteSpeed Cache.
	);

	/**
	 * WordPress database object.
	 *
	 * @since 1.0.0
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb = $wpdb;
	}

	/**
	 * Get all database tables excluding sensitive ones.
	 *
	 * @since 1.0.0
	 * @return array List of table names.
	 */
	public function get_searchable_tables(): array {
		// Check cache first.
		$cached_tables = get_transient( self::CACHE_KEY_TABLES );
		if ( false !== $cached_tables ) {
			return $cached_tables;
		}

		// Get all tables.
		$all_tables = $this->wpdb->get_col( 'SHOW TABLES' );
		$prefix     = $this->wpdb->prefix;
		$base_prefix = $this->wpdb->base_prefix;

		// Filter tables.
		$searchable_tables = array();
		foreach ( $all_tables as $table ) {
			// Skip if table doesn't start with our prefix (multisite consideration).
			if ( 0 !== strpos( $table, $prefix ) && 0 !== strpos( $table, $base_prefix ) ) {
				continue;
			}

			// Remove prefix to get base table name.
			$table_name = str_replace( array( $prefix, $base_prefix ), '', $table );

			// Skip excluded tables.
			if ( in_array( $table_name, self::EXCLUDED_TABLES, true ) ) {
				continue;
			}

			// Skip tables that match excluded patterns.
			if ( $this->is_excluded_table_pattern( $table_name ) ) {
				continue;
			}

			$searchable_tables[] = $table;
		}

		// Cache the results.
		set_transient( self::CACHE_KEY_TABLES, $searchable_tables, self::CACHE_EXPIRATION );

		return $searchable_tables;
	}

	/**
	 * Check if table name matches excluded patterns.
	 *
	 * @since 1.0.0
	 * @param string $table_name Table name without prefix.
	 * @return bool
	 */
	private function is_excluded_table_pattern( $table_name ) {
		$excluded_patterns = array(
			'^wf',              // Wordfence tables.
			'^aiowps_',         // All In One WP Security.
			'^itsec_',          // iThemes Security.
			'^defender_',       // WP Defender.
			'^sucuriscan_',     // Sucuri Security.
			'^backup_',         // Various backup plugins.
			'^duplicator_',     // Duplicator plugin.
			'_backup$',         // Backup tables.
			'_cache$',          // Cache tables.
			'_log$',            // Log tables.
			'_logs$',           // Log tables.
			'_queue$',          // Queue tables.
			'_sessions$',       // Session tables.
		);

		foreach ( $excluded_patterns as $pattern ) {
			if ( preg_match( '/' . $pattern . '/i', $table_name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get all text columns for a given table.
	 *
	 * @since 1.0.0
	 * @param string $table_name Table name.
	 * @return array Array of column information.
	 */
	public function get_text_columns( $table_name ) {
		$cache_key = 'pmlc_table_columns_' . md5( $table_name );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		// Get column information.
		$columns = $this->wpdb->get_results(
			$this->wpdb->prepare(
				'SHOW COLUMNS FROM %i',
				$table_name
			),
			ARRAY_A
		);

		$text_columns = array();
		foreach ( $columns as $column ) {
			$type = strtolower( $column['Type'] );

			// Check if column contains text data.
			if ( $this->is_text_column_type( $type ) ) {
				$text_columns[] = array(
					'name' => $column['Field'],
					'type' => $type,
				);
			}
		}

		// Cache for 1 hour.
		set_transient( $cache_key, $text_columns, self::CACHE_EXPIRATION );

		return $text_columns;
	}

	/**
	 * Check if column type can contain text.
	 *
	 * @since 1.0.0
	 * @param string $type Column type.
	 * @return bool
	 */
	private function is_text_column_type( $type ) {
		$text_types = array(
			'varchar',
			'text',
			'tinytext',
			'mediumtext',
			'longtext',
			'char',
			'json',
		);

		foreach ( $text_types as $text_type ) {
			if ( 0 === strpos( $type, $text_type ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Perform search and replace in a batch of rows.
	 *
	 * @since 1.0.0
	 * @param string $table_name    Table name.
	 * @param array  $columns       Text columns to search.
	 * @param array  $replacements  Array of search => replace pairs.
	 * @param int    $offset        Offset for batch processing.
	 * @param int    $limit         Number of rows to process.
	 * @param bool   $dry_run       Whether to skip actual database updates.
	 * @return array Results of the operation.
	 */
	public function search_replace_batch( $table_name, $columns, $replacements, $offset = 0, $limit = 100, $dry_run = false ) {
		
		$results = array();

		// Get primary key column.
		$primary_key = $this->get_primary_key( $table_name );
		if ( ! $primary_key ) {
			return array(
				'results' => $results,
				'rows_processed' => 0
			);
		}

		// Build column list for SELECT.
		$column_names = wp_list_pluck( $columns, 'name' );
		$select_columns = array_merge( array( $primary_key ), $column_names );
		$select_sql = implode( ', ', array_map( array( $this, 'escape_identifier' ), $select_columns ) );

		// Get batch of rows.
		$sql = $this->wpdb->prepare(
			"SELECT {$select_sql} FROM %i ORDER BY %i LIMIT %d OFFSET %d",
			$table_name,
			$primary_key,
			$limit,
			$offset
		);

		$rows = $this->wpdb->get_results( $sql, ARRAY_A );
		$rows_fetched = count( $rows );

		if ( empty( $rows ) ) {
			return array(
				'results' => $results,
				'rows_processed' => 0
			);
		}

		// CRITICAL FIX: Store database updates separately from result recording
		$database_updates = array();

		foreach ( $rows as $row ) {
			$row_id = $row[ $primary_key ];
			$row_updates = array();
			

			foreach ( $column_names as $column_name ) {
				$original_value = $row[ $column_name ];
				$new_value = $original_value;

				// Skip if column is empty.
				if ( empty( $original_value ) ) {
					continue;
				}

				// Check if content is serialized.
				if ( is_serialized( $original_value ) ) {
					$new_value = $this->search_replace_serialized( $original_value, $replacements );
					
					// Check if value changed and is meaningful (skip trivial changes like N; to N;).
					if ( $new_value !== $original_value && ! $this->is_trivial_serialized_change( $original_value, $new_value ) ) {
						// Always record result (same logic for dry run and actual run)
						$results[] = array(
							'table'           => $table_name,
							'column'          => $column_name,
							'row_id'          => $row_id,
							'original_value'  => $original_value,
							'new_value'       => $new_value,
							'content_url'     => $this->get_content_url( $table_name, $row_id ),
						);
						
						
						// Store update for later application (if not dry run)
						$row_updates[ $column_name ] = $new_value;
					}
				} else {
					// Perform URL-boundary-aware search and replace, recording each individual replacement.
					$field_modified = false;
					$field_new_value = $new_value;
					
					// Sort replacements by search term length (longest first) to avoid partial matches
					$sorted_replacements = $replacements;
					uksort( $sorted_replacements, function( $a, $b ) {
						return strlen( $b ) - strlen( $a );
					});
					
					foreach ( $sorted_replacements as $search => $replace ) {
						if ( false !== strpos( $field_new_value, $search ) ) {
							// Store the current value before replacement for verification
							$before_replacement = $field_new_value;
							
							// Use URL-boundary-aware replacement to ensure complete URL matching
							$count = $this->replace_url_with_boundaries( $field_new_value, $search, $replace );
							
							if ( $count > 0 ) {
								$field_modified = true;
								
								// Verify the replacement actually happened
								if ( $before_replacement !== $field_new_value ) {
								// Always record results (same logic for dry run and actual run)
								for ( $i = 0; $i < $count; $i++ ) {
									$results[] = array(
										'table'           => $table_name,
										'column'          => $column_name,
										'row_id'          => $row_id,
										'original_value'  => $search,
										'new_value'       => $replace,
										'content_url'     => $this->get_content_url( $table_name, $row_id ),
									);
								}
								}
							}
						}
					}
					
					// Store update for later application (if not dry run)
					if ( $field_modified ) {
						$row_updates[ $column_name ] = $field_new_value;
					}
				}
			}

			// Store database updates for this row (to be applied later if not dry run)
			if ( ! empty( $row_updates ) ) {
				$database_updates[ $row_id ] = $row_updates;
			}
		}


		// Apply database updates AFTER all result recording is complete
		if ( ! $dry_run && ! empty( $database_updates ) ) {
			foreach ( $database_updates as $row_id => $updates ) {
				$update_result = $this->wpdb->update(
					$table_name,
					$updates,
					array( $primary_key => $row_id )
				);
				
				if ( false === $update_result ) {
					error_log( 'PMLC Error: Failed to update ' . $table_name . ' row ' . $row_id );
				}
			}
		}

		
		return array(
			'results' => $results,
			'rows_processed' => $rows_fetched
		);
	}

	/**
	 * Search and replace in serialized data.
	 *
	 * @since 1.0.0
	 * @param string $serialized_data Serialized data.
	 * @param array  $replacements    Search => replace pairs.
	 * @return string Modified serialized data.
	 */
	private function search_replace_serialized( $serialized_data, $replacements ) {
		try {
			$unserialized = maybe_unserialize( $serialized_data );

			if ( false === $unserialized ) {
				// Fallback to string replacement if unserialize fails.
				$new_data = $serialized_data;
				foreach ( $replacements as $search => $replace ) {
					$new_data = str_replace( $search, $replace, $new_data );
				}
				return $new_data;
			}

			$modified = $this->recursive_search_replace( $unserialized, $replacements );
			return maybe_serialize( $modified );
			
		} catch ( \Error $e ) {
			// Handle incomplete object errors and other fatal errors
			error_log( 'PMLC Serialized Data Error: ' . $e->getMessage() . ' - Using string fallback' );
			
			// Fallback to string replacement for problematic serialized data
			$new_data = $serialized_data;
			foreach ( $replacements as $search => $replace ) {
				$new_data = str_replace( $search, $replace, $new_data );
			}
			return $new_data;
			
		} catch ( \Exception $e ) {
			// Handle other exceptions
			error_log( 'PMLC Serialized Data Exception: ' . $e->getMessage() . ' - Using string fallback' );
			
			// Fallback to string replacement
			$new_data = $serialized_data;
			foreach ( $replacements as $search => $replace ) {
				$new_data = str_replace( $search, $replace, $new_data );
			}
			return $new_data;
		}
	}

	/**
	 * Check if a serialized change is trivial and should be ignored.
	 *
	 * @since 1.0.0
	 * @param string $original_value Original serialized value.
	 * @param string $new_value      New serialized value.
	 * @return bool True if change is trivial.
	 */
	private function is_trivial_serialized_change( $original_value, $new_value ) {
		// Check if both values are null serialized values
		if ( 'N;' === $original_value || 'N;' === $new_value ) {
			return true;
		}
		
		// Check if both values are empty arrays or objects
		$empty_serialized_values = array( 'a:0:{}', 's:0:"";', 'i:0;', 'b:0;' );
		if ( in_array( $original_value, $empty_serialized_values, true ) && 
			 in_array( $new_value, $empty_serialized_values, true ) ) {
			return true;
		}
		
		// Try to unserialize and compare actual values
		$original_unserialized = maybe_unserialize( $original_value );
		$new_unserialized = maybe_unserialize( $new_value );
		
		// If both unserialize to the same value, it's trivial
		if ( $original_unserialized === $new_unserialized ) {
			return true;
		}
		
		return false;
	}

	/**
	 * Recursively search and replace in arrays and objects.
	 *
	 * @since 1.0.0
	 * @param mixed $data         Data to search.
	 * @param array $replacements Search => replace pairs.
	 * @return mixed Modified data.
	 */
	private function recursive_search_replace( $data, $replacements ) {
		try {
			if ( is_string( $data ) ) {
				foreach ( $replacements as $search => $replace ) {
					$data = str_replace( $search, $replace, $data );
				}
			} elseif ( is_array( $data ) ) {
				foreach ( $data as $key => $value ) {
					$data[ $key ] = $this->recursive_search_replace( $value, $replacements );
				}
			} elseif ( is_object( $data ) ) {
				// Check if this is an incomplete object before trying to modify it
				if ( $data instanceof \__PHP_Incomplete_Class ) {
					// Skip incomplete objects to avoid fatal errors
					error_log( 'PMLC Warning: Skipping incomplete object of class ' . ( isset( $data->__PHP_Incomplete_Class_Name ) ? $data->__PHP_Incomplete_Class_Name : 'unknown' ) );
					return $data;
				}
				
				try {
					foreach ( get_object_vars( $data ) as $key => $value ) {
						$data->$key = $this->recursive_search_replace( $value, $replacements );
					}
				} catch ( \Error $e ) {
					// If we can't modify object properties, skip this object
					error_log( 'PMLC Warning: Cannot modify object properties for ' . get_class( $data ) . ': ' . $e->getMessage() );
					return $data;
				}
			}

			return $data;
			
		} catch ( \Error $e ) {
			// If any fatal error occurs during recursive processing, return original data
			error_log( 'PMLC Warning: Fatal error in recursive search replace: ' . $e->getMessage() );
			return $data;
		} catch ( \Exception $e ) {
			// If any exception occurs, return original data
			error_log( 'PMLC Warning: Exception in recursive search replace: ' . $e->getMessage() );
			return $data;
		}
	}

	/**
	 * Get primary key column for a table.
	 *
	 * @since 1.0.0
	 * @param string $table_name Table name.
	 * @return string|false Primary key column name or false.
	 */
	private function get_primary_key( $table_name ) {
		$cache_key = 'pmlc_primary_key_' . md5( $table_name );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		$results = $this->wpdb->get_results(
			$this->wpdb->prepare(
				'SHOW KEYS FROM %i WHERE Key_name = "PRIMARY"',
				$table_name
			),
			ARRAY_A
		);

		$primary_key = ! empty( $results ) ? $results[0]['Column_name'] : false;

		// Cache for 1 hour.
		set_transient( $cache_key, $primary_key, self::CACHE_EXPIRATION );

		return $primary_key;
	}

	/**
	 * Get content URL for a database row if possible.
	 *
	 * @since 1.0.0
	 * @param string $table_name Table name.
	 * @param mixed  $row_id     Row ID.
	 * @return string|null Content URL or null.
	 */
	private function get_content_url( $table_name, $row_id ) {
		$prefix = $this->wpdb->prefix;

		// Handle posts table.
		if ( $table_name === $prefix . 'posts' ) {
			return get_permalink( $row_id );
		}

		// Handle postmeta table.
		if ( $table_name === $prefix . 'postmeta' ) {
			$post_id = $this->wpdb->get_var(
				$this->wpdb->prepare(
					'SELECT post_id FROM %i WHERE meta_id = %d',
					$table_name,
					$row_id
				)
			);
			return $post_id ? get_permalink( $post_id ) : null;
		}

		// Handle comments table.
		if ( $table_name === $prefix . 'comments' ) {
			$post_id = $this->wpdb->get_var(
				$this->wpdb->prepare(
					'SELECT comment_post_ID FROM %i WHERE comment_ID = %d',
					$table_name,
					$row_id
				)
			);
			return $post_id ? get_permalink( $post_id ) : null;
		}

		// Handle options table.
		if ( $table_name === $prefix . 'options' ) {
			return admin_url( 'options-general.php' );
		}

		return null;
	}

	/**
	 * Escape database identifier.
	 *
	 * @since 1.0.0
	 * @param string $identifier Database identifier.
	 * @return string Escaped identifier.
	 */
	private function escape_identifier( $identifier ) {
		return '`' . str_replace( '`', '``', $identifier ) . '`';
	}

	/**
	 * Get excluded tables list for display purposes.
	 *
	 * @since 1.0.0
	 * @return array Excluded tables with reasons.
	 */
	public static function get_excluded_tables_info() {
		return array(
			'Security & Authentication' => array(
				'users'           => 'Contains user login credentials',
				'usermeta'        => 'Contains user personal data and settings',
			),
			'Security Plugins' => array(
				'wf*'             => 'Wordfence security data and logs',
				'aiowps_*'        => 'All In One WP Security data',
				'itsec_*'         => 'iThemes Security data',
				'defender_*'      => 'WP Defender security data',
				'sucuriscan_*'    => 'Sucuri Security data',
			),
			'Redirection & Traffic' => array(
				'redirection_*'   => 'Redirection plugin data (could break redirects)',
				'stream'          => 'Activity log data',
				'limit_login_*'   => 'Login attempt tracking',
			),
			'System & Performance' => array(
				'actionscheduler_*' => 'WordPress cron and scheduled tasks',
				'*_cache'         => 'Cache data (temporary)',
				'*_log'           => 'Log files (temporary)',
				'*_sessions'      => 'Session data (temporary)',
			),
			'Backup & Migration' => array(
				'backup_*'        => 'Backup plugin data',
				'duplicator_*'    => 'Duplicator plugin data',
				'*_backup'        => 'Backup tables',
			),
		);
	}

	/**
	 * Replace URLs with boundary awareness to ensure complete URL matching.
	 * 
	 * This prevents partial URL replacements that leave protocol fragments.
	 * For example, when searching for "www.example.com/path" in "https://www.example.com/path",
	 * this ensures the entire URL is replaced, not just the substring.
	 *
	 * @since 1.0.0
	 * @param string $content The content to search in (passed by reference).
	 * @param string $search The URL pattern to search for.
	 * @param string $replace The replacement URL.
	 * @return int Number of replacements made.
	 */
	private function replace_url_with_boundaries( &$content, $search, $replace ) {
		$count = 0;
		
		// Escape special regex characters in search term
		$escaped_search = preg_quote( $search, '#' );
		
		// Create URL boundary patterns to match complete URLs
		$patterns = array(
			// Match URLs that start with protocols
			'#(https?://)' . $escaped_search . '(?=[\s"\'\]>,;)|]|$)#i',
			// Match URLs without protocols but with word boundaries  
			'#(?<=["\s(>\'=]|^)' . $escaped_search . '(?=[\s"\'\]>,;)|]|$)#i',
			// Match URLs in href attributes
			'#(href=["\'])([^"\']*?)' . $escaped_search . '([^"\']*?)(["\'])#i',
			// Match URLs in src attributes
			'#(src=["\'])([^"\']*?)' . $escaped_search . '([^"\']*?)(["\'])#i',
		);
		
		foreach ( $patterns as $pattern ) {
			if ( strpos( $pattern, 'https?://' ) !== false ) {
				// For protocol patterns, replace the entire URL but keep the protocol structure
				$replacement_callback = function( $matches ) use ( $search, $replace, &$count ) {
					$count++;
					// If replacement doesn't have protocol, add the original protocol
					if ( ! preg_match( '#^https?://#i', $replace ) ) {
						return $matches[1] . $replace;
					}
					// If replacement has protocol, use it as-is
					return $replace;
				};
				$content = preg_replace_callback( $pattern, $replacement_callback, $content );
			} elseif ( strpos( $pattern, 'href=' ) !== false || strpos( $pattern, 'src=' ) !== false ) {
				// For attribute patterns, preserve attribute structure
				$replacement_callback = function( $matches ) use ( $search, $replace, &$count ) {
					$count++;
					// Replace the URL portion while preserving attribute quotes
					return $matches[1] . $replace . $matches[4];
				};
				$content = preg_replace_callback( $pattern, $replacement_callback, $content );
			} else {
				// For standalone URL patterns, direct replacement
				$replacement_callback = function( $matches ) use ( $search, $replace, &$count ) {
					$count++;
					return $replace;
				};
				$content = preg_replace_callback( $pattern, $replacement_callback, $content );
			}
		}
		
		return $count;
	}

	/**
	 * Clear all plugin caches.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function clear_cache() {
		delete_transient( self::CACHE_KEY_TABLES );

		// Clear column caches.
		global $wpdb;
		$wpdb->query(
			"DELETE FROM {$wpdb->options}
			WHERE option_name LIKE '_transient_pmlc_table_columns_%'
			OR option_name LIKE '_transient_timeout_pmlc_table_columns_%'
			OR option_name LIKE '_transient_pmlc_primary_key_%'
			OR option_name LIKE '_transient_timeout_pmlc_primary_key_%'"
		);
	}
}
