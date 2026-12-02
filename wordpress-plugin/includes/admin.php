<?php
/**
 * Admin settings page.
 *
 * @package AssetSweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_options_page(
			__( 'Asset Sweep', 'asset-sweep' ),
			__( 'Asset Sweep', 'asset-sweep' ),
			'manage_options',
			'asset-sweep',
			'asset_sweep_render_settings_page'
		);
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'asset_sweep_group',
			ASSET_SWEEP_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'asset_sweep_sanitize',
				'default'           => asset_sweep_defaults(),
			)
		);
		register_setting(
			'asset_sweep_group',
			ASSET_SWEEP_RULES_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'asset_sweep_sanitize_rules_input',
				'default'           => array(),
			)
		);
	}
);

/**
 * Sanitize the rules option.
 *
 * The settings form posts a small "form" structure (rules to delete plus
 * one new rule); everything else (the panel, the upgrade routine) saves the
 * stored structure directly. Both arrive here.
 *
 * @param mixed $input Posted or stored value.
 * @return array
 */
function asset_sweep_sanitize_rules_input( $input ) {
	if ( ! is_array( $input ) || empty( $input['_form'] ) ) {
		return asset_sweep_normalize_rules( $input );
	}

	$rules = asset_sweep_get_rules();

	if ( ! empty( $input['delete'] ) && is_array( $input['delete'] ) ) {
		foreach ( $input['delete'] as $key ) {
			$parts = explode( '|', (string) $key, 2 );
			if ( 2 === count( $parts ) && isset( $rules[ $parts[0] ][ $parts[1] ] ) ) {
				unset( $rules[ $parts[0] ][ $parts[1] ] );
			}
		}
	}

	$new    = isset( $input['new'] ) && is_array( $input['new'] ) ? $input['new'] : array();
	$raw    = isset( $new['handle'] ) ? trim( (string) $new['handle'] ) : '';
	$handle = asset_sweep_valid_rule_handle( $raw );
	if ( '' !== $raw && '' === $handle ) {
		add_settings_error( ASSET_SWEEP_RULES_OPTION, 'asset_sweep_bad_handle', __( 'The new rule was not added: that handle contains characters Asset Sweep cannot target, or belongs to Asset Sweep or the toolbar.', 'asset-sweep' ) );
	}
	if ( '' !== $handle ) {
		$type    = ( isset( $new['type'] ) && 'script' === $new['type'] ) ? 'script' : 'style';
		$mode    = isset( $new['mode'] ) ? (string) $new['mode'] : 'everywhere';
		$raw_targets = isset( $new['targets'] ) ? (string) $new['targets'] : '';
		$requested   = array_unique( array_filter( array_map( 'trim', preg_split( '/[\s,]+/', $raw_targets ) ), 'strlen' ) );
		$targets     = 'everywhere' === $mode ? array() : asset_sweep_sanitize_targets( $raw_targets );

		// Validate each requested target on its own, so two spellings that
		// normalise to the same target are not mistaken for a rejected one.
		$invalid = false;
		foreach ( $requested as $token ) {
			if ( ! asset_sweep_sanitize_targets( array( $token ) ) ) {
				$invalid = true;
				break;
			}
		}

		if ( 'everywhere' !== $mode && $invalid ) {
			// Dropping a target silently would change where the rule applies:
			// a lost exception makes an "everywhere except" rule unload on a
			// page the user meant to protect.
			add_settings_error( ASSET_SWEEP_RULES_OPTION, 'asset_sweep_bad_target', __( 'The new rule was not added: one or more targets are not valid. URL patterns may contain at most four wildcards.', 'asset-sweep' ) );
		} elseif ( 'only' === $mode && ! $targets ) {
			add_settings_error( ASSET_SWEEP_RULES_OPTION, 'asset_sweep_no_targets', __( 'The new rule was not added: “Only on” needs at least one valid target.', 'asset-sweep' ) );
		} else {
			$rules[ $type ][ $handle ] = array(
				'everywhere' => 'only' === $mode ? 0 : 1,
				'on'         => 'only' === $mode ? $targets : array(),
				'except'     => 'except' === $mode ? $targets : array(),
			);
		}
	}

	return asset_sweep_normalize_rules( $rules );
}

/**
 * Toggle definitions, grouped for the settings page.
 *
 * @return array
 */
function asset_sweep_toggle_groups() {
	return array(
		__( 'Safety', 'asset-sweep' ) => array(
			'test_mode' => array(
				__( 'Test mode', 'asset-sweep' ),
				__( 'Apply every removal only for logged-in administrators. Visitors keep getting the full, untouched site until you switch this off.', 'asset-sweep' ),
			),
			'panel'     => array(
				__( 'Asset panel', 'asset-sweep' ),
				__( 'Add an “Asset Sweep” item to the toolbar on the front end (administrators only). It lists every style and script the page loads and lets you unload them page by page.', 'asset-sweep' ),
			),
		),
		__( 'WordPress extras', 'asset-sweep' ) => array(
			'disable_emojis'             => array(
				__( 'Disable emojis', 'asset-sweep' ),
				__( 'Removes the emoji detection script and styles WordPress prints on every page. Emoji characters still display using the visitor’s device font.', 'asset-sweep' ),
			),
			'disable_embeds'             => array(
				__( 'Disable embeds', 'asset-sweep' ),
				__( 'Removes the wp-embed script and oEmbed discovery links. Leave off if other sites embed your posts as preview cards.', 'asset-sweep' ),
			),
			'remove_block_css'           => array(
				__( 'Remove block library CSS', 'asset-sweep' ),
				__( 'Removes the block editor (Gutenberg) stylesheets. Intended for sites built with Elementor, Divi or another page builder. Has no effect on a block (full site editing) theme, where every page needs it.', 'asset-sweep' ),
			),
			'keep_block_css_with_blocks' => array(
				__( 'Keep block CSS where blocks are used', 'asset-sweep' ),
				__( 'When the option above is on, still load block CSS on any post or page whose content contains blocks, and on blog, archive and search pages that list such posts. Block widgets in sidebars or footers are not detected.', 'asset-sweep' ),
			),
			'remove_global_styles'       => array(
				__( 'Remove global styles (theme.json)', 'asset-sweep' ),
				__( 'Removes the inline global styles block. Test carefully: some themes rely on these colours and spacing presets even with a page builder. Has no effect on a block theme.', 'asset-sweep' ),
			),
			'remove_jquery_migrate'      => array(
				__( 'Remove jQuery Migrate', 'asset-sweep' ),
				__( 'Drops the legacy jQuery compatibility script. Test forms, sliders and menus after enabling.', 'asset-sweep' ),
			),
			'remove_dashicons'           => array(
				__( 'Remove dashicons for visitors', 'asset-sweep' ),
				__( 'Removes the dashicons icon font for logged-out visitors only. Leave off if your theme uses dashicons on the front end.', 'asset-sweep' ),
			),
			'remove_comment_reply'       => array(
				__( 'Load comment-reply only where needed', 'asset-sweep' ),
				__( 'Loads the threaded-comments script only on posts that have comments open, instead of wherever a theme or plugin requests it.', 'asset-sweep' ),
			),
			'disable_heartbeat'          => array(
				__( 'Disable Heartbeat on the front end', 'asset-sweep' ),
				__( 'Stops the Heartbeat script from loading for site visitors. The admin area and editor are not affected.', 'asset-sweep' ),
			),
			'clean_head'                 => array(
				__( 'Clean up the page head', 'asset-sweep' ),
				__( 'Removes the RSD link, Windows Live Writer link, WordPress version tag and shortlink from the page head.', 'asset-sweep' ),
			),
		),
	);
}

/**
 * Render the settings page.
 */
function asset_sweep_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings  = asset_sweep_get_settings();
	$rules     = asset_sweep_get_rules();
	$panel_url = add_query_arg( 'asset-sweep', 'raw', home_url( '/' ) ) . '#asset-sweep';
	$off_url   = add_query_arg( 'asset-sweep', 'off', home_url( '/' ) );
	$type_name = array(
		'style'  => __( 'Style', 'asset-sweep' ),
		'script' => __( 'Script', 'asset-sweep' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Asset Sweep – Remove Unused CSS & JS', 'asset-sweep' ); ?></h1>

		<div class="notice notice-info inline">
			<p>
				<strong><?php esc_html_e( 'How to find what a page does not need:', 'asset-sweep' ); ?></strong>
				<?php esc_html_e( 'open any page of your site while logged in and click “Asset Sweep” in the toolbar. The panel lists every style and script on that page, shows how much of each stylesheet the page uses, and saves unload rules.', 'asset-sweep' ); ?>
				<a href="<?php echo esc_url( $panel_url ); ?>"><?php esc_html_e( 'Open the panel on the home page', 'asset-sweep' ); ?></a>
			</p>
			<p>
				<?php esc_html_e( 'If a change breaks a page, add ?asset-sweep=off to its address to load it with every removal switched off:', 'asset-sweep' ); ?>
				<code><?php echo esc_html( $off_url ); ?></code>
			</p>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'asset_sweep_group' ); ?>

			<?php foreach ( asset_sweep_toggle_groups() as $group_label => $toggles ) : ?>
				<h2><?php echo esc_html( $group_label ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( $toggles as $key => $labels ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $labels[0] ); ?></th>
							<td>
								<label>
									<input type="checkbox"
										name="<?php echo esc_attr( ASSET_SWEEP_OPTION . '[' . $key . ']' ); ?>"
										value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
									<?php echo esc_html( $labels[1] ); ?>
								</label>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endforeach; ?>

			<h2><?php esc_html_e( 'Unload rules', 'asset-sweep' ); ?></h2>
			<p><?php esc_html_e( 'Rules are usually created from the asset panel. You can also review, delete and add them here.', 'asset-sweep' ); ?></p>
			<input type="hidden" name="<?php echo esc_attr( ASSET_SWEEP_RULES_OPTION . '[_form]' ); ?>" value="1" />

			<table class="widefat striped" style="max-width:1000px">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Type', 'asset-sweep' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Handle', 'asset-sweep' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Unloaded', 'asset-sweep' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Delete', 'asset-sweep' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $rules['style'] && ! $rules['script'] ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'No rules yet.', 'asset-sweep' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rules as $type => $type_rules ) : ?>
						<?php foreach ( $type_rules as $handle => $rule ) : ?>
							<tr>
								<td><?php echo esc_html( $type_name[ $type ] ); ?></td>
								<td><code><?php echo esc_html( $handle ); ?></code></td>
								<td><?php echo esc_html( asset_sweep_describe_rule( $rule ) ); ?></td>
								<td>
									<label>
										<input type="checkbox"
											name="<?php echo esc_attr( ASSET_SWEEP_RULES_OPTION . '[delete][]' ); ?>"
											value="<?php echo esc_attr( $type . '|' . $handle ); ?>" />
										<span class="screen-reader-text">
											<?php
											/* translators: %s: asset handle. */
											echo esc_html( sprintf( __( 'Delete the rule for %s', 'asset-sweep' ), $handle ) );
											?>
										</span>
									</label>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Add a rule', 'asset-sweep' ); ?></h3>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="asset-sweep-new-handle"><?php esc_html_e( 'Handle', 'asset-sweep' ); ?></label></th>
					<td>
						<select name="<?php echo esc_attr( ASSET_SWEEP_RULES_OPTION . '[new][type]' ); ?>" aria-label="<?php esc_attr_e( 'Type', 'asset-sweep' ); ?>">
							<option value="style"><?php esc_html_e( 'Style', 'asset-sweep' ); ?></option>
							<option value="script"><?php esc_html_e( 'Script', 'asset-sweep' ); ?></option>
						</select>
						<input type="text" id="asset-sweep-new-handle" class="regular-text code"
							name="<?php echo esc_attr( ASSET_SWEEP_RULES_OPTION . '[new][handle]' ); ?>"
							placeholder="contact-form-7" />
						<p class="description"><?php esc_html_e( 'The handle exactly as shown in the asset panel. Handles are case-sensitive.', 'asset-sweep' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="asset-sweep-new-mode"><?php esc_html_e( 'Unload', 'asset-sweep' ); ?></label></th>
					<td>
						<select id="asset-sweep-new-mode" name="<?php echo esc_attr( ASSET_SWEEP_RULES_OPTION . '[new][mode]' ); ?>">
							<option value="everywhere"><?php esc_html_e( 'Everywhere', 'asset-sweep' ); ?></option>
							<option value="only"><?php esc_html_e( 'Only on the targets below', 'asset-sweep' ); ?></option>
							<option value="except"><?php esc_html_e( 'Everywhere except the targets below', 'asset-sweep' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="asset-sweep-new-targets"><?php esc_html_e( 'Targets', 'asset-sweep' ); ?></label></th>
					<td>
						<input type="text" id="asset-sweep-new-targets" class="large-text code"
							name="<?php echo esc_attr( ASSET_SWEEP_RULES_OPTION . '[new][targets]' ); ?>"
							placeholder="url:/contact/, type:post, front" />
						<p class="description">
							<?php esc_html_e( 'Comma-separated. Use:', 'asset-sweep' ); ?>
							<code>front</code>, <code>blog</code>, <code>search</code>, <code>404</code>, <code>archive</code>,
							<code>post:123</code>, <code>term:45</code>, <code>type:page</code>, <code>tax:category</code>,
							<code>archive:product</code>, <code>url:/shop/*</code>
						</p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

add_filter(
	'plugin_action_links_' . plugin_basename( ASSET_SWEEP_FILE ),
	function ( $links ) {
		$url = admin_url( 'options-general.php?page=asset-sweep' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'asset-sweep' ) . '</a>' );
		return $links;
	}
);
