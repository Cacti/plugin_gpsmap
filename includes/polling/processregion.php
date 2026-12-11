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

/* The poller renders one file set per subnet prefix.  Loading the device list
 * is the expensive part -- one query plus a DNS lookup per device -- so it
 * happens once in gpsmap_load_devices() and every render reuses the result.
 * region() keeps the old load-then-render shape for single callers. */

if (!defined('GPSMAP_DNS_PRESERVE_FAILURE_LIMIT')) {
	define('GPSMAP_DNS_PRESERVE_FAILURE_LIMIT', 3);
}

/**
 * Loads the current device/tower set and renders a single subnet's map
 * artifacts. Kept for single-subnet callers; gpsmap_poller_bottom()
 * instead calls gpsmap_load_devices() once and reuses the result across
 * every subnet via gpsmap_render_region(), since the device query and
 * per-device DNS lookups are the expensive part of a poller cycle.
 *
 * The poller renders one file set per subnet prefix. Loading the device
 * list is the expensive part -- one query plus a DNS lookup per device --
 * so it happens once in gpsmap_load_devices() and every render reuses
 * the result. region() keeps the old load-then-render shape for single
 * callers.
 *
 * @param string $subnet The subnet prefix (or 'all'/'v6-...' stem) to
 *                       render.
 *
 * @return void
 */
function region(string $subnet): void {
	$state      = gpsmap_poll_state();
	$hostArrays = gpsmap_load_devices(gpsmap_enable_all(), $state);

	gpsmap_render_region($hostArrays, $subnet, $state);
}

/**
 * Determines whether disabled devices should still be included when
 * loading/rendering the map, per the 'gpsmap_enableall' setting. Called
 * from gpsmap_poller_bottom() and region() before loading devices.
 *
 * pollinginitial.php assigns $enableAll from inside callRegion(), so the
 * global that used to be read here was never bound and the setting was
 * inert. Read it where it is needed instead.
 *
 * @return bool True when disabled devices should be included on the map.
 */
function gpsmap_enable_all(): bool {
	/* pollinginitial.php assigns $enableAll from inside callRegion(), so the
	 * global that used to be read here was never bound and the setting was
	 * inert.  Read it where it is needed instead. */
	return read_config_option('gpsmap_enableall') === 'on';
}

/**
 * Queries every device using a Map Template (with valid, non-zero
 * coordinates) and builds the tower/device host object arrays used by
 * every map artifact renderer, resolving each device's plotted IP from
 * either a literal hostname or the asynchronously-refreshed DNS cache,
 * and tracking any stale/unresolved/expired hostnames on the given poll
 * state for later reporting/preservation logic. Called once per poller
 * cycle from gpsmap_poller_bottom() (and from region() for single-
 * subnet renders) so the expensive device query and DNS lookups aren't
 * repeated per subnet.
 *
 * @param bool                 $enableAll Whether to include disabled
 *                                        devices.
 * @param GpsmapPollState|null $state     The poll-state object to record
 *                                        load failures and stale/
 *                                        unresolved/expired hostnames
 *                                        onto; created automatically when
 *                                        null.
 *
 * @return array A two-element array [$towerArray, $hostArray] of `host`
 *               objects, in the order coveragexml.php and xmlCreate()
 *               expect.
 *
 * @global array $config Cacti global configuration array; used to load
 *                        the `host` class definition.
 */
function gpsmap_load_devices(bool $enableAll, ?GpsmapPollState $state = null): array {
	global $config;
	$state ??= gpsmap_poll_state();
	$state->reset();

	include_once($config['base_path'] . '/plugins/gpsmap/class/hosts_class.php');

	$towerIds = getTowerIds();

	/* Select only the columns used by the renderers.  Avoids pulling SNMP
	 * credentials (snmp_community, snmp_auth_passphrase, etc.) into PHP
	 * memory on every poller cycle. */
	$has_dns                       = db_table_exists('plugin_gpsmap_dns_cache');
	$poller_interval               = max(60, (int) read_config_option('poller_interval'));
	$last_dns_success              = (int) read_config_option('plugin_gpsmap_dns_last_success');
	$state->dnsResolverUnavailable = !$has_dns
		|| gpsmap_dns_worker_is_stale($last_dns_success, $poller_interval);

	if (!$has_dns) {
		cacti_log('ERROR: gpsmap DNS cache table is unavailable; named Devices are deferred without blocking the poller until the plugin upgrade succeeds', false, 'GPSMAP');
	}

	$has_thold = api_plugin_is_enabled('thold')
		&& db_table_exists('thold_data')
		&& db_column_exists('thold_data', 'host_id', false)
		&& db_column_exists('thold_data', 'thold_alert', false)
		&& db_column_exists('thold_data', 'thold_enabled', false);
	$sql       = 'SELECT h.id, h.host_template_id, h.hostname, h.description,
		h.status, h.disabled, h.availability, h.cur_time,
		h.latitude, h.longitude, h.start, h.stop, h.rdistance,
		h.groupnum, h.GPScoverage,
		gt.AP, gt.upimage, gt.downimage, gt.recoverimage'
		. ($has_dns ? ', dc.address AS cached_address,
			dc.failure_count AS cache_failures,
			(dc.refreshed_at >= NOW() - INTERVAL 24 HOUR) AS cache_is_fresh' : ', NULL AS cached_address,
			0 AS cache_failures, 0 AS cache_is_fresh')
		. ($has_thold ? ', COALESCE(td.thold_alarm, 0) AS thold_alarm' : ', 0 AS thold_alarm') . '
		FROM `host` AS h
		INNER JOIN gpsmap_templates AS gt
		ON h.host_template_id = gt.templateID'
		. ($has_dns ? '
		LEFT JOIN plugin_gpsmap_dns_cache AS dc
			ON dc.hostname_hash = UNHEX(SHA2(h.hostname, 256))' : '')
		. ($has_thold ? '
		LEFT JOIN (
			SELECT host_id, MAX(thold_alert > 0) AS thold_alarm
			FROM thold_data
			WHERE thold_enabled = ?
			GROUP BY host_id
		) AS td ON td.host_id = h.id' : '');

	// Cacti stores '' for enabled and 'on' for disabled.
	$sql_where  = $enableAll ? '' : ' WHERE h.disabled = ?';
	$sql_params = $has_thold ? ['on'] : [];

	if (!$enableAll) {
		$sql_params[] = '';
	}

	$results = db_fetch_assoc_prepared($sql . $sql_where . ' ORDER BY h.hostname', $sql_params);

	/* A failed query and an estate with no mapped Devices both arrive here as
	 * an empty set.  Only the first is a reason to withhold publication, so the
	 * caller is told which happened.
	 *
	 * false really is reachable: db_fetch_assoc_prepared() delegates to
	 * db_execute_prepared(), which returns false on a connection failure, a
	 * failed re-connect and an exhausted retry loop, and db_fetch_assoc_return()
	 * documents itself as returning "the associated array of data, or false on
	 * failure" (Cacti 1.2.x lib/database.php). */
	$state->loadFailed = ($results === false);

	$towerArray = [];
	$hostArray  = [];

	if (!cacti_sizeof($results)) {
		return [$towerArray, $hostArray];
	}

	foreach ($results as $row) {
		if ($row['latitude'] == '0.000' || $row['longitude'] == '0.000') {
			continue;
		}

		/* Literal addresses need no DNS. Names use a recent asynchronously
		 * refreshed cache value; the poller never blocks on a resolver. */
		$is_literal = is_ipaddress($row['hostname']);
		$cached     = (string) ($row['cached_address'] ?? '');

		$hostip     = $is_literal ? $row['hostname'] : $cached;

		/* A stale last-known-good address is degraded, not silently fresh. Maps are
		 * operational context rather than an authorization boundary, so retaining
		 * the last known position is safer than making the Device disappear when
		 * the background worker is unavailable. */
		if (!$is_literal && is_ipaddress($cached) && empty($row['cache_is_fresh'])) {
			$state->staleHostnames[] = (string) $row['hostname'];
			$state->staleDeviceIds[] = (string) $row['id'];
		}

		if (!is_ipaddress($hostip)) {
			$failures = (int) ($row['cache_failures'] ?? 0);

			if ($failures <= GPSMAP_DNS_PRESERVE_FAILURE_LIMIT) {
				$state->unresolvedHostnames[] = (string) $row['hostname'];
				$state->unresolvedDeviceIds[] = (string) $row['id'];
			} else {
				$state->expiredHostnames[] = (string) $row['hostname'];
				$state->expiredDeviceIds[] = (string) $row['id'];
			}

			continue;
		}

		$status = match ((int) $row['status']) {
			3       => 'up',
			2       => 'recovering',
			1       => 'down',
			default => 'undefined',
		};

		if ($row['disabled'] == 'on') {
			$status = 'disabled';
		} elseif ($status === 'up' && !empty($row['thold_alarm'])) {
			$status = 'alert';
		}

		$is_tower = in_array($row['host_template_id'], $towerIds, true);

		$host = new host(
			$row['id'],
			$row['host_template_id'],
			coordCheck($row['latitude']),
			coordCheck($row['longitude']),
			$hostip,
			$row['description'],
			$row['hostname'],
			$is_tower ? $row['rdistance'] : 0,
			$row['availability'],
			$status,
			$row['cur_time'],
			$row['GPScoverage'],
			$row['upimage'] ?: 'Green',
			$row['downimage'] ?: 'Red',
			$row['recoverimage'] ?: 'Yellow',
			// Only towers carry a coverage window; devices use the full day.
			$is_tower ? $row['start'] : '0',
			$is_tower ? $row['stop'] : '360',
			$row['groupnum'],
		);

		if ($is_tower) {
			$towerArray[] = $host;
		} else {
			$hostArray[] = $host;
		}
	}

	return [$towerArray, $hostArray];
}

/**
 * Resets every host object's per-render mutable state (visibility flag
 * and coverage radius) back to its originally loaded values. Called from
 * gpsmap_render_region() before rendering each subnet, since rendering
 * mutates showMap and grows tower radii and the shared device set has to
 * be returned to its loaded state before each subnet.
 *
 * Rendering mutates showMap and grows tower radii, so the shared device
 * set has to be returned to its loaded state before each subnet.
 *
 * @param array $hostArrays The [$towerArray, $hostArray] pair from
 *                          gpsmap_load_devices() to reset.
 *
 * @return void
 */
function gpsmap_reset_devices(array $hostArrays): void {
	foreach ($hostArrays as $group) {
		foreach ($group as $host) {
			$host->showMap = 1;
			$host->radius  = $host->configuredRadius;
		}
	}
}

/**
 * Derives every distinct IPv4 /8, /16, and /24 prefix (and IPv6 16/32/48-
 * bit prefixes) present in the loaded device/tower set, used to
 * determine which subnet artifact files need to be (re)generated this
 * cycle. Called from gpsmap_poller_bottom() after loading devices.
 *
 * Every distinct /8, /16 and /24 prefix present in the loaded device set.
 * Derived from the already-resolved addresses, so no second DNS pass.
 *
 * @param array $hostArrays The [$towerArray, $hostArray] pair from
 *                          gpsmap_load_devices() to scan.
 *
 * @return array The list of distinct subnet prefix stems found.
 */
function gpsmap_subnet_prefixes(array $hostArrays): array {
	/* Keyed rather than searched: in_array() over a growing list is quadratic in
	 * the number of prefixes, which is material on a large estate. */
	$prefixes = [];

	foreach ($hostArrays as $group) {
		foreach ($group as $host) {
			if (filter_var($host->iprange, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
				for ($depth = 1; $depth <= 3; $depth++) {
					$token = gpsmap_ipv6_prefix_token($host->iprange, $depth * 16);

					if ($token !== null) {
						$prefixes['v:' . $token] = $token;
					}
				}

				continue;
			}

			$octets = array_pad(explode('.', $host->iprange), 4, '0');

			for ($depth = 1; $depth <= 3; $depth++) {
				$prefix                   = implode('.', array_slice($octets, 0, $depth));
				$prefixes['v:' . $prefix] = $prefix;
			}
		}
	}

	return array_values($prefixes);
}

/**
 * Determines which existing subnet artifact files must be regenerated
 * this cycle purely to preserve a last-known-good marker for a device
 * whose hostname currently can't be resolved (rather than because a live
 * device still maps to that subnet), by scanning previously generated
 * subnet XML files for markers matching the poll state's unresolved
 * device ids. Called from gpsmap_poller_bottom() alongside
 * gpsmap_subnet_prefixes() to build the full set of subnets to render.
 *
 * Keep subnet snapshots consistent with all.xml while DNS is
 * unavailable. The previous subnet files are the only durable record of
 * an unresolved Device's last address, so retain every owned prefix that
 * still contains one of the markers eligible for last-known-good
 * preservation.
 *
 * @param GpsmapPollState $state The current poll state, including the
 *                               list of unresolved device ids.
 *
 * @return array The list of subnet prefix stems whose files must be
 *               regenerated to preserve an unresolved device's marker.
 */
function gpsmap_preserved_subnet_prefixes(GpsmapPollState $state): array {
	if ($state->unresolvedDeviceIds === []) {
		return [];
	}

	$unresolved = array_fill_keys($state->unresolvedDeviceIds, true);
	$prefixes   = [];
	$directory  = dirname(gpsmap_xml_path('all', 'xml'));

	foreach (glob($directory . '/*.xml') ?: [] as $path) {
		$filename = basename($path);

		if ($filename === 'all.xml' || !gpsmap_artifact_filename_is_valid($filename)) {
			continue;
		}

		$xml = new DOMDocument();

		if (!@$xml->load($path, LIBXML_NONET)) {
			continue;
		}

		foreach ($xml->getElementsByTagName('marker') as $marker) {
			if (!isset($unresolved[$marker->getAttribute('id')])) {
				continue;
			}

			$preserved_at = (int) $marker->getAttribute('gpsmapPreservedAt');

			if (!$state->dnsResolverUnavailable
				&& $preserved_at > 0
				&& $preserved_at < time() - GPSMAP_PRESERVED_MARKER_TTL) {
				continue;
			}

			if ($marker->getAttribute('status') === 'undefined' && $preserved_at > 0) {
				continue;
			}

			$stem                    = substr($filename, 0, -4);
			$prefixes['v:' . $stem]  = $stem;

			break;
		}
	}

	return array_values($prefixes);
}

/**
 * Renders one subnet's (or 'all'/'v6-...' region's) complete set of map
 * artifacts (KML, XML, coverage overlay, and the drill-down IP link
 * list), computing which loaded hosts fall within the requested subnet
 * at the appropriate IPv4/IPv6 prefix depth and marking the rest hidden
 * for this render. Called from gpsmap_poller_bottom() for each subnet
 * returned by gpsmap_subnet_prefixes()/gpsmap_preserved_subnet_prefixes(),
 * and from region() for a single ad-hoc subnet.
 *
 * @param array                $hostArrays The [$towerArray, $hostArray]
 *                                         pair from gpsmap_load_devices()
 *                                         to render.
 * @param string               $subnet     The subnet prefix (or
 *                                         'all'/'v6-...' stem) to
 *                                         render.
 * @param GpsmapPollState|null $state      The current poll state, used
 *                                         for last-known-good
 *                                         preservation decisions;
 *                                         created automatically when
 *                                         null.
 *
 * @return bool True once all of the subnet's artifacts (KML/XML/
 *              coverage/menu documents) have been successfully
 *              written; false when $subnet failed validation, or when
 *              createDoc() or the menu artifact write fails.
 *
 * @global array $config Cacti global configuration array; used to build
 *                        graph preview links.
 */
function gpsmap_render_region(array $hostArrays, string $subnet, ?GpsmapPollState $state = null): bool {
	global $config;
	$state ??= gpsmap_poll_state();

	if (!gpsmap_artifact_subnet_is_valid($subnet)) {
		cacti_log('WARNING: gpsmap refused to render an invalid subnet artifact target', false, 'GPSMAP');

		return false;
	}

	$subnet = gpsmap_require_artifact_stem($subnet);

	gpsmap_reset_devices($hostArrays);

	$body       = '';
	$iparray    = [];
	$iphosts    = [];
	$ipwriteout = [];
	$is_all     = $subnet === 'all';
	$is_v6      = str_starts_with($subnet, 'v6-');
	$preempt    = $is_all ? 0 : ($is_v6 ? (int) explode('-', $subnet, 3)[1] / 16 : substr_count($subnet, '.') + 1);

	// This section deals with traversal of the subnets
	// sort by top level, and display all top IP range so they can be selected, and iterate this down through level 4
	// if subnet level is met we want to display the lower ones.
	// for 1 we want to display all top level IP
	foreach ($hostArrays as $group) {
		foreach ($group as $host) {
			$host_is_v6 = filter_var($host->iprange, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

			if ($is_v6 || ($is_all && $host_is_v6)) {
				if (!$host_is_v6 || (!$is_all && !gpsmap_ipv6_prefix_contains($subnet, $host->iprange))) {
					$host->showMap = 0;

					continue;
				}

				$child = gpsmap_ipv6_prefix_token($host->iprange, ($preempt + 1) * 16);

				if ($preempt === 3) {
					/* One entry per Device; gpsmap_filter_navigation() keeps the first one
					 * per address that the viewer may see. */
					$ipwriteout[] = gpsmap_nav_item([$host->id], '<a href="' . $config['url_path'] . 'graph_view.php?action=preview&amp;reset=1&amp;host_id=' . $host->id . '">' . __('IP %s', html_escape($host->iprange), 'gpsmap') . '</a><br/>', $host->iprange);
				} elseif ($child !== null) {
					$iphosts[$child][] = $host->id;

					if (!in_array($child, $iparray, true)) {
						$iparray[] = $child;
					}
				}

				continue;
			}

			if ($host_is_v6) {
				$host->showMap = 0;

				continue;
			}

			// iprange is the address gpsmap_load_devices() already resolved.
			$octets = array_pad(explode('.', $host->iprange), 4, '0');

			/* The prefix this host would contribute at the current depth, and
			 * the prefix the requested subnet has to match for it to count. */
			$parent = implode('.', array_slice($octets, 0, $preempt));
			$child  = implode('.', array_slice($octets, 0, $preempt + 1)) . '.';

			if ($preempt > 3 || ($preempt > 0 && strcasecmp($subnet, $parent) !== 0)) {
				// outside the requested subnet, keep it off the map
				$host->showMap = 0;

				continue;
			}

			if ($preempt == 3) {
				/* Deepest level: link straight to the device's graphs.  Devices
				 * sharing an address each get an entry keyed by that address, and
				 * gpsmap_filter_navigation() keeps the first one the viewer may see. */
				$leaf = rtrim($child, '.');

				$ipwriteout[] = gpsmap_nav_item([$host->id], '<a href="' . $config['url_path'] . 'graph_view.php?action=preview&reset=1&host_id=' . $host->id . '">' . __('IP %s', $leaf, 'gpsmap') . '</a><br/>', $leaf);
			} else {
				$iphosts[$child][] = $host->id;

				if (!in_array($child, $iparray, true)) {
					$iparray[] = $child;
				}
			}
		}
	}

	// process data collected and create interface output
	if ($preempt != 3) {
		foreach ($iparray as $ipout) {
			$token = trim($ipout, '.');
			$label = gpsmap_ipv6_prefix_label($token) ?? $token;

			$artifactUrl  = $config['url_path'] . 'plugins/gpsmap/gpsmap.php?action=artifact&file=' . rawurlencode($token);
			$ipwriteout[] = gpsmap_nav_item($iphosts[$ipout] ?? [], '<a href="' . html_escape($config['url_path'] . 'plugins/gpsmap/gpsmap.php?subnet=' . rawurlencode($token)) . '">' . __('IP %s', html_escape($label), 'gpsmap') . '</a>-(<a href="' . html_escape($artifactUrl . '.xml') . '">X</a>-<a href="' . html_escape($artifactUrl . '.kml') . '">K</a>)<br/>');
		}
	}

	// print out the information we have gathered.
	/* data-gpsmap-nav marks a menu whose entries carry Device ids, so
	 * gpsmap_filter_navigation() can tell it from one written by 2.x. */
	$body .= '<div id="gpstopmenu" data-gpsmap-nav="1" style="overflow: auto; width:100%; ">';
	$body .= '<div id="gpsnav" style="overflow:auto; float:left; position:relative;"><input type="button" class="gpsmapStartOver" value="' . __esc('Start Over', 'gpsmap') . '" />';
	$body .= '<input type="button" class="print gpsmapPrint" alt="" value="' . __esc('Print', 'gpsmap') . '" />';
	$body .= '</div>';

	// six links per column block
	foreach (array_chunk($ipwriteout, 6) as $chunk) {
		$body .= '<div id="iplevels" style="display:table-cell;vertical-align:middle;overflow:auto;float:left;position:relative;"> ' . implode('', $chunk) . '</div>';
	}

	$body .= '</div>';

	$documents_written = createDoc($hostArrays, $subnet, $state);
	$menu_path         = $config['base_path'] . '/plugins/gpsmap/XML/' . $subnet . '-top.html';
	$menu_written      = gpsmap_write_file($menu_path, $body);

	return $documents_written && $menu_written;
}

/**
 * Wraps one drill-down menu entry with the ids of the Devices it leads to,
 * so gpsmap_filter_navigation() can drop entries a viewer has no Device in.
 * Called from gpsmap_render_region().
 *
 * @param array<int|string> $device_ids The Devices under this entry.
 * @param string            $html       The entry's escaped markup.
 * @param string            $address    For a Device's graph link, its
 *                                       address; entries sharing one are
 *                                       reduced to one per viewer.
 *
 * @return string The wrapped entry.
 */
function gpsmap_nav_item(array $device_ids, string $html, string $address = ''): string {
	$ids = array_values(array_unique(array_map('intval', $device_ids)));
	$key = $address === '' ? '' : ' data-nav-address="' . html_escape($address) . '"';

	return '<span class="gpsmapNavItem" data-host-ids="' . implode(',', $ids) . '"' . $key . '>' . $html . '</span>';
}