## Changelog

--- 3.0 ---

* security: Build the map's marker popups from text nodes instead of concatenated HTML, so a Device description, hostname or template name, including one set by Automation from SNMP, can no longer run script in a map viewer's browser
* security: Serve the map's XML and KML through `gpsmap.php?action=artifact`, which requires the View Maps realm and removes Devices outside the viewer's Device permissions, remove drill-down menu entries that lead only to such Devices, and deny direct access to `XML/` with a shipped `.htaccess`; see the README for the equivalent nginx rule
* security: Load the Cacti authentication bootstrap in the print and tower selection pages, which were reachable without a session (GHSA-598f-p2mf-m633)
* security: Remove the unused OpenLayers code that loaded scripts from the compromised `cdn.polyfill.io` and the retired `cdn.rawgit.com`
* security: Validate the `subnet` parameter before building an artifact path, preventing path traversal, JSON-encode the settings embedded in the map page's JavaScript, and URL-encode the Google Maps API key
* security: Require POST, and so Cacti's CSRF token, to save a Map Template
* security: HTML-escape the Device name, availability and address in KML Placemark descriptions, which Google Earth renders as HTML
* security: Load the Google Maps API and the plugin's map scripts on the map page only instead of on every Cacti page; the map page reloads itself in full when Cacti opens it with AJAX
* security: Add a version-safe CSP nonce (`plugin_gpsmap_csp_nonce()`) to every inline `<script>` tag, route the plugin's own external JavaScript through Cacti's `get_md5_include_js()` helper, and nonce the Google Maps API tag, so pages stay compatible with Cacti's Content-Security-Policy nonce enforcement while falling back cleanly on older Cacti releases that lack the `CactiSecureHeaders` class
* security: Move the map region navigation's 'Start Over' and 'Print' buttons from inline `onclick` handlers to delegated jQuery bindings in `js/GPSMaps.js` (via `gpsmapStartOver`/`gpsmapPrint` classes) so the map no longer trips Cacti's Content-Security-Policy script-src-attr directive
* issue#6, issue#104, issue#107, issue#109, issue#110: Refactor the poller for single-load dual-stack maps, asynchronous last-known-good DNS, thold-aware markers, and safe artifact pruning
* issue#19: Encode XML with `htmlspecialchars()` instead of a double-encoding substitution chain, rename `calcMeters()` to `calcKm()` with a deprecated alias, migrate the misspelled `gpsmap_latutude` setting to `gpsmap_latitude`, and stop reading SNMP credentials from the `host` table on every poller cycle
* issue#25: Validate the Device form's latitude, longitude, start and stop degrees, radius and group ID, and leave a value that fails validation out of the save so the stored value is kept instead of being saved as 0; Device saves that do not come from the Device form (CLI, Automation) no longer overwrite stored coordinates
* issue#105: Scale the Tab Radius east-west window by latitude so nearby markers combine over the same ground distance everywhere, and describe the setting's unit
* issue#148: Calculate coverage distances correctly across the antimeridian
* issue#154: Scan nested plugin PHP directories recursively in `locales/build_gettext.sh` and `tests/bin/check-i18n-pot.php` instead of stopping at `-maxdepth 2`, regenerate `locales/po/cacti.pot` to include the 38 previously omitted strings from `includes/setup/settings.php` and `includes/polling/processregion.php`, pass the `'gpsmap'` text domain to the `'IP %s'` string in `includes/polling/processregion.php`, and remove orphan `locales/LC_MESSAGES/ka.mo`
* issue: Rename `print.php` to `gpsmap_print.php` and register it in the View Maps realm; the authentication added for GHSA-598f-p2mf-m633 left the page in no realm, so Cacti denied the Print button to every user. Realms are now re-registered and read back on upgrade, keeping existing user and group grants; if a realm was not stored, install and upgrade leave the version unrecorded so the upgrade is retried
* issue: Make Display Disabled Devices take effect, and stop a short write from publishing a truncated map artifact
* issue: Correct the database include path in `gpsmap_check_upgrade()`
* issue: Stop the browser caching the map page and icons
* issue: Remove the unused Geolocation URL setting, which defaulted to a plain-HTTP third-party service, and its stored value
* issue: PHPStan level 8 typing pass - hardened parse_ini_file()/db_fetch_row_prepared() result narrowing across 3 unguarded plugin_gpsmap_version() callers, fixed html_start_box()/hex2bin() type mismatches
* issue: Use PHP 8.0 and 8.2 idioms, with the library and poller code under test
* issue: Switch every file inclusion from include/include_once to require/require_once for fail-fast consistency
* issue: Fix the inverted Hindi plural formula in the hi-IN catalog
* issue: Rewrite the README around installation, configuration and troubleshooting, document the Content Security Policy settings the map requires, and align it with the source and published releases
* issue: Run the CI poller with the shared runner group, batch permission changes, and fail the log check when the Cacti log is missing or unreadable
* issue: Measure CI coverage with xdebug instead of pcov, enforce patch coverage of changed lines, and remove the inert COMPOSER_ROOT_VERSION env from the Pest step
* issue: Pin the CI database image and shared test dependencies, disable persisted checkout credentials, limit workflow permissions and runtime, and test PHP 8.5 and 8.6
* issue: Gate `cacti.pot` updates on a pull request's i18n changes instead of regenerating it, and validate translations and the POT file in CI
* issue#183: Remove the coverage areas of the previous refresh before the map draws them again, so they no longer pile up and turn opaque, and the area of a moved or removed Access Point goes away
* feature: Raise the minimum Cacti version from 1.1.17 to 1.2.29
* feature: Add a root `manifest.json` and an upgrade-time file prune that removes moved or deleted files (such as the old `print.php`) and dev-only bundled files on a version change, refuses any path resolving outside the plugin directory, and logs anything it cannot remove
* feature: Add Bosnian (bs-BA), Croatian (hr-HR), Serbian (sr-RS), Ukrainian (uk-UA) and 15 African language catalogs matching Cacti core
--- 2.1 ---

* issue: Add gpsmap_templates table index to be unique by device template
* issue: Remove some Google Maps API deprecation warnings
* feature: Remove some legacy imagery in the map view for 'print' and 'start
  over'
* feature: Allow Icons in Map Templates to be shown as Icons when editing
* feature: Make the Map Templates interface follow Cacti UI standards

--- 2.0 ---

* First attempt at Cacti 1.x framework

--- 1.8 ---

* All Google Maps API
* 2 components are replaced with the ones from version 3
* GDownloadUrl is replaced with a custom function
* GXml.parse is replaced with a custom function
* Replacement of GMarker.openInfoWindowTabsHtml with the InfoBubble library made
  by Luke Mahe :

  [infobubble](http://google-maps-utility-library-v3.googlecode.com/svn/trunk/infobubble/)

* Google Maps API key is no longer required, GPSMap setting panel has been
  updated in consequence
* Almost all of the JavaScript code is moved in the /js/GPSMaps.js file
* A JavaScript namespace "gpsmap" is created in order to avoid global variables
  and conflict with others libraries
* GPL license version 2 is added to the files structure
* A GPL license summary is added in each source code file

--- 1.7 ---

* Redesigned how XML and KML files are created.
* Files are created on poller hit
* Created both KML and XML files for each level.
* Monitor certain levels of subnets by picking appropriate file. Useful for NOC
  who only needs supervision of certain subnet
* Overlay is computed each cycle, toggle is in the settings
* Error checking for correct GPS coordinates entry, coordinate will default to
  0.0000 if error is found SQL does some checking, ran against regex to be sure
* Lots of redundant code from 1.63 has been removed.
* Direct links to XML and KML have been added next to the subnet

--- 1.63 ---

* Emergency update.
* Fixed relying on Google for icon files.
* All icons are contained within the images\icons folder
* Made coverage overlays the last part to be rendered.
* Fixed bug where coverage overlays would eat up RAM by causing a invalid for loop.

--- 1.62 ---

* Changed the processing of points.
* Reduced some DB queries by half.
* Thanks to Nate for the tabs:
  [Google Maps API Forum Link](http://groups.google.com/group/Google-Maps-API/browse_thread/thread/b023708935be9392/ae9ca67ef4e8b136%3Fshow_docid=ae9ca67ef4e8b136)
* Nodes close to each other are grouped into tabs. There is a threshold setting for this.
* One bud is that the nodes put into the tabs are not removed form the map.
* In Map template creator. You can now edit the templates.
* Allowed for Multiple host types to be designated as APs
* Hides AP options when not applicable to the device.
* Customizable refresh interval
* Can define a group for each device. All devices by default are in group 0.
* Can set the angle of the overlay to have a directed overlay map
* Automatic Overlays will only use the devices in their group to determine distance.
* If you don't want automatic radius distance, you can directly control the
  radius of the overlay around a single AP
* Changed several DB Columns to Decimal instead of Float for greater precision
* Thanks to Niobe, the annoying bug that dealt with the GPSMaps tab not turning
  read has been fixed.
* Map is now almost full screen due to fix.
* The 1.6 code base in general has been rewritten and sorted out to provide
  easier following of execution path.
* Version 1.62 is more PIA standards compliant! This means if you uninstall the
  plugin IT WILL REMOVE YOUR GPS DATA.
* Always backup your database before installing or removing this plugin!
* Sorry for the long wait!

--- 1.51 ---

* Minor bug fixes, there was one leftover <php= VAR ?> left around
* some small tweaks to the KMLcreation file to prevent errors on 0 indexes.
* small fix to remove some pulled settings.

--- 1.5 ---

* Yeah... forgot to update the ChangeLog for all of the changes. So v1.5 because
  it is a major update
* Weather has been disabled. Some code is still left in there for the prying people
* KML exporting is fully supported
* Templates for up/down/recover have been set
* GPS maps outputs the templates and set colors and images accordingly.
* I haven't fully fixed the setup database script yet, so...there will need some work
* Added a few parameters to the host class to accommodate the changes
* So long as original server accepts connections Google earth should get custom images.
* Still small bug with the console always being red
* Removed the custom hosts file, it is no longer needed.
* Several new files, to accommodate GUI updates
* A big thanks to the thold plugin for helping me out.

--- 1.41 ---

* Added the UP/Down/Recovery viewing. Hosts change color based on status. Colors
  correspond to cacti designated colors.
* Added the ability to display disabled hosts. These will show up as BLACK
  markers to ensure that a difference can be seen.
* Added a preliminary test for overlaying current radar information. Take a look
  at the Weather.php file for more info.
* Modified the navigation to allow for mouse wheel usage.

--- 1.4 ---

* Complete overhaul of the Host/Tower management. Moved over to an object
  oriented design that effectively reduced the amount of database calls at
  minimum of half. This should speed up the displaying of the map. * The top
  grey bar now dynamically sizes to the height of the text.
* The final IP analysis area displays all IP address for that range, this links
  to that hosts graphs. This can make a problem of having multiple rows of grey
  bars with IP addresses. Looking for solutions.
* A maximum of 6 IP address will be stacked before moving onto the next column.
* In the GPSMap settings, I have made simpler the setup of the tower Host ID.
  Just select the template that is being used by your towers/APs.
* New Towers Only mode selectable in the settings, guess what it does? Thats
  right, displays on the towers. It can also display coverage maps
* Added a print button. DOES NOT PRINT OVERLAY. Takes a little bit of guess work
  to get a pic of what you want, but at least it works.
* Made map navigation to a full nav bar. It got annoying just using the (+) and (-) buttons.

--- 1.37 ---

* Fixed bug that would have multiple overlays for one tower, each overlay being
  a different size.
* Fixed bug that would keep towers from overlaying proper distance.
* Fixed When multiple points were on the same IP range they could potentially
  have a circle drawn about them, if conditions were right.
* Added multiple AP Overlay mode. This is to allow multiple overlays per IP
  range. By default it only allows one overlay per IP range. (IP range is
  defined as the 192.168.XXX.YYY Where XXX differs between ranges)
* Added link to the host graphs from the icon pop-up.
* Will only display ENABLED hosts. Will add the option later to display all hosts.

--- 1.36 ---

* Fixed bug that mistakenly displayed incorrect towers and nodes when in regular mode.
* Fixed bug that displayed all towers no matter what IP range settings when in
  coverage mode.
* Changed the way the IP Region adds to an array. This is to make it a dynamic
  array and decrease wasted space.

--- 1.35 ---

* Increased float range in database for increased accuracy. Up to 13 characters
  for Lat/Long now
* removed the integer conversions in code to increase accuracy
* Added customizable options in the settings.

--- 1.34 ---

* Allowed for towers in the same IP range to graph a circle. This might not be
  the best way to approach this issue. But seeing that there is no way to get
  actual connected subscribers, IP range is the only way to do this.

--- 1.33 ---

* Found some math errors and corrected
* First dynamic plotting of overlay done.
* Modified the coverage XML to make each tower an object and treat them as such.
* (speculation on the use of objects for the IP analysis)

--- 1.32 ---

* Made for the addition of static circles on simple points based on lat/long
* Started work on how to get distance from tower bases.
* most of the PHP for the coverage XML has been written

--- 1.31 ---

* A lot of changes in preparation for the addition of circle overlays for coverage.
* Created a base to work from

--- 1.3 ----

* Implemented PIA 2.x standards
* Fixed partially, Bug when performing an IP analysis and no IP address is
  specified in hostname area. Currently it will not display those devices.
* Fixed some minor inconsistencies involving the XML output to Google maps.
* Ensured that install/uninstall works and removed database columns

--- 1.2 ---

* Allowed ways for users to add custom GPS types (non-GUI)
* set width to be a permanent 100% (still have not fixed height)
* In settings changed tab name to GPS Map
* Added a lot of in-code commenting.

--- 1.11 ---

* Cleaned up code for the IP tracking
* Added multiple colors for points based on type of device(currently only hard coded)
* Added information when point is clicked

--- 1.1 ---

* added preliminary IP range tracking
* cleaned up some of the code for settings and such

--- 1.02 ---

* few optimization's and less DB calls

--- 1.01 ---

* Ability to set parameters for map

--- 1.0 ---

* Initial Release
* Display map with hard coded static parameters.
* Enter Hosts Lat & Long in host settings

-----------------------------------------------
Copyright (c) 2004-2026 - The Cacti Group, Inc.
