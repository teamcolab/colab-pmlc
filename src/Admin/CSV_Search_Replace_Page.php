<?php
/**
 * CSV Search Replace Admin Page
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup\Admin
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup\Admin;

use ColabMultimedia\PostMigrationLinkCleanup\Handlers\CSV_Handler;
use ColabMultimedia\PostMigrationLinkCleanup\Services\Batch_Processor;
use ColabMultimedia\PostMigrationLinkCleanup\Services\Database_Service;
use ColabMultimedia\PostMigrationLinkCleanup\Services\URL_Converter;

/**
 * CSV search replace admin page class.
 *
 * Handles the admin interface for CSV-based search and replace operations.
 *
 * @since 1.0.0
 */
class CSV_Search_Replace_Page {

	/**
	 * CSV handler instance.
	 *
	 * @since 1.0.0
	 * @var CSV_Handler
	 */
	private $csv_handler;

	/**
	 * Batch processor instance.
	 *
	 * @since 1.0.0
	 * @var Batch_Processor
	 */
	private $batch_processor;

	/**
	 * Database service instance.
	 *
	 * @since 1.0.0
	 * @var Database_Service
	 */
	private $database_service;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->csv_handler      = new CSV_Handler();
		$this->batch_processor  = new Batch_Processor();
		$this->database_service = new Database_Service();
	}

	/**
	 * Initialize the page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		add_action( 'wp_ajax_pmlc_process_csv', array( $this, 'ajax_process_csv' ) );
		add_action( 'wp_ajax_pmlc_continue_batch', array( $this, 'ajax_continue_batch' ) );
		add_action( 'wp_ajax_pmlc_get_batch_status', array( $this, 'ajax_get_batch_status' ) );
		add_action( 'wp_ajax_pmlc_download_csv', array( $this, 'ajax_download_csv' ) );
	}

	/**
	 * Render the CSV search replace page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render() {
		// Check user permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'colab-pmlc' ) );
		}

		?>
		<div class="wrap">
			<nav class="pmlc-breadcrumb" style="margin-bottom: 15px;">
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=colab-pmlc' ) ); ?>">
					← <?php esc_html_e( 'Back to Link Cleanup Dashboard', 'colab-pmlc' ); ?>
				</a>
			</nav>
			
			<h1><?php esc_html_e( 'CSV Search & Replace', 'colab-pmlc' ); ?></h1>
			
			<div class="notice notice-warning">
				<p>
					<strong><?php esc_html_e( 'Warning:', 'colab-pmlc' ); ?></strong>
					<?php esc_html_e( 'This operation will modify your database. Please ensure you have a complete backup before proceeding.', 'colab-pmlc' ); ?>
				</p>
			</div>

			<div class="pmlc-csv-container">
				<!-- Upload Section -->
				<div class="pmlc-card">
					<h2><?php esc_html_e( 'Upload CSV File', 'colab-pmlc' ); ?></h2>
					
					<form id="pmlc-csv-upload-form" enctype="multipart/form-data">
						<?php wp_nonce_field( 'pmlc_csv_upload', 'pmlc_csv_nonce' ); ?>
						
						<table class="form-table">
							<tr>
								<th scope="row">
									<label for="csv_file"><?php esc_html_e( 'CSV File', 'colab-pmlc' ); ?></label>
								</th>
								<td>
									<input type="file" id="csv_file" name="csv_file" accept=".csv" required />
									<p class="description">
										<?php esc_html_e( 'Upload a CSV file with "Original URL" and "New URL" columns. Both columns must have values. Maximum file size: 5MB.', 'colab-pmlc' ); ?>
									</p>
								</td>
							</tr>
							
							<tr>
								<th scope="row">
									<label for="convert_to_relative"><?php esc_html_e( 'Convert to Relative URLs', 'colab-pmlc' ); ?></label>
								</th>
								<td>
									<input type="checkbox" id="convert_to_relative" name="convert_to_relative" value="1" checked />
									<label for="convert_to_relative">
										<?php esc_html_e( 'Convert replacement URLs to relative paths where possible', 'colab-pmlc' ); ?>
									</label>
									<p class="description">
										<?php esc_html_e( 'Recommended: Relative URLs are more portable and work better across different environments.', 'colab-pmlc' ); ?>
									</p>
								</td>
							</tr>
							
							<tr>
								<th scope="row">
									<label for="dry_run"><?php esc_html_e( 'Test Mode', 'colab-pmlc' ); ?></label>
								</th>
								<td>
									<input type="checkbox" id="dry_run" name="dry_run" value="1" />
									<label for="dry_run">
										<?php esc_html_e( 'Run in test mode (find matches but don\'t make changes)', 'colab-pmlc' ); ?>
									</label>
									<p class="description">
										<?php esc_html_e( 'Recommended for first run: Review what will be changed before making actual modifications.', 'colab-pmlc' ); ?>
									</p>
								</td>
							</tr>
						</table>
						
						<p class="submit">
							<input type="button" id="pmlc-start-processing" class="button button-primary" 
								   value="<?php esc_attr_e( 'Start Processing', 'colab-pmlc' ); ?>" />
						</p>
					</form>
				</div>

				<!-- Progress Section -->
				<div id="pmlc-progress-section" class="pmlc-card" style="display: none;">
					<h2><?php esc_html_e( 'Processing Progress', 'colab-pmlc' ); ?></h2>
					
					<div class="pmlc-progress">
						<div id="pmlc-progress-bar" class="pmlc-progress-bar" style="width: 0%;"></div>
					</div>
					
					<div id="pmlc-progress-info">
						<p id="pmlc-progress-text"><?php esc_html_e( 'Initializing...', 'colab-pmlc' ); ?></p>
						<p id="pmlc-progress-details"></p>
					</div>
					
					<div id="pmlc-progress-actions" style="display: none;">
						<button type="button" id="pmlc-cancel-processing" class="button">
							<?php esc_html_e( 'Cancel', 'colab-pmlc' ); ?>
						</button>
					</div>
				</div>

				<!-- Results Section -->
				<div id="pmlc-results-section" class="pmlc-card" style="display: none;">
					<h2><?php esc_html_e( 'Processing Results', 'colab-pmlc' ); ?></h2>
					<div id="pmlc-results-content"></div>
				</div>

				<!-- Information Section -->
				<div class="pmlc-card">
					<h2><?php esc_html_e( 'Database Coverage', 'colab-pmlc' ); ?></h2>
					
					<div class="pmlc-tabs">
						<nav class="pmlc-tab-nav">
							<button type="button" class="pmlc-tab-button active" data-tab="included">
								<?php esc_html_e( 'Tables Included in Search', 'colab-pmlc' ); ?>
							</button>
							<button type="button" class="pmlc-tab-button" data-tab="excluded">
								<?php esc_html_e( 'Tables Excluded for Safety', 'colab-pmlc' ); ?>
							</button>
						</nav>
						
						<div class="pmlc-tab-content">
							<div id="pmlc-tab-included" class="pmlc-tab-panel active">
								<div class="pmlc-table-list">
									<?php $this->render_searchable_tables(); ?>
								</div>
							</div>
							
							<div id="pmlc-tab-excluded" class="pmlc-tab-panel">
								<div class="pmlc-excluded-tables">
									<?php $this->render_excluded_tables(); ?>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- CSV Format Help -->
				<div class="pmlc-card">
					<h2><?php esc_html_e( 'CSV Format Requirements', 'colab-pmlc' ); ?></h2>
					
					<p><?php esc_html_e( 'Your CSV file should have two columns with headers. Both columns must contain values - rows with empty cells will be ignored:', 'colab-pmlc' ); ?></p>
					
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Column 1 (Original URL)', 'colab-pmlc' ); ?></th>
								<th><?php esc_html_e( 'Column 2 (New URL)', 'colab-pmlc' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><code>https://old-domain.com/page</code></td>
								<td><code>https://new-domain.com/new-page</code></td>
							</tr>
							<tr>
								<td><code>/old-path/</code></td>
								<td><code>/new-path/</code></td>
							</tr>
							<tr>
								<td><code>old-string</code></td>
								<td><code>new-string</code></td>
							</tr>
						</tbody>
					</table>
					
					<p class="description">
						<?php esc_html_e( 'The search will find exact matches and replace them with the new value. URLs will be converted to relative paths when possible if that option is enabled. Both columns must contain values for the row to be processed - empty cells will cause the entire row to be skipped.', 'colab-pmlc' ); ?>
					</p>
				</div>
			</div>
		</div>

		<style>
		.pmlc-csv-container {
			display: grid;
			gap: 20px;
			margin-top: 20px;
		}
		
		.pmlc-table-list {
			max-height: 200px;
			overflow-y: auto;
			border: 1px solid #ddd;
			padding: 10px;
			background: #f9f9f9;
		}
		
		.pmlc-excluded-tables {
			margin-top: 0;
		}
		
		.pmlc-excluded-category {
			margin-bottom: 15px;
		}
		
		.pmlc-excluded-category h4 {
			margin: 0 0 5px 0;
			color: #666;
		}
		
		.pmlc-excluded-category ul {
			margin: 0;
			padding-left: 20px;
		}
		
		.pmlc-excluded-category li {
			margin-bottom: 2px;
			font-family: monospace;
			font-size: 12px;
		}
		
		/* Tab Styles */
		.pmlc-tabs {
			margin-top: 15px;
		}
		
		.pmlc-tab-nav {
			border-bottom: 1px solid #ddd;
			margin-bottom: 20px;
		}
		
		.pmlc-tab-button {
			background: transparent;
			border: none;
			padding: 12px 20px;
			cursor: pointer;
			font-size: 14px;
			font-weight: 500;
			color: #666;
			border-bottom: 3px solid transparent;
			margin-right: 5px;
			transition: all 0.3s ease;
		}
		
		.pmlc-tab-button:hover {
			color: #0073aa;
			background-color: #f7f7f7;
		}
		
		.pmlc-tab-button.active {
			color: #0073aa;
			border-bottom-color: #0073aa;
			background-color: #f7f7f7;
		}
		
		.pmlc-tab-content {
			position: relative;
		}
		
		.pmlc-tab-panel {
			display: none;
			animation: fadeIn 0.3s ease-in;
			padding: 10px 0;
		}
		
		.pmlc-tab-panel.active {
			display: block;
		}
		
		.pmlc-tab-panel .pmlc-table-list {
			margin-top: 0;
		}
		
		.pmlc-tab-panel .pmlc-excluded-tables {
			margin-top: 0;
		}
		
		@keyframes fadeIn {
			from { opacity: 0; }
			to { opacity: 1; }
		}
		</style>

		<script>
		jQuery(document).ready(function($) {
			var processingBatchId = null;
			var progressInterval = null;
			
			// Tab functionality
			$('.pmlc-tab-button').on('click', function() {
				var targetTab = $(this).data('tab');
				
				// Remove active class from all buttons and panels
				$('.pmlc-tab-button').removeClass('active');
				$('.pmlc-tab-panel').removeClass('active');
				
				// Add active class to clicked button and corresponding panel
				$(this).addClass('active');
				$('#pmlc-tab-' + targetTab).addClass('active');
			});

			$('#pmlc-start-processing').on('click', function() {
				var fileInput = $('#csv_file')[0];
				if (!fileInput.files.length) {
					alert('<?php echo esc_js( __( 'Please select a CSV file.', 'colab-pmlc' ) ); ?>');
					return;
				}

				var formData = new FormData();
				formData.append('action', 'pmlc_process_csv');
				formData.append('csv_file', fileInput.files[0]);
				formData.append('convert_to_relative', $('#convert_to_relative').is(':checked') ? '1' : '0');
				formData.append('dry_run', $('#dry_run').is(':checked') ? '1' : '0');
				formData.append('nonce', $('#pmlc_csv_nonce').val());

				// Show progress section
				$('#pmlc-progress-section').show();
				$('#pmlc-results-section').hide();
				$('#pmlc-start-processing').prop('disabled', true);

				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: formData,
					processData: false,
					contentType: false,
					success: function(response) {
						if (response.success) {
							processingBatchId = response.data.batch_id;
							handleProcessingResponse(response.data);
						} else {
							showError(response.data.message || '<?php echo esc_js( __( 'Processing failed.', 'colab-pmlc' ) ); ?>');
						}
					},
					error: function() {
						showError('<?php echo esc_js( __( 'Ajax request failed.', 'colab-pmlc' ) ); ?>');
					}
				});
			});

			function handleProcessingResponse(data) {
				if (data.status === 'completed') {
					showResults(data);
				} else if (data.status === 'continuing') {
					startProgressPolling(data.batch_id);
					continueProcessing(data.continuation_url);
				} else {
					showError(data.message || '<?php echo esc_js( __( 'Unknown status received.', 'colab-pmlc' ) ); ?>');
				}
			}

			function continueProcessing(continuationUrl) {
				$.ajax({
					url: continuationUrl,
					type: 'GET',
					success: function(response) {
						if (response.success) {
							handleProcessingResponse(response.data);
						} else {
							showError(response.data.message || '<?php echo esc_js( __( 'Continuation failed.', 'colab-pmlc' ) ); ?>');
						}
					},
					error: function() {
						showError('<?php echo esc_js( __( 'Continuation request failed.', 'colab-pmlc' ) ); ?>');
					}
				});
			}

			function startProgressPolling(batchId) {
				if (progressInterval) {
					clearInterval(progressInterval);
				}

				progressInterval = setInterval(function() {
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'pmlc_get_batch_status',
							batch_id: batchId,
							nonce: '<?php echo esc_js( wp_create_nonce( 'pmlc_batch_status' ) ); ?>'
						},
						success: function(response) {
							if (response.success) {
								updateProgress(response.data);
								
								if (response.data.status === 'completed') {
									clearInterval(progressInterval);
									showResults(response.data);
								}
							}
						}
					});
				}, 2000); // Poll every 2 seconds
			}

			function updateProgress(statusData) {
				var percentage = statusData.progress_percentage || 0;
				$('#pmlc-progress-bar').css('width', percentage + '%');
				
				var progressText = '<?php echo esc_js( __( 'Processing table {current} of {total}...', 'colab-pmlc' ) ); ?>';
				progressText = progressText
					.replace('{current}', statusData.processed_tables)
					.replace('{total}', statusData.total_tables);
				
				$('#pmlc-progress-text').text(progressText);
				
				var detailsText = '';
				if (statusData.current_table) {
					detailsText += '<?php echo esc_js( __( 'Current table: ', 'colab-pmlc' ) ); ?>' + statusData.current_table;
				}
				if (statusData.total_results) {
					detailsText += ' | <?php echo esc_js( __( 'Matches found: ', 'colab-pmlc' ) ); ?>' + statusData.total_results;
				}
				
				$('#pmlc-progress-details').text(detailsText);
			}

			function showResults(data) {
				if (progressInterval) {
					clearInterval(progressInterval);
				}

				$('#pmlc-progress-section').hide();
				$('#pmlc-results-section').show();
				$('#pmlc-start-processing').prop('disabled', false);

				var html = '<div class="notice notice-success"><p>';
				html += '<?php echo esc_js( __( 'Processing completed successfully!', 'colab-pmlc' ) ); ?>';
				html += '</p></div>';

				html += '<p><strong><?php echo esc_js( __( 'Total matches found and processed: ', 'colab-pmlc' ) ); ?></strong>' + (data.total_results || 0) + '</p>';

				if (data.download_url) {
					html += '<p><a href="' + data.download_url + '" class="button button-primary">';
					html += '<?php echo esc_js( __( 'Download Results CSV', 'colab-pmlc' ) ); ?>';
					html += '</a></p>';
				}

				$('#pmlc-results-content').html(html);
			}

			function showError(message) {
				if (progressInterval) {
					clearInterval(progressInterval);
				}

				$('#pmlc-progress-section').hide();
				$('#pmlc-results-section').show();
				$('#pmlc-start-processing').prop('disabled', false);

				var html = '<div class="notice notice-error"><p>' + message + '</p></div>';
				$('#pmlc-results-content').html(html);
			}
		});
		</script>
		<?php
	}

	/**
	 * Render list of searchable tables.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function render_searchable_tables() {
		$tables = $this->database_service->get_searchable_tables();
		
		if ( empty( $tables ) ) {
			echo '<p>' . esc_html__( 'No searchable tables found.', 'colab-pmlc' ) . '</p>';
			return;
		}

		echo '<ul>';
		foreach ( $tables as $table ) {
			echo '<li><code>' . esc_html( $table ) . '</code></li>';
		}
		echo '</ul>';
		
		printf(
			'<p class="description">%s</p>',
			sprintf(
				/* translators: %d: Number of tables */
				esc_html__( 'Total: %d tables will be searched.', 'colab-pmlc' ),
				count( $tables )
			)
		);
	}

	/**
	 * Render excluded tables information.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function render_excluded_tables() {
		$excluded_info = Database_Service::get_excluded_tables_info();
		
		foreach ( $excluded_info as $category => $tables ) {
			echo '<div class="pmlc-excluded-category">';
			echo '<h4>' . esc_html( $category ) . '</h4>';
			echo '<ul>';
			
			foreach ( $tables as $table => $reason ) {
				printf(
					'<li><code>%s</code> - %s</li>',
					esc_html( $table ),
					esc_html( $reason )
				);
			}
			
			echo '</ul>';
			echo '</div>';
		}
	}

	/**
	 * Handle AJAX CSV processing request.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_process_csv() {
		// Verify nonce.
		if ( ! check_ajax_referer( 'pmlc_csv_upload', 'nonce', false ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Security check failed.', 'colab-pmlc' ),
			) );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Insufficient permissions.', 'colab-pmlc' ),
			) );
		}

		// Validate file upload.
		if ( empty( $_FILES['csv_file'] ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'No file uploaded.', 'colab-pmlc' ),
			) );
		}

		// Process CSV file.
		$url_mappings = $this->csv_handler->process_upload( $_FILES['csv_file'] );
		if ( is_wp_error( $url_mappings ) ) {
			wp_send_json_error( array(
				'message' => $url_mappings->get_error_message(),
			) );
		}

		// Convert to relative URLs if requested.
		if ( ! empty( $_POST['convert_to_relative'] ) ) {
			$url_converter = new URL_Converter();
			$url_mappings = $url_converter->process_url_mappings( $url_mappings );
		}

		// Check if this is a dry run (test mode).
		$dry_run = ! empty( $_POST['dry_run'] ) && '1' === $_POST['dry_run'];

		// Start batch processing with error handling.
		try {
			$result = $this->batch_processor->process_csv_search_replace( $url_mappings, $dry_run );
			
			// Check if this was a partial result requiring continuation
			if ( isset( $result['continue'] ) && $result['continue'] ) {
				wp_send_json( array(
					'success' => true,
					'data' => $result
				) );
			} else {
				wp_send_json_success( $result );
			}
			
		} catch ( \Exception $e ) {
			error_log( 'PMLC Ajax Error: ' . $e->getMessage() );
			wp_send_json_error( array(
				'message' => esc_html__( 'Processing failed: ', 'colab-pmlc' ) . esc_html( $e->getMessage() ),
			) );
		} catch ( \Error $e ) {
			error_log( 'PMLC Ajax Fatal Error: ' . $e->getMessage() );
			wp_send_json_error( array(
				'message' => esc_html__( 'Processing failed due to a fatal error. Check debug logs.', 'colab-pmlc' ),
			) );
		}
	}

	/**
	 * Handle AJAX batch continuation request.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_continue_batch() {
		$batch_id = sanitize_text_field( wp_unslash( $_GET['batch_id'] ?? '' ) );
		
		if ( empty( $batch_id ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Batch ID is required.', 'colab-pmlc' ),
			) );
		}

		$result = $this->batch_processor->continue_batch_processing( $batch_id );
		
		// If continuation was forced to restart, return error to trigger fresh start
		if ( isset( $result['force_restart'] ) && $result['force_restart'] ) {
			wp_send_json_error( $result );
		} else {
			wp_send_json_success( $result );
		}
	}

	/**
	 * Handle AJAX batch status request.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_get_batch_status() {
		// Verify nonce.
		if ( ! check_ajax_referer( 'pmlc_batch_status', 'nonce', false ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Security check failed.', 'colab-pmlc' ),
			) );
		}

		$batch_id = sanitize_text_field( wp_unslash( $_POST['batch_id'] ?? '' ) );
		
		if ( empty( $batch_id ) ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Batch ID is required.', 'colab-pmlc' ),
			) );
		}

		$status = $this->batch_processor->get_batch_status( $batch_id );
		
		if ( false === $status ) {
			wp_send_json_error( array(
				'message' => esc_html__( 'Batch not found.', 'colab-pmlc' ),
			) );
		}

		wp_send_json_success( $status );
	}

	/**
	 * Handle AJAX CSV download request.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_download_csv() {
		$batch_id = sanitize_text_field( wp_unslash( $_GET['batch_id'] ?? '' ) );
		$nonce = sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) );
		
		// Verify nonce.
		if ( ! wp_verify_nonce( $nonce, 'pmlc_download_csv_' . $batch_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'colab-pmlc' ) );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'colab-pmlc' ) );
		}

		// Get batch data.
		$batch_data = get_option( 'pmlc_batch_' . $batch_id );
		if ( ! $batch_data || empty( $batch_data['final_csv'] ) ) {
			wp_die( esc_html__( 'Results file not found.', 'colab-pmlc' ) );
		}

		$csv_file = $batch_data['final_csv'];
		if ( ! file_exists( $csv_file ) ) {
			wp_die( esc_html__( 'Results file does not exist.', 'colab-pmlc' ) );
		}

		// Send file.
		$filename = 'csv-search-replace-results-' . gmdate( 'Y-m-d-H-i-s' ) . '.csv';
		
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $csv_file ) );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Expires: 0' );
		
		readfile( $csv_file );
		exit;
	}
}
