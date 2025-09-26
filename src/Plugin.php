<?php
/**
 * Main Plugin Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup;

/**
 * Main plugin class.
 *
 * This class coordinates all plugin functionality and serves as the main entry point.
 *
 * @since 1.0.0
 */
class Plugin {

	/**
	 * Plugin version.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $version;

	/**
	 * Admin manager instance.
	 *
	 * @since 1.0.0
	 * @var Admin\Admin_Manager
	 */
	private $admin_manager;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->version = PMLC_VERSION;
	}

	/**
	 * Initialize the plugin.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		$this->load_textdomain();
		$this->init_hooks();
		$this->init_components();
	}

	/**
	 * Load plugin textdomain for translations.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function load_textdomain() {
		load_plugin_textdomain(
			'colab-pmlc',
			false,
			dirname( PMLC_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Initialize WordPress hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_hooks() {
		add_action( 'init', array( $this, 'init_wp' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
	}

	/**
	 * Initialize plugin components.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_components() {
		if ( is_admin() ) {
			$this->admin_manager = new Admin\Admin_Manager();
			$this->admin_manager->init();
		}

		// Initialize other components as needed.
	}

	/**
	 * Initialize WordPress-specific functionality.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init_wp() {
		// WordPress initialization code here.
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		// Only load on our plugin pages.
		if ( ! $this->is_plugin_page( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			'colab-pmlc-admin-style',
			PMLC_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			$this->version
		);

		wp_enqueue_script(
			'colab-pmlc-admin-script',
			PMLC_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			$this->version,
			true
		);

		// Localize script with data.
		wp_localize_script(
			'colab-pmlc-admin-script',
			'colabPmlcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'pmlc_admin_nonce' ),
			)
		);
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function enqueue_frontend_assets() {
		// Frontend assets if needed.
	}

	/**
	 * Check if current page is a plugin page.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page hook suffix.
	 * @return bool
	 */
	private function is_plugin_page( $hook_suffix ) {
		$plugin_pages = array(
			'tools_page_colab-pmlc',
			'admin_page_colab-pmlc-csv',
			'admin_page_colab-pmlc-settings',
		);

		return in_array( $hook_suffix, $plugin_pages, true );
	}

	/**
	 * Get plugin version.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_version() {
		return $this->version;
	}

}
