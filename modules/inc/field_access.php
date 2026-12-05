<?php
// FIELD ACCESS: a plugin can hide some fields of some rows from some users (e.g. plugin confidential: the address of
// one mother seen only by the administration). The core asks the plugins and applies the answer everywhere a field is
// shown or written:
//   read  (labo_field_access_mask, defineContent / defineRow): a hidden field gets LABO_FIELD_RESTRICTED; createInput
//         shows "🔒 restricted", read only and never sent back (no input); a module filtered on a hidden field
//         doesn't show the row (a filter would tell the value);
//   write (labo_field_access_writable, save_row.php and save_related.php): a hidden field is never written.
// A field is a stored cell: table, row id, column. A column of a joined table gives its source in the display entry:
//   "source": {"table": "person", "row": "person_id"}   (the column of the module row holding the id of the source row;
//   "column": name of the source column if it is another one)
// so the address of a person is hidden in every module that shows it (Persons, guardians of a child...).
// Plugin: plugins/<name>/field_access.php defines labo_field_access_<name>($db, array $viewer, array $cells) where $cells
// are keys "table:row:column" and $viewer = array('id' => user id, 'roles' => role short names): returns
// array('restricted' => keys of the cells with a restriction, 'hidden' => keys the viewer can't see). Used only when the
// lines of the plugin are installed (generator.source_plugin).
// Super-admins see every field (the restriction is still marked). The viewer of a read is the user of a "see as"
// preview; the writer is always the logged-in user.
// readme: "Field access (restricted fields)"

const LABO_FIELD_RESTRICTED = "\u{1F512}\u{2063}restricted";

// plugins with field_access.php whose lines are installed (read once per request; $reload: read again)
function labo_field_access_providers ($db, $reload = false) {
	static $names = null;
	if ($names !== null && !$reload) {
		return $names;
	}
	$names = array();
	$root = realpath(__DIR__ . '/../..');
	try {
		$installed = $db->query('SELECT DISTINCT source_plugin FROM generator WHERE source_plugin IS NOT NULL AND logical_delete = 0')->fetchAll(PDO::FETCH_COLUMN);
	} catch (PDOException $e) {
		$installed = array();
	}
	foreach ($installed as $name) {
		if (is_string($name) && preg_match('/^[A-Za-z0-9_]+$/D', $name) && is_file($root . '/plugins/' . $name . '/field_access.php')) {
			require_once $root . '/plugins/' . $name . '/field_access.php';
			if (function_exists('labo_field_access_' . $name)) {
				$names[] = $name;
			}
		}
	}
	return $names;
}

// the user a read is made for: the "see as" user (preview), else the logged-in user
function labo_field_access_viewer () {
	global $see_as;
	if (is_array($see_as) && isset($see_as['id'])) {
		return array('id' => (int) $see_as['id'], 'roles' => labo_view_roles());
	}
	return labo_field_access_writer();
}

// the logged-in user (writes, never a preview)
function labo_field_access_writer () {
	$roles = array();
	if (isset($_SESSION['roles']) && is_array($_SESSION['roles'])) {
		foreach ($_SESSION['roles'] as $k => $r) {
			if ($k !== 'max_level' && is_string($r) && $r !== '') { $roles[] = $r; }
		}
	}
	return array('id' => isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : 0, 'roles' => $roles);
}

// answer of the plugins for some cells: array('restricted' => key => true, 'hidden' => key => true)
function labo_field_access_cells ($db, array $viewer, array $keys) {
	$out = array('restricted' => array(), 'hidden' => array());
	$keys = array_values(array_unique($keys));
	if (count($keys) === 0) {
		return $out;
	}
	foreach (labo_field_access_providers($db) as $name) {
		try {
			$answer = call_user_func('labo_field_access_' . $name, $db, $viewer, $keys);
		} catch (Throwable $e) {
			// a plugin that can't answer hides nothing it hasn't said, but the failure is logged
			labo_log('database', 'Field access of a plugin failed.', array('plugin' => $name, 'error' => $e->getMessage()));
			continue;
		}
		foreach (array('restricted', 'hidden') as $kind) {
			foreach (isset($answer[$kind]) && is_array($answer[$kind]) ? $answer[$kind] : array() as $k) {
				$out[$kind][(string) $k] = true;
			}
		}
	}
	// super-admins see every field
	if (in_array('sa', $viewer['roles'], true)) {
		$out['hidden'] = array();
	}
	return $out;
}

// key of the stored cell of a column of a module row ($sources: column => source of the display entry)
function labo_field_access_key ($table, array $row, $column, array $sources) {
	if (isset($sources[$column])) {
		$s = $sources[$column];
		$id = isset($row[$s['row']]) ? $row[$s['row']] : null;
		return $id !== null && ctype_digit((string) $id) ? $s['table'] . ':' . (int) $id . ':' . $s['column'] : null;
	}
	return isset($row['id']) && ctype_digit((string) $row['id']) ? $table . ':' . (int) $row['id'] . ':' . $column : null;
}

// sources of the display entries (joined columns)
function labo_field_access_sources ($display) {
	$display = is_array($display) ? $display : json_decode((string) $display, true);
	$sources = array();
	foreach (is_array($display) ? $display : array() as $d) {
		if (!is_array($d) || !isset($d['column_name'], $d['source']) || !is_array($d['source'])) {
			continue;
		}
		$s = $d['source'];
		$ok = '/^[a-z][a-z0-9_]{0,63}$/D';
		if (isset($s['table'], $s['row']) && preg_match($ok, (string) $s['table']) && preg_match($ok, (string) $s['row'])) {
			$sources[$d['column_name']] = array('table' => $s['table'], 'row' => $s['row'],
				'column' => isset($s['column']) && preg_match($ok, (string) $s['column']) ? $s['column'] : $d['column_name']);
		}
	}
	return $sources;
}

// rows of a module before they are shown: hidden fields replaced by LABO_FIELD_RESTRICTED; each row gets
// __labo_fields (column => key of the stored cell) and the global $labo_field_flags (key => 'hidden' | 'restricted')
// tells createInput how to show the field; $filter: content filter of the module (a row filtered on a hidden field
// is left out)
function labo_field_access_mask ($db, $table, array $rows, $display, $filter = null) {
	global $labo_field_flags;
	if (!is_array($labo_field_flags)) {
		$labo_field_flags = array();
	}
	if (count($rows) === 0 || count(labo_field_access_providers($db)) === 0) {
		return $rows;
	}
	$sources = labo_field_access_sources($display);
	$base = array('id', 'creation_date', 'modification_date', 'logical_delete', 'can_not_be_deleted');
	$keys = array();
	foreach ($rows as $i => $row) {
		if (!is_array($row)) { continue; }
		$fields = array();
		foreach (array_keys($row) as $column) {
			if (in_array($column, $base, true) || !is_string($column)) { continue; }
			$key = labo_field_access_key($table, $row, $column, $sources);
			if ($key !== null) { $fields[$column] = $key; $keys[] = $key; }
		}
		$rows[$i]['__labo_fields'] = $fields;
	}
	$access = labo_field_access_cells($db, labo_field_access_viewer(), $keys);
	foreach ($rows as $i => $row) {
		if (!is_array($row) || !isset($row['__labo_fields'])) { continue; }
		foreach ($row['__labo_fields'] as $column => $key) {
			if (isset($access['hidden'][$key])) {
				$rows[$i][$column] = LABO_FIELD_RESTRICTED;
				$labo_field_flags[$key] = 'hidden';
				if (is_array($filter) && isset($filter['column']) && $filter['column'] === $column) {
					unset($rows[$i]);
					continue 2;
				}
			} else if (isset($access['restricted'][$key])) {
				$labo_field_flags[$key] = 'restricted';
			}
		}
	}
	return array_values($rows);
}

// values to write in a row of a table: the fields the logged-in user can't see are taken out (an update only: a new
// row has no restriction yet)
function labo_field_access_writable ($db, $table, $row_id, array $values) {
	if ($row_id === null || !ctype_digit((string) $row_id) || count($values) === 0 || count(labo_field_access_providers($db)) === 0) {
		return $values;
	}
	$keys = array();
	foreach (array_keys($values) as $column) {
		$keys[$column] = $table . ':' . (int) $row_id . ':' . $column;
	}
	$access = labo_field_access_cells($db, labo_field_access_writer(), array_values($keys));
	foreach ($keys as $column => $key) {
		if (isset($access['hidden'][$key])) {
			unset($values[$column]);
		}
	}
	return $values;
}
