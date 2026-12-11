<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Cacti denies any page whose filename is in no realm, even to
 * administrators, so every root-level page that loads include/auth.php
 * has to be registered by gpsmap_setup_realms().
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
});

it('registers every authenticated page in a realm', function () {
	$GLOBALS['gpsmap_stub_realms'] = [];
	gpsmap_setup_realms();

	$registered = [];

	foreach ($GLOBALS['gpsmap_stub_realms'] as $realm) {
		expect($realm['plugin'])->toBe('gpsmap');
		$registered = array_merge($registered, explode(',', $realm['file']));
	}

	$pages = [];

	foreach (glob(__DIR__ . '/../../*.php') as $file) {
		if (preg_match('#require(_once)?\s*\(\s*[\'"]\./include/auth\.php#', (string) file_get_contents($file))) {
			$pages[] = basename($file);
		}
	}

	expect($pages)->toContain('gpsmap_print.php');

	foreach ($pages as $page) {
		expect($registered)->toContain($page);
	}
});

it('keeps an existing file in each realm so upgrades update it in place', function () {
	$GLOBALS['gpsmap_stub_realms'] = [];
	gpsmap_setup_realms();

	$files = array_column($GLOBALS['gpsmap_stub_realms'], 'file');

	expect($files)->toBe(['gpstemplates.php,gpstemplates_add.php', 'gpsmap.php,gpsmap_print.php']);
});

it('registers the realms on install', function () {
	$GLOBALS['gpsmap_stub_realms'] = [];
	plugin_gpsmap_install();

	expect(array_column($GLOBALS['gpsmap_stub_realms'], 'file'))->toContain('gpsmap.php,gpsmap_print.php');
});

it('leaves the version unrecorded when install could not store the realms', function () {
	$saved = $GLOBALS['gpsmap_stub_settings']['plugin_gpsmap_version'] ?? null;

	$GLOBALS['gpsmap_stub_settings']['plugin_gpsmap_version'] = '';
	$GLOBALS['gpsmap_stub_realms']                            = [];
	$GLOBALS['gpsmap_stub_realm_store_fails']                 = true;

	try {
		plugin_gpsmap_install();
		expect(read_config_option('plugin_gpsmap_version'))->toBe('');
	} finally {
		unset($GLOBALS['gpsmap_stub_realm_store_fails']);
		$GLOBALS['gpsmap_stub_settings']['plugin_gpsmap_version'] = $saved;
	}
});

it('reports a realm registration that stored nothing', function () {
	$GLOBALS['gpsmap_stub_realms']            = [];
	$GLOBALS['gpsmap_stub_realm_store_fails'] = true;

	try {
		expect(gpsmap_setup_realms())->toBeFalse();
	} finally {
		unset($GLOBALS['gpsmap_stub_realm_store_fails']);
	}

	expect(gpsmap_setup_realms())->toBeTrue();
});