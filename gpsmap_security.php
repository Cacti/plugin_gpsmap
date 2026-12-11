<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2009-2013 Andrew Aloia                                    |
 | Copyright (C) 2014 Wixiweb                                              |
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/* Image types accepted as map icons.  Declared here rather than in setup.php: Cacti only
 * includes setup.php on install, uninstall and config check, so the poller
 * would not have them. */
if (!defined('GPSMAP_ICON_EXTENSIONS')) {
	define('GPSMAP_ICON_EXTENSIONS', ['png', 'jpg', 'jpeg', 'gif']);
}

if (!defined('GPSMAP_ARTIFACT_STEM_PATTERN')) {
	define('GPSMAP_ARTIFACT_STEM_PATTERN', '/^(?:all|[0-9]+(?:\.[0-9]+){0,2}|v6-(?:16-[0-9a-f]{4}|32-[0-9a-f]{8}|48-[0-9a-f]{12}))$/D');
}

if (!defined('GPSMAP_ARTIFACT_SUFFIXES')) {
	define('GPSMAP_ARTIFACT_SUFFIXES', ['.xml', '.kml', '-top.html']);
}

if (!defined('GPSMAP_DNS_REFRESH_TIME_BUDGET')) {
	define('GPSMAP_DNS_REFRESH_TIME_BUDGET', 300.0);
}

/**
 * Validates that a value is safe to use as the version/region "stem"
 * portion of a generated map artifact filename (e.g. 'all', a dotted
 * version number, or an IPv6-derived hex stem), preventing path
 * traversal or injection via a crafted parameter. Called from
 * gpsmap_artifact_filename_is_valid() and
 * gpsmap_artifact_temporary_filename_is_valid() before trusting a
 * filename-derived value.
 *
 * @param string $value The candidate stem value to validate.
 *
 * @return bool True when $value matches the expected stem pattern.
 */
function gpsmap_artifact_parameter_is_valid(string $value): bool {
	return preg_match(GPSMAP_ARTIFACT_STEM_PATTERN, $value) === 1;
}

/**
 * Validates that a filename matches one of this plugin's known generated
 * map artifact patterns (a valid stem followed by a recognized suffix
 * such as '.xml', '.kml', or '-top.html'). Called wherever this plugin
 * serves or deletes a generated map artifact file by name, to guard
 * against path traversal/arbitrary file access.
 *
 * @param string $filename The candidate artifact filename to validate.
 *
 * @return bool True when $filename matches a known artifact pattern.
 */
function gpsmap_artifact_filename_is_valid(string $filename): bool {
	foreach (GPSMAP_ARTIFACT_SUFFIXES as $suffix) {
		if (str_ends_with($filename, $suffix)) {
			return gpsmap_artifact_parameter_is_valid(substr($filename, 0, -strlen($suffix)));
		}
	}

	return false;
}

/**
 * Validates that a filename matches the temporary-file naming convention
 * used while a map artifact is being generated (a valid artifact
 * filename suffixed with a numeric '.N.tmp' PID/uniqueness marker).
 * Called wherever this plugin cleans up or otherwise handles in-progress
 * temporary artifact files, to guard against path traversal/arbitrary
 * file access.
 *
 * @param string $filename The candidate temporary filename to validate.
 *
 * @return bool True when $filename matches the expected temporary-file
 *              pattern.
 */
function gpsmap_artifact_temporary_filename_is_valid(string $filename): bool {
	if (preg_match('/^(.+)\.[1-9][0-9]*\.tmp$/D', $filename, $matches) !== 1) {
		return false;
	}

	return gpsmap_artifact_filename_is_valid($matches[1]);
}

/**
 * Returns the Content-Type gpsmap.php serves a map artifact with. Only
 * the XML and KML documents are served this way; the drill-down menu
 * (-top.html) is only ever included server-side by gpsmap.php.
 *
 * @param string $filename The artifact filename.
 *
 * @return string|null The Content-Type, or null when the file is not a
 *                     servable artifact.
 */
function gpsmap_artifact_content_type(string $filename): ?string {
	if (!gpsmap_artifact_filename_is_valid($filename)) {
		return null;
	}

	if (str_ends_with($filename, '.xml')) {
		return 'text/xml';
	}

	if (str_ends_with($filename, '.kml')) {
		return 'application/vnd.google-earth.kml+xml';
	}

	return null;
}

/**
 * Removes the markers (XML) or Placemarks (KML) of Devices the viewer may
 * not see. The poller writes one document per subnet for every user, so
 * Cacti's device permissions are applied when the document is served. An
 * element without a recognisable Device id is removed too.
 *
 * @param string           $contents The artifact document.
 * @param string           $filename The artifact filename, used to pick
 *                                   the XML or KML element to filter.
 * @param array<int, bool> $allowed  The Device ids the viewer may see,
 *                                   as keys.
 *
 * @return string|null The filtered document, or null when it could not
 *                     be parsed.
 */
function gpsmap_filter_artifact(string $contents, string $filename, array $allowed): ?string {
	$doc = new DOMDocument();

	if ($contents === '') {
		return null;
	}

	$internal = libxml_use_internal_errors(true);
	$loaded   = $doc->loadXML($contents, LIBXML_NONET);
	libxml_clear_errors();
	libxml_use_internal_errors($internal);

	if (!$loaded) {
		return null;
	}

	if (str_ends_with($filename, '.kml')) {
		$tag     = 'Placemark';
		$pattern = '/^host-([0-9]+)$/D';
	} else {
		$tag     = 'marker';
		$pattern = '/^([0-9]+)$/D';
	}

	/* Copied first: removing nodes from a live NodeList skips siblings. */
	foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $node) {
		if (preg_match($pattern, $node->getAttribute('id'), $matches) !== 1 || !isset($allowed[(int) $matches[1]])) {
			$node->parentNode->removeChild($node);
		}
	}

	$xml = $doc->saveXML();

	return $xml === false ? null : $xml;
}

/**
 * Returns the ids of the Devices the current user may see, using Cacti's
 * device permissions. Called from gpsmap_send_artifact().
 *
 * @return array<int, bool> The allowed Device ids, as keys.
 */
function gpsmap_allowed_device_ids(): array {
	/* -1 skips get_allowed_devices()'s row count, which this does not need. */
	$total   = -1;
	$allowed = [];

	foreach (get_allowed_devices('', '', '', $total) as $device) {
		$allowed[(int) $device['id']] = true;
	}

	return $allowed;
}

/**
 * Sends a generated map artifact to an authenticated viewer. The XML
 * directory is not meant to be reachable directly (see XML/.htaccess);
 * gpsmap.php, which is in the View Maps realm, calls this for its
 * 'artifact' action and the map fetches its markers through it.
 *
 * @param string $filename The requested artifact filename.
 *
 * @return void Sends the headers and document, or a 404 status.
 *
 * @global array $config Cacti global configuration array; used to locate
 *                        the plugin's XML directory.
 */
function gpsmap_send_artifact(string $filename): void {
	global $config;

	$type      = gpsmap_artifact_content_type($filename);
	$directory = realpath($config['base_path'] . '/plugins/gpsmap/XML');

	/* $filename already matched the artifact pattern; basename() and the
	 * realpath() containment check keep the read inside XML/ regardless. */
	$path = $directory === false ? false : realpath($directory . '/' . basename($filename));
	$body = ($type !== null && $path !== false && dirname($path) === $directory && is_file($path)) ? file_get_contents($path) : false;
	$body = is_string($body) ? gpsmap_filter_artifact($body, $filename, gpsmap_allowed_device_ids()) : null;

	if ($body === null) {
		http_response_code(404);

		return;
	}

	header('Content-Type: ' . $type . '; charset=UTF-8');
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: no-cache, no-store, must-revalidate');

	if (str_ends_with($filename, '.kml')) {
		header('Content-Disposition: attachment; filename="' . $filename . '"');
	}

	print $body;
}

/**
 * Removes drill-down menu entries that lead only to Devices the viewer may
 * not see. The poller writes one menu per subnet for every user and tags
 * each entry with its Device ids (gpsmap_nav_item()). A menu without the
 * data-gpsmap-nav marker, written by 2.x before the next poll, keeps only
 * its Start Over and Print buttons. Any link outside a tagged entry is
 * removed too.
 *
 * @param string           $html    The menu markup from a -top.html file.
 * @param array<int, bool> $allowed The Device ids the viewer may see, as
 *                                  keys.
 *
 * @return string The filtered menu, or '' when it could not be parsed.
 */
function gpsmap_filter_navigation(string $html, array $allowed): string {
	if ($html === '') {
		return '';
	}

	$doc      = new DOMDocument();
	$internal = libxml_use_internal_errors(true);
	$loaded   = $doc->loadHTML('<?xml encoding="UTF-8"?><div>' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
	libxml_clear_errors();
	libxml_use_internal_errors($internal);

	$xpath = new DOMXPath($doc);
	$menu  = $loaded ? $xpath->query('//div[@id="gpstopmenu"]')->item(0) : null;

	if (!$menu instanceof DOMElement) {
		return '';
	}

	$tagged    = $menu->getAttribute('data-gpsmap-nav') === '1';
	$addresses = [];

	foreach (iterator_to_array($xpath->query('.//span[@class="gpsmapNavItem"]', $menu)) as $item) {
		$visible = false;

		foreach (explode(',', $item->getAttribute('data-host-ids')) as $id) {
			if (ctype_digit($id) && isset($allowed[(int) $id])) {
				$visible = true;

				break;
			}
		}

		/* Devices sharing an address have one entry each; keep the first the
		 * viewer may see. */
		$address = $item->getAttribute('data-nav-address');

		if ($visible && $address !== '') {
			$visible             = !isset($addresses[$address]);
			$addresses[$address] = true;
		}

		if (!$tagged || !$visible) {
			$item->parentNode->removeChild($item);

			continue;
		}

		/* The Device ids are for this filter only; they would name Devices the
		 * viewer may not see. */
		$item->removeAttribute('data-host-ids');
		$item->removeAttribute('data-nav-address');
	}

	foreach (iterator_to_array($xpath->query('.//a[not(ancestor::span[@class="gpsmapNavItem"])]', $menu)) as $link) {
		$link->parentNode->removeChild($link);
	}

	$out = $doc->saveHTML($menu);

	return $out === false ? '' : $out;
}

/**
 * Extracts the set of Map Template ids selected via 'chk_<id>' checkbox
 * fields in a submitted bulk-action form, validating that each suffix is
 * a positive integer before including it. Called from gpstemplates.php's
 * bulk-actions handler before applying an action to the selected
 * templates.
 *
 * @param array $request The submitted request array (e.g. $_POST) to
 *                       scan for 'chk_<id>' keys.
 *
 * @return list<int> The validated list of selected template ids.
 */
function gpsmap_template_ids_from_request(array $request): array {
	$ids = [];

	foreach (array_keys($request) as $key) {
		if (!is_string($key) || !str_starts_with($key, 'chk_')) {
			continue;
		}

		$suffix = substr($key, 4);

		if ($suffix === '' || !ctype_digit($suffix) || (int) $suffix < 1) {
			continue;
		}

		$ids[(int) $suffix] = true;
	}

	return array_keys($ids);
}

/**
 * Derives a safe JavaScript-identifier/KML-Style-id base name from an
 * icon's filename, since an icon's base name is emitted as a JavaScript
 * assignment target (gpsmap.Green = {...}) and as a KML Style id, so it
 * has to be a bare identifier. Returns null for anything else; callers
 * skip those files rather than emitting a name that would break the
 * surrounding script. 'ap.v2.png' and 'my-icon.png' are the common
 * cases. Called from getIcons() while building the list of usable map
 * icons, and from the KML/icon generation code that emits each icon's
 * JavaScript/Style definition.
 *
 * @param string $filename The icon's filename.
 *
 * @return string|null The safe bare identifier (filename without
 *                     extension), or null when the base name isn't a
 *                     valid identifier.
 */
function gpsmap_icon_identifier(string $filename): ?string {
	$base = pathinfo($filename, PATHINFO_FILENAME);

	return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $base) ? $base : null;
}

/**
 * Normalizes a submitted icon filename to a known-safe value, falling
 * back to a default icon when the value is missing, empty, or not
 * present in the list of currently available icons. Called wherever a
 * host/template's icon selection is saved or rendered, to guard against
 * an attacker-supplied icon name that doesn't correspond to a real file.
 *
 * @param mixed  $value      The submitted/stored icon filename to
 *                           normalize.
 * @param array  $icon_array The map of currently available icon
 *                           filenames (as returned by getIcons()).
 * @param string $default    The icon filename to fall back to; defaults
 *                           to 'Green.png'.
 *
 * @return string The normalized icon filename.
 */
function gpsmap_normalize_icon_name($value, $icon_array, $default = 'Green.png') {
	if (!is_string($value) || $value === '') {
		return $default;
	}

	if (!isset($icon_array[$value])) {
		return $default;
	}

	return $value;
}

/**
 * Scans this plugin's icons directory and returns the map icons that can
 * actually be rendered (recognized image extension, and a filename that
 * yields a valid JavaScript/KML identifier via gpsmap_icon_identifier()).
 * Called from gpstemplates.php and the host/template edit forms to
 * populate icon-selection dropdowns.
 *
 * @return array Map of icon filename to itself, for every usable icon
 *               file found.
 *
 * @global array $config Cacti global configuration array; used to
 *                        resolve the icons directory, built from
 *                        base_path so poller and CLI callers resolve it
 *                        too (only web entry points chdir() to the Cacti
 *                        root).
 */
function getIcons() {
	$iconArray = [];
	global $config;

	/* Built from base_path so poller and CLI callers resolve it too; only web
	 * entry points chdir() to the Cacti root. */
	$dir = $config['base_path'] . '/plugins/gpsmap/images/icons';

	/* Suppressed rather than warned: this runs on the Map Templates page, and a
	 * missing icon folder should not print a PHP warning into the form. */
	$icons = @opendir($dir);

	if ($icons === false) {
		cacti_log('WARNING: gpsmap could not open icon directory ' . $dir, false, 'GPSMAP');

		return $iconArray;
	}

	while (false !== ($icon = readdir($icons))) {
		if (!is_file($dir . '/' . $icon)) {
			continue;
		}

		/* Offer only names the map can actually render.  icons.php emits each
		 * base name as a JavaScript identifier, so a file this rule rejects
		 * would appear in the dropdown, save cleanly, and then silently fail
		 * to draw. */
		if (!in_array(strtolower(pathinfo($icon, PATHINFO_EXTENSION)), GPSMAP_ICON_EXTENSIONS, true)) {
			continue;
		}

		if (gpsmap_icon_identifier($icon) === null) {
			continue;
		}

		$iconArray[$icon] = $icon;
	}

	closedir($icons);

	return $iconArray;
}
