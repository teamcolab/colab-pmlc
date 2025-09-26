<?php
/**
 * Plugin Activator Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup;

/**
 * Plugin activator class.
 *
 * Handles plugin activation tasks such as creating database tables,
 * setting default options, and other initialization tasks.
 *
 * @since 1.0.0
 */
class Activator {

	/**
	 * Activate the plugin.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function activate() {
		$this->check_requirements();
		$this->create_tables();
		$this->set_default_options();
		$this->flush_rewrite_rules();
	}

	/**
	 * Check plugin requirements.
	 *
	 * @since 1.0.0
	 * @return void
	 * @throws \Exception If requirements are not met.
	 */
	private function check_requirements() {
		// Check PHP version.
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			deactivate_plugins( PMLC_PLUGIN_BASENAME );
			wp_die(
				esc_html__(
					'Post Migration Link Cleanup requires PHP 8.1 or higher.',
					'colab-pmlc'
				)
			);
		}

		// Check WordPress version.
		if ( version_compare( get_bloginfo( 'version' ), '5.0', '<' ) ) {
			deactivate_plugins( PMLC_PLUGIN_BASENAME );
			wp_die(
				esc_html__(
					'Post Migration Link Cleanup requires WordPress 5.0 or higher.',
					'colab-pmlc'
				)
			);
		}
	}

	/**
	 * Create database tables if needed.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		// Example table for storing link cleanup data.
		$table_name = $wpdb->prefix . 'pmlc_link_cleanup_log';

		$sql = "CREATE TABLE $table_name (
			id mediumint(9) NOT NULL AUTO_INCREMENT,
			post_id bigint(20) NOT NULL,
			old_url text NOT NULL,
			new_url text NOT NULL,
			status varchar(20) DEFAULT 'pending',
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY post_id (post_id),
			KEY status (status)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// Store database version for future upgrades.
		update_option( 'pmlc_db_version', PMLC_VERSION );
	}

	/**
	 * Set default plugin options.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function set_default_options() {
		$default_options = array(
			'batch_size'    => 50,
			'timeout_limit' => 30,
		);

		foreach ( $default_options as $option_name => $default_value ) {
			$full_option_name = 'pmlc_' . $option_name;
			if ( false === get_option( $full_option_name ) ) {
				update_option( $full_option_name, $default_value );
			}
		}

		// Set activation timestamp.
		update_option( 'pmlc_activated_at', current_time( 'mysql' ) );

		// Set activation notice.
		set_transient( 'pmlc_activation_notice', true, 300 ); // 5 minutes.
	}


	/**
	 * Flush rewrite rules.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function flush_rewrite_rules() {
		// Flush rewrite rules if the plugin adds custom post types or endpoints.
		flush_rewrite_rules();
	}
}
