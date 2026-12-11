<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Map artifacts are served through gpsmap.php, which only serves the XML
 * and KML documents and removes the Devices the viewer may not see.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../gpsmap_security.php';
	require_once __DIR__ . '/../../includes/polling/functions.php';
});

describe('gpsmap_artifact_content_type', function () {
	it('serves only the XML and KML documents', function () {
		expect(gpsmap_artifact_content_type('all.xml'))->toBe('text/xml');
		expect(gpsmap_artifact_content_type('10.1.2.kml'))->toBe('application/vnd.google-earth.kml+xml');
		expect(gpsmap_artifact_content_type('all-top.html'))->toBeNull();
		expect(gpsmap_artifact_content_type('../../include/config.php.xml'))->toBeNull();
		expect(gpsmap_artifact_content_type('index.php'))->toBeNull();
	});
});

describe('gpsmap_filter_artifact', function () {
	it('removes markers for Devices the viewer may not see', function () {
		$xml = '<?xml version="1.0"?><markers>'
			. '<marker id="1" name="a" /><marker id="2" name="b" /><marker id="3" name="c" /><marker name="no-id" />'
			. '</markers>';

		$out = gpsmap_filter_artifact($xml, 'all.xml', [1 => true, 3 => true]);

		expect($out)->toContain('id="1"');
		expect($out)->toContain('id="3"');
		expect($out)->not->toContain('id="2"');
		expect($out)->not->toContain('no-id');
	});

	it('removes Placemarks for Devices the viewer may not see', function () {
		$kml = '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document>'
			. '<Placemark id="host-1"><name>a</name></Placemark>'
			. '<Placemark id="host-2"><name>b</name></Placemark>'
			. '<Placemark><name>c</name></Placemark>'
			. '</Document></kml>';

		$out = gpsmap_filter_artifact($kml, 'all.kml', [1 => true]);

		expect($out)->toContain('<name>a</name>');
		expect($out)->not->toContain('<name>b</name>');
		expect($out)->not->toContain('<name>c</name>');
	});

	it('refuses a document that does not parse', function () {
		expect(gpsmap_filter_artifact('', 'all.xml', [1 => true]))->toBeNull();
		expect(gpsmap_filter_artifact('<markers>', 'all.xml', [1 => true]))->toBeNull();
	});
});

describe('KML Placemarks', function () {
	it('tags each Placemark with its Device id', function () {
		expect(gpsmap_kml_placemark_open('42'))->toBe('<Placemark id="host-42">');
		expect(gpsmap_kml_placemark_open('42" onload="x'))->toBe('<Placemark id="host-42">');
	});

	it('escapes the description so Google Earth shows markup as text', function () {
		$description = gpsmap_kml_description('<img src=x onerror=alert(1)>', '2', 'a&b');

		expect($description)->toContain('&amp;lt;img src=x onerror=alert(1)&amp;gt;');
		expect($description)->toContain('Address: a&amp;amp;b');
		expect($description)->not->toContain('<img');
	});
});

describe('gpsmap_send_artifact', function () {
	beforeEach(function () {
		$this->savedBasePath = $GLOBALS['config']['base_path'];
		gpsmap_test_use_tmp_root();

		$xml = $GLOBALS['config']['base_path'] . '/plugins/gpsmap/XML/';
		file_put_contents($xml . 'all.xml', '<?xml version="1.0"?><markers><marker id="1" /><marker id="2" /></markers>');
		file_put_contents($xml . 'all.kml', '<?xml version="1.0"?><kml><Document><Placemark id="host-2"><name>b</name></Placemark></Document></kml>');
	});

	afterEach(function () {
		$GLOBALS['config']['base_path'] = $this->savedBasePath;
	});

	$send = static function (string $filename): string {
		ob_start();
		gpsmap_send_artifact($filename);

		return (string) ob_get_clean();
	};

	it('sends only the Devices the viewer may see', function () use ($send) {
		$out = $send('all.xml');

		expect($out)->toContain('id="1"');
		expect($out)->not->toContain('id="2"');
	});

	it('sends a KML download filtered the same way', function () use ($send) {
		$out = $send('all.kml');

		expect($out)->toContain('<Document');
		expect($out)->not->toContain('host-2');
	});

	it('sends nothing for a missing or invalid artifact', function () use ($send) {
		expect($send('10.9.xml'))->toBe('');
		expect($send('all-top.html'))->toBe('');
		expect($send('../../../include/config.php'))->toBe('');
	});
});

it('rebuilds preserved Placemarks with their Device id and an escaped description', function () {
	$saved = $GLOBALS['config']['base_path'];
	gpsmap_test_use_tmp_root();

	file_put_contents(gpsmap_xml_path('all', 'xml'),
		'<markers><marker gpsmapPreservedAt="1" id="5" name="&lt;b&gt;x" address="a" availability="2" lat="1" lng="2" /></markers>');

	$kml = gpsmap_preserved_kml_placemarks('all');

	$GLOBALS['config']['base_path'] = $saved;

	expect($kml)->toContain('<Placemark id="host-5">');
	expect($kml)->toContain('<description>&amp;lt;b&amp;gt;x');
});

describe('gpsmap_filter_navigation', function () {
	$menu = '<div id="gpstopmenu" data-gpsmap-nav="1"><div id="gpsnav"><input type="button" class="gpsmapStartOver" value="Start Over" /></div>'
		. '<div id="iplevels"><span class="gpsmapNavItem" data-host-ids="1"><a href="graph_view.php?host_id=1">IP 10.0.0.1</a><br/></span>'
		. '<span class="gpsmapNavItem" data-host-ids="2,3"><a href="gpsmap.php?subnet=10.9">IP 10.9 é</a><br/></span>'
		. '<span class="gpsmapNavItem" data-host-ids=""><a href="gpsmap.php?subnet=10.8">IP 10.8</a></span>'
		. '<a href="gpsmap.php?subnet=10.7">stray</a></div></div>';

	it('keeps only entries that lead to a Device the viewer may see', function () use ($menu) {
		$out = gpsmap_filter_navigation($menu, [1 => true]);

		expect($out)->toContain('IP 10.0.0.1');
		expect($out)->toContain('gpsmapStartOver');
		expect($out)->not->toContain('10.9');
		expect($out)->not->toContain('10.8');
		expect($out)->not->toContain('stray');

		expect(gpsmap_filter_navigation($menu, [3 => true]))->toContain('IP 10.9 é');
		expect($out)->not->toContain('data-host-ids');
	});

	it('keeps only the buttons of a menu written before 3.0', function () use ($menu) {
		$out = gpsmap_filter_navigation(str_replace(' data-gpsmap-nav="1"', '', $menu), [1 => true, 2 => true]);

		expect($out)->toContain('gpsmapStartOver');
		expect($out)->not->toContain('<a ');
	});

	it('returns nothing for markup without the menu', function () {
		expect(gpsmap_filter_navigation('', [1 => true]))->toBe('');
		expect(gpsmap_filter_navigation('<p>x</p>', [1 => true]))->toBe('');
	});
});

it('keeps the first permitted entry for a shared address', function () {
	$menu = '<div id="gpstopmenu" data-gpsmap-nav="1"><div id="iplevels">'
		. '<span class="gpsmapNavItem" data-host-ids="1" data-nav-address="10.0.0.1"><a href="graph_view.php?host_id=1">IP 10.0.0.1</a></span>'
		. '<span class="gpsmapNavItem" data-host-ids="2" data-nav-address="10.0.0.1"><a href="graph_view.php?host_id=2">IP 10.0.0.1</a></span>'
		. '</div></div>';

	$only2 = gpsmap_filter_navigation($menu, [2 => true]);

	expect($only2)->toContain('host_id=2"');
	expect($only2)->not->toContain('host_id=1"');
	expect($only2)->not->toContain('data-nav-address');

	$both = gpsmap_filter_navigation($menu, [1 => true, 2 => true]);

	expect($both)->toContain('host_id=1"');
	expect($both)->not->toContain('host_id=2"');
});