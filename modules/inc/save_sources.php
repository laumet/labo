<?php
// MODULES WRITING SEVERAL TABLES: what a module displays is what it writes. A field of another table (joined by
// request_from, at any depth) is written in its own row when its display entry gives its source with a link:
//   "source": {"table": "school_child", "row": "child_id", "link": {"column": "person_id", "to": "person"}}
//     table   the table of the field
//     row     the column of the module row (alias of request_select) holding the id of the row of this table
//     column  the column of the table if it is not the column_name of the entry (optional)
//     link    how a new row of this table is tied to the others (needed to write, see below):
//             {"column": "person_id", "to": "person"}         the new row points to the row of "to" (the table of the
//                                                              module or another source): written after it
//             {"held_by": "school_guardian", "column": "person_id"}
//                                                              the row of "held_by" points to the new row: written
//                                                              before, then the column of held_by gets its id
//     create  "always" (a new module row always gets this row, e.g. the child line of a student) or "if_filled"
//             (default: only if one of its fields is filled)
//     delete  "with" (a delete of the module row deletes this row too) or "instead" (deletes this row and not the row
//             of the module, e.g. the child line and not the person); always logical
// The same table can be given by several entries: same row, same link (checked: labo_save_sources_check).
// An entry with a source and no link is only read (field access, modules/inc/field_access.php): a save action writes it.
// Writes: save_row.php, in the transaction of the module row, after it is written: each row with labo_save_related
// (columns per role, field access, encryption, audit log, content history); the id of an existing row is always read
// again on the server from the module row (labo_module_row), never taken from the browser.
// readme: "Modules writing several tables"
require_once __DIR__ . '/save_related.php';
require_once __DIR__ . '/row_scope.php';

// sources written by a module: table => array('row', 'link' => array('column', 'to' | 'held_by'), 'create', 'delete',
// 'fields' => column_name of the entry => column of the table); $errors: what is not valid
function labo_save_sources ($display, array &$errors = array()) {
	$display = is_array($display) ? $display : json_decode((string) $display, true);
	$ok = '/^[a-z][a-z0-9_]{0,63}$/D';
	$sources = array();
	foreach (is_array($display) ? $display : array() as $entry) {
		if (!is_array($entry) || !isset($entry['column_name'], $entry['source']) || !is_array($entry['source']) || !isset($entry['source']['link'])) {
			continue;
		}
		$s = $entry['source'];
		$name = (string) $entry['column_name'];
		$link = is_array($s['link']) ? $s['link'] : array();
		$table = isset($s['table']) ? (string) $s['table'] : '';
		$row = isset($s['row']) ? (string) $s['row'] : '';
		$column = isset($s['column']) ? (string) $s['column'] : $name;
		$link_column = isset($link['column']) ? (string) $link['column'] : '';
		$to = isset($link['to']) ? (string) $link['to'] : '';
		$held_by = isset($link['held_by']) ? (string) $link['held_by'] : '';
		if (!preg_match($ok, $table) || !preg_match($ok, $row) || !preg_match($ok, $column) || !preg_match($ok, $link_column)
			|| (($to === '') === ($held_by === '')) || ($to !== '' && !preg_match($ok, $to)) || ($held_by !== '' && !preg_match($ok, $held_by))) {
			$errors[] = $name . ': source not valid (table, row, link {column, to | held_by})';
			continue;
		}
		$def = array('row' => $row, 'link' => $to !== '' ? array('column' => $link_column, 'to' => $to) : array('column' => $link_column, 'held_by' => $held_by),
			'create' => isset($s['create']) && $s['create'] === 'always' ? 'always' : 'if_filled',
			'delete' => isset($s['delete']) && in_array($s['delete'], array('with', 'instead'), true) ? $s['delete'] : '');
		if (isset($sources[$table])) {
			$known = $sources[$table];
			if ($known['row'] !== $def['row'] || $known['link'] !== $def['link']) {
				$errors[] = $name . ': ' . $table . ' given with another row or link';
				continue;
			}
			// create / delete given once is enough
			$sources[$table]['create'] = $known['create'] === 'always' || $def['create'] === 'always' ? 'always' : 'if_filled';
			$sources[$table]['delete'] = $known['delete'] !== '' ? $known['delete'] : $def['delete'];
		} else {
			$sources[$table] = $def + array('fields' => array());
		}
		$sources[$table]['fields'][$name] = $column;
	}
	return $sources;
}

// check of the sources of a module ($main: its table): links to a known table, no loop
function labo_save_sources_check (array $sources, $main) {
	$errors = array();
	foreach ($sources as $table => $s) {
		if ($table === $main) {
			$errors[] = $table . ': the table of the module is written by the module itself';
		}
		$other = isset($s['link']['to']) ? $s['link']['to'] : $s['link']['held_by'];
		if ($other !== $main && !isset($sources[$other])) {
			$errors[] = $table . ': linked to ' . $other . ', neither the table of the module nor a source';
		}
	}
	if (count($errors) === 0 && labo_save_sources_order($sources, $main) === null) {
		$errors[] = 'the links of the sources make a loop';
	}
	return $errors;
}

// order of the writes: a source after the table it points to ("to"); a source pointed by "held_by" can be written
// before its holder and the holder is updated, so "held_by" never blocks; null if the links make a loop
function labo_save_sources_order (array $sources, $main) {
	$done = array($main => true);
	$order = array();
	$pending = array_keys($sources);
	while (count($pending) > 0) {
		$progress = false;
		foreach ($pending as $i => $table) {
			$link = $sources[$table]['link'];
			if (isset($link['to']) && !isset($done[$link['to']])) {
				continue;
			}
			$order[] = $table;
			$done[$table] = true;
			unset($pending[$i]);
			$progress = true;
		}
		if (!$progress) {
			return null;
		}
	}
	return $order;
}

// values of the sources taken out of the inputs of the module (labo_save_take_field: only the fields the user can
// edit, columns per role): table => column => value
function labo_save_sources_take (array &$inputs, array $sources) {
	$values = array();
	foreach ($sources as $table => $s) {
		$values[$table] = array();
		foreach ($s['fields'] as $name => $column) {
			$value = labo_save_take_field($inputs, $name);
			if ($value !== null) {
				$values[$table][$column] = $value;
			}
		}
	}
	return $values;
}

// writes of the sources after the row of the module is written (in its transaction): true or a ko- text
function labo_save_sources_write ($db, array $generator, $main_id, array $sources, array $values) {
	if (count($sources) === 0) {
		return true;
	}
	$main = (string) $generator['table_name'];
	$order = labo_save_sources_order($sources, $main);
	if ($order === null) {
		return 'ko-request_not_valid (sources)';
	}
	$row = labo_module_row($db, $generator, $main_id);
	if ($row === null) {
		// the row is not (yet) in the scope of the module: the ids can't be read; read from the tables without the scope
		$row = array();
	}
	$ids = array($main => (int) $main_id);
	foreach ($sources as $table => $s) {
		$ids[$table] = isset($row[$s['row']]) && ctype_digit((string) $row[$s['row']]) ? (int) $row[$s['row']] : null;
	}
	$gid = (int) $generator['id'];
	foreach ($order as $table) {
		$s = $sources[$table];
		$v = isset($values[$table]) ? $values[$table] : array();
		$link = $s['link'];
		if ($ids[$table] === null && isset($link['to'])) {
			// a row of this table may exist without the module showing it yet (new module row): found by its link
			$d = $db->prepare('SELECT id FROM `' . $table . '` WHERE `' . $link['column'] . '` = :to AND logical_delete = 0 ORDER BY id LIMIT 1');
			$d->execute(array('to' => $ids[$link['to']]));
			$found = $d->fetchColumn();
			$d->closeCursor();
			$ids[$table] = $found === false ? null : (int) $found;
		}
		if ($ids[$table] !== null) {
			if (count($v) === 0) {
				continue;
			}
			$written = labo_save_related($db, $table, $ids[$table], $v, $gid);
			if (!is_int($written)) {
				return $written;
			}
			continue;
		}
		$filled = count(array_filter($v, function ($x) { return $x !== null && $x !== ''; })) > 0;
		if (!$filled && $s['create'] !== 'always') {
			continue;
		}
		if (isset($link['to'])) {
			if ($ids[$link['to']] === null) {
				continue;
			}
			$written = labo_save_related($db, $table, null, $v + array($link['column'] => $ids[$link['to']]), $gid);
			if (!is_int($written)) {
				return $written;
			}
			$ids[$table] = $written;
			continue;
		}
		// held_by: this row first, then its holder points to it
		$holder = $link['held_by'];
		if ($ids[$holder] === null) {
			continue;
		}
		$written = labo_save_related($db, $table, null, $v, $gid);
		if (!is_int($written)) {
			return $written;
		}
		$ids[$table] = $written;
		$held = labo_save_related($db, $holder, $ids[$holder], array($link['column'] => $written), $gid);
		if (!is_int($held)) {
			return $held;
		}
	}
	return true;
}

// rows a delete of the module row hits: array of array(table, id); $main_too: the row of the module is deleted too
function labo_save_sources_delete_rows ($db, array $generator, $main_id, array $sources, &$main_too) {
	$main_too = true;
	$rows = array();
	$hit = array_filter($sources, function ($s) { return $s['delete'] !== ''; });
	if (count($hit) === 0) {
		return $rows;
	}
	$row = labo_module_row($db, $generator, $main_id);
	foreach ($hit as $table => $s) {
		if ($s['delete'] === 'instead') {
			$main_too = false;
		}
		if ($row !== null && isset($row[$s['row']]) && ctype_digit((string) $row[$s['row']])) {
			$rows[] = array($table, (int) $row[$s['row']]);
		}
	}
	return $rows;
}
