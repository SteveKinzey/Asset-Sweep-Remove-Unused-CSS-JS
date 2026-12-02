<?php
/**
 * Plugin Name:       Asset Sweep – Remove Unused CSS & JS
 * Plugin URI:        https://sk-america.com/asset-sweep/
 * Description:       See every stylesheet and script each page loads, find the ones that page does not use, and unload them site-wide or page by page. Includes one-click removal of WordPress extras such as emojis, embeds, block library CSS, jQuery Migrate and dashicons.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.2
 * Author:            Stephen J. Kinzey, Ph.D.
 * Author URI:        https://sk-america.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       asset-sweep
 *
 * @package AssetSweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'ASSET_SWEEP_VERSION', '1.1.1' );
define( 'ASSET_SWEEP_OPTION', 'asset_sweep_settings' );
define( 'ASSET_SWEEP_RULES_OPTION', 'asset_sweep_rules' );
define( 'ASSET_SWEEP_VERSION_OPTION', 'asset_sweep_version' );
define( 'ASSET_SWEEP_FILE', __FILE__ );
define( 'ASSET_SWEEP_DIR', plugin_dir_path( __FILE__ ) );

require_once ASSET_SWEEP_DIR . 'includes/settings.php';
require_once ASSET_SWEEP_DIR . 'includes/rules.php';
require_once ASSET_SWEEP_DIR . 'includes/toggles.php';
require_once ASSET_SWEEP_DIR . 'includes/panel.php';

if ( is_admin() ) {
	require_once ASSET_SWEEP_DIR . 'includes/admin.php';
}

add_action( 'plugins_loaded', 'asset_sweep_maybe_upgrade', 5 );
add_action( 'plugins_loaded', 'asset_sweep_maybe_raw_mode', 6 );
