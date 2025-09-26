<?php
/**
 * Plugin Deactivator Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup;

/**
 * Plugin deactivator class.
 *
 * Handles plugin deactivation tasks such as cleaning up scheduled events
 * and temporary data.
 *
 * @since 1.0.0
 */
class Deactivator {

	/**
	 * Deactivate the plugin.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function deactivate() {
		$this->flush_rewrite_rules();
		$this->cleanup_transients();
	}


	/**
	 * Flush rewrite rules.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function flush_rewrite_rules() {
		// Flush rewrite rules to clean up any custom rules added by the plugin.
		flush_rewrite_rules();
	}

	/**
	 * Clean up plugin transients.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function cleanup_transients() {
		global $wpdb;

		// Delete plugin-specific transients.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} 
				WHERE option_name LIKE %s 
				OR option_name LIKE %s",
				'_transient_pmlc_%',
				'_transient_timeout_pmlc_%'
			)
		);
	}
}
