# Asset Sweep – WordPress Plugin

Remove unused CSS and JavaScript from your WordPress site with simple toggles. Great for Elementor, Divi, and other page-builder sites.

## Quick Install

1. **Download** the latest `asset-sweep.zip` from [Releases](https://github.com/SteveKinzey/Asset-Sweep-Remove-Unused-CSS-JS/releases)
2. **Upload** to WordPress: Plugins → Add New → Upload Plugin
3. **Activate** on your Plugins page
4. **Configure** at Settings → Asset Sweep

## What It Does

**Asset panel** — Click "Asset Sweep" in the front-end toolbar (administrators only) to see every style and script the current page loads, with its size, source plugin and dependencies.

**CSS usage scan** — Checks each stylesheet's rules against the page and reports how much is actually used, so you can spot the files a page does not need.

**Unload rules** — Unload an asset on this page, on all pages of a type, everywhere, or everywhere except chosen pages. URL patterns such as `url:/shop/*` are supported. Late-enqueued assets (shortcodes, widgets, page-builder elements) are caught too.

**One-click removals**

- ✂️ WordPress emoji script and styles
- ✂️ Embeds and oEmbed discovery
- ✂️ Gutenberg block library CSS (kept automatically where blocks are used)
- ✂️ Global theme.json styles
- ✂️ jQuery Migrate
- ✂️ Dashicons (logged-out visitors)
- ✂️ comment-reply where comments are closed
- ✂️ Heartbeat on the front end
- ✂️ RSD, generator and shortlink tags

## Safety

- **Test mode** — removals apply only to logged-in administrators until you switch it off.
- **Bypass** — add `?asset-sweep=off` to any address to load the page with every removal switched off.
- **Raw mode** — `?asset-sweep=raw` (administrators only) asks caching/optimisation plugins to skip that request so the panel can scan individual files.
- **Editors untouched** — nothing is removed in wp-admin, the Customizer or page-builder editors.

## Performance Impact

Real savings on typical Elementor sites: **88 KB total** = 20–50ms faster page loads.

## WordPress Compatibility

- **Requires:** WordPress 5.8+
- **Tested up to:** WordPress 7.0
- **PHP:** 7.2+
- **License:** GPL v2 or later

---

**[⬇️ Download Plugin](https://github.com/SteveKinzey/Asset-Sweep-Remove-Unused-CSS-JS/releases)** | **[Full Docs](./README.md)** | **[Issues](https://github.com/SteveKinzey/Asset-Sweep-Remove-Unused-CSS-JS/issues)**
