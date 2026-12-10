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

chdir('../../');
require_once('./include/auth.php');
require_once('./plugins/gpsmap/gpsmap_security.php');

$ds_actions = [
	1 => __('Delete')
];

set_default_action();

if (isset_request_var('drp_action')) {
	if (get_filter_request_var('drp_action') == 1) {
		set_request_var('action', 'delete');
	}
}

switch (get_nfilter_request_var('action')) {
	case 'delete':
		template_delete();

		break;
	case 'edit':
		template_edit();

		break;
	case 'save':
		/* Cacti's CSRF check only covers POST, so a save must be a POST. */
		if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
			gpsmap_save_template();
		}

		header('Location: gpstemplates.php?header=false');
		exit;
	default:
		top_header();
		templates();
		bottom_footer();

		break;
}

/**
 * Renders the main Map Templates list page: a checkbox table of every
 * gpsmap_templates row (host template mapping, up/down/recovering icons,
 * Access Point flag), with a bulk-delete action. Invoked from this
 * file's dispatcher for the default (no 'action') request.
 *
 * @return void Outputs the list page HTML directly.
 *
 * @global array $config     Cacti global configuration array; used to
 *                           build each icon's image URL.
 * @global array $ds_actions Map of bulk-action ids to their display
 *                           labels (only '1' => Delete), used to
 *                           populate the actions dropdown.
 */
function templates() {
	global $config, $ds_actions;

	form_start('gpstemplates.php', 'chk');

	html_start_box(__('Map Templates', 'gpsmap'), '100%', false, 3, 'center', 'gpstemplates.php?action=edit');

	$display_text = [
		__('Host Template', 'gpsmap'),
		__('Up Image', 'gpsmap'),
		__('Recovering Image', 'gpsmap'),
		__('Down Image', 'gpsmap'),
		__('Is AP', 'gpsmap')
	];

	html_header_checkbox($display_text);

	$template_list = db_fetch_assoc('SELECT * 
		FROM gpsmap_templates 
		ORDER BY templateID');

	if (cacti_sizeof($template_list)) {
		foreach ($template_list as $template) {
			if ($template['AP']) {
				$isAP = __('True', 'gpsmap');
			} else {
				$isAP = __('False', 'gpsmap');
			}

			$url = $config['url_path'] . 'plugins/gpsmap/gpstemplates.php?action=edit&id=' . $template['templateID'];

			form_alternate_row('line' . $template['templateID'], true);
			form_selectable_cell("<a class='linkEditMain' href='" . html_escape($url) . "'>" . html_escape($template['templateName']) . '</a>', $template['templateID']);
			form_selectable_cell("<img src='" . $config['url_path'] . 'plugins/gpsmap/images/icons/' . html_escape($template['upimage']) . "'>", $template['templateID']);
			form_selectable_cell("<img src='" . $config['url_path'] . 'plugins/gpsmap/images/icons/' . html_escape($template['recoverimage']) . "'>", $template['templateID']);
			form_selectable_cell("<img src='" . $config['url_path'] . 'plugins/gpsmap/images/icons/' . html_escape($template['downimage']) . "'>", $template['templateID']);
			form_selectable_cell($isAP, $template['templateID']);
			form_checkbox_cell($template['templateID'], $template['templateID']);
			form_end_row();
		}
	} else {
		print '<tr><td colspan="' . (cacti_sizeof($display_text) + 1) . '"><em>No Data Templates</em></td></tr>';
	}

	html_end_box(false);

	draw_actions_dropdown($ds_actions);

	form_end();
}

/**
 * Deletes every Map Template selected via the templates list's bulk-
 * delete checkboxes. Invoked from this file's dispatcher when the
 * request's 'action' (derived from 'drp_action') is 'delete'.
 *
 * @return void Redirects back to the template list; does not return a
 *              value.
 */
function template_delete() {
	foreach (gpsmap_template_ids_from_request($_POST) as $id) {
		db_execute_prepared('DELETE FROM gpsmap_templates WHERE templateID = ?', [$id]);
	}

	header('Location: gpstemplates.php?header=false');
	exit;
}

/**
 * Renders the add/edit form for a single Map Template (host template
 * mapping, up/down/recovering icons, Access Point flag), with a custom
 * jQuery UI selectmenu that shows each icon's image inline in the
 * dropdown. Invoked from this file's dispatcher when the request's
 * 'action' is 'edit'.
 *
 * @return void Outputs the edit form HTML and JavaScript directly.
 *
 * @global array $config Cacti global configuration array; used to build
 *                        each icon's image URL in the custom selectmenu
 *                        widget.
 */
function template_edit() {
	global $config;

	$template = db_fetch_row_prepared('SELECT * 
		FROM `gpsmap_templates` 
		WHERE templateID = ?',
		[get_filter_request_var('id')]);

	// get all icons in the icon folder
	$iconArray = getIcons();

	$form_template = [
		'templateID' => [
			'method'        => 'drop_sql',
			'friendly_name' => __('Device Template', 'gpsmap'),
			'description'   => __('Choose the Device Template to base this Map Template type.', 'gpsmap'),
			'value'         => '|arg1:templateID|',
			'sql'           => 'SELECT id, name FROM host_template ORDER BY name ASC'
		],
		'upimage' => [
			'method'        => 'drop_array',
			'friendly_name' => __('Up Image', 'gpsmap'),
			'description'   => __('Select the Image to Show for an Up Device', 'gpsmap'),
			'value'         => '|arg1:upimage|',
			'default'       => 'Green.png',
			'array'         => $iconArray
		],
		'recoverimage' => [
			'method'        => 'drop_array',
			'friendly_name' => __('Recovering Image', 'gpsmap'),
			'description'   => __('Select the Image to Show for a Recovering Device', 'gpsmap'),
			'value'         => '|arg1:recoverimage|',
			'default'       => 'Orange.png',
			'array'         => $iconArray
		],
		'downimage' => [
			'method'        => 'drop_array',
			'friendly_name' => __('Down Image', 'gpsmap'),
			'description'   => __('Select the Image to Show for a Down Device', 'gpsmap'),
			'value'         => '|arg1:downimage|',
			'default'       => 'Red.png',
			'array'         => $iconArray
		],
		'AP' => [
			'method'        => 'drop_array',
			'friendly_name' => __('Access Point', 'gpsmap'),
			'description'   => __('Does this Device Template Represent an Access Point.', 'gpsmap'),
			'value'         => '|arg1:AP|',
			'array'         => [
				0 => __('No', 'gpsmap'),
				1 => __('Yes', 'gpsmap')
			]
		]
	];

	top_header();

	form_start('gpstemplates.php', 'gpsform');

	html_start_box(__('Map Template Edit', 'gpsmap'), '100%', false, 3, 'center', '');

	draw_edit_form(
		[
			'config' => ['no_form_tag' => true],
			'fields' => inject_form_variables($form_template, $template)
		]
	);

	?>
	<script type='text/javascript' <?php print plugin_gpsmap_csp_nonce(); ?>>

	$.widget('custom.mapiconselectmenu', $.ui.selectmenu, {
		_renderItem: function(ul, item) {
			var li = $('<li>'); 
			//var wrapper = $('<div>', {title: item.label});
			var wrapper = $('<div>');
			if (item.disabled) {
				li.addClass('ui-state-disabled');
			}

			$('<img>', {
				src: urlPath+'plugins/gpsmap/images/icons/'+item.label,
				style: 'display:inline-block;width:12px;height:20px;'
			}).appendTo(wrapper);

			return li.append(wrapper).prependTo(ul);
		}
	});

	$(function() {
		$('#upimage').selectmenu('destroy').mapiconselectmenu().mapiconselectmenu('menuWidget').addClass('ui-menu-icons customicons');
		$('#recoverimage').selectmenu('destroy').mapiconselectmenu().mapiconselectmenu('menuWidget').addClass('ui-menu-icons customicons');
		$('#downimage').selectmenu('destroy').mapiconselectmenu().mapiconselectmenu('menuWidget').addClass('ui-menu-icons customicons');
	});
	</script>
	<?php

	html_end_box();

	form_save_button('gpstemplates.php?action=edit&id=' . get_request_var('id'));

	bottom_footer();
}

/**
 * Validates and saves a single Map Template (deriving its display name
 * from the mapped host template, and normalizing each selected icon
 * filename to a known-safe value) from the submitted edit form. Invoked
 * from this file's dispatcher when the request's 'action' is 'save'.
 *
 * @return void
 *
 * @global array $config Cacti global configuration array; reserved/
 *                        declared for parity with other save functions in
 *                        this file; not used directly here.
 */
function gpsmap_save_template() {
	global $config;

	$iconArray            = getIcons();
	$save                 = [];
	$save['templateID']   = get_filter_request_var('templateID');
	$save['templateName'] = db_fetch_cell_prepared('SELECT name FROM host_template WHERE id = ?', [$save['templateID']]);
	$save['upimage']      = gpsmap_normalize_icon_name(get_nfilter_request_var('upimage'), $iconArray, 'Green.png');
	$save['recoverimage'] = gpsmap_normalize_icon_name(get_nfilter_request_var('recoverimage'), $iconArray, 'Orange.png');
	$save['downimage']    = gpsmap_normalize_icon_name(get_nfilter_request_var('downimage'), $iconArray, 'Red.png');
	$save['AP']           = get_filter_request_var('AP');

	$templateID = sql_save($save, 'gpsmap_templates', 'templateID');

	if ($templateID > 0) {
		raise_message(1);
	} else {
		raise_message(2);
	}

	header('Location: gpstemplates.php?header=false');
	exit;
}

// ------------------------------------------------------------------------------
