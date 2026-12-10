<?php

/**
 * This file provides utility functions and db function for the profile functions,
 * notably, but not exclusively, deals with custom profile fields
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * This file contains code covered by:
 * copyright: 2011 Simple Machines (http://www.simplemachines.org)
 *
 * @version 2.0 Beta 2
 *
 */

/**
 * Callback for createList() in displaying profile fields
 * Can be used to load standard or custom fields by setting the $standardFields flag
 *
 * @param int $start The item to start with (for pagination purposes)
 * @param int $items_per_page The number of items to show per page
 * @param string $sort A string indicating how to sort the results
 * @param bool $standardFields
 *
 * @return array
 */
function list_getProfileFields($start, $items_per_page, $sort, $standardFields)
{
	global $txt, $modSettings;

	$db = database();

	$list = [];

	if ($standardFields)
	{
		$standard_fields = ['website', 'posts', 'warning_status', 'date_registered', 'action'];
		$fields_no_registration = ['posts', 'warning_status', 'date_registered', 'action'];
		$disabled_fields = isset($modSettings['disabled_profile_fields']) ? explode(',', $modSettings['disabled_profile_fields']) : [];
		$registration_fields = isset($modSettings['registration_fields']) ? explode(',', $modSettings['registration_fields']) : [];

		foreach ($standard_fields as $field)
		{
			$list[] = [
				'id' => $field,
				'label' => $txt['standard_profile_field_' . $field] ?? ($txt[$field] ?? $field),
				'disabled' => in_array($field, $disabled_fields),
				'on_register' => in_array($field, $registration_fields) && !in_array($field, $fields_no_registration),
				'can_show_register' => !in_array($field, $fields_no_registration),
			];
		}
	}
	else
	{
		// Load all the fields.
		$db->fetchQuery('
			SELECT 
				id_field, col_name, field_name, field_desc, field_type, active, placement, vieworder
			FROM {db_prefix}custom_fields
			ORDER BY {raw:sort}, vieworder ASC
			LIMIT {int:start}, {int:items_per_page}',
			[
				'sort' => $sort,
				'start' => $start,
				'items_per_page' => $items_per_page,
			]
		)->fetch_callback(
			function ($row) use (&$list) {
				$list[$row['id_field']] = $row;
			}
		);
	}

	return $list;
}

/**
 * Callback for createList().
 */
function list_getProfileFieldSize()
{
	$db = database();

	$request = $db->query('', '
		SELECT 
			COUNT(*)
		FROM {db_prefix}custom_fields',
		[]
	);
	list ($numProfileFields) = $request->fetch_row();
	$request->free_result();

	return $numProfileFields;
}

/**
 * Loads the profile field properties from a given field id
 *
 * @param int $id_field
 * @return array $field
 */
function getProfileField($id_field)
{
	$db = database();

	$field = [];

	// The fully qualified name for rows is here because it's a reserved word in MariaDB 10.2.4+ and quoting would be different for MySQL/MariaDB and PSQL
	$db->fetchQuery('
		SELECT
			id_field, col_name, field_name, field_desc, field_type, field_length, field_options,
			show_reg, show_display, show_memberlist, show_profile, private, active, default_value, can_search,
			bbc, mask, enclose, placement, vieworder, {db_prefix}custom_fields.rows, cols
		FROM {db_prefix}custom_fields
		WHERE id_field = {int:current_field}',
		[
			'current_field' => $id_field,
		]
	)->fetch_callback(
		function ($row) use (&$field) {
			$field = [
				'name' => $row['field_name'],
				'desc' => $row['field_desc'],
				'colname' => $row['col_name'],
				'profile_area' => $row['show_profile'],
				'reg' => $row['show_reg'],
				'display' => $row['show_display'],
				'memberlist' => $row['show_memberlist'],
				'type' => $row['field_type'],
				'max_length' => $row['field_length'],
				'rows' => $row['rows'],
				'cols' => $row['cols'],
				'bbc' => (bool) $row['bbc'],
				'default_check' => $row['field_type'] === 'check' && $row['default_value'],
				'default_select' => $row['field_type'] === 'select' || $row['field_type'] === 'radio' ? $row['default_value'] : '',
				'show_nodefault' => $row['field_type'] === 'select' || $row['field_type'] === 'radio',
				'default_value' => $row['default_value'],
				'options' => strlen($row['field_options']) > 1 ? explode(',', $row['field_options']) : ['', '', ''],
				'active' => $row['active'],
				'private' => $row['private'],
				'can_search' => $row['can_search'],
				'mask' => $row['mask'],
				'regex' => str_starts_with($row['mask'], 'regex') ? substr($row['mask'], 5) : '',
				'enclose' => $row['enclose'],
				'placement' => $row['placement'],
			];
		}
	);

	return $field;
}

/**
 * Make sure a profile field is unique
 *
 * @param string $colname
 * @param string $initial_colname
 * @param bool $unique
 * @return bool
 */
function ensureUniqueProfileField($colname, $initial_colname, $unique = false)
{
	$db = database();
	// Make sure this is unique.
	// @todo This may not be the most efficient way to do this.
	for ($i = 0; !$unique && $i < 9; $i++)
	{
		$request = $db->query('', '
			SELECT 
				id_field
			FROM {db_prefix}custom_fields
			WHERE col_name = {string:current_column}',
			[
				'current_column' => $colname,
			]
		);
		if ($request->num_rows() === 0)
		{
			$unique = true;
		}
		else
		{
			$colname = $initial_colname . $i;
		}
		$request->free_result();
	}

	return $unique;
}

/**
 * Update the profile fields name
 *
 * @param string $key
 * @param array $newOptions
 * @param string $name
 * @param string $option
 */
function updateRenamedProfileField($key, $newOptions, $name, $option)
{
	$db = database();

	$db->query('', '
		UPDATE {db_prefix}custom_fields_data
		SET value = {string:new_value}
		WHERE variable = {string:current_column}
			AND value = {string:old_value}
			AND id_member > {int:no_member}',
		[
			'no_member' => 0,
			'new_value' => $newOptions[$key],
			'current_column' => $name,
			'old_value' => $option,
		]
	);
}

/**
 * Update the custom profile fields active status on/off
 *
 * @param int[] $enabled
 */
function updateRenamedProfileStatus($enabled)
{
	$db = database();

	// Do the updates
	$db->query('', '
		UPDATE {db_prefix}custom_fields
		SET active = CASE WHEN id_field IN ({array_int:id_cust_enable}) THEN 1 ELSE 0 END',
		[
			'id_cust_enable' => $enabled,
		]
	);
}

/**
 * Update the profile field
 *
 * @param array $field_data
 */
function updateProfileField($field_data)
{
	$db = database();

	// The fully qualified name for rows is here because it's a reserved word in MariaDB 10.2.4+ and quoting would be different for MySQL/MariaDB and PSQL
	$db->query('', '
		UPDATE {db_prefix}custom_fields
		SET
			field_name = {string:field_name}, field_desc = {string:field_desc},
			field_type = {string:field_type}, field_length = {int:field_length},
			field_options = {string:field_options}, show_reg = {int:show_reg},
			show_display = {int:show_display}, show_memberlist = {int:show_memberlist},
			show_profile = {string:show_profile}, private = {int:private},
			active = {int:active}, default_value = {string:default_value},
			can_search = {int:can_search}, bbc = {int:bbc}, mask = {string:mask},
			enclose = {string:enclose}, placement = {int:placement}, {db_prefix}custom_fields.rows = {int:rows},
			cols = {int:cols}
		WHERE id_field = {int:current_field}',
		[
			'field_length' => $field_data['field_length'],
			'show_reg' => $field_data['show_reg'],
			'show_display' => $field_data['show_display'],
			'show_memberlist' => $field_data['show_memberlist'],
			'private' => $field_data['private'],
			'active' => $field_data['active'],
			'can_search' => $field_data['can_search'],
			'bbc' => $field_data['bbc'],
			'current_field' => $field_data['current_field'],
			'field_name' => $field_data['field_name'],
			'field_desc' => $field_data['field_desc'],
			'field_type' => $field_data['field_type'],
			'field_options' => $field_data['field_options'],
			'show_profile' => $field_data['show_profile'],
			'default_value' => $field_data['default_value'],
			'mask' => $field_data['mask'],
			'enclose' => $field_data['enclose'],
			'placement' => $field_data['placement'],
			'rows' => $field_data['rows'],
			'cols' => $field_data['cols'],
		]
	);
}

/**
 * Updates the viewing order for profile fields
 * Done as a CASE WHEN one two three ELSE 0 END in place of many updates
 *
 * @param string $replace constructed as WHEN fieldname=value THEN new viewvalue WHEN...
 */
function updateProfileFieldOrder($replace)
{
	$db = database();

	$db->query('', '
		UPDATE {db_prefix}custom_fields
		SET vieworder = CASE ' . $replace . ' ELSE 0 END',
		['']
	);
}

/**
 * Deletes selected values from old profile field selects
 *
 * @param string[] $newOptions
 * @param string $fieldname
 */
function deleteOldProfileFieldSelects($newOptions, $fieldname)
{
	$db = database();

	$db->query('', '
		DELETE FROM {db_prefix}custom_fields_data
		WHERE variable = {string:current_column}
			AND value NOT IN ({array_string:new_option_values})
			AND id_member > {int:no_member}',
		[
			'no_member' => 0,
			'new_option_values' => $newOptions,
			'current_column' => $fieldname,
		]
	);
}

/**
 * Used to add a new custom profile field
 *
 * @param array $field
 */
function addProfileField($field)
{
	$db = database();

	$db->insert('',
		'{db_prefix}custom_fields',
		[
			'col_name' => 'string', 'field_name' => 'string', 'field_desc' => 'string',
			'field_type' => 'string', 'field_length' => 'string', 'field_options' => 'string',
			'show_reg' => 'int', 'show_display' => 'int', 'show_memberlist' => 'int', 'show_profile' => 'string',
			'private' => 'int', 'active' => 'int', 'default_value' => 'string', 'can_search' => 'int',
			'bbc' => 'int', 'mask' => 'string', 'enclose' => 'string', 'placement' => 'int', 'vieworder' => 'int',
			'rows' => 'int', 'cols' => 'int'
		],
		[
			$field['col_name'], $field['field_name'], $field['field_desc'],
			$field['field_type'], $field['field_length'], $field['field_options'],
			$field['show_reg'], $field['show_display'], $field['show_memberlist'], $field['show_profile'],
			$field['private'], $field['active'], $field['default_value'], $field['can_search'],
			$field['bbc'], $field['mask'], $field['enclose'], $field['placement'], $field['vieworder'],
			$field['rows'], $field['cols']
		],
		['id_field']
	);
}

/**
 * Delete all user data for a specified custom profile field
 *
 * @param string $name
 */
function deleteProfileFieldUserData($name)
{
	$db = database();

	// Delete the user data first.
	$db->query('', '
		DELETE FROM {db_prefix}custom_fields_data
		WHERE variable = {string:current_column}
			AND id_member > {int:no_member}',
		[
			'no_member' => 0,
			'current_column' => $name,
		]
	);
}

/**
 * Deletes a custom profile field.
 *
 * @param int $id
 */
function deleteProfileField($id)
{
	$db = database();

	$db->query('', '
		DELETE FROM {db_prefix}custom_fields
		WHERE id_field = {int:current_field}',
		[
			'current_field' => $id,
		]
	);
}

/**
 * Update the display cache, needed after editing or deleting a custom profile field
 */
function updateDisplayCache()
{
	$db = database();

	$fields = $db->fetchQuery('
		SELECT 
			col_name, field_name, field_type, bbc, enclose, placement, vieworder
		FROM {db_prefix}custom_fields
		WHERE show_display = {int:is_displayed}
			AND active = {int:active}
			AND private != {int:not_owner_only}
			AND private != {int:not_admin_only}
		ORDER BY vieworder',
		[
			'is_displayed' => 1,
			'active' => 1,
			'not_owner_only' => 2,
			'not_admin_only' => 3,
		]
	)->fetch_callback(
		function ($row) {
			return [
				'colname' => strtr($row['col_name'], ['|' => '', ';' => '']),
				'title' => strtr($row['field_name'], ['|' => '', ';' => '']),
				'type' => $row['field_type'],
				'bbc' => $row['bbc'] ? 1 : 0,
				'placement' => !empty($row['placement']) ? $row['placement'] : 0,
				'enclose' => !empty($row['enclose']) ? $row['enclose'] : '',
			];
		}
	);

	updateSettings(['displayFields' => serialize($fields)]);
}

/**
 * Loads all the custom fields in the system, active or not
 */
function loadAllCustomFields()
{
	$db = database();

	// Get the names of any custom fields.
	$custom_field_titles = [];
	$db->fetchQuery('
		SELECT
			col_name, field_name, bbc
		FROM {db_prefix}custom_fields',
		[]
	)->fetch_callback(
		function ($row) use (&$custom_field_titles) {
			$custom_field_titles['customfield_' . $row['col_name']] = [
				'title' => $row['field_name'],
				'parse_bbc' => $row['bbc'],
			];
		}
	);

	return $custom_field_titles;
}

/**
 * Load all the available mention types
 *
 * What it does:
 *
 * - Scans the ElkArte\Mentions\MentionType\Notifications directory for available classes
 *
 * @return array
 */
function getAvailableNotifications()
{
	$glob = new GlobIterator(SOURCEDIR . '/ElkArte/Mentions/MentionType/Notification/*.php', FilesystemIterator::SKIP_DOTS);
	$types = [];

	// For each file found, return its FQN
	foreach ($glob as $file)
	{
		$class_name = '\\ElkArte\\Mentions\\MentionType\\Notification\\' . $file->getBasename('.php');
		$types[] = $class_name;
	}

	return $types;
}

/**
 * Returns the modules for the given mentions
 *
 * What it does:
 *
 * - Calls each module static function ::getModules
 * - Called from ManageFeatures as part of notification settings
 *
 * @param string[] $enabled_mentions
 *
 * @return array
 */
function getMentionsModules($enabled_mentions)
{
	$modules = [];

	foreach ($enabled_mentions as $mention)
	{
		$class_name = '\\ElkArte\\Mentions\\MentionType\\Event\\' . ucfirst($mention);
		if (class_exists($class_name))
		{
			$modules = $class_name::getModules($modules);
		}
	}

	return $modules;
}

/**
 * Loads available FrontPage controllers for selection in the look/layout area of the ACP
 *
 * What it does:
 *
 * - Scans the core controller directory and each addon's Controller directory
 * - Checks if found files have a static frontPageOptions method
 *
 * @return array
 */
function getFrontPageControllers()
{
	global $txt, $modSettings;

	$classes = [];

	$glob = new GlobIterator(CONTROLLERDIR . '/*.php', FilesystemIterator::SKIP_DOTS);
	$classes = array_merge($classes, scanFileSystemForControllers($glob, '\\ElkArte\\Controller\\'));

	// Addons follow PSR-4: Addons\{Addon}\Controller\{Controller}
	foreach (glob(ADDONSDIR . '/*/Controller', GLOB_ONLYDIR) ?: [] as $controller_dir)
	{
		$addon = basename(dirname($controller_dir));
		$glob = new GlobIterator($controller_dir . '/*.php', FilesystemIterator::SKIP_DOTS);
		$classes = array_merge($classes, scanFileSystemForControllers($glob, '\\Addons\\' . $addon . '\\Controller\\'));
	}

	$front_pages = [];
	$options = [];

	foreach ($classes as $class_name)
	{
		// Let the controller load any language strings it needs and gather its options
		$front_page_options = $class_name::frontPageOptions();
		if (!empty($front_page_options))
		{
			$options = array_merge($options, $front_page_options);
		}

		// Core controllers use "<Name>_Controller", addons may use just "<Name>"
		$class_parts = explode('\\', $class_name);
		$fileName = end($class_parts);
		$front_pages[$class_name] = $txt[$fileName . '_Controller'] ?? $txt[$fileName] ?? $fileName;
	}

	// Keep an already configured controller selectable even if it was not discovered,
	// so saving the form cannot silently reset a front page provided by an addon.
	if (!empty($modSettings['front_page'])
		&& !isset($front_pages[$modSettings['front_page']])
		&& class_exists($modSettings['front_page'])
		&& in_array('frontPageHook', get_class_methods($modSettings['front_page'])))
	{
		$class_parts = explode('\\', $modSettings['front_page']);
		$fileName = end($class_parts);
		$front_pages[$modSettings['front_page']] = $txt[$fileName . '_Controller'] ?? $txt[$fileName] ?? $fileName;
	}

	$config_vars = [['select', 'front_page', $front_pages]];
	array_unshift($config_vars[0][2], $txt['default']);

	return array_merge($config_vars, $options);
}

/**
 * Find controllers in a directory that can be used as the forum front page
 *
 * @param \GlobIterator $iterator
 * @param string $namespace
 *
 * @return string[] Fully qualified controller class names
 */
function scanFileSystemForControllers($iterator, $namespace = '')
{
	$controllers = [];

	foreach ($iterator as $file)
	{
		$fileName = $file->getBasename('.php');
		$className = $namespace . $fileName;

		if (!class_exists($className))
		{
			continue;
		}

		if (is_subclass_of($className, '\\ElkArte\\AbstractController') && $className::canFrontPage())
		{
			$controllers[] = $className;
		}
	}

	return $controllers;
}
