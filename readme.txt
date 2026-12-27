=== MH Universal DrillNav ===
Contributors: realmrmohammadpour
Tags: mobile-menu, drilldown, navigation, rtl, elementor, woocommerce, blocks
Requires at least: 6.1
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Reusable mobile WordPress drill-down navigation with existing-header integration and optional floating fallback. Elementor and WooCommerce are optional.

== Description ==

MH Universal DrillNav v1.4.1 provides multi-level mobile navigation from an existing classic menu, a published Gutenberg Navigation post or a public hierarchical taxonomy. It does not modify your menu entries or taxonomy terms.

Highlights:
* Use class mhdn-open on an existing header icon/button, [mh_drillnav], or the optional floating fallback.
* Usable mobile custom triggers claim the document. Scrolling, closing the menu, hiding or temporarily replacing a claimed header cannot resurrect the floating button. Initially unavailable controls and explicitly disabled controls no longer block fallback. Manual mode never outputs floating HTML.
* Custom header controls retain their original desktop presentation and native click behavior.
* Auto/Eager/Lazy rendering, cached submenu mounting, indexed controls and path-based panel updates.
* Configurable breakpoint, width, drawer side, animation, colors and labels; RTL/LTR and Persian/Arabic/English labels.
* Keyboard controls, focus containment, background inert, reduced motion and scroll restoration.
* No jQuery requirement, runtime AJAX requirement for navigation, external service, custom table or destructive synchronization.
* Optional account/cart shortcuts. The cart count is a page-render snapshot, not live AJAX state.

== Installation and upgrading ==

1. Upload mh-universal-drillnav-v1.4.1.zip under Plugins > Add New > Upload Plugin.
2. Replace the existing installation. Do NOT uninstall first: full deletion removes plugin options. Deactivation and replacement are safe for saved options.
3. Open Appearance > MH DrillNav. Select a specific classic mobile menu for predictable contents, or choose Auto/Navigation Block/Taxonomy.
4. Recommended for an existing Elementor header: Manual trigger, Auto rendering, dynamic discovery enabled, blur disabled, matching breakpoint.
5. Clear page/optimization/CDN caches and test desktop and mobile. window.MHDrillNav.version should report 1.4.1.

The directory mh-universal-drillnav, mhdn_settings option, existing color/source settings, mhdn-open class and both shortcodes remain compatible with 1.3.0, 1.2.x and 1.1.1. New defaults preserve the original Card appearance.

== Navigation Studio ==

Open Appearance > MH DrillNav. Use Setup, Design, Behavior, Content, Performance, Integration and Tools tabs. Save applies all tabs at once. Existing settings and original menu data are retained. Card preserves the previous layout by default. Selecting another preset changes the form design dimensions and heading/count preferences, not the saved brand colors. Catalog also enables category thumbnails; it remains a drill-down list.

The admin preview uses the real PHP renderer and shared design CSS. It refreshes with a 650ms debounce, supports drill/back, tree inspection (up to 500 rows), and can be paused for large sources. It runs in an isolated script-disabled iframe; links are inert. It uses admin language/font and WordPress admin context, so theme CSS, cart state, user-specific filters, actual header behavior and animation are not certified by preview. Strict site CSP may require allowing the local stylesheet/iframe/inline CSS or manual frontend verification.

Tools export the current form as JSON. Import validates the schema and known fields, retains the local source because IDs are site-specific, and stages changes for review. Reset stages defaults, preserving the source. Save explicitly to persist. No new database tables, external APIs or frontend AJAX; the admin-only preview endpoint requires manage_options and a nonce.

== Header and shortcode integration ==

Add mhdn-open to the actual Elementor Icon/Button widget under Advanced > CSS Classes, not to the whole header containing multiple links. Avoid assigning the same control to a second popup/off-canvas action. Control desktop visibility in your theme or builder; the plugin does not hide the custom element.

Shortcodes:
[mh_drillnav]
[mh_drillnav text="Categories"]
[mh_drillnav icon_only="1"]
[mh_drillnav_trigger]

A usable custom control suppresses floating fallback once it has been available on mobile. An initially hidden, disabled or inert control does not claim the page; off-screen position alone is not a reason to show fallback. A claim survives temporary hiding/removal, but fallback is permitted if all connected custom controls are explicitly disabled or native-only links. Make your header control available; use Manual mode for absolute suppression. No cookie or local-storage claim is used. Generated shortcode controls are hidden above the configured breakpoint.

== Rendering and performance ==

Auto renders up to 80 items eagerly. Above 80, submenu contents are kept in inert HTML templates until their first visit. Lazy always uses that mode; Eager always attaches all contents initially. The root is ready in every mode, and submenu shells/IDs exist from the start.

This is not network lazy loading or virtualized navigation: all markup is generated server-side, transferred and parsed. Template contents remain in memory and move into the connected DOM once, then stay cached. Initial connected-element/layout cost is reduced for nested menus; HTML size, total retained memory and huge flat root lists are NOT necessarily reduced.

On desktop the runtime stays dormant: no initial trigger discovery, panel indexing or mutation observation. A viewport breakpoint change activates mobile discovery; previously prepared panels remain cached. The same server-rendered menu HTML and asset URLs still ship to all devices to preserve full-page cache compatibility.

Trigger observer scope: Document (default) monitors relevant attributes throughout the page. Header mode narrows attribute monitoring to headers, known controls and their ancestors, while retaining document-wide child-list discovery. Add mhdn-observe-scope to a custom header wrapper. Class-only changes outside those scopes may require a click or MHDrillNav.refresh().

The request caches are site/locale-aware. Only static Gutenberg parse structures use the optional persistent object cache, with a one-hour expiry and content-based invalidation. Disable persistent structure caching with add_filter('mhdn_cache_block_structure', '__return_false'). No HTML cache or database transient is created. Category term and thumbnail metadata are primed in bounded batches when needed.

Triggers use a registry and incremental subtree discovery, with no scroll listener or periodic polling for availability. Dynamic discovery can be disabled for static headers. With discovery disabled, call refresh() after adding/changing header markup to ensure full keyboard/ARIA enhancement.

Native defer is requested on WordPress 6.3+; 6.1/6.2 use the legacy footer argument. Exclude assets/js/drillnav.js (handle mhdn-script) from Delay Until Interaction in optimizers to avoid delaying the first menu click. No device/User-Agent-based PHP rendering split is used, to avoid shared cache inconsistencies and support responsive resizing.

== Sources and bounds ==

* Classic WordPress menus: standard entries and public nav-menu filters; clones preserve source objects. Invalid, orphan and cyclic parent data are normalized.
* Published wp_navigation posts: links, submenus, home links and page-list expansion. Missing destinations can resolve from post/term IDs. Inline-only template menus are not automatically discovered. Block conversion has a 500-link safety cap and bounded nesting.
* Public UI-visible hierarchical taxonomies: default 600 terms; configurable 100-2500. A capped list is not an exhaustive catalogue. The admin screen warns when the cap is reached; use a curated menu for very large sites.
* Optional WooCommerce term thumbnails and account/cart shortcuts. Cached cart counts are not personalized or live-updated by this release.
* One configured source serves the mobile drawer. Desktop navigation remains owned by the theme.

== Developer API ==

window.MHDrillNav.open();
window.MHDrillNav.close();
window.MHDrillNav.toggle();
window.MHDrillNav.reset();
window.MHDrillNav.openPanel('main-menu', 'item-123');
window.MHDrillNav.refresh();
window.MHDrillNav.inspect();
window.MHDrillNav.destroy();
window.MHDrillNav.init();

inspect() exposes primitive diagnostic state/counters without external telemetry. destroy() removes runtime listeners, observers, timers and owned attributes and restores modal state; init() starts it again. Document-lifetime custom-trigger claims intentionally survive this cycle.

The mhdn_should_render filter can disable output/assets for selected templates. SPA route integration is application-specific; call lifecycle APIs when replacing page roots and test your router.

== Requirements and validation scope ==

Target requirements: WordPress 6.1+, PHP 7.4+, modern browsers with standard DOM, template, inert and ES2018 support. The release was syntax/fixture tested with PHP 8.4.24, not every supported PHP version.

The theme must call wp_head() and wp_footer(); wp_body_open() is preferred, with a footer-render fallback.

45 existing Chromium scenarios, 26 static/source checks, and 31 studio/design checks passed, including a 4,352-color contrast sample. Studio tests use a mocked browser transport and real PHP endpoint output; they do not exercise live WordPress HTTP requests. Tests use WordPress API doubles and actual plugin-rendered fixtures, NOT a full WordPress installation. Live Elementor/WooCommerce integration, Safari, physical Android/iOS, real BFCache, production INP/CLS and all optimization plugins are not certified. Test on staging before deployment. See docs/TEST-REPORT.md and docs/README-fa.md.

== Changelog ==

= 1.4.0 =
* Replace the legacy settings page with a responsive seven-tab Navigation Studio, save-state indicator, copy controls and saved-source diagnostics. Remove project-specific branding.
* Add Card, Minimal, Compact and Catalog presets. Presets change design tokens but preserve the brand palette. Catalog enables real category thumbnails when available; it is a larger-row list layout, not a product grid.
* Add bounded row radius/height/gap/padding, title size/weight, header height, arrow size/color and thumbnail size controls, optional site custom logo or no mark, root heading and per-panel count toggles. Legacy defaults remain Card with the same values.
* Share the rendered palette and design CSS between frontend and admin preview. Add a capability* and nonce-protected, read-only admin AJAX preview. Render the selected source inside a script-disabled sandboxed iframe, with inert links, lazy panel navigation, actual tree view (bounded to 500 displayed nodes), debounce, manual refresh and pause control. Admin context/font can differ from live frontend.
* Export versioned JSON from the current form. Validate import before assigning known settings; preserve the current local source. Reset stages defaults in the form and keeps the source. Both require explicit Save; no database or menu writes occur in preview/import/reset.
* Preserve Elementor Icon mhdn-open, Manual mode, Header observer, shortcode API, desktop dormancy, source cache behavior, lazy renderer and original option key. No added frontend JS logic or frontend AJAX. Admin assets load only on the settings page.

= 1.3.0 =
* Dormant desktop runtime: discover root shells only, skip initial header-control discovery and panel indexing, suspend mutation observers above the breakpoint, and refresh on mobile entry. Keep lightweight lifecycle/media-query listeners for responsive resizing. Previously indexed panels remain cached when returning to desktop.
* Replace pairwise dirty-scope containment checks with ancestor membership checks and filter unrelated class changes before scheduling work.
* Add optional Header observer scope. Body-wide child-list discovery remains active on mobile, while attribute observation is limited to headers, known controls and their ancestors; extra wrappers may use `mhdn-observe-scope`. Document remains the compatibility default. Attribute-only changes outside these scopes can require a click or refresh.
* Memoize source resolution by site and locale for the request; isolate classic-menu request caches by site and locale.
* Cache static Gutenberg block parse structures within the request; use persistent WordPress object cache when available, with content-addressed keys, a one-hour TTL, bounded entries, custom parser bypass and `mhdn_cache_block_structure` opt-out. Never cache final menu HTML, resolved user-dependent links or cart state. No database transients.
* Batch-prime uncached taxonomy terms and WooCommerce thumbnail metadata/attachment caches in groups of 200 when the relevant rendering options are enabled. Use WordPress core caches and public APIs.
* Add admin source/cache diagnostics and expand `inspect()` with runtime mode, observer scope, prepared panel state, visible item count and processing counters. Correct the raw-source status label.
* Preserve the 1.2.1 trigger-claim behavior, public API, menu source, shortcode, styles and settings. No new AJAX request, table, external service or dependency.



= 1.2.1 =
* Fix desktop visibility of shortcode/floating controls at the exact configured breakpoint, including first paint; existing custom header widgets remain theme-controlled.
* Correct current-item detection by WordPress query object type, ID and post type; add aria-current to the current branch's View All link.
* Wrap long unbroken panel headings and View All labels without horizontal overflow.
* In floating fallback mode, initially hidden, disabled, inert or native-only link controls no longer suppress access. A usable mobile control claims its document; scrolling and temporary hiding/removal preserve that claim. Explicitly disabling all connected custom controls permits fallback until re-enabled.
* Observe only the ancestors of controls awaiting an availability claim; stop this extra observer when no longer needed. No scroll listeners or polling added.
* Add Space support and mobile button semantics for anchor triggers; preserve native desktop/new-tab/download link semantics and clean up enhanced attributes.
* Calculate actual text contrast and correct low-contrast rendered foregrounds, hover colors and surface text without altering saved brand colors.
* Preserve all option values, plugin folder, shortcodes, CSS integration class and public API. No migration, new external dependency, AJAX endpoint or database table.

= 1.2.0 =
* Add Auto/Eager/Lazy submenu rendering. Auto uses deferred template contents for menus over 80 items; the root stays ready and submenu shells keep their IDs.
* Mount visited submenu content only once, without an AJAX dependency. Templates reduce initially connected elements, not HTML transfer or guaranteed total heap.
* Index controls and panel relationships; update the navigation path rather than every panel on each interaction.
* Replace repeated document-wide trigger discovery with an incremental, frame-batched subtree observer and registries. No scroll polling.
* Add optional dynamic-trigger discovery, refresh/init/destroy/inspect APIs and comprehensive listener/observer/timer cleanup.
* Preserve document-lifetime custom-trigger ownership: closing, scrolling and temporary header removal do not resurrect the floating button.
* Restore original custom-control attributes on desktop and cleanup; preserve native modified/download/new-tab behavior.
* Safely portal a nested drawer outside transformed builder wrappers; restore scroll position, inline style priorities, inert and focus.
* Request native deferred script loading on WordPress 6.3+; keep footer compatibility for 6.1/6.2.
* Disable backdrop blur by default; keep it optional and remove permanent will-change from inactive panels.
* Normalize malformed menu/filter data, repair parent cycles/orphans and bound block nesting; preserve Unicode titles without mbstring.
* Preserve folder slug, option key, shortcodes, class hooks and existing saved settings. No database migration or menu writes.

= 1.1.1 =
* Fix floating button reappearing after close and scroll: custom triggers now claim the page, not just the viewport.
* Preserve suppression during sticky-header replacement, temporary hiding/removal, delayed rendering, and page restoration.
* Remove scroll-time geometry scans; retain dynamic Elementor control detection.
* Keep floating-only pages working; hide fallback while the menu is open.
* Fix keyboard access for anchors without href, disabled custom controls, and native attributes cleanup.
* Improve focus transitions, smooth-scroll restoration, and duplicate-bundle protection.
* Preserve modified/new-tab/download link behavior.


= 1.1.0 =
* Remove the desktop CSS selector that inadvertently hid arbitrary .mhdn-open elements.
* Do not prevent default desktop clicks for header controls.
* Fix standalone hamburger SVG dimensions and make the custom text color apply to menu content.
* Improve smart floating detection for off-screen, clipped, transparent and inaccessible custom controls; support scroll/viewport changes.
* Support dynamic controls even in Manual mode and restore original element attributes when classes are removed.
* Resolve Gutenberg Navigation post/term links when URL attributes are omitted.
* Bound taxonomy source size, expose a configurable limit, and warn administrators about truncation.
* Clone source menu objects, harden malformed filter outputs and reject unsafe leaf URLs.
* Improve theme color contrast, optional WooCommerce account/cart shortcuts, and panel reset behavior.
* Strengthen input sanitation, responsive/RTL/LTR behavior and performance of visibility monitoring.

= 1.0.1 =
* Smart floating fallback for existing header icons and Elementor class triggers.

= 1.0.0 =
* Initial independent mobile drill-down plugin.

== 1.4.1 ==
* Public release preparation: front-end panel titles use paragraph elements, not heading tags, to avoid altering the page heading outline.
* Preserve accessible native anchor destinations and the existing renderer/trigger performance engine.
* Improve international distribution metadata and version consistency.
