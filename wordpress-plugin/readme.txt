=== Asset Sweep – Remove Unused CSS & JS ===
Contributors: skamerica
Tags: performance, unused css, unused javascript, dequeue, page speed
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.2
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See every stylesheet and script a page loads, find the ones it does not use, and unload them site-wide or page by page.

== Description ==

Most WordPress sites load every plugin's CSS and JavaScript on every page: the contact-form styles on the blog, the slider script on the checkout. Asset Sweep shows you exactly what each page loads and lets you switch off what that page does not need.

**Asset panel (front end, administrators only)**

Open any page of your site while logged in and click "Asset Sweep" in the toolbar. The panel lists every style and script on that page with:

* its size and where it comes from (which plugin, the theme, or WordPress core)
* which other assets depend on it, with a warning before you unload something others need
* a CSS usage scan that checks each stylesheet's rules against the page and tells you what share is actually used

**Unload rules**

For each asset choose one of:

* Unload on this page
* Unload on all pages of this type (all Pages, all Posts, all Products)
* Unload everywhere
* Unload everywhere except this page

Rules can also be written by hand on the settings page, including URL patterns such as `url:/shop/*`. Rules also catch assets that are enqueued late, inside shortcodes, widgets and page-builder elements.

**One-click removal of WordPress extras**

* Emoji script and styles
* wp-embed script and oEmbed discovery links
* Block library CSS, kept automatically on posts, pages and listings whose content contains blocks, and on block themes
* Global styles from theme.json
* jQuery Migrate
* Dashicons for logged-out visitors
* comment-reply script where comments are closed
* Heartbeat on the front end
* RSD, Windows Live Writer, generator and shortlink tags in the page head

**Built to be safe**

* Test mode applies every removal only for logged-in administrators, so visitors keep the full site until you are happy.
* Add `?asset-sweep=off` to any address, while signed in as an administrator, to load that page with every removal switched off.
* Nothing is removed inside the WordPress admin, the Customizer, or page-builder editors such as Elementor, Divi and Beaver Builder.
* No files are modified. Turning a rule or toggle off restores the asset immediately.

== Installation ==

1. Upload the `asset-sweep` folder to `/wp-content/plugins/`, or install the zip via Plugins → Add New → Upload Plugin.
2. Activate the plugin through the Plugins screen.
3. Go to Settings → Asset Sweep and, if the site is live, switch on Test mode.
4. Visit a page on your site, click "Asset Sweep" in the toolbar, and start unloading what that page does not need.

== Frequently Asked Questions ==

= Is this safe for Elementor sites? =

That is the main use case. Elementor does not use the block library CSS on pages built with it, so "Remove block library CSS" is normally safe there, and blog posts written in the block editor keep their block CSS automatically. Always check your pages after each change.

= Something looks broken. How do I undo it? =

While signed in as an administrator, add `?asset-sweep=off` to the page address to confirm Asset Sweep is the cause. Then open the asset panel on that page and set the asset back to "Load (no rule)", or delete the rule under Settings → Asset Sweep.

= How accurate is the CSS usage scan? =

It checks every rule in a stylesheet against the page as it is at that moment. Styles for content that only appears later (open menus, pop-ups, sliders after the first slide) can show as unused. Treat "0% used" as a candidate to unload, then test the page.

= The scan says a stylesheet was "not found as a separate file". =

A caching or optimisation plugin is combining your CSS. Use the "Open in raw mode" link in the panel. Raw mode (`?asset-sweep=raw`, administrators only) asks those plugins to leave that one request alone.

= Do I need to clear my cache after changing rules? =

Yes. If you use a page cache or a CSS/JS combining plugin, purge it after saving rules so visitors get the new version.

= Does it change my database or files? =

It stores its settings and rules in three options. Uninstalling the plugin deletes them. No files are modified.

== Screenshots ==

1. The settings page: safety options and one-click removals.
2. The asset panel on the front end, after a CSS usage scan.
3. The list of unload rules and the form for adding one by hand.

== Changelog ==

= 1.1.1 =
* Security: the `?asset-sweep=off` switch now works only for administrators, and page-builder preview detection only for signed-in users.
* Fixed: the "Remove block library CSS" and "Remove global styles" toggles no longer take effect on a block theme. Unload rules you create yourself still apply.
* Fixed: with "Keep block CSS where blocks are used" on, block CSS is also kept on blog, archive and search pages that list posts containing blocks.
* Fixed: handles and targets Asset Sweep cannot use are refused instead of being saved in an altered form, and a rule is never saved without an exception you entered.
* Fixed: the asset panel did not open on WordPress 6.4 with themes that lack HTML5 script support.
* Fixed: the panel now says which handles were refused when only part of a save succeeds.
* Changed: uninstalling removes the plugin's settings from every site on a multisite network.

= 1.1.0 =
* New: front-end asset panel for administrators, listing every style and script on the page with size, source and dependencies.
* New: CSS usage scan that reports how much of each stylesheet the current page uses.
* New: unload rules per page, per post type, everywhere, or everywhere except chosen pages, plus URL patterns.
* New: test mode, the `?asset-sweep=off` bypass and `?asset-sweep=raw` mode.
* New: toggles for comment-reply, front-end Heartbeat and page-head clean-up.
* Changed: "Remove block library CSS" now keeps the CSS on posts and pages that contain blocks. This can be switched off.
* Changed: removals are applied when WordPress prints assets, so late-enqueued assets are caught too.
* Changed: nothing is removed inside page-builder editors or the Customizer.
* Fixed: custom handles containing capital letters or dots were never matched.
* Changed: the two custom handle boxes are replaced by rules. Existing entries are converted automatically.
* Removed: debug mode. The asset panel replaces it.

= 1.0.0 =
* Initial release: emoji, embed, block CSS, global styles, jQuery Migrate, and dashicons removal; custom handle lists; debug mode.

== Upgrade Notice ==

= 1.1.1 =
Security and reliability fixes: the bypass switch now requires an administrator, and the block CSS toggle no longer affects block themes or listings of block posts.

= 1.1.0 =
Adds the asset panel, per-page unload rules and a CSS usage scan. Existing custom handle lists are converted to rules automatically.
