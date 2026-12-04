<?php
// AUDIT LOG TAB: the lines of audit_log (inc/audit_functions.php) and the content history of a row
// (inc/history_functions.php), super-admins only: module without table (file_include = audit_view) on the page Maintenance
//   page:    modules/generator_table_actions/page_audit_view.php; actions: modules/inc/audit_view.php (to_do audit_view)
//   script:  modules/js/audit_view.js
// read only; each view of a content history (values) is itself written in the audit log
// readme: "Audit log tab"
require_once __DIR__ . '/plugin_install.php'; // LABO_PLUGIN_ROW_DEFAULTS, labo_install_maintenance_module
require_once __DIR__ . '/page_modules.php'; // LABO_MENU_BOTTOM
require_once __DIR__ . '/../../inc/audit_functions.php';

const LABO_AUDIT_VIEW_LIMITS = array(100, 500, 2000);

// filters given by the browser, checked: action, table, row_id, user (actor), from, to (dates Y-m-d), limit
function labo_audit_view_filters (array $post) {
	$s = function ($k, $max) use ($post) { return isset($post[$k]) && is_string($post[$k]) ? substr(trim($post[$k]), 0, $max) : ''; };
	$f = array(
		'action' => in_array($s('action', 30), LABO_AUDIT_ACTIONS, true) ? $s('action', 30) : '',
		'table' => preg_match('/^[A-Za-z0-9_\/.-]{1,100}$/', $s('table', 100)) ? $s('table', 100) : '',
		'row_id' => $s('row_id', 40),
		'user' => ctype_digit($s('user', 11)) ? (int) $s('user', 11) : 0,
		'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s('from', 10)) ? $s('from', 10) : '',
		'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s('to', 10)) ? $s('to', 10) : '',
		'limit' => in_array((int) $s('limit', 5), LABO_AUDIT_VIEW_LIMITS, true) ? (int) $s('limit', 5) : LABO_AUDIT_VIEW_LIMITS[0]
	);
	return $f;
}

// lines of the audit log, newest first, with the names of the users and the title of the module
// returns array('lines' => ..., 'more' => true if more lines match than the limit)
function labo_audit_view_lines ($db, array $f) {
	$where = array();
	$values = array();
	if ($f['action'] !== '') { $where[] = 'a.action = :action'; $values['action'] = $f['action']; }
	if ($f['table'] !== '') { $where[] = 'a.table_name = :t'; $values['t'] = $f['table']; }
	if ($f['row_id'] !== '') { $where[] = 'a.row_id = :r'; $values['r'] = $f['row_id']; }
	if ($f['user'] > 0) { $where[] = '(a.actor_user_id = :u OR a.see_as_user_id = :u2)'; $values['u'] = $f['user']; $values['u2'] = $f['user']; }
	if ($f['from'] !== '') { $where[] = 'a.creation_date >= :from'; $values['from'] = $f['from'] . ' 00:00:00'; }
	if ($f['to'] !== '') { $where[] = 'a.creation_date <= :to'; $values['to'] = $f['to'] . ' 23:59:59'; }
	$d = $db->prepare('SELECT a.id, a.creation_date, a.actor_user_id, a.see_as_user_id, a.action, a.generator_id, a.table_name, a.row_id, a.columns_changed,
			CONCAT_WS(" ", u.name, u.lastname) AS actor_name, CONCAT_WS(" ", s.name, s.lastname) AS see_as_name, g.title AS module
		FROM ' . LABO_AUDIT_TABLE . ' a
		LEFT JOIN users u ON u.id = a.actor_user_id LEFT JOIN users s ON s.id = a.see_as_user_id LEFT JOIN generator g ON g.id = a.generator_id
		' . (count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '') . '
		ORDER BY a.id DESC LIMIT ' . ($f['limit'] + 1));
	$d->execute($values);
	$lines = $d->fetchAll(PDO::FETCH_ASSOC);
	$more = count($lines) > $f['limit'];
	$lines = array_slice($lines, 0, $f['limit']);
	foreach ($lines as $i => $l) {
		$lines[$i]['module'] = $l['module'] !== null ? labo_text($l['module']) : null;
		// a write with a history: the button "History" of the line
		$lines[$i]['has_history'] = in_array($l['action'], array('insert', 'update', 'delete', 'restore'), true) && $l['table_name'] !== null && $l['row_id'] !== null;
	}
	return array('lines' => $lines, 'more' => $more);
}

// choices of the filters: the users, the tables of the audit log
function labo_audit_view_choices ($db) {
	return array(
		'users' => $db->query('SELECT id, CONCAT_WS(" ", name, lastname) AS name, username FROM users ORDER BY lastname, name')->fetchAll(PDO::FETCH_ASSOC),
		'tables' => $db->query('SELECT DISTINCT table_name FROM ' . LABO_AUDIT_TABLE . ' WHERE table_name IS NOT NULL ORDER BY table_name')->fetchAll(PDO::FETCH_COLUMN)
	);
}

// generator line of the tab: without table, bottom section of the menu
function labo_audit_view_generator_line () {
	return array_merge(LABO_PLUGIN_ROW_DEFAULTS, array(
		'can_not_be_deleted' => 1,
		'title' => '{"en":"Audit log","fr":"Journal d\'audit","de":"Audit-Protokoll"}',
		'icon' => 'audit_view', 'table_name' => '', 'file_include' => 'audit_view', 'user_type' => 'sa',
		'form' => '', 'section' => LABO_MENU_BOTTOM, 'position_in_section' => 5, 'request_select' => ''
	));
}

// installs the tab (first setup, maintenance task upgrade_audit_view; safe to run again)
function labo_audit_view_install ($db, $dry_run = false, $page_mode = null) {
	return labo_install_maintenance_module($db, labo_audit_view_generator_line(), 'Audit log', $dry_run, $page_mode);
}
