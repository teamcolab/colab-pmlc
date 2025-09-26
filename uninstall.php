<?php
/**
 * Uninstall Script for Post Migration Link Cleanup
 *
 * This file is executed when the plugin is deleted via the WordPress admin.
 * It cleans up all plugin data, settings, and database tables.
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup
 * @since   1.0.0
 */

// Prevent direct access.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean up plugin data on uninstall.
 *
 * @since 1.0.0
 * @return void
 */
function pmlc_uninstall_plugin() {
	global $wpdb;

	// Remove plugin options.
	$plugin_options = array(
		'pmlc_batch_size',
		'pmlc_timeout_limit',
		'pmlc_activated_at',
		'pmlc_db_version',
	);

	foreach ( $plugin_options as $option ) {
		delete_option( $option );
		delete_site_option( $option ); // For multisite.
	}

	// Remove plugin tables.
	$table_name = $wpdb->prefix . 'pmlc_link_cleanup_log';
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );


	// Remove plugin transients.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options}
			WHERE option_name LIKE %s
			OR option_name LIKE %s",
			'_transient_pmlc_%',
			'_transient_timeout_pmlc_%'
		)
	);

	// Remove user meta related to the plugin.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta}
			WHERE meta_key LIKE %s",
			'pmlc_%'
		)
	);

	// Clear any cached data.
	wp_cache_flush();
}

// Execute the uninstall function.
pmlc_uninstall_plugin();
