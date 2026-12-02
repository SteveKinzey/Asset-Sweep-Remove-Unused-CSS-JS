<?php
/**
 * Settings, request state and upgrade routine.
 *
 * @package AssetSweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default settings.
 *
 * @return array
 */
function asset_sweep_defaults() {
	return array(
		'test_mode'                  => 0,
		'panel'                      => 1,
		'disable_emojis'             => 0,
		'disable_embeds'             => 0,
		'remove_block_css'           => 0,
		'keep_block_css_with_blocks' => 1,
		'remove_global_styles'       => 0,
		'remove_jquery_migrate'      => 0,
		'remove_dashicons'           => 0,
		'remove_comment_reply'       => 0,
		'clean_head'                 => 0,
		'disable_heartbeat'          => 0,
	);
}

/**
 * Get merged settings.
 *
 * @return array
 */
function asset_sweep_get_settings() {
	$saved = get_option( ASSET_SWEEP_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, asset_sweep_defaults() );
}

/**
 * Sanitize settings on save.
 *
 * @param mixed $input Raw input.
 * @return array
 */
function asset_sweep_sanitize( $input ) {
	$clean = array();
	if ( ! is_array( $input ) ) {
		$input = array();
	}
	foreach ( array_keys( asset_sweep_defaults() ) as $key ) {
		$clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
	}
	return $clean;
}

/**
 * Clean a script/style handle without changing its case or dots.
 *
 * WordPress handles are case-sensitive and often contain dots
 * (for example "jquery.fancybox"), so sanitize_key() is not suitable.
 *
 * @param mixed $raw Raw handle.
 * @return string
 */
function asset_sweep_sanitize_handle( $raw ) {
	$handle = trim( wp_strip_all_tags( (string) $raw ) );
	$handle = preg_replace( '/[^A-Za-z0-9._\-:\/@+]/', '', $handle );
	return substr( (string) $handle, 0, 190 );
}

/**
 * Validate a handle for use in a rule.
 *
 * Returns the handle only when it survives sanitising unchanged and is not
 * one of the plugin's own or the toolbar's assets. A handle that would be
 * altered is refused rather than saved as a rule that can never match.
 *
 * @param mixed $raw Raw handle.
 * @return string Handle, or an empty string when it cannot be used.
 */
function asset_sweep_valid_rule_handle( $raw ) {
	$raw    = trim( (string) $raw );
	$handle = asset_sweep_sanitize_handle( $raw );
	if ( '' === $handle || $handle !== $raw ) {
		return '';
	}
	if ( in_array( $handle, array( 'asset-sweep-panel', 'admin-bar', 'hoverintent-js' ), true ) ) {
		return '';
	}
	return $handle;
}

/**
 * Read the ?asset-sweep= request flag ("off" or "raw").
 *
 * This is a read-only display switch; it changes nothing in the database,
 * so no nonce is involved.
 *
 * @return string
 */
function asset_sweep_request_flag() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! isset( $_GET['asset-sweep'] ) ) {
		return '';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$flag = sanitize_key( wp_unslash( $_GET['asset-sweep'] ) );
	return in_array( $flag, array( 'off', 'raw' ), true ) ? $flag : '';
}

/**
 * True when the request is a page-builder editor or the Customizer preview,
 * where removing assets could break the editing experience.
 *
 * @return bool
 */
function asset_sweep_is_builder_request() {
	if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
		return true;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$builder_params = array( 'elementor-preview', 'et_fb', 'fl_builder', 'ct_builder', 'bricks', 'vc_editable', 'tve', 'breakdance' );
	foreach ( $builder_params as $param ) {
		if ( isset( $_GET[ $param ] ) ) {
			return true;
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return false;
}

/**
 * Should Asset Sweep remove anything on this request?
 *
 * Must not be called before the `init` action, because test mode needs
 * the current user.
 *
 * @return bool
 */
function asset_sweep_is_active() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return false;
	}
	if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
		return false;
	}
	// The bypass switch and page-builder previews are honoured for signed-in
	// users only, so a visitor cannot switch the removals off (and a cache
	// that ignores query strings cannot store the unoptimised page).
	if ( 'off' === asset_sweep_request_flag() && current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( is_user_logged_in() && asset_sweep_is_builder_request() ) {
		return false;
	}
	$settings = asset_sweep_get_settings();
	if ( ! empty( $settings['test_mode'] ) && ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	/**
	 * Filters whether Asset Sweep is active for the current request.
	 *
	 * @param bool $active Whether removals are applied.
	 */
	return (bool) apply_filters( 'asset_sweep_is_active', true );
}

/**
 * Raw mode (?asset-sweep=raw, administrators only): ask caching and
 * optimisation plugins to leave this request alone so the asset panel can
 * see individual files instead of combined bundles.
 */
function asset_sweep_maybe_raw_mode() {
	if ( 'raw' !== asset_sweep_request_flag() || is_admin() ) {
		return;
	}
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	foreach ( array( 'DONOTCACHEPAGE', 'DONOTMINIFY', 'DONOTROCKETOPTIMIZE', 'LITESPEED_DISABLE_ALL' ) as $constant ) {
		if ( ! defined( $constant ) ) {
			define( $constant, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
	}
	add_filter( 'autoptimize_filter_noptimize', '__return_true' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
}

/**
 * One-time upgrade from 1.0.x: move the old site-wide handle lists into rules.
 */
function asset_sweep_maybe_upgrade() {
	$stored = get_option( ASSET_SWEEP_VERSION_OPTION, '' );
	if ( ASSET_SWEEP_VERSION === $stored ) {
		return;
	}

	$saved = get_option( ASSET_SWEEP_OPTION, null );
	if ( is_array( $saved ) && ( isset( $saved['custom_styles'] ) || isset( $saved['custom_scripts'] ) ) ) {
		$rules = asset_sweep_get_rules();
		$map   = array(
			'style'  => 'custom_styles',
			'script' => 'custom_scripts',
		);
		foreach ( $map as $type => $key ) {
			if ( empty( $saved[ $key ] ) ) {
				continue;
			}
			foreach ( preg_split( '/[\r\n,]+/', (string) $saved[ $key ] ) as $line ) {
				$handle = asset_sweep_sanitize_handle( $line );
				if ( '' !== $handle && ! isset( $rules[ $type ][ $handle ] ) ) {
					$rules[ $type ][ $handle ] = array(
						'everywhere' => 1,
						'on'         => array(),
						'except'     => array(),
					);
				}
			}
		}
		update_option( ASSET_SWEEP_RULES_OPTION, $rules );
		update_option( ASSET_SWEEP_OPTION, asset_sweep_sanitize( array_merge( asset_sweep_defaults(), $saved ) ) );
	}

	update_option( ASSET_SWEEP_VERSION_OPTION, ASSET_SWEEP_VERSION );
}
