<?php
// PLUGIN CONFIDENTIAL: one field of one row (e.g. the street of a mother) seen only by the roles and users chosen.
// Tables: confidential_holder (users with the pass: they see every restricted field and choose who sees it),
// confidential_field (table, row, column, allowed_roles: role short names, allowed_users: user ids; comma lists).
// Applied by the core (modules/inc/field_access.php): others see "🔒 restricted", read only, never written.
// Super-admins see every field; only the holders of the pass choose. readme.txt of the plugin.

// the tables of the plugin are installed
function labo_confidential_ready ($db) {
	static $ready = null;
	if ($ready === null) {
		$d = $db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ("confidential_holder", "confidential_field")');
		$ready = (int) $d->fetchColumn() === 2;
	}
	return $ready;
}

// the user holds the pass
function labo_confidential_is_holder ($db, $user_id) {
	static $cache = array();
	$user_id = (int) $user_id;
	if ($user_id <= 0 || !labo_confidential_ready($db)) {
		return false;
	}
	if (!isset($cache[$user_id])) {
		$d = $db->prepare('SELECT COUNT(*) FROM confidential_holder WHERE user_id = :u AND logical_delete = 0');
		$d->execute(array('u' => $user_id));
		$cache[$user_id] = (int) $d->fetchColumn() > 0;
	}
	return $cache[$user_id];
}

// comma list => clean list
function labo_confidential_list ($text) {
	return array_values(array_filter(array_map('trim', explode(',', (string) $text)), function ($v) { return $v !== ''; }));
}

// the viewer may see a restricted field
function labo_confidential_allowed (array $field, array $viewer) {
	if (in_array((string) $viewer['id'], labo_confidential_list($field['allowed_users']), true)) {
		return true;
	}
	return count(array_intersect($viewer['roles'], labo_confidential_list($field['allowed_roles']))) > 0;
}

// key "table:row:column" => its parts, null if not valid
function labo_confidential_cell ($key) {
	return is_string($key) && preg_match('/^([a-z][a-z0-9_]{0,63}):(\d{1,10}):([a-z][a-z0-9_]{0,63})$/D', $key, $m)
		? array('table' => $m[1], 'row' => (int) $m[2], 'column' => $m[3]) : null;
}
