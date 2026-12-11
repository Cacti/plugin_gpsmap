<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * gpsmap_api_device_save() (issue #25): Cacti saves the device straight
 * after this hook, so invalid map fields must be left out of $save rather
 * than reaching sql_save(), which would store them as 0.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../includes/setup/settings.php';
});

beforeEach(function () {
	$_REQUEST = [];
});

afterAll(function () {
	$_REQUEST = [];
});

it('leaves the stored map settings alone when the Device form was not posted', function () {
	$save = gpsmap_api_device_save(['id' => 7, 'description' => 'cli']);

	expect($save)->toBe(['id' => 7, 'description' => 'cli']);
});

it('saves valid coordinates and Access Point fields', function () {
	$_REQUEST = [
		'latitude'    => ' -33.8734 ',
		'longitude'   => '151.2093',
		'start'       => '45',
		'stop'        => '360',
		'rdistance'   => '1.5',
		'groupnum'    => '12',
		'GPScoverage' => 'on',
	];

	$save = gpsmap_api_device_save(['id' => 7]);

	expect($save)->toBe([
		'id'          => 7,
		'GPScoverage' => 'on',
		'latitude'    => '-33.8734',
		'longitude'   => '151.2093',
		'start'       => '45',
		'stop'        => '360',
		'rdistance'   => '1.5',
		'groupnum'    => '12',
	]);
});

it('drops invalid values so the stored ones are kept', function () {
	$_REQUEST = [
		'latitude'  => '91',
		'longitude' => '33,87',
		'start'     => '361',
		'stop'      => '-1',
		'rdistance' => 'far',
		'groupnum'  => '1000',
	];

	$save = gpsmap_api_device_save(['id' => 7, 'latitude' => 'stale']);

	expect($save)->toBe(['id' => 7, 'GPScoverage' => 'off']);
});

it('defaults empty fields and skips Access Point fields that were not posted', function () {
	$_REQUEST = ['latitude' => '', 'longitude' => '-180', 'groupnum' => ''];

	$save = gpsmap_api_device_save(['id' => 7]);

	expect($save)->toBe(['id' => 7, 'GPScoverage' => 'off', 'latitude' => '0', 'longitude' => '-180', 'groupnum' => '0']);
});

it('accepts fractions without a leading zero and refuses a trailing point', function () {
	$_REQUEST = ['latitude' => '.5', 'longitude' => '-.5', 'rdistance' => '.25', 'groupnum' => '1'];

	expect(gpsmap_api_device_save(['id' => 7]))->toBe([
		'id'          => 7,
		'GPScoverage' => 'off',
		'latitude'    => '.5',
		'longitude'   => '-.5',
		'rdistance'   => '.25',
		'groupnum'    => '1',
	]);

	$_REQUEST = ['latitude' => '5.', 'longitude' => '-.'];

	expect(gpsmap_api_device_save(['id' => 7]))->toBe(['id' => 7, 'GPScoverage' => 'off']);
});