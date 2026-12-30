<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes its
 * settings and data, unless "Keep data when the plugin is deleted" is ticked
 * in its settings. On multisite every site is cleaned up.
 *
 * @package WP_Historical_Preservation
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function historical_preservation_uninstall_site() {
	global $wpdb;

	if ( 'yes' === get_option( 'historical_preservation_keep_data' ) ) {
		return;
	}

	delete_option( 'historical_preservation_enabled' );

	delete_option( 'historical_preservation_keep_data' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $historical_preservation_site_id ) {
		switch_to_blog( $historical_preservation_site_id );
		historical_preservation_uninstall_site();
		restore_current_blog();
	}
} else {
	historical_preservation_uninstall_site();
}
