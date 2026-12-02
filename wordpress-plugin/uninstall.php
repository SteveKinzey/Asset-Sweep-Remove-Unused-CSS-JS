<?php
/**
 * Uninstall handler for Asset Sweep.
 * Removes the plugin's settings and rules from the database.
 *
 * @package AssetSweep
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete the plugin's options for the current site.
 */
function asset_sweep_uninstall_site() {
	delete_option( 'asset_sweep_settings' );
	delete_option( 'asset_sweep_rules' );
	delete_option( 'asset_sweep_version' );
}

if ( is_multisite() ) {
	$asset_sweep_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $asset_sweep_site_ids as $asset_sweep_site_id ) {
		switch_to_blog( $asset_sweep_site_id );
		asset_sweep_uninstall_site();
		restore_current_blog();
	}
} else {
	asset_sweep_uninstall_site();
}
