<?php
/**
 * Rule engine: decides which handles are unloaded on the current request
 * and removes them just before WordPress prints them.
 *
 * @package AssetSweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pattern for a valid rule target.
 *
 * front, blog, search, 404, author, date, archive, post:ID, term:ID,
 * type:post_type, tax:taxonomy, archive:post_type, url:/path/with/*wildcards.
 */
define( 'ASSET_SWEEP_TARGET_PATTERN', '#^(front|blog|search|404|author|date|archive|post:\d+|term:\d+|type:[a-z0-9_\-]+|tax:[a-z0-9_\-]+|archive:[a-z0-9_\-]+|url:/[A-Za-z0-9_\-./*%~]*)$#' );

/**
 * Validate and clean a list of rule targets.
 *
 * @param mixed $targets Array or comma/newline separated string.
 * @return array
 */
function asset_sweep_sanitize_targets( $targets ) {
	if ( is_string( $targets ) ) {
		$targets = preg_split( '/[\s,]+/', $targets );
	}
	$clean = array();
	foreach ( (array) $targets as $target ) {
		$target = trim( (string) $target );
		// Collapse repeated wildcards and refuse patterns with too many of
		// them, which are slow to match and never needed in practice.
		$target = preg_replace( '/\*{2,}/', '*', $target );
		if ( substr_count( $target, '*' ) > 4 ) {
			continue;
		}
		if ( '' !== $target && preg_match( ASSET_SWEEP_TARGET_PATTERN, $target ) ) {
			$clean[] = $target;
		}
	}
	return array_values( array_unique( $clean ) );
}

/**
 * Is every target in a list valid on its own?
 *
 * @param mixed $targets Array of target strings.
 * @return bool
 */
function asset_sweep_targets_all_valid( $targets ) {
	foreach ( (array) $targets as $target ) {
		if ( '' === trim( (string) $target ) ) {
			continue;
		}
		if ( ! asset_sweep_sanitize_targets( array( $target ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Normalise the stored rules array.
 *
 * @param mixed $rules Raw rules.
 * @return array { style: { handle: rule }, script: { handle: rule } }
 */
function asset_sweep_normalize_rules( $rules ) {
	$clean = array(
		'style'  => array(),
		'script' => array(),
	);
	if ( ! is_array( $rules ) ) {
		return $clean;
	}
	foreach ( array( 'style', 'script' ) as $type ) {
		if ( empty( $rules[ $type ] ) || ! is_array( $rules[ $type ] ) ) {
			continue;
		}
		foreach ( $rules[ $type ] as $handle => $rule ) {
			$handle = asset_sweep_sanitize_handle( $handle );
			if ( '' === $handle || ! is_array( $rule ) ) {
				continue;
			}
			// Fail safe: if any stored exception is no longer a valid target,
			// drop the whole rule rather than keep it without that exception,
			// which would unload the asset on a page the user protected.
			if ( isset( $rule['except'] ) && ! asset_sweep_targets_all_valid( $rule['except'] ) ) {
				continue;
			}
			$entry = array(
				'everywhere' => empty( $rule['everywhere'] ) ? 0 : 1,
				'on'         => asset_sweep_sanitize_targets( isset( $rule['on'] ) ? $rule['on'] : array() ),
				'except'     => asset_sweep_sanitize_targets( isset( $rule['except'] ) ? $rule['except'] : array() ),
			);
			if ( $entry['everywhere'] ) {
				$entry['on'] = array();
			}
			// A rule that can never unload anything is dropped.
			if ( ! $entry['everywhere'] && empty( $entry['on'] ) ) {
				continue;
			}
			$clean[ $type ][ $handle ] = $entry;
		}
		ksort( $clean[ $type ] );
	}
	return $clean;
}

/**
 * Get the stored rules.
 *
 * @return array
 */
function asset_sweep_get_rules() {
	return asset_sweep_normalize_rules( get_option( ASSET_SWEEP_RULES_OPTION, array() ) );
}

/**
 * Contexts that describe the current front-end request.
 *
 * @return array List of target strings that match this request.
 */
function asset_sweep_current_contexts() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$contexts = array();
	if ( is_front_page() ) {
		$contexts[] = 'front';
	}
	if ( is_home() ) {
		$contexts[] = 'blog';
	}
	if ( is_singular() ) {
		$post_id = get_queried_object_id();
		if ( $post_id ) {
			$contexts[] = 'post:' . $post_id;
			$contexts[] = 'type:' . get_post_type( $post_id );
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$contexts[] = 'term:' . $term->term_id;
			$contexts[] = 'tax:' . $term->taxonomy;
		}
	} elseif ( is_post_type_archive() ) {
		$post_type = get_query_var( 'post_type' );
		if ( is_array( $post_type ) ) {
			$post_type = reset( $post_type );
		}
		$contexts[] = 'archive:' . $post_type;
	} elseif ( is_search() ) {
		$contexts[] = 'search';
	} elseif ( is_404() ) {
		$contexts[] = '404';
	} elseif ( is_author() ) {
		$contexts[] = 'author';
	} elseif ( is_date() ) {
		$contexts[] = 'date';
	}
	if ( is_archive() ) {
		$contexts[] = 'archive';
	}
	if ( did_action( 'wp' ) ) {
		$cache = $contexts;
	}
	return $contexts;
}

/**
 * The single most specific context for this request ("this page").
 *
 * @return string
 */
function asset_sweep_primary_context() {
	$contexts = asset_sweep_current_contexts();
	foreach ( array( 'post:', 'term:' ) as $prefix ) {
		foreach ( $contexts as $context ) {
			if ( 0 === strpos( $context, $prefix ) ) {
				return $context;
			}
		}
	}
	foreach ( $contexts as $context ) {
		if ( 0 !== strpos( $context, 'type:' ) && 0 !== strpos( $context, 'tax:' ) && 'archive' !== $context ) {
			return $context;
		}
	}
	return $contexts ? $contexts[0] : '';
}

/**
 * Request path without query string, with a single trailing slash removed.
 *
 * @return string
 */
function asset_sweep_request_path() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$path = '/' . ltrim( $path, '/' );
	return '/' === $path ? '/' : untrailingslashit( $path );
}

/**
 * Does a rule target match the current request?
 *
 * @param string $target   Target string.
 * @param array  $contexts Current contexts.
 * @param string $path     Current request path.
 * @return bool
 */
function asset_sweep_target_matches( $target, $contexts, $path ) {
	if ( 0 === strpos( $target, 'url:' ) ) {
		$pattern = substr( $target, 4 );
		$pattern = '/' === $pattern ? '/' : untrailingslashit( $pattern );
		$regex   = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
		return (bool) ( preg_match( $regex, $path ) || preg_match( $regex, trailingslashit( $path ) ) );
	}
	return in_array( $target, $contexts, true );
}

/**
 * Does a rule unload its handle on the current request?
 *
 * A rule unloads when it is "everywhere" or one of its "on" targets
 * matches, unless one of its "except" targets matches.
 *
 * @param array $rule Rule.
 * @return bool
 */
function asset_sweep_rule_blocks( $rule ) {
	$contexts = asset_sweep_current_contexts();
	$path     = asset_sweep_request_path();
	foreach ( $rule['except'] as $target ) {
		if ( asset_sweep_target_matches( $target, $contexts, $path ) ) {
			return false;
		}
	}
	if ( ! empty( $rule['everywhere'] ) ) {
		return true;
	}
	foreach ( $rule['on'] as $target ) {
		if ( asset_sweep_target_matches( $target, $contexts, $path ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Handles to unload on this request, with the reason for each.
 *
 * @param string $type "style" or "script".
 * @return array { handle: "rule" | "setting" }
 */
function asset_sweep_blocked_handles( $type ) {
	static $cache = array();
	if ( isset( $cache[ $type ] ) ) {
		return $cache[ $type ];
	}
	$blocked = array();
	foreach ( asset_sweep_toggle_handles( $type ) as $handle ) {
		$blocked[ $handle ] = 'setting';
	}
	$rules = asset_sweep_get_rules();
	foreach ( $rules[ $type ] as $handle => $rule ) {
		if ( asset_sweep_rule_blocks( $rule ) ) {
			$blocked[ $handle ] = 'rule';
		}
	}
	/**
	 * Filters the handles Asset Sweep unloads on the current request.
	 *
	 * @param array  $blocked Map of handle => reason.
	 * @param string $type    "style" or "script".
	 */
	$blocked = (array) apply_filters( 'asset_sweep_blocked_handles', $blocked, $type );
	if ( did_action( 'wp' ) ) {
		$cache[ $type ] = $blocked;
	}
	return $blocked;
}

/**
 * Record of what was actually removed on this request (for the panel).
 *
 * @param string|null $type   "style" or "script" to record, or null to read.
 * @param string      $handle Handle removed.
 * @param string      $reason Reason.
 * @return array
 */
function asset_sweep_removed_log( $type = null, $handle = '', $reason = '' ) {
	static $log = array(
		'style'  => array(),
		'script' => array(),
	);
	if ( null !== $type ) {
		$log[ $type ][ $handle ] = $reason;
	}
	return $log;
}

/**
 * Remove unloaded handles from the list WordPress is about to print.
 *
 * Filtering the print list (rather than dequeuing at one moment in time)
 * also catches assets that are enqueued late — inside shortcodes, widgets
 * and page-builder elements — and assets pulled in as dependencies.
 *
 * @param array  $to_do Handles about to be printed.
 * @param string $type  "style" or "script".
 * @return array
 */
function asset_sweep_filter_print_list( $to_do, $type ) {
	if ( ! is_array( $to_do ) || ! did_action( 'init' ) || ! asset_sweep_is_active() ) {
		return $to_do;
	}
	$blocked = asset_sweep_blocked_handles( $type );
	if ( ! $blocked ) {
		return $to_do;
	}
	$keep = array();
	foreach ( $to_do as $handle ) {
		if ( isset( $blocked[ $handle ] ) ) {
			asset_sweep_removed_log( $type, $handle, $blocked[ $handle ] );
			continue;
		}
		$keep[] = $handle;
	}
	return $keep;
}

add_filter(
	'print_styles_array',
	function ( $to_do ) {
		return asset_sweep_filter_print_list( $to_do, 'style' );
	},
	9999
);

add_filter(
	'print_scripts_array',
	function ( $to_do ) {
		return asset_sweep_filter_print_list( $to_do, 'script' );
	},
	9999
);

/**
 * Apply one panel action to a rule set.
 *
 * @param array  $rules        Normalised rules.
 * @param string $type         "style" or "script".
 * @param string $handle       Handle.
 * @param string $action       reset | here | type | everywhere | except_here | keep_here.
 * @param string $context      Primary context of the page the action came from.
 * @param string $type_context "type:post_type" context of that page, if any.
 * @return array Updated rules.
 */
function asset_sweep_apply_action( $rules, $type, $handle, $action, $context, $type_context ) {
	$rule = isset( $rules[ $type ][ $handle ] ) ? $rules[ $type ][ $handle ] : array(
		'everywhere' => 0,
		'on'         => array(),
		'except'     => array(),
	);

	switch ( $action ) {
		case 'reset':
			unset( $rules[ $type ][ $handle ] );
			return $rules;

		case 'everywhere':
			$rule = array(
				'everywhere' => 1,
				'on'         => array(),
				'except'     => array(),
			);
			break;

		case 'except_here':
			if ( '' === $context ) {
				return $rules;
			}
			$rule['everywhere'] = 1;
			$rule['on']         = array();
			$rule['except'][]   = $context;
			break;

		case 'here':
		case 'type':
			$target = 'type' === $action ? $type_context : $context;
			if ( '' === $target ) {
				return $rules;
			}
			if ( $rule['everywhere'] ) {
				$rule = array(
					'everywhere' => 0,
					'on'         => array(),
					'except'     => array(),
				);
			}
			$rule['on'][]   = $target;
			$rule['except'] = array_values( array_diff( $rule['except'], array( $target ) ) );
			break;

		case 'keep_here':
			if ( '' === $context ) {
				return $rules;
			}
			$rule['on']       = array_values( array_diff( $rule['on'], array( $context ) ) );
			$rule['except'][] = $context;
			break;

		default:
			return $rules;
	}

	$rules[ $type ][ $handle ] = $rule;
	return asset_sweep_normalize_rules( $rules );
}

/**
 * Human-readable summary of where a rule unloads its handle.
 *
 * @param array $rule Rule.
 * @return string
 */
function asset_sweep_describe_rule( $rule ) {
	if ( ! empty( $rule['everywhere'] ) ) {
		$text = __( 'Everywhere', 'asset-sweep' );
	} else {
		/* translators: %s: comma-separated list of targets. */
		$text = sprintf( __( 'Only on: %s', 'asset-sweep' ), implode( ', ', array_map( 'asset_sweep_describe_target', $rule['on'] ) ) );
	}
	if ( ! empty( $rule['except'] ) ) {
		/* translators: %s: comma-separated list of targets. */
		$text .= ' — ' . sprintf( __( 'except: %s', 'asset-sweep' ), implode( ', ', array_map( 'asset_sweep_describe_target', $rule['except'] ) ) );
	}
	return $text;
}

/**
 * Human-readable label for one target.
 *
 * @param string $target Target string.
 * @return string
 */
function asset_sweep_describe_target( $target ) {
	if ( 0 === strpos( $target, 'post:' ) ) {
		$post_id = (int) substr( $target, 5 );
		$title   = get_the_title( $post_id );
		/* translators: 1: post title, 2: post ID. */
		return sprintf( __( '“%1$s” (ID %2$d)', 'asset-sweep' ), $title ? $title : __( '(no title)', 'asset-sweep' ), $post_id );
	}
	if ( 0 === strpos( $target, 'term:' ) ) {
		$term = get_term( (int) substr( $target, 5 ) );
		if ( $term instanceof WP_Term ) {
			/* translators: %s: term name. */
			return sprintf( __( 'archive “%s”', 'asset-sweep' ), $term->name );
		}
	}
	if ( 0 === strpos( $target, 'type:' ) ) {
		$object = get_post_type_object( substr( $target, 5 ) );
		if ( $object ) {
			/* translators: %s: post type plural name. */
			return sprintf( __( 'all %s', 'asset-sweep' ), $object->labels->name );
		}
	}
	$labels = array(
		'front'   => __( 'front page', 'asset-sweep' ),
		'blog'    => __( 'blog page', 'asset-sweep' ),
		'search'  => __( 'search results', 'asset-sweep' ),
		'404'     => __( '404 page', 'asset-sweep' ),
		'author'  => __( 'author archives', 'asset-sweep' ),
		'date'    => __( 'date archives', 'asset-sweep' ),
		'archive' => __( 'all archives', 'asset-sweep' ),
	);
	return isset( $labels[ $target ] ) ? $labels[ $target ] : $target;
}
