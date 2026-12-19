<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * gpsmap_config_settings() registers the Maps settings tab on settings.php
 * only.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../includes/setup/settings.php';
});

beforeEach(function () {
	$this->savedPage     = $GLOBALS['__test_current_page'] ?? null;
	$GLOBALS['tabs']     = [];
	$GLOBALS['settings'] = [];
});

afterEach(function () {
	$GLOBALS['__test_current_page'] = $this->savedPage;
});

it('registers the Maps settings without the unused Geolocation URL', function () {
	$GLOBALS['__test_current_page'] = 'settings.php';

	gpsmap_config_settings();

	expect($GLOBALS['tabs'])->toHaveKey('gpsmap');
	expect($GLOBALS['settings']['gpsmap'])->toHaveKey('gpsmap_terror');
	expect($GLOBALS['settings']['gpsmap'])->not->toHaveKey('gpsmap_geoloc');
});

it('registers nothing on other pages', function () {
	$GLOBALS['__test_current_page'] = 'host.php';

	gpsmap_config_settings();

	expect($GLOBALS['settings'])->toBe([]);
});
