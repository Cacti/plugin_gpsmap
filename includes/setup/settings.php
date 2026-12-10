<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2009-2013 Andrew Aloia                                    |
 | Copyright (C) 2014 Wixiweb                                              |
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/**
 * Hook implementation for Cacti's 'draw_navigation_text' filter. Adds
 * breadcrumb entries for gpsmap.php's, gpstemplates.php's, and
 * gpstemplates_add.php's views. Called by Cacti core via
 * api_plugin_hook('draw_navigation_text', ...) while rendering the page
 * breadcrumb trail.
 *
 * @param array $nav The existing breadcrumb map contributed by Cacti
 *                   core and other plugins.
 *
 * @return array The $nav array with this plugin's breadcrumb entries
 *               added.
 */
function gpsmap_draw_navigation_text($nav) {
	$nav['gpsmap.php:'] = [
		'title'   => __('Maps', 'gpsmap'),
		'mapping' => '',
		'url'     => 'gpsmap.php',
		'level'   => '0'
	];

	$nav['gpstemplates.php:'] = [
		'title'   => __('Map Templates', 'gpsmap'),
		'mapping' => 'index.php:',
		'url'     => 'gpstemplates.php',
		'level'   => '1'
	];

	$nav['gpstemplates.php:save'] = [
		'title'   => __('Map Templates', 'gpsmap'),
		'mapping' => 'index.php:',
		'url'     => 'gpstemplates.php',
		'level'   => '1'
	];

	$nav['gpstemplates.php:add'] = [
		'title'   => __('Map Templates', 'gpsmap'),
		'mapping' => 'index.php:',
		'url'     => 'gpstemplates.php',
		'level'   => '1'
	];

	$nav['gpstemplates.php:actions'] = [
		'title'   => __('Map Templates', 'gpsmap'),
		'mapping' => 'index.php:',
		'url'     => 'gpstemplates.php',
		'level'   => '1'
	];

	$nav['gpstemplates_add.php:'] = [
		'title'   => __('Create New Template', 'gpsmap'),
		'mapping' => 'index.php:',
		'url'     => 'gpstemplates_add.php',
		'level'   => '1'
	];

	return $nav;
}

/**
 * Hook implementation for Cacti's 'config_arrays' filter. Adds the "Map"
 * entry under the Templates section of Cacti's menu, linking to
 * gpstemplates.php. Called by Cacti core via
 * api_plugin_hook('config_arrays', ...) while building the navigation
 * menu.
 *
 * @return void
 *
 * @global array $menu Cacti's main navigation menu array, extended here
 *                      with this plugin's entry.
 */
function gpsmap_config_arrays() {
	global $menu;
	$menu[__('Templates')]['plugins/gpsmap/gpstemplates.php'] = __('Map', 'gpsmap');
}

/**
 * Hook implementation for Cacti's 'api_device_save' filter. Persists the
 * submitted GPS coverage flag and location fields (latitude, longitude,
 * Access Point start/stop degrees and radius, group number) onto the
 * device being saved. Called by Cacti core via
 * api_plugin_hook('api_device_save', ...) before a device is saved.
 *
 * Cacti calls sql_save() straight after this hook without checking
 * is_error_message() again, so a value that fails validation is flagged
 * on the form and left out of $save. sql_save() only updates the columns
 * it is given, so the device keeps its stored value instead of the
 * invalid one (which sql_save() would otherwise silently store as 0).
 * Callers that do not post the Device edit form (CLI, Automation) leave
 * the stored map settings untouched.
 *
 * @param array $save The device values being saved.
 *
 * @return array The $save array with this plugin's validated fields set
 *               from the request.
 */
function gpsmap_api_device_save($save) {
	/* Only the Device edit form posts these fields. */
	if (!isset_request_var('latitude')) {
		return $save;
	}

	$save['GPScoverage'] = isset_request_var('GPScoverage') ? 'on' : 'off';

	foreach (gpsmap_device_field_rules() as $field => $rule) {
		/* start, stop and rdistance are only on the form for Access Points. */
		if (!isset_request_var($field)) {
			continue;
		}

		$value = trim((string) get_nfilter_request_var($field));

		if ($value === '') {
			$value = $rule['default'];
		}

		form_input_validate($value, $field, $rule['regex'], false, 3);

		if (preg_match('/' . $rule['regex'] . '/', $value) === 1) {
			$save[$field] = $value;
		} else {
			unset($save[$field]);
		}
	}

	return $save;
}

/**
 * Returns the validation pattern and empty-value default for each map
 * field on the Device edit form. Called from gpsmap_api_device_save().
 *
 * @return array<string, array{regex: string, default: string}> The rules
 *               keyed by request field name.
 */
function gpsmap_device_field_rules(): array {
	$degrees = '^(360|3[0-5][0-9]|[12][0-9][0-9]|[1-9]?[0-9])$';

	return [
		'latitude'  => ['regex' => '^-?(90(\.0+)?|[1-8]?[0-9](\.[0-9]+)?)$', 'default' => '0'],
		'longitude' => ['regex' => '^-?(180(\.0+)?|(1[0-7][0-9]|[1-9]?[0-9])(\.[0-9]+)?)$', 'default' => '0'],
		'start'     => ['regex' => $degrees, 'default' => '0'],
		'stop'      => ['regex' => $degrees, 'default' => '360'],
		'rdistance' => ['regex' => '^[0-9]{1,4}(\.[0-9]+)?$', 'default' => '0'],
		'groupnum'  => ['regex' => '^[0-9]{1,3}$', 'default' => '0'],
	];
}

/**
 * Hook implementation for Cacti's 'config_settings' filter. Registers the
 * "Maps" Settings tab's fields (Google API key, geolocation lookup URL,
 * initial map center/zoom, display options, and coverage-overlay circle
 * styling), restricted to settings.php. Called by Cacti core via
 * api_plugin_hook('config_settings', ...) while building the Settings
 * page.
 *
 * @return void
 *
 * @global array $tabs     Cacti's registered Settings page tabs, extended
 *                         here with the 'gpsmap' tab label.
 * @global array $settings Cacti's registered Settings page fields,
 *                         extended here with this plugin's settings
 *                         under the 'gpsmap' tab.
 */
function gpsmap_config_settings() {
	global $tabs, $settings;

	if (basename(get_current_page()) !== 'settings.php') {
		return;
	}

	$tabs['gpsmap'] = __('Maps', 'gpsmap');

	$settings['gpsmap'] = [
		'gpsmap_header' => [
			'friendly_name' => __('Maps', 'gpsmap'),
			'method'        => 'spacer',
		],
		'gpsmap_apikey' => [
			'friendly_name' => __('Google API Key', 'gpsmap'),
			'description'   => __('The Google Maps API Key is not required but highly recommended, get more info at <a href=\'https://developers.google.com/maps/documentation/javascript/tutorial#api_key\'>Google Documentation</a>.', 'gpsmap'),
			'method'        => 'textbox',
			'max_length'    => 100,
			'size'          => 50
		],
		'gpsmap_geoloc' => [
			'friendly_name' => __('Geolocation URL', 'gpsmap'),
			'description'   => __('Enter the URL of the IP to Geolocation lookup service.  Every devices IP address will be tested against this location service if not set to determine the devices Geolocation.  The devices IP address will be appended to the end of this URL.', 'gpsmap'),
			'method'        => 'textbox',
			'default'       => 'http://ipinfo.io/',
			'max_length'    => 80,
			'size'          => 40
		],
		'gpsmap_latitude' => [
			'friendly_name' => __('Initial Latitude', 'gpsmap'),
			'description'   => __('Defines the centering of the map', 'gpsmap'),
			'method'        => 'textbox',
			'max_length'    => 12,
			'default'       => 33.8734,
			'size'          => 10
		],
		'gpsmap_longitude' => [
			'friendly_name' => __('Initial Longitude', 'gpsmap'),
			'description'   => __('Defines the centering of the map', 'gpsmap'),
			'method'        => 'textbox',
			'max_length'    => 12,
			'default'       => -115.901,
			'size'          => 10
		],
		'gpsmap_zoom' => [
			'friendly_name' => __('Initial Elevation', 'gpsmap'),
			'description'   => __('Defines the elevation of the map from 0 - 12', 'gpsmap'),
			'method'        => 'textbox',
			'default'       => 9,
			'max_length'    => 2,
			'size'          => 4
		],
		'gpsmap_hostspacer' => [
			'friendly_name' => __('Display Settings', 'gpsmap'),
			'method'        => 'spacer',
		],
		'gpsmap_enableall' => [
			'friendly_name' => __('Display Disabled Devices', 'gpsmap'),
			'description'   => __('Allow the display of disabled Devices on the Map', 'gpsmap'),
			'method'        => 'checkbox',
			'default'       => '',
		],
		'gpsmap_coveragemap' => [
			'friendly_name' => __('Coverage Overlay', 'gpsmap'),
			'description'   => __('Draws a transparent circle around an AP with a radius equal to the furthest node in the same subnet', 'gpsmap'),
			'method'        => 'checkbox',
			'default'       => ''
		],
		'gpsmap_refreshMap' => [
			'friendly_name' => __('Map Refresh', 'gpsmap'),
			'description'   => __('Refreshes map after set minutes. Recommend set to poller interval, 0 to disable.', 'gpsmap'),
			'method'        => 'textbox',
			'default'       => '5',
			'max_length'    => 2,
			'size'          => 4
		],
		'gpsmap_overlayspacer' => [
			'friendly_name' => __('Overlay Settings', 'gpsmap'),
			'method'        => 'spacer',
		],
		'gpsmap_terror' => [
			'friendly_name' => __('Tab Radius (Required)', 'gpsmap'),
			'description'   => __('Defines the radius, in degrees of latitude, within which nearby points combine into one tabbed popup. The east-west distance is adjusted for latitude, so the same value covers the same ground distance everywhere. (default: 0.0003, about 33 meters)', 'gpsmap'),
			'method'        => 'textbox',
			'default'       => '.0003',
			'max_length'    => 7,
			'size'          => 4
		],
		'gpsmap_fillcolor' => [
			'friendly_name' => __('Fill Color', 'gpsmap'),
			'description'   => __('The overlay circle fill color as FFFFFF', 'gpsmap'),
			'method'        => 'drop_color',
			'default'       => '005D57',
		],
		'gpsmap_licolor' => [
			'friendly_name' => __('Ring Color', 'gpsmap'),
			'description'   => __('Defines the outer rim color as FFFFFF', 'gpsmap'),
			'method'        => 'drop_color',
			'default'       => '005D57',
		],
		'gpsmap_liwidth' => [
			'friendly_name' => __('Ring Width', 'gpsmap'),
			'description'   => __('Outer Ring width', 'gpsmap'),
			'method'        => 'textbox',
			'default'       => '2',
			'max_length'    => 7,
			'size'          => 4
		],
		'gpsmap_fillopa' => [
			'friendly_name' => __('Fill Opacity', 'gpsmap'),
			'description'   => __('Defines the fill opacity between 0 and 1', 'gpsmap'),
			'method'        => 'textbox',
			'default'       => '.2',
			'max_length'    => 2,
			'size'          => 4
		],
		'gpsmap_liopa' => [
			'friendly_name' => __('Ring Opacity', 'gpsmap'),
			'description'   => __('Defines the ring opacity between 0 and 1', 'gpsmap'),
			'method'        => 'textbox',
			'default'       => '.8',
			'max_length'    => 2,
			'size'          => 4
		],
		'gpsmap_circlequality' => [
			'friendly_name' => __('Quality', 'gpsmap'),
			'description'   => __('Number of divisions in circle (preferably > 15) greater numbers can slow down browser performance.', 'gpsmap'),
			'method'        => 'textbox',
			'default'       => '15',
			'max_length'    => 3,
			'size'          => 4
		]
	];
}
