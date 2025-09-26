<?php
/**
 * Plugin Name: Post Migration Link Cleanup
 * Plugin URI: https://github.com/teamcolab/pmlc
 * Description: WordPress plugin for cleaning up links after content migration. Provides tools to find, validate, and fix broken or incorrect links in migrated content.
 * Version: 1.0.0
 * Author: Colab Multimedia
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: colab-pmlc
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.4
 * Requires PHP: 8.1
 * Network: false
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup
 */

namespace ColabMultimedia\PostMigrationLinkCleanup;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'PMLC_VERSION', '1.0.0' );
define( 'PMLC_PLUGIN_FILE', __FILE__ );
define( 'PMLC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PMLC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PMLC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Composer autoloader.
if ( file_exists( PMLC_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once PMLC_PLUGIN_DIR . 'vendor/autoload.php';
} else {
	// Fallback autoloader for development.
	spl_autoload_register(
		function ( $class ) {
			$prefix   = 'ColabMultimedia\\PostMigrationLinkCleanup\\';
			$base_dir = PMLC_PLUGIN_DIR . 'src/';

			$len = strlen( $prefix );
			if ( strncmp( $prefix, $class, $len ) !== 0 ) {
				return;
			}

			$relative_class = substr( $class, $len );
			$file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

			if ( file_exists( $file ) ) {
				require $file;
			}
		}
	);
}

/**
 * Initialize the plugin.
 *
 * @since 1.0.0
 * @return void
 */
function init_plugin() {
	$plugin = new Plugin();
	$plugin->init();
}

// Hook into WordPress.
add_action( 'plugins_loaded', __NAMESPACE__ . '\\init_plugin' );

/**
 * Plugin activation hook.
 *
 * @since 1.0.0
 * @return void
 */
function activate_plugin() {
	$activator = new Activator();
	$activator->activate();
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate_plugin' );

/**
 * Plugin deactivation hook.
 *
 * @since 1.0.0
 * @return void
 */
function deactivate_plugin() {
	$deactivator = new Deactivator();
	$deactivator->deactivate();
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate_plugin' );
