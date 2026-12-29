<?php
/**
 * Runs when the plugin is deleted. Data goes only if the owner asked for it.
 *
 * @package LeadTray
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the plugin's data from the current site, if its setting says so.
 *
 * @return void
 */
function leadtray_uninstall_site() {
	global $wpdb;
	// Access to a Google account never stays behind.
	delete_option( 'leadtray_google' );
	delete_transient( 'leadtray_google_token' );
	wp_clear_scheduled_hook( 'leadtray_sync_sheet' );

	$settings = get_option( 'leadtray_settings' );
	if ( ! is_array( $settings ) || empty( $settings['delete_data'] ) ) {
		return;
	}
	foreach ( array( 'leadtray_forms', 'leadtray_leads', 'leadtray_rate_limits' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
	}
	delete_option( 'leadtray_settings' );
	delete_option( 'leadtray_db_version' );
	delete_option( 'leadtray_sheet_error' );
	delete_option( 'leadtray_sheet_tabs' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $leadtray_site_id ) {
		switch_to_blog( $leadtray_site_id );
		leadtray_uninstall_site();
		restore_current_blog();
	}
} else {
	leadtray_uninstall_site();
}
