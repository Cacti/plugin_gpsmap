<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for the plugin lifecycle contract functions in setup.php
 * that are not already exercised by the isolated-process
 * tests/integration/upgrade_test.php probe: plugin_gpsmap_uninstall(),
 * plugin_gpsmap_check_config(), and plugin_gpsmap_upgrade().
 *
 * Both check_config()/upgrade() delegate to gpsmap_check_upgrade(), so
 * the stored version is set to match the current plugin version here to
 * skip its (already thoroughly tested elsewhere) migration branch and
 * keep these tests focused on the wrapper functions' own contract.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
});

beforeEach(function () {
	// Merge rather than replace: bootstrap-unit.php's settings (e.g. base_url)
	// must survive for later test files sharing this process.
	$GLOBALS['gpsmap_stub_settings']['plugin_gpsmap_version'] = plugin_gpsmap_version()['version'];
	$GLOBALS['__test_current_page'] = 'gpsmap.php';
});

it('performs no work on uninstall without raising an error', function () {
	expect(plugin_gpsmap_uninstall())->toBeNull();
});

it('reports the config as always valid', function () {
	expect(plugin_gpsmap_check_config())->toBeTrue();
});

it('reports that no upgrade is pending', function () {
	expect(plugin_gpsmap_upgrade())->toBeFalse();
});

it('logs a schema failure on install and records no version', function () {
	$saved = $GLOBALS['gpsmap_stub_settings']['plugin_gpsmap_version'];

	$GLOBALS['gpsmap_stub_settings']['plugin_gpsmap_version'] = '';
	$GLOBALS['gpsmap_stub_missing_column']                    = true;
	$GLOBALS['gpsmap_stub_log']                               = [];

	try {
		plugin_gpsmap_install();

		expect(read_config_option('plugin_gpsmap_version'))->toBe('');
		expect(implode("\n", $GLOBALS['gpsmap_stub_log']))->toContain('could not create or verify the required database schema');
	} finally {
		unset($GLOBALS['gpsmap_stub_missing_column']);
		$GLOBALS['gpsmap_stub_settings']['plugin_gpsmap_version'] = $saved;
	}
});