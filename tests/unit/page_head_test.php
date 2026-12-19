<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for gpsmap_page_head() in setup.php.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
});

beforeEach(function () {
	// Save/restore rather than leave cleared: bootstrap-unit.php's settings
	// (e.g. base_url) must survive for later test files sharing this process.
	$this->savedGpsmapStubSettings = $GLOBALS['gpsmap_stub_settings'];
	$this->savedCurrentPage        = $GLOBALS['__test_current_page'] ?? null;
	$GLOBALS['gpsmap_stub_settings'] = array();
	$GLOBALS['__test_current_page']  = 'gpsmap.php';
});

afterEach(function () {
	$GLOBALS['gpsmap_stub_settings'] = $this->savedGpsmapStubSettings;
	$GLOBALS['__test_current_page']  = $this->savedCurrentPage;
});

it('loads no script on pages other than the map', function () {
	foreach (['host.php', 'settings.php', 'gpstemplates.php'] as $page) {
		$GLOBALS['__test_current_page'] = $page;

		ob_start();
		gpsmap_page_head();

		expect(ob_get_clean())->toBe('');
	}
});

it('omits the Google Maps API key when none is configured', function () {
	ob_start();
	gpsmap_page_head();
	$output = ob_get_clean();

	expect($output)->toContain('window.gpsmapHeadLoaded = true;');
	expect($output)->toContain('maps.googleapis.com/maps/api/js?libraries=geometry');
	expect($output)->not->toContain('key=');
	expect($output)->toContain('GPSMaps.js');
	expect($output)->toContain('infobubble.js');
});

it('includes the configured Google Maps API key, URL-encoded', function () {
	$GLOBALS['gpsmap_stub_settings']['gpsmap_apikey'] = 'my key/value';

	ob_start();
	gpsmap_page_head();
	$output = ob_get_clean();

	expect($output)->toContain('key=' . rawurlencode('my key/value') . '&amp;libraries=geometry');
});
