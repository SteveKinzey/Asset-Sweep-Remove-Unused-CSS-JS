<?php
/**
 * Front-end asset panel for administrators, and the REST endpoint that
 * saves rules from it.
 *
 * @package AssetSweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Should the asset panel be shown on this request?
 *
 * @return bool
 */
function asset_sweep_panel_enabled() {
	if ( is_admin() || asset_sweep_is_builder_request() ) {
		return false;
	}
	$settings = asset_sweep_get_settings();
	return ! empty( $settings['panel'] ) && is_user_logged_in() && current_user_can( 'manage_options' );
}

/**
 * Handles that belong to the panel itself or to the admin toolbar and
 * are therefore never listed.
 *
 * @return array
 */
function asset_sweep_panel_hidden_handles() {
	return array( 'asset-sweep-panel', 'admin-bar', 'hoverintent-js' );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! asset_sweep_panel_enabled() ) {
			return;
		}
		wp_enqueue_style( 'asset-sweep-panel', plugins_url( 'assets/panel.css', ASSET_SWEEP_FILE ), array(), ASSET_SWEEP_VERSION );
		wp_enqueue_script( 'asset-sweep-panel', plugins_url( 'assets/panel.js', ASSET_SWEEP_FILE ), array(), ASSET_SWEEP_VERSION, true );
	}
);

add_action(
	'admin_bar_menu',
	function ( $admin_bar ) {
		if ( ! asset_sweep_panel_enabled() ) {
			return;
		}
		$admin_bar->add_node(
			array(
				'id'    => 'asset-sweep',
				'title' => esc_html__( 'Asset Sweep', 'asset-sweep' ),
				'href'  => '#asset-sweep',
				'meta'  => array( 'title' => esc_attr__( 'Show the styles and scripts this page loads', 'asset-sweep' ) ),
			)
		);
	},
	90
);

/**
 * Work out where an asset comes from and how big it is.
 *
 * @param string $src Asset URL as registered.
 * @return array { url, origin, size }
 */
function asset_sweep_describe_source( $src ) {
	$info = array(
		'url'    => '',
		'origin' => __( 'Inline', 'asset-sweep' ),
		'size'   => null,
	);
	if ( ! is_string( $src ) || '' === $src ) {
		return $info;
	}

	$url = $src;
	if ( 0 === strpos( $url, '//' ) ) {
		$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
	} elseif ( 0 === strpos( $url, '/' ) ) {
		$url = site_url( $url );
	}
	$info['url'] = $url;

	$strip   = function ( $value ) {
		return preg_replace( '#^https?:#i', '', (string) $value );
	};
	$bare    = $strip( strtok( $url, '?#' ) );
	$content = $strip( content_url() );
	$site    = $strip( site_url() );
	$path    = '';

	if ( 0 === strpos( $bare, $content . '/' ) ) {
		$relative = substr( $bare, strlen( $content ) );
		$path     = WP_CONTENT_DIR . $relative;
		if ( preg_match( '#^/plugins/([^/]+)/#', $relative, $match ) ) {
			/* translators: %s: plugin folder name. */
			$info['origin'] = sprintf( __( 'Plugin: %s', 'asset-sweep' ), $match[1] );
		} elseif ( preg_match( '#^/themes/([^/]+)/#', $relative, $match ) ) {
			/* translators: %s: theme folder name. */
			$info['origin'] = sprintf( __( 'Theme: %s', 'asset-sweep' ), $match[1] );
		} elseif ( 0 === strpos( $relative, '/mu-plugins/' ) ) {
			$info['origin'] = __( 'Must-use plugin', 'asset-sweep' );
		} else {
			$info['origin'] = __( 'Uploads or generated file', 'asset-sweep' );
		}
	} elseif ( 0 === strpos( $bare, $site . '/' ) ) {
		$relative       = substr( $bare, strlen( $site ) );
		$path           = untrailingslashit( ABSPATH ) . $relative;
		$info['origin'] = 0 === strpos( $relative, '/' . WPINC . '/' ) || 0 === strpos( $relative, '/wp-admin/' )
			? __( 'WordPress core', 'asset-sweep' )
			: __( 'This site', 'asset-sweep' );
	} else {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		/* translators: %s: host name. */
		$info['origin'] = sprintf( __( 'External: %s', 'asset-sweep' ), $host ? $host : $url );
	}

	if ( $path && false === strpos( $path, '..' ) && is_file( $path ) ) {
		$info['size'] = (int) filesize( $path );
	}
	return $info;
}

/**
 * Which panel choice currently describes a handle's rule on this page.
 *
 * @param array|null $rule         Rule or null.
 * @param string     $context      Primary context.
 * @param string     $type_context Type context.
 * @return string
 */
function asset_sweep_rule_state( $rule, $context, $type_context ) {
	if ( ! $rule ) {
		return 'reset';
	}
	if ( '' !== $context && in_array( $context, $rule['except'], true ) ) {
		return ( $rule['everywhere'] && array( $context ) === $rule['except'] ) ? 'except_here' : 'keep_here';
	}
	if ( ! asset_sweep_rule_blocks( $rule ) ) {
		return 'elsewhere';
	}
	if ( $rule['everywhere'] ) {
		return 'everywhere';
	}
	if ( '' !== $context && in_array( $context, $rule['on'], true ) ) {
		return 'here';
	}
	if ( '' !== $type_context && in_array( $type_context, $rule['on'], true ) ) {
		return 'type';
	}
	return 'custom';
}

/**
 * Build the asset list for one dependency type.
 *
 * @param WP_Dependencies $deps         wp_styles() or wp_scripts().
 * @param string          $type         "style" or "script".
 * @param array           $rules        Rules for this type.
 * @param string          $context      Primary context.
 * @param string          $type_context Type context.
 * @return array
 */
function asset_sweep_collect_assets( $deps, $type, $rules, $context, $type_context ) {
	$log     = asset_sweep_removed_log();
	$removed = $log[ $type ];
	$hidden  = asset_sweep_panel_hidden_handles();
	$handles = array_unique( array_merge( (array) $deps->done, array_keys( $removed ) ) );
	$handles = array_values( array_diff( $handles, $hidden ) );

	$required_by = array();
	foreach ( $handles as $handle ) {
		if ( ! isset( $deps->registered[ $handle ] ) ) {
			continue;
		}
		foreach ( (array) $deps->registered[ $handle ]->deps as $dep ) {
			$required_by[ $dep ][] = $handle;
		}
	}

	$assets = array();
	foreach ( $handles as $handle ) {
		if ( ! isset( $deps->registered[ $handle ] ) ) {
			continue;
		}
		$item   = $deps->registered[ $handle ];
		$source = asset_sweep_describe_source( $item->src );
		$inline = 0;
		foreach ( array( 'after', 'before' ) as $position ) {
			$extra = $deps->get_data( $handle, $position );
			if ( is_array( $extra ) ) {
				$inline += strlen( implode( '', array_filter( $extra, 'is_string' ) ) );
			}
		}
		// An alias such as "jquery" has no file of its own.
		if ( ! $item->src && ! $inline && ! isset( $removed[ $handle ] ) ) {
			continue;
		}
		$rule     = isset( $rules[ $handle ] ) ? $rules[ $handle ] : null;
		$assets[] = array(
			'handle'     => $handle,
			'url'        => $source['url'],
			'origin'     => $source['origin'],
			'size'       => $source['size'],
			'inline'     => $inline,
			'deps'       => array_values( array_diff( (array) $item->deps, $hidden ) ),
			'requiredBy' => isset( $required_by[ $handle ] ) ? array_values( array_diff( $required_by[ $handle ], $hidden ) ) : array(),
			'unloaded'   => isset( $removed[ $handle ] ),
			'reason'     => isset( $removed[ $handle ] ) ? $removed[ $handle ] : '',
			'state'      => asset_sweep_rule_state( $rule, $context, $type_context ),
			'rule'       => $rule ? asset_sweep_describe_rule( $rule ) : '',
		);
	}
	return $assets;
}

/**
 * Print the panel data after all footer scripts have been printed.
 */
function asset_sweep_print_panel_data() {
	if ( ! asset_sweep_panel_enabled() ) {
		return;
	}
	$rules        = asset_sweep_get_rules();
	$context      = asset_sweep_primary_context();
	$type_context = '';
	$type_label   = '';
	if ( is_singular() ) {
		$post_type = get_post_type( get_queried_object_id() );
		$object    = $post_type ? get_post_type_object( $post_type ) : null;
		if ( $object ) {
			$type_context = 'type:' . $post_type;
			$type_label   = $object->labels->name;
		}
	}
	$settings = asset_sweep_get_settings();

	$data = array(
		'restUrl'      => esc_url_raw( rest_url( 'asset-sweep/v1/rules' ) ),
		'nonce'        => wp_create_nonce( 'wp_rest' ),
		'settingsUrl'  => esc_url_raw( admin_url( 'options-general.php?page=asset-sweep' ) ),
		'context'      => $context,
		'contextLabel' => $context ? asset_sweep_describe_target( $context ) : '',
		'typeContext'  => $type_context,
		'typeLabel'    => $type_label,
		'flag'         => asset_sweep_request_flag(),
		'active'       => asset_sweep_is_active(),
		'testMode'     => ! empty( $settings['test_mode'] ),
		'assets'       => array(
			'style'  => asset_sweep_collect_assets( wp_styles(), 'style', $rules['style'], $context, $type_context ),
			'script' => asset_sweep_collect_assets( wp_scripts(), 'script', $rules['script'], $context, $type_context ),
		),
		'i18n'         => array(
			'title'        => __( 'Asset Sweep', 'asset-sweep' ),
			'styles'       => __( 'Styles', 'asset-sweep' ),
			'scripts'      => __( 'Scripts', 'asset-sweep' ),
			'close'        => __( 'Close', 'asset-sweep' ),
			'save'         => __( 'Save and reload', 'asset-sweep' ),
			'saving'       => __( 'Saving…', 'asset-sweep' ),
			'saveFailed'   => __( 'Could not save. Reload the page and try again.', 'asset-sweep' ),
			/* translators: %s: comma-separated asset handles. */
			'savedPartial' => __( 'Saved, except for handles that cannot be targeted: %s. Reload the page to see the result.', 'asset-sweep' ),
			'scan'         => __( 'Scan CSS usage', 'asset-sweep' ),
			'settings'     => __( 'Settings', 'asset-sweep' ),
			/* translators: %s: page name. */
			'viewing'      => __( 'Viewing: %s', 'asset-sweep' ),
			/* translators: 1: number of files, 2: size. */
			'loaded'       => __( 'Loaded: %1$s files, %2$s', 'asset-sweep' ),
			/* translators: 1: number of files, 2: size. */
			'unloaded'     => __( 'Unloaded: %1$s files, %2$s saved', 'asset-sweep' ),
			/* translators: %s: number of unsaved changes. */
			'pending'      => __( 'Unsaved changes: %s', 'asset-sweep' ),
			'bypassed'     => __( 'Asset Sweep is switched off for this request (?asset-sweep=off), so everything is loading. The switch only works for signed-in administrators.', 'asset-sweep' ),
			'testMode'     => __( 'Test mode is on: visitors still get every asset. Only administrators see the removals.', 'asset-sweep' ),
			'rawHint'      => __( 'Some stylesheets were not found as separate files. A caching or optimisation plugin is probably combining them. Open this page in raw mode to scan the original files.', 'asset-sweep' ),
			'rawLink'      => __( 'Open in raw mode', 'asset-sweep' ),
			'scanNote'     => __( 'The scan checks each CSS rule against this page as it is right now. Styles for menus, pop-ups or other content that appears later can show as unused, so test after unloading.', 'asset-sweep' ),
			'inline'       => __( 'inline', 'asset-sweep' ),
			'unknownSize'  => __( 'size unknown', 'asset-sweep' ),
			/* translators: %s: comma-separated handles. */
			'requiredBy'   => __( 'Required by: %s', 'asset-sweep' ),
			/* translators: %s: comma-separated handles. */
			'depWarning'   => __( 'Other assets on this page depend on this one (%s). Unloading it may break them.', 'asset-sweep' ),
			'bySetting'    => __( 'Removed by a setting', 'asset-sweep' ),
			/* translators: 1: percentage, 2: used rules, 3: total rules. */
			'usage'        => __( '%1$s%% used (%2$s of %3$s rules)', 'asset-sweep' ),
			'usageNone'    => __( '0% used here: candidate to unload', 'asset-sweep' ),
			'usageBlocked' => __( 'cannot read (other domain)', 'asset-sweep' ),
			'usageMissing' => __( 'not found as a separate file', 'asset-sweep' ),
			'usageEmpty'   => __( 'no CSS rules', 'asset-sweep' ),
			'usageFonts'   => __( 'font definitions only', 'asset-sweep' ),
			'usageNoneFonts' => __( '0% of rules used here, but it defines fonts that other styles may rely on', 'asset-sweep' ),
			'optReset'     => __( 'Load (no rule)', 'asset-sweep' ),
			'optHere'      => __( 'Unload on this page', 'asset-sweep' ),
			/* translators: %s: post type plural name. */
			'optType'      => __( 'Unload on all %s', 'asset-sweep' ),
			'optAll'       => __( 'Unload everywhere', 'asset-sweep' ),
			'optExcept'    => __( 'Unload everywhere except this page', 'asset-sweep' ),
			'optKeep'      => __( 'Keep the rule, but load on this page', 'asset-sweep' ),
			'optElsewhere' => __( 'Loaded here (rule applies elsewhere)', 'asset-sweep' ),
			'optCustom'    => __( 'Unloaded here by a custom rule', 'asset-sweep' ),
		),
	);

	wp_print_inline_script_tag(
		wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES ),
		array(
			'type' => 'application/json',
			'id'   => 'asset-sweep-data',
		)
	);
}
add_action( 'wp_footer', 'asset_sweep_print_panel_data', 99999 );

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'asset-sweep/v1',
			'/rules',
			array(
				'methods'             => 'POST',
				'callback'            => 'asset_sweep_rest_save_rules',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'changes'     => array(
						'required' => true,
						'type'     => 'array',
					),
					'context'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'typeContext' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}
);

/**
 * Save rule changes sent from the panel.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function asset_sweep_rest_save_rules( $request ) {
	$context      = asset_sweep_sanitize_targets( array( (string) $request['context'] ) );
	$type_context = asset_sweep_sanitize_targets( array( (string) $request['typeContext'] ) );
	$context      = $context ? $context[0] : '';
	$type_context = ( $type_context && 0 === strpos( $type_context[0], 'type:' ) ) ? $type_context[0] : '';

	$allowed = array( 'reset', 'here', 'type', 'everywhere', 'except_here', 'keep_here' );
	$rules   = asset_sweep_get_rules();
	$applied = 0;
	$skipped = array();

	foreach ( (array) $request['changes'] as $change ) {
		if ( ! is_array( $change ) || ! isset( $change['type'], $change['handle'], $change['action'] ) ) {
			continue;
		}
		$type   = 'script' === $change['type'] ? 'script' : ( 'style' === $change['type'] ? 'style' : '' );
		$handle = asset_sweep_valid_rule_handle( $change['handle'] );
		$action = (string) $change['action'];
		if ( '' === $type || ! in_array( $action, $allowed, true ) ) {
			continue;
		}
		if ( '' === $handle ) {
			$skipped[] = sanitize_text_field( (string) $change['handle'] );
			continue;
		}
		$rules = asset_sweep_apply_action( $rules, $type, $handle, $action, $context, $type_context );
		++$applied;
	}

	if ( ! $applied ) {
		$message = $skipped
			/* translators: %s: comma-separated asset handles. */
			? sprintf( __( 'These handles cannot be targeted (unsupported characters, or they belong to Asset Sweep or the toolbar): %s', 'asset-sweep' ), implode( ', ', $skipped ) )
			: __( 'No valid changes were sent.', 'asset-sweep' );
		return new WP_Error( 'asset_sweep_no_changes', $message, array( 'status' => 400 ) );
	}

	update_option( ASSET_SWEEP_RULES_OPTION, asset_sweep_normalize_rules( $rules ) );

	return rest_ensure_response(
		array(
			'applied' => $applied,
			'skipped' => $skipped,
			'rules'   => asset_sweep_get_rules(),
		)
	);
}
