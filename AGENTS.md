# AI Coding Agent Instructions

## Priority Guidelines

When generating code for this repository:

1. **Version Compatibility**: This is a Cacti plugin (`gpsmap`, version 3.0) targeting Cacti 1.2.29+
2. **Context Files**: Prioritize patterns and standards defined in this file (`AGENTS.md`)
3. **Codebase Patterns**: When context files don't provide specific guidance, scan the codebase for established patterns
4. **Architectural Consistency**: Maintain plugin-based architecture extending Cacti core
5. **Code Quality**: Prioritize security, maintainability, and compatibility in all generated code

## Technology Stack

### Core Technologies
- **PHP**: Compatible with Cacti 1.2.x supported versions
- **Platform**: Cacti Plugin Architecture (Cacti 1.2.15+)
- **Database**: MySQL/MariaDB with InnoDB engine
- **Mapping**: Google Maps JavaScript API (`js/GPSMaps.js`, `js/infobubble.js`)

### Key Dependencies
- Cacti core framework (`api_plugin_*`, `db_*`, `read_config_option()`)
- Poller writes static XML/KML/HTML artifacts to `XML/` for the map UI to read
- Optional: `gettext` for internationalization

## Project Structure

```
gpsmap/                  # Repository root (install to plugins/gpsmap/ in Cacti)
├── class/               # Supporting PHP classes
├── includes/
│   ├── setup/
│   │   ├── tabs.php     # top_header_tabs / top_graph_header_tabs callback
│   │   ├── settings.php # config_arrays/config_settings/draw_navigation_text/api_device_save
│   │   └── database.php # gpsmap_setup_database() / gpsmap_upgrade_database()
│   └── polling.php      # poller_bottom callback, writes map XML/KML/HTML
├── images/              # Marker icons (Green/Orange/Red)
├── js/                  # GPSMaps.js, infobubble.js
├── locales/             # Internationalization files
├── tests/               # Test suite
├── XML/                 # Poller-generated map artifacts (all.xml, all.kml, all-top.html)
├── gpsmap.php           # Main map view page
├── gpsmap_security.php # Access/permission helpers
├── gpstemplates.php     # Map template administration
├── gpsmap_print.php     # Print-friendly map view (View Maps realm)
├── INFO                 # Plugin metadata (name, version, compat)
├── README.md
└── setup.php            # Plugin install/uninstall/upgrade hooks
```

## Naming Conventions

### Function Names
- **Plugin lifecycle/hook-registration functions** MUST be prefixed `plugin_gpsmap_`: `plugin_gpsmap_install()`, `plugin_gpsmap_upgrade()`, `plugin_gpsmap_version()`.
- **All other functions** MUST be prefixed `gpsmap_`: `gpsmap_check_upgrade()`, `gpsmap_page_head()`, `gpsmap_version()`, `gpsmap_save_template()`.
- Match the existing prefix used by the function you are editing; do not introduce a third naming scheme.

### Database Tables / Settings
- Plugin-owned settings use the `gpsmap_` prefix (e.g. `gpsmap_apikey`, `gpsmap_latitude`). When migrating a misspelled setting key, preserve the existing value rather than overwriting it (see `gpsmap_check_upgrade()`).

### Variables and Constants
- Use snake_case for variables: `$apiKey` is a rare camelCase exception already in use; prefer snake_case for anything new.

## Code Style

### Indentation and Formatting
- **Tabs**: Use tabs (not spaces) for indentation throughout all PHP files.
- **Braces**: Opening brace on the same line for functions and control structures.
- **Spacing**: Space after control structure keywords (`if`, `foreach`, `while`).

### File Headers
ALL PHP files MUST include the standard GPL v2 license header used throughout this repository:

```php
<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/
```

### JavaScript

- **Scope:** These rules apply to new JavaScript and to the code you are editing. Existing files such as `js/GPSMaps.js` still use native DOM APIs heavily. Do not rewrite existing code only to comply. Vendored and third-party libraries are exempt and must not be modified. This includes the libraries bundled with Cacti core (jQuery, jQuery UI, and the other third-party files under `include/js/`), and `js/infobubble.js` (the upstream Google Maps InfoBubble library). Calls into the Google Maps JavaScript API (`google.maps.*`) operate on native DOM nodes by design.
- In new or edited code, use jQuery for DOM selection and manipulation, and always reference it through the `$` alias, for example `$('#id')`, `$('.class').addClass('active')`, and `$(document).on('click', '.selector', handler)`.
- In new or edited code, do not use native DOM APIs to select or manipulate elements (`document.getElementById()`, `document.querySelector()`/`querySelectorAll()`, `getElementsByClassName()`, `innerHTML`, `classList`, `element.style`, `addEventListener()`, and similar), and do not write the long-form `jQuery(...)` in place of `$`.
- **Untrusted data:** Insert untrusted or user-supplied plain text with `.text()`, and set form control values with `.val()`. Pass untrusted values to `.attr()` only for fixed, inert attributes such as `title`, `alt`, or `aria-label`, with one exception: an untrusted URL may be assigned to `href` on an `<a>` element or `src` on an `<img>` element, but only after it is validated against an allowed scheme (for example `https:` or `http:`, never `javascript:` or `data:`) and, where appropriate, an allowed origin. Never put untrusted values in event-handler attributes (`onclick`, `onerror`, and the other `on*` attributes), `style`, or `srcdoc`, because the browser interprets those values as code. Keep the URLs of scripts, stylesheets, iframes, objects, and form `action` targets under application control. Never build them from untrusted input, because an allowed `https:` scheme does not make the fetched content safe. Use `.html()` only with markup that was already escaped server-side by Cacti's helpers (for example `html_escape()`). `$(el).html(userData)` is the same XSS sink as `innerHTML`.
- **jQuery version:** Use the jQuery bundled with Cacti core. Do not add, vendor, or load from a CDN another copy of jQuery or jQuery UI. Cacti `develop` ships jQuery 4.x and Cacti 1.2.x ships jQuery 3.x, so write code that runs on both. Avoid the APIs removed in jQuery 4, such as `$.trim()`, `$.isArray()`, `$.isFunction()`, `$.isNumeric()`, `$.type()`, `$.parseJSON()`, and `$.now()`. Use native equivalents instead, such as `String.prototype.trim()`, `Array.isArray()`, `typeof`, `JSON.parse()`, and `Date.now()`.

## Security Standards

### SQL Query Security
**ALWAYS use prepared statements** for database operations - never concatenate user input into SQL:

```php
// CORRECT
db_execute_prepared('DELETE FROM settings WHERE name = ?', array('gpsmap_latutude'));

// WRONG - never do this
db_execute("DELETE FROM settings WHERE name = '$name'");
```

### Input Validation
Use Cacti's built-in input validation for anything derived from request data, and check `api_user_realm_auth()` before rendering map/template pages or actions.

`get_filter_request_var()` (and its `gfrv()` shorthand, where available) called with only the
`$name` argument (no regex/filter as the 2nd/3rd argument) already validates the value as numeric
and returns it as a **string** -- it does not return an int, and it halts execution if the request
value is not numeric. Because of this, do NOT cast its output to `(int)` when the result is only
used for string output (e.g. `print`/`echo`, string concatenation, embedding in HTML/JS); the cast
is redundant. Only cast when the value is genuinely used in an integer/numeric context (e.g.
arithmetic, strict `===` comparisons).

### Google Maps API Key
The API key (`gpsmap_apikey`) is emitted directly into a `<script src=...>` URL in `gpsmap_page_head()`. Always `rawurlencode()` it before interpolating, and never log or echo it elsewhere.

## Database Operations

### Table Creation / Upgrade
Schema is created in `includes/setup/database.php` (`gpsmap_setup_database()`) and upgraded in `gpsmap_upgrade_database()`, version-gated in `gpsmap_check_upgrade()` (`setup.php`) which compares `plugin_gpsmap_version` against the stored `read_config_option()` value.

### Upgrade Handling
```php
function gpsmap_check_upgrade() {
	global $config;

	$info    = plugin_gpsmap_version();
	$current = $info['version'];
	$old     = read_config_option('plugin_gpsmap_version', TRUE);

	if ($current != $old) {
		require_once($config['base_path'] . '/plugins/gpsmap/includes/setup/database.php');
		gpsmap_upgrade_database();
	}
}
```

## Internationalization

ALL user-facing strings MUST use the `__()`/`__esc()` function with the `'gpsmap'` text domain:

```php
print __esc('Configure Maps', 'gpsmap');
```

## Plugin Architecture

### Plugin Hooks
Register all plugin hooks in `plugin_gpsmap_install()` (`setup.php`):

```php
api_plugin_register_hook('gpsmap', 'top_header_tabs',       'gpsmap_show_tab',             'includes/setup/tabs.php');
api_plugin_register_hook('gpsmap', 'top_graph_header_tabs', 'gpsmap_show_tab',             'includes/setup/tabs.php');
api_plugin_register_hook('gpsmap', 'config_arrays',         'gpsmap_config_arrays',        'includes/setup/settings.php');
api_plugin_register_hook('gpsmap', 'config_settings',       'gpsmap_config_settings',      'includes/setup/settings.php');
api_plugin_register_hook('gpsmap', 'draw_navigation_text',  'gpsmap_draw_navigation_text', 'includes/setup/settings.php');
api_plugin_register_hook('gpsmap', 'api_device_save',       'gpsmap_api_device_save',      'includes/setup/settings.php');
api_plugin_register_hook('gpsmap', 'config_form',            'gpsmap_config_form',          'setup.php');

api_plugin_register_hook('gpsmap', 'poller_bottom',          'gpsmap_poller_bottom',        'includes/polling.php');

api_plugin_register_hook('gpsmap', 'page_head',              'gpsmap_page_head',            'setup.php');


api_plugin_register_realm('gpsmap', 'gpstemplates.php,gpstemplates_add.php', __('Configure Maps', 'gpsmap'), 1);
api_plugin_register_realm('gpsmap', 'gpsmap.php,gpsmap_print.php', __('View Maps', 'gpsmap'), 1);
```

Realms are registered by `gpsmap_setup_realms()`, which both install and `gpsmap_upgrade_database()` call. Every web entry point that loads `include/auth.php` must be listed in a realm: Cacti denies any page whose filename is in no realm, even to administrators. When you add a page, add it to the matching realm in `gpsmap_setup_realms()`; keep at least one existing file in the list so Cacti updates the existing realm (and its grants) instead of creating a new one.

### Poller Integration
`gpsmap_poller_bottom()` (`includes/polling.php`) generates `XML/all.xml`, `XML/all.kml`, and `XML/all-top.html` from device latitude/longitude and status; the map page reads these static files instead of querying the database directly.

### Uninstall Policy
`plugin_gpsmap_uninstall()` intentionally leaves tables/settings in place to avoid accidental data loss; do not add destructive `DROP TABLE` calls there without an explicit confirmation step.

## Best Practices

1. **Consistency Over Innovation** - match existing code patterns exactly.
2. **Security First** - prepared statements, realm checks, escaped/encoded API keys.
3. **Cacti Integration** - use Cacti's API functions rather than custom equivalents.
4. **Internationalization** - wrap all user-facing strings with `__()`/`__esc()` and the `gpsmap` domain.
5. **Non-destructive Upgrades** - never drop plugin data on uninstall/upgrade without explicit user confirmation.

## Common Pitfalls to Avoid

```php
// WRONG - concatenated SQL
db_execute("DELETE FROM settings WHERE name = '$name'");

// CORRECT
db_execute_prepared('DELETE FROM settings WHERE name = ?', array($name));

// WRONG - unescaped API key in a URL
print "<script src='...&key=$apiKey'></script>";

// CORRECT
print "<script src='...&key=" . rawurlencode($apiKey) . "'></script>";
```

## Version Control

### Changelog Maintenance
Document all changes in `CHANGELOG.md`.

### Commit Messages
Use descriptive commit messages; reference issue/PR numbers when applicable.

## CI & Dependency Baselines

- Do not commit a `composer.json` or `composer.lock` in this plugin's own repo root — the shared CI workflow installs Pest/dev dependencies into Cacti's own Composer-managed vendor tree (checked out alongside the plugin). Use Cacti's `composer.json`, not a plugin-local one.
- For local PHPStan and PHP-CS-Fixer checks, use Cacti core's configuration and target this plugin's directory. Keep the configuration files in the core checkout.
- Prefer Cacti's `cacti_count()`/`cacti_sizeof()` wrappers over the raw `count()`/`sizeof()` builtins in new or edited code.

## Internationalization (i18n)

- Translatable strings are managed with GNU gettext via `locales/build_gettext.sh`. `locales/po/cacti.pot` is the source template; Weblate owns syncing the per-language `.po`/`.mo` files from it.
- **Never commit the per-language `.po` or compiled `.mo` files** (`locales/po/*.po`, `locales/LC_MESSAGES/*.mo`) in a plugin PR. Weblate is the sole owner of those catalogs, and regenerating them here produces spurious diffs and merge conflicts. `locales/po/cacti.pot` is the ONLY translation artifact a PR may add or modify.
- When a pull request adds or changes a string wrapped in `__()`/`__n()`/`__esc()`/`__x()`/`__xn()`/`__gettext()`, run `locales/build_gettext.sh` before pushing and stage `locales/po/cacti.pot` only. `build_gettext.sh` also rewrites the `.po`/`.mo` files as a side effect — revert those before committing (`git checkout -- locales/po/*.po locales/LC_MESSAGES`), or run only the `xgettext` step that targets `cacti.pot`.

## References

- [Cacti main repo](https://github.com/Cacti/cacti/tree/1.2.x)
- [Cacti Documentation](https://www.github.com/Cacti/documentation)
- `README.md` for feature descriptions
- `CHANGELOG.md` for version history

## Security & Quality Conventions

These conventions apply across the Cacti plugin fleet and should be followed whenever touching
existing code or adding new code, not just in dedicated cleanup passes:

- **No hardcoded third-party hosts.** Never hardcode a third-party IP address, hostname, or URL
  in plugin code (even for tooling/download helpers). Expose it as a plugin setting instead, with
  secure-by-default values (e.g. an SSL-verification setting that defaults to verify-on).
- **Prepared statements over `db_qstr()`.** Build dynamic `WHERE` clauses using the
  `$sql_where`/`$sql_params` prepared-statement pattern, not string concatenation via `db_qstr()`.
- **Use `html_escape_request_var()`.** Prefer it over the `html_escape(get_request_var(...))` call
  chain.
- **Harden `unserialize()`.** Always pass `['allow_classes' => false]` as the second argument.
- **i18n text domain.** Every `__()`/`__esc()` call must include this plugin's text domain as the
  final argument, except when deliberately comparing against a literal, untranslated Cacti-core
  label.
- **File inclusion uses `require`/`require_once`.** Always use `require`/`require_once` (never
  `include`/`include_once`) so a missing dependency fails fast and loudly. This plugin already keeps
  its library/helper code under `includes/` (schema in `includes/setup/database.php`); reference
  plugin files from there.
- **Plugin table-creation API.** Use `api_plugin_db_table_create()`/`api_plugin_db_add_column()`
  (from Cacti core's `lib/plugins.php`) instead of raw `CREATE TABLE`/`ALTER TABLE ... ADD COLUMN`.
  Both are idempotent (safe no-ops when already applied), so the same call can run unconditionally
  from both the install AND upgrade paths.
- **PHPDoc shape.** Every function gets a PHPDoc block: a one-line description, a blank comment
  line, `@param` lines, a blank comment line, then `@return`. Infer parameter/return types from
  actual usage; don't change the function's real type-hints in the same pass (let static analysis
  flag mismatches separately). Skip vendored third-party library files.

## File manifest & upgrade pruning

The plugin ships a root `manifest.json` with three arrays: `tombstones` (files/directories older versions shipped that have since moved or been removed), `expected` (the top-level files and directories that ship today, directories written with a trailing `/`), and `whitelist` (paths holding user data that must never be touched). Keep `expected` current: CI runs `tests/bin/validate-manifest.php`, which fails on any drift between `expected` and the real top-level tree (it ignores `tests/`, `phpunit.xml`, `.git*`, `.md*`, and whitelisted paths). Custom customer CSS/theme files belong in `expected`, and stylesheets live in `css/` (not `themes/`). On upgrade, `gpsmap_prune_files()` deletes the tombstoned paths, the dev-only `tests/` tree, and the `phpunit.xml` test config, leaves `whitelist`, `.git*`, and `.md*` alone, and logs (without removing) any top-level entry the manifest does not account for. As a safety measure it refuses any tombstone that resolves outside the plugin directory (a tampered manifest.json) and logs a warning for any file or directory it cannot remove. When you move or delete a shipped file, add its old path to `tombstones` and update `expected` in the same change.
