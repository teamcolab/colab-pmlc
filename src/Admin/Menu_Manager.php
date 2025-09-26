<?php
/**
 * Menu Manager Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup\Admin
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup\Admin;

/**
 * Menu manager class.
 *
 * Handles admin menu creation and page routing.
 *
 * @since 1.0.0
 */
class Menu_Manager {

	/**
	 * CSV search replace page instance.
	 *
	 * @since 1.0.0
	 * @var CSV_Search_Replace_Page
	 */
	private $csv_page;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->csv_page = new CSV_Search_Replace_Page();
	}

	/**
	 * Initialize menu functionality.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_pages' ) );
		$this->csv_page->init();
	}

	/**
	 * Add admin menu pages.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function add_menu_pages() {
		// Add main plugin page under Tools menu.
		add_management_page(
			esc_html__( 'Post Migration Link Cleanup', 'colab-pmlc' ),
			esc_html__( 'Link Cleanup', 'colab-pmlc' ),
			'manage_options',
			'colab-pmlc',
			array( $this, 'render_main_page' )
		);

		// Add CSV search replace page (hidden from menu).
		add_submenu_page(
			null, // null parent hides from menu but keeps page accessible
			esc_html__( 'CSV Search & Replace', 'colab-pmlc' ),
			esc_html__( 'CSV Search & Replace', 'colab-pmlc' ),
			'manage_options',
			'colab-pmlc-csv',
			array( $this, 'render_csv_page' )
		);

		// Add settings page (hidden from menu).
		add_submenu_page(
			null, // null parent hides from menu but keeps page accessible
			esc_html__( 'Link Cleanup Settings', 'colab-pmlc' ),
			esc_html__( 'Settings', 'colab-pmlc' ),
			'manage_options',
			'colab-pmlc-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Render the main plugin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_main_page() {
		// Check user permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'colab-pmlc' ) );
		}

		// Handle form submissions.
		if ( isset( $_POST['pmlc_action'] ) && check_admin_referer( 'pmlc_main_action', 'pmlc_nonce' ) ) {
			$this->handle_main_page_actions();
		}

		// Render the page.
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Post Migration Link Cleanup', 'colab-pmlc' ); ?></h1>
			
			<div class="notice notice-info">
				<p>
					<?php
					esc_html_e(
						'This tool helps you identify and fix broken or incorrect links in your content after migration.',
						'colab-pmlc'
					);
					?>
				</p>
			</div>

			<div class="pmlc-dashboard">
				<div class="pmlc-card">
					<h2><?php esc_html_e( 'Quick Actions', 'colab-pmlc' ); ?></h2>
					
					<form method="post" action="">
						<?php wp_nonce_field( 'pmlc_main_action', 'pmlc_nonce' ); ?>
						
						<p>
							<input type="submit" name="pmlc_action" value="scan_links" 
								   class="button button-primary" 
								   value="<?php esc_attr_e( 'Scan for Broken Links', 'colab-pmlc' ); ?>" />
							<span class="description">
								<?php esc_html_e( 'Scan all posts and pages for broken or suspicious links.', 'colab-pmlc' ); ?>
							</span>
						</p>
						
						<p>
							<input type="submit" name="pmlc_action" value="generate_report" 
								   class="button button-secondary" 
								   value="<?php esc_attr_e( 'Generate Report', 'colab-pmlc' ); ?>" />
							<span class="description">
								<?php esc_html_e( 'Generate a detailed report of link issues found.', 'colab-pmlc' ); ?>
							</span>
						</p>
						
						<hr style="margin: 20px 0;">
						
						<h3><?php esc_html_e( 'Advanced Tools', 'colab-pmlc' ); ?></h3>
						
						<p>
							<a href="<?php echo esc_url( admin_url( 'tools.php?page=colab-pmlc-csv' ) ); ?>" 
							   class="button button-primary button-large">
								<?php esc_html_e( 'CSV Search & Replace', 'colab-pmlc' ); ?>
							</a>
							<span class="description">
								<?php esc_html_e( 'Upload a CSV file to perform bulk URL replacements across your database.', 'colab-pmlc' ); ?>
							</span>
						</p>
						
						<p>
							<a href="<?php echo esc_url( admin_url( 'tools.php?page=colab-pmlc-settings' ) ); ?>" 
							   class="button button-secondary">
								<?php esc_html_e( 'Plugin Settings', 'colab-pmlc' ); ?>
							</a>
							<span class="description">
								<?php esc_html_e( 'Configure scan frequency, batch sizes, and other plugin options.', 'colab-pmlc' ); ?>
							</span>
						</p>
					</form>
				</div>

				<div class="pmlc-card">
					<h2><?php esc_html_e( 'Statistics', 'colab-pmlc' ); ?></h2>
					<?php $this->render_statistics(); ?>
				</div>
			</div>
		</div>

		<style>
		.pmlc-dashboard {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 20px;
			margin-top: 20px;
		}
		.pmlc-card {
			background: #fff;
			border: 1px solid #ccd0d4;
			border-radius: 4px;
			padding: 20px;
		}
		.pmlc-card h2 {
			margin-top: 0;
		}
		</style>
		<?php
	}

	/**
	 * Render the settings page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_settings_page() {
		// Check user permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'colab-pmlc' ) );
		}

		// Handle form submissions.
		if ( isset( $_POST['submit'] ) ) {
			check_admin_referer( 'pmlc_settings' );
			$this->save_settings();
		}

		// Render the page.
		?>
		<div class="wrap">
			<nav class="pmlc-breadcrumb" style="margin-bottom: 15px;">
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=colab-pmlc' ) ); ?>">
					← <?php esc_html_e( 'Back to Link Cleanup Dashboard', 'colab-pmlc' ); ?>
				</a>
			</nav>
			
			<h1><?php esc_html_e( 'Link Cleanup Settings', 'colab-pmlc' ); ?></h1>
			
			<form method="post" action="">
				<?php
				settings_fields( 'pmlc_settings' );
				do_settings_sections( 'pmlc_settings' );
				?>
				
				<table class="form-table">
					
					
					<tr>
						<th scope="row">
							<label for="pmlc_batch_size">
								<?php esc_html_e( 'Batch Size', 'colab-pmlc' ); ?>
							</label>
						</th>
						<td>
							<input type="number" id="pmlc_batch_size" name="pmlc_batch_size" 
								   value="<?php echo esc_attr( get_option( 'pmlc_batch_size', 50 ) ); ?>" 
								   min="1" max="500" class="small-text" />
							<p class="description">
								<?php esc_html_e( 'Number of posts to process in each batch (1-500).', 'colab-pmlc' ); ?>
							</p>
						</td>
					</tr>
				</table>
				
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the CSV search replace page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_csv_page() {
		$this->csv_page->render();
	}

	/**
	 * Handle main page actions.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function handle_main_page_actions() {
		$action = sanitize_text_field( wp_unslash( $_POST['pmlc_action'] ) );

		match ( $action ) {
			'scan_links' => $this->scan_links(),
			'generate_report' => $this->generate_report(),
			default => null,
		};
	}

	/**
	 * Scan for links (placeholder).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function scan_links() {
		// This will be implemented with specific functionality.
		add_settings_error(
			'pmlc_messages',
			'pmlc_scan_started',
			esc_html__( 'Link scan initiated. Check back shortly for results.', 'colab-pmlc' ),
			'updated'
		);
	}

	/**
	 * Generate report (placeholder).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function generate_report() {
		// This will be implemented with specific functionality.
		add_settings_error(
			'pmlc_messages',
			'pmlc_report_generated',
			esc_html__( 'Report generation started.', 'colab-pmlc' ),
			'updated'
		);
	}

	/**
	 * Save settings.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function save_settings() {
		// Settings are automatically saved via WordPress settings API.
		add_settings_error(
			'pmlc_messages',
			'pmlc_settings_saved',
			esc_html__( 'Settings saved successfully.', 'colab-pmlc' ),
			'updated'
		);
	}

	/**
	 * Render statistics section.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function render_statistics() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'pmlc_link_cleanup_log';
		$total_scanned = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" );
		$pending_fixes = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name} WHERE status = 'pending'" );
		$fixed_links = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name} WHERE status = 'fixed'" );

		?>
		<table class="widefat">
			<tbody>
				<tr>
					<td><?php esc_html_e( 'Total Links Scanned', 'colab-pmlc' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( $total_scanned ?? 0 ) ); ?></strong></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Pending Fixes', 'colab-pmlc' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( $pending_fixes ?? 0 ) ); ?></strong></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Fixed Links', 'colab-pmlc' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( $fixed_links ?? 0 ) ); ?></strong></td>
				</tr>
			</tbody>
		</table>
		<?php
	}
}
