'use strict';

/*
 * Runs js/GPSMaps.js against a small stand-in for jQuery and the Google Maps
 * API. The stand-in records which overlays are attached to the map.
 */

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../js/GPSMaps.js'), 'utf8');

function marker(id, radius) {
	const values = {id: id, name: 'device' + id, lat: '40', lng: '-100', radius: radius, start: '0', stop: '360', status: 'up', templateId: '9'};

	return {getAttribute: (name) => (name in values ? values[name] : null)};
}

function load() {
	const env = {download: [], refresh: null, shown: {Marker: new Set(), Polygon: new Set()}};

	class LatLng {
		constructor(lat, lng) {
			this.position = [lat, lng];
		}
		lat() {
			return this.position[0];
		}
		lng() {
			return this.position[1];
		}
	}

	function overlay(kind) {
		return class {
			constructor(options) {
				this.options = options;
				this.setMap(options.map || null);
			}
			getPosition() {
				return this.options.position;
			}
			setMap(map) {
				env.shown[kind][map ? 'add' : 'delete'](this);
			}
		};
	}

	const $ = () => ({
		off() {
			return this;
		},
		on() {
			return this;
		}
	});
	$.ajaxSetup = () => {};
	$.get = (url, done) => done({documentElement: {getElementsByTagName: () => env.download}});

	const context = vm.createContext({
		$: $,
		InfoBubble: class {},
		document: {getElementById: () => null, body: {parentNode: {scrollHeight: 1}, style: {}}},
		google: {maps: {
			LatLng: LatLng,
			LatLngBounds: class {},
			Map: class {},
			MapTypeId: {},
			NavigationControlStyle: {},
			InfoWindow: class {},
			Marker: overlay('Marker'),
			Polygon: overlay('Polygon'),
			event: {addListener: () => {}},
			geometry: {spherical: {computeDistanceBetween: () => 11120}}
		}},
		setInterval: (callback) => {
			env.refresh = callback;
		},
		window: {innerHeight: 100}
	});

	env.gpsmap = vm.runInContext(source + ';gpsmap', context);
	Object.assign(env.gpsmap, {refreshMap: '5', coverageOverlay: '1', circleQuality: '15', customIcons: {}, t_error: 0.0003});

	return env;
}

test('draws each coverage area once after repeated refreshes', () => {
	const env = load();

	env.download = [marker('1', '5'), marker('2', '0')];
	env.gpsmap.loader();

	assert.equal(env.shown.Marker.size, 2);
	assert.equal(env.shown.Polygon.size, 1);

	for (let i = 0; i < 3; i++) {
		env.refresh();
	}

	assert.equal(env.shown.Marker.size, 2);
	assert.equal(env.shown.Polygon.size, 1);
});

test('removes the coverage area of an access point that left the map', () => {
	const env = load();

	env.download = [marker('1', '5'), marker('3', '8')];
	env.gpsmap.loader();

	assert.equal(env.shown.Polygon.size, 2);

	env.download = [marker('3', '8')];
	env.refresh();

	assert.equal(env.shown.Polygon.size, 1);

	env.download = [];
	env.refresh();

	assert.equal(env.shown.Polygon.size, 0);
});
