<?php
/**
 * Admin Manager Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup\Admin
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup\Admin;

/**
 * Admin manager class.
 *
 * Handles all admin-side functionality including menu items,
 * admin pages, and admin-specific hooks.
 *
 * @since 1.0.0
 */
class Admin_Manager {

	/**
	 * Menu manager instance.
	 *
	 * @since 1.0.0
	 * @var Menu_Manager
	 */
	private $menu_manager;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->menu_manager = new Menu_Manager();
	}

	/**
	 * Initialize admin functionality.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		$this->init_hooks();
		$this->menu_manager->init();
	}

	/**
	 * Initialize admin hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_hooks() {
		add_action( 'admin_init', array( $this, 'admin_init' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_filter( 'plugin_action_links_' . PMLC_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Admin initialization.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function admin_init() {
		// Register settings, handle form submissions, etc.
		$this->register_settings();
	}

	/**
	 * Register plugin settings.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function register_settings() {
		// Register settings sections and fields.


		register_setting(
			'pmlc_settings',
			'pmlc_batch_size',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 50,
			)
		);
	}

	/**
	 * Display admin notices.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function admin_notices() {
		// Display activation notice.
		if ( get_transient( 'pmlc_activation_notice' ) ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					esc_html_e(
						'Post Migration Link Cleanup has been activated! Visit the Tools menu to get started.',
						'colab-pmlc'
					);
					?>
				</p>
			</div>
			<?php
			delete_transient( 'pmlc_activation_notice' );
		}
	}

	/**
	 * Add plugin action links.
	 *
	 * @since 1.0.0
	 * @param array $links Existing action links.
	 * @return array Modified action links.
	 */
	public function plugin_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			admin_url( 'tools.php?page=colab-pmlc-settings' ),
			esc_html__( 'Settings', 'colab-pmlc' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}
}
