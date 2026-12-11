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

if (!function_exists('api_plugin_register_realm')) {
	function api_plugin_register_realm($plugin, $file, $display, $admin = true) {
		$GLOBALS['gpsmap_stub_realms'][] = ['plugin' => $plugin, 'file' => $file, 'display' => $display];
	}
}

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
	if (!function_exists('api_plugin_register_hook')) {
		function api_plugin_register_hook(...$args) {
		}
	}

	$GLOBALS['gpsmap_stub_realms'] = [];
	plugin_gpsmap_install();

	expect(array_column($GLOBALS['gpsmap_stub_realms'], 'file'))->toContain('gpsmap.php,gpsmap_print.php');
});