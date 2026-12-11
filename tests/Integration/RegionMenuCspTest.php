<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Regression coverage for the CSP fix in gpsmap_render_region(): the region
 * navigation's "Start Over" and "Print" controls must render as delegated
 * jQuery targets (CSS classes) rather than inline onclick handlers that
 * Cacti's Content-Security-Policy script-src-attr directive blocks.
 *
 * Uses expect() (a real PHPUnit assertion) so the test is not flagged risky
 * and its line coverage of processregion.php is recorded by the gate.
 */

require_once __DIR__ . '/../../setup.php';
require_once __DIR__ . '/../../class/hosts_class.php';
require_once __DIR__ . '/../../includes/polling/functions.php';
require_once __DIR__ . '/../../includes/polling/processregion.php';
require_once __DIR__ . '/../../includes/dns.php';

it('renders the region navigation controls without inline onclick handlers', function () {
	gpsmap_test_use_tmp_root();
	$root = gpsmap_test_tmpdir();

	// An empty estate still publishes the navigation menu, which is enough to
	// exercise the Start Over / Print button markup.
	expect(gpsmap_render_region([[], []], '198.51.100'))->toBeTrue();

	$menu = file_get_contents($root . '/plugins/gpsmap/XML/198.51.100-top.html');

	expect($menu)->toContain('class="gpsmapStartOver"');
	expect($menu)->toContain('class="print gpsmapPrint"');
	expect($menu)->not->toContain('onclick');
});

it('links each device at the deepest region level', function () {
	gpsmap_test_use_tmp_root();
	gpsmap_test_icons(['Green.png', 'Red.png', 'Yellow.png']);
	$root = gpsmap_test_tmpdir();

	$host = new host('5', '10', '1.0', '2.0', '10.1.2.3', 'Device', 'h.example', 0, '99', '3', '1', 'on', 'Green.png', 'Red.png', 'Yellow.png', '0', '360', '1');

	expect(gpsmap_render_region([[], [$host]], '10.1.2'))->toBeTrue();

	$menu = file_get_contents($root . '/plugins/gpsmap/XML/10.1.2-top.html');

	expect($menu)->toContain('graph_view.php?action=preview&reset=1&host_id=5">IP 10.1.2.3</a>');
	expect($menu)->toContain('data-gpsmap-nav="1"');
	expect($menu)->toContain('<span class="gpsmapNavItem" data-host-ids="5" data-nav-address="10.1.2.3">');
});

it('tags each subnet entry with the Devices under it', function () {
	gpsmap_test_use_tmp_root();
	$root = gpsmap_test_tmpdir();

	$a = new host('5', '10', '1.0', '2.0', '10.1.2.3', 'A', 'a', 0, '99', '3', '1', 'on', 'Green.png', 'Red.png', 'Yellow.png', '0', '360', '1');
	$b = new host('6', '10', '1.0', '2.0', '10.1.9.3', 'B', 'b', 0, '99', '3', '1', 'on', 'Green.png', 'Red.png', 'Yellow.png', '0', '360', '1');
	$c = new host('7', '10', '1.0', '2.0', '10.1.2.4', 'C', 'c', 0, '99', '3', '1', 'on', 'Green.png', 'Red.png', 'Yellow.png', '0', '360', '1');

	expect(gpsmap_render_region([[], [$a, $b, $c]], '10.1'))->toBeTrue();

	$menu = file_get_contents($root . '/plugins/gpsmap/XML/10.1-top.html');

	expect($menu)->toMatch('#data-host-ids="5,7"><a href="[^"]*gpsmap\.php\?subnet=10\.1\.2"#');
	expect($menu)->toMatch('#data-host-ids="6"><a href="[^"]*gpsmap\.php\?subnet=10\.1\.9"#');
});

it('tags IPv6 subnet entries with the Devices under them', function () {
	gpsmap_test_use_tmp_root();
	$root = gpsmap_test_tmpdir();

	$a = new host('8', '10', '1.0', '2.0', '2001:db8::1', 'A', 'a', 0, '99', '3', '1', 'on', 'Green.png', 'Red.png', 'Yellow.png', '0', '360', '1');
	$b = new host('9', '10', '1.0', '2.0', '2001:db8::2', 'B', 'b', 0, '99', '3', '1', 'on', 'Green.png', 'Red.png', 'Yellow.png', '0', '360', '1');

	expect(gpsmap_render_region([[], [$a, $b]], 'all'))->toBeTrue();

	expect(file_get_contents($root . '/plugins/gpsmap/XML/all-top.html'))->toContain('data-host-ids="8,9"');

	expect(gpsmap_render_region([[], [$a, $b]], 'v6-48-20010db80000'))->toBeTrue();

	$leaf = file_get_contents($root . '/plugins/gpsmap/XML/v6-48-20010db80000-top.html');

	expect($leaf)->toContain('<span class="gpsmapNavItem" data-host-ids="8" data-nav-address="2001:db8::1">');
	expect($leaf)->toContain('<span class="gpsmapNavItem" data-host-ids="9" data-nav-address="2001:db8::2">');
});

it('keeps an entry for each Device sharing an address', function () {
	gpsmap_test_use_tmp_root();
	$root = gpsmap_test_tmpdir();

	$a = new host('5', '10', '1.0', '2.0', '10.1.2.3', 'A', 'a', 0, '99', '3', '1', 'on', 'Green.png', 'Red.png', 'Yellow.png', '0', '360', '1');
	$b = new host('6', '10', '1.0', '2.0', '10.1.2.3', 'B', 'b', 0, '99', '3', '1', 'on', 'Green.png', 'Red.png', 'Yellow.png', '0', '360', '1');

	expect(gpsmap_render_region([[], [$a, $b]], '10.1.2'))->toBeTrue();

	$menu = file_get_contents($root . '/plugins/gpsmap/XML/10.1.2-top.html');

	expect($menu)->toContain('data-host-ids="5" data-nav-address="10.1.2.3"');
	expect($menu)->toContain('data-host-ids="6" data-nav-address="10.1.2.3"');
	expect(substr_count(gpsmap_filter_navigation($menu, [5 => true, 6 => true]), 'IP 10.1.2.3'))->toBe(1);
	expect(gpsmap_filter_navigation($menu, [6 => true]))->toContain('host_id=6"');
});