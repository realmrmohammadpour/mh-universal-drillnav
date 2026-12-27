# MH Universal DrillNav

**A flexible, performance-conscious mobile drill-down navigation plugin for WordPress.**

MH Universal DrillNav turns an existing WordPress menu, Gutenberg navigation source, or hierarchical taxonomy into an accessible mobile drawer without changing source menus. The plugin works without Elementor or WooCommerce, while integrating smoothly when they are present.

## Features

- Multi-level drill-down mobile navigation with keyboard interaction, focus management, reduced motion support, and RTL/LTR layout.
- **SEO-aware markup:** panel display titles use paragraphs instead of `<h1>`–`<h6>`. Navigable URLs are rendered as ordinary anchor elements; no navigation AJAX is necessary. For large menus, lazy rendering uses server-emitted `<template>` markup rather than separate requests. Search engine treatment of template contents depends on crawlers.
- Manual header icon activation using CSS class `mhdn-open` (including Elementor Icon widgets), shortcodes, and optional intelligent floating fallback.
- Four design presets: Card, Minimal, Compact, and Catalog.
- Navigation Studio: live admin preview, customizable typography/spacing/colors, configuration import/export and reset.
- Optional WooCommerce account/cart shortcuts; cart counts are page-render snapshots, not real-time AJAX state.
- Performance-aware JavaScript runtime and optional scoped DOM observation.
- No jQuery dependency, third-party SaaS requirement, or custom database tables.

## Requirements

- WordPress 6.1+
- PHP 7.4+
- Elementor and WooCommerce are optional.

## Install

Download the packaged plugin ZIP from a tagged release, then go to **WordPress > Plugins > Add New > Upload Plugin**. Activate it, open **Appearance > MH DrillNav**, and select an existing menu or supported taxonomy. For an Elementor Icon widget, add `mhdn-open` in **Advanced > CSS Classes**. Select **Manual** trigger mode when using only your own header icon. Match the plugin breakpoint to your actual header breakpoint. Clear caches after changing versions.

### Custom trigger

```html
<button type="button" class="mhdn-open">Open menu</button>
```

### Shortcode

```text
[mh_drillnav]
[mh_drillnav icon_only="1"]
[mh_drillnav text="Menu"]
```

## Compatibility notes

- Main settings live in the WordPress option `mhdn_settings`; upgrading by replacing the ZIP preserves these settings. **Do not uninstall the existing plugin to upgrade.**
- The lazy submenu implementation retains URLs in HTML markup but nests submenus in `<template>`; choose Eager mode if links must be part of the active initial DOM regardless of menu size.
- If a site uses aggressive "Delay JS until user interaction", exempt `assets/js/drillnav.js` to ensure the first tap opens the menu.
- The admin preview is not a substitute for testing the actual active theme header and cache stack.

## Development

Source code lives in this repository. GitHub Actions performs PHP and JavaScript syntax checks, validates version metadata, and creates a WordPress installable ZIP. A release build is published when a valid `v*` tag is pushed if permissions allow. The `docs/` folder contains QA notes.

## Security and support

Report vulnerabilities privately using GitHub security advisories if available; otherwise contact the maintainer without disclosing exploit details publicly. For bugs, open an issue including the WP/PHP versions and reproduction steps.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
