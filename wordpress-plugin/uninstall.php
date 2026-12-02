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

delete_option( 'asset_sweep_settings' );
delete_option( 'asset_sweep_rules' );
delete_option( 'asset_sweep_version' );
