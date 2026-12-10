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
