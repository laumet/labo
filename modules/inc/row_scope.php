<?php
// SCOPE OF THE WRITES: a row can only be written (saved, deleted, restored) if it is one of the rows the module shows
// to the user: same request_from, request_where and request_values as the module (defineContent), "SESSION=>"
// values of the logged-in user (a write of a "see as" preview is done with the identity of the logged-in user).
// Without that, a row id sent by hand would write any row of the table (a teacher, the child of another class).
// Used by save_row.php (before and after an update, after an insert: in a transaction), delete_row.php, restore_row.php
// readme: "Scope of the writes"
require_once __DIR__ . '/constructor_swap_functions.php'; // stringToSession

// generator line of a request (id or text_id, as check_hability.php)
function labo_scope_generator ($db, $index) {
	$d = $db->prepare('SELECT * FROM generator WHERE id = :id OR text_id = :text_id');
	$d->execute(array('id' => $index, 'text_id' => $index));
	$generator = $d->fetch(PDO::FETCH_ASSOC);
	$d->closeCursor();
	return $generator ?: null;
}

// SQL and values of the scope of a module for one row id (null: nothing to check, a plugin module); $write: the check of
// a write, "VIEW_DATE_ALL=>" is 1 (a row of another date than the date of the content can be written, e.g. a child who
// arrives next year added today; never on a past date, read only)
function labo_row_scope_query ($generator, $row_id, $write = false) {
	$table = isset($generator['table_name']) ? (string) $generator['table_name'] : '';
	if ($table === '' || strpos($table, '/plugins/') !== false) {
		return null;
	}
	$from = isset($generator['request_from']) && $generator['request_from'] !== null ? trim((string) $generator['request_from']) : '';
	$where = isset($generator['request_where']) && $generator['request_where'] !== null ? trim((string) $generator['request_where']) : '';
	$sql = 'SELECT tb.id FROM ' . $table . ' AS tb ' . ($from !== '' ? $from . ' ' : '')
		. 'WHERE tb.id = :labo_scope_id' . ($where !== '' ? ' AND (' . $where . ')' : '') . ' LIMIT 1';

	$values = array();
	$request_values = isset($generator['request_values']) && $generator['request_values'] !== null && $generator['request_values'] !== ''
		? json_decode((string) $generator['request_values'], true) : null;
	if (is_array($request_values) && count($request_values) > 0) {
		// values of the logged-in user, never of a "see as" preview
		global $see_as;
		$saved_see_as = isset($see_as) ? $see_as : null;
		$see_as = null;
		$GLOBALS['labo_view_date_all'] = $write && !labo_view_date_read_only();
		$request_values = stringToSession($request_values);
		$GLOBALS['labo_view_date_all'] = false;
		$see_as = $saved_see_as;
		// only the names used by this SQL (native prepares refuse a value without placeholder)
		foreach ($request_values as $name => $value) {
			if (preg_match('/:' . preg_quote((string) $name, '/') . '(?![A-Za-z0-9_])/', $sql)) {
				$values[$name] = $value;
			}
		}
	}
	$values['labo_scope_id'] = $row_id;
	return array('sql' => $sql, 'values' => $values);
}

// the row is in the scope of the module (true for a plugin module: its own files check it); $write: see
// labo_row_scope_query
function labo_row_in_scope ($db, $generator, $row_id, $write = false) {
	$query = labo_row_scope_query($generator, $row_id, $write);
	if ($query === null) {
		return true;
	}
	try {
		$d = $db->prepare($query['sql']);
		$d->execute($query['values']);
		$found = $d->fetchColumn() !== false;
		$d->closeCursor();
		return $found;
	} catch (PDOException $e) {
		labo_log('database', 'Scope of a row could not be checked.', array('generator' => isset($generator['id']) ? (int) $generator['id'] : null, 'error' => $e->getMessage()));
		return false;
	}
}

// refusal of a write out of the scope, written in logs/security.log
function labo_row_scope_refused ($generator, $row_id, $action) {
	labo_log('security', 'Write out of the scope of the module refused.', array(
		'user_id' => isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null,
		'generator' => isset($generator['id']) ? (int) $generator['id'] : null,
		'row' => is_scalar($row_id) ? substr((string) $row_id, 0, 40) : null,
		'action' => $action
	));
	exit('ko-not_authorised (row scope)');
}

// ids of all the rows a module shows to the logged-in user (same scope as labo_row_in_scope, rows not deleted), in one
// query: used by the pages that list the rows of several modules (e.g. directory of the persons, plugin school);
// null for a plugin module (no scope known), array() if the scope can't be read
function labo_scope_ids ($db, $generator) {
	$query = labo_row_scope_query($generator, 0);
	if ($query === null) {
		return null;
	}
	$from = isset($generator['request_from']) && $generator['request_from'] !== null ? trim((string) $generator['request_from']) : '';
	$where = isset($generator['request_where']) && $generator['request_where'] !== null ? trim((string) $generator['request_where']) : '';
	$sql = 'SELECT tb.id FROM ' . $generator['table_name'] . ' AS tb ' . ($from !== '' ? $from . ' ' : '')
		. 'WHERE tb.logical_delete = 0' . ($where !== '' ? ' AND (' . $where . ')' : '');
	$values = $query['values'];
	unset($values['labo_scope_id']);
	try {
		$d = $db->prepare($sql);
		$d->execute($values);
		$ids = array_map('intval', $d->fetchAll(PDO::FETCH_COLUMN));
		$d->closeCursor();
		return $ids;
	} catch (PDOException $e) {
		labo_log('database', 'Scope of a module could not be read.', array('generator' => isset($generator['id']) ? (int) $generator['id'] : null, 'error' => $e->getMessage()));
		return array();
	}
}

// one row as the module shows it (request_select, request_from, request_where; values of the logged-in user): the
// columns of the joined tables and the ids of their rows (aliases of request_select), null if the row is not in the
// scope of the module; used by the writes of the other tables of a module (save_sources.php)
function labo_module_row ($db, $generator, $row_id) {
	$query = labo_row_scope_query($generator, $row_id);
	if ($query === null) {
		return null;
	}
	$select = isset($generator['request_select']) && trim((string) $generator['request_select']) !== '' ? trim((string) $generator['request_select']) : '*';
	$sql = 'SELECT ' . $select . substr($query['sql'], strlen('SELECT tb.id'));
	// values of the select too (a subquery of request_select may use a placeholder of request_values)
	$values = $query['values'];
	$request_values = isset($generator['request_values']) && $generator['request_values'] !== null && $generator['request_values'] !== ''
		? json_decode((string) $generator['request_values'], true) : null;
	if (is_array($request_values)) {
		global $see_as;
		$saved_see_as = isset($see_as) ? $see_as : null;
		$see_as = null;
		$request_values = stringToSession($request_values);
		$see_as = $saved_see_as;
		foreach ($request_values as $name => $value) {
			if (!isset($values[$name]) && preg_match('/:' . preg_quote((string) $name, '/') . '(?![A-Za-z0-9_])/', $sql)) {
				$values[$name] = $value;
			}
		}
	}
	$d = $db->prepare($sql);
	$d->execute($values);
	$row = $d->fetch(PDO::FETCH_ASSOC);
	$d->closeCursor();
	return $row ?: null;
}
