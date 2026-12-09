<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! function_exists( 'wposes_check_for_upgrades' ) ) {
	/**
	 * Initialize the checking for plugin updates.
	 */
	function wposes_check_for_upgrades() {
		// Update checks run from the admin, cron and WP-CLI, and nowhere else needs the updater.
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		// Not loaded yet on init, even in the admin.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$properties = array(
			'plugin_slug'     => 'wp-ses',
			'plugin_basename' => plugin_basename( WPOSESLITE_FILE ),
		);

		require_once WPOSESLITE_PATH . 'ext/Plugin-Updater.php';
		new DeliciousBrains\WP_Offload_SES\Plugin_Updater( $properties );
	}

	// Core checks for plugin updates on admin_init, so the updater has to be registered before then.
	add_action( 'init', 'wposes_check_for_upgrades' );
}
