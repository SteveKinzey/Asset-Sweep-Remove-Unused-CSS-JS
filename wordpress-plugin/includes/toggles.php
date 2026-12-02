<?php
/**
 * One-click removals of WordPress extras.
 *
 * @package AssetSweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Does the current singular page contain blocks?
 *
 * @return bool
 */
function asset_sweep_page_has_blocks() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_post( get_queried_object_id() );
	return $post instanceof WP_Post && has_blocks( $post );
}

/**
 * Handles removed by the settings toggles on the current request.
 *
 * @param string $type "style" or "script".
 * @return array
 */
function asset_sweep_toggle_handles( $type ) {
	$settings = asset_sweep_get_settings();
	$handles  = array();

	if ( 'style' === $type ) {
		if ( ! empty( $settings['remove_block_css'] ) ) {
			$keep = ! empty( $settings['keep_block_css_with_blocks'] ) && asset_sweep_page_has_blocks();
			if ( ! $keep ) {
				$handles[] = 'wp-block-library';
				$handles[] = 'wp-block-library-theme';
				$handles[] = 'classic-theme-styles';
			}
		}
		if ( ! empty( $settings['remove_global_styles'] ) ) {
			$handles[] = 'global-styles';
		}
		if ( ! empty( $settings['remove_dashicons'] ) && ! is_user_logged_in() ) {
			$handles[] = 'dashicons';
		}
		return $handles;
	}

	if ( ! empty( $settings['disable_embeds'] ) ) {
		$handles[] = 'wp-embed';
	}
	if ( ! empty( $settings['remove_jquery_migrate'] ) ) {
		$handles[] = 'jquery-migrate';
	}
	if ( ! empty( $settings['disable_heartbeat'] ) ) {
		$handles[] = 'heartbeat';
	}
	if ( ! empty( $settings['remove_comment_reply'] ) ) {
		$needed = is_singular() && comments_open() && get_option( 'thread_comments' );
		if ( ! $needed ) {
			$handles[] = 'comment-reply';
		}
	}
	return $handles;
}

/**
 * Emoji, embed discovery and <head> clean-up. These are printed by
 * actions rather than by script/style handles, so they are unhooked here.
 */
function asset_sweep_unhook_extras() {
	if ( ! asset_sweep_is_active() ) {
		return;
	}
	$settings = asset_sweep_get_settings();

	if ( ! empty( $settings['disable_emojis'] ) ) {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		add_filter( 'wp_resource_hints', 'asset_sweep_remove_emoji_dns_prefetch', 10, 2 );
	}

	if ( ! empty( $settings['disable_embeds'] ) ) {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_filter( 'embed_oembed_discover', '__return_false' );
	}

	if ( ! empty( $settings['clean_head'] ) ) {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
	}
}
add_action( 'init', 'asset_sweep_unhook_extras', 9999 );

/**
 * Drop the s.w.org DNS prefetch hint that only exists for emoji images.
 *
 * @param array  $urls          Resource hint URLs.
 * @param string $relation_type Relation type.
 * @return array
 */
function asset_sweep_remove_emoji_dns_prefetch( $urls, $relation_type ) {
	if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
		return $urls;
	}
	foreach ( $urls as $key => $url ) {
		$href = is_array( $url ) && isset( $url['href'] ) ? $url['href'] : $url;
		if ( is_string( $href ) && false !== strpos( $href, 's.w.org' ) ) {
			unset( $urls[ $key ] );
		}
	}
	return $urls;
}
