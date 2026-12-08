<?php
// WRITES OF A SAVE ACTION IN OTHER TABLES. A save action (generator.save_include, save_actions.php) can define
//   $save_after_write = function ($db, $written_id, $update) { ...; return true; }
// save_row.php calls it in the transaction of the row, just after the row is written (before the scope check, the
// audit log and the content history of the row): true, or a ko- answer and nothing is written. Used by the modules that
// show two tables (e.g. a person and its child line): the save action takes the fields of the other table out of the
// inputs ($inputs, $_POST) when it is included, then writes them with labo_save_related().
// labo_save_related: one row of another table, with the rules of save_row.php: only the columns of the table, _enc
// columns encrypted (a value locked or unreadable is never overwritten), an empty number or date => NULL, audit log and
// content history. Returns the id of the row, or a ko- text.
// readme: "Save actions writing other tables"

function labo_save_related ($db, $table, $row_id, array $values, $generator_id) {
	if (!is_string($table) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $table)) {
		return 'ko-request_not_valid';
	}
	$d = $db->prepare('SELECT column_name AS c, data_type AS t, is_nullable AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t');
	$d->execute(array('t' => $table));
	$types = array();
	foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $col) {
		$types[$col['c']] = $col;
	}
	if (count($types) === 0) {
		return 'ko-request_not_valid';
	}
	$values = array_intersect_key($values, $types);
	unset($values['id'], $values['creation_date'], $values['modification_date']);
	$update = $row_id !== null;
	// a field the user can't see (modules/inc/field_access.php) is never written
	if ($update) {
		require_once __DIR__ . '/field_access.php';
		$values = labo_field_access_writable($db, $table, $row_id, $values);
	}

	// encrypted columns, as save_row.php
	$enc_columns = array_values(array_filter(array_keys($values), 'labo_enc_column'));
	$enc_current = array();
	if ($update && count($enc_columns) > 0) {
		$d = $db->prepare('SELECT ' . implode(', ', $enc_columns) . ' FROM ' . $table . ' WHERE id = :id');
		$d->execute(array('id' => $row_id));
		$enc_current = $d->fetch(PDO::FETCH_ASSOC) ?: array();
		$d->closeCursor();
	}
	$plain = $values;
	foreach ($enc_columns as $column) {
		$value = $values[$column];
		if ($value === LABO_ENC_LOCKED || (isset($enc_current[$column]) && labo_enc_is_cipher($enc_current[$column]) && labo_decrypt($enc_current[$column], $column) === LABO_ENC_LOCKED)) {
			unset($values[$column], $plain[$column]);
			continue;
		}
		if ($value === null || $value === '') {
			continue;
		}
		if (!labo_enc_available()) {
			labo_log('security', 'Row not saved: LABO_ENC_KEY missing.', array('table' => $table, 'column' => $column));
			return 'ko-enc_key_missing';
		}
		$values[$column] = labo_encrypt(is_scalar($value) ? (string) $value : json_encode($value), $column);
	}
	// an empty field of a number or date column: NULL if the column accepts it
	foreach ($values as $column => $value) {
		if ($value === '' && $types[$column]['n'] === 'YES'
			&& in_array(strtolower($types[$column]['t']), array('tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double', 'date', 'datetime', 'timestamp', 'time', 'year'), true)) {
			$values[$column] = null;
		}
	}
	if ($update && count($values) === 0) {
		return (int) $row_id;
	}
	// a new row that looks like an existing one: the user confirms first (modules/inc/duplicates.php)
	if (!$update) {
		require_once __DIR__ . '/duplicates.php';
		$duplicates = labo_duplicates_answer($db, $table, $plain);
		if ($duplicates !== null) {
			return $duplicates;
		}
	}

	$audit_columns = $update
		? labo_audit_changed_columns($db, $table, $row_id, $plain)
		: array_keys(array_filter($plain, function ($v) { return $v !== null && $v !== ''; }));
	$history_before = $update ? labo_history_snapshot($db, $table, $row_id) : null;
	$columns = array_keys($values);
	$sql = $update
		? 'UPDATE ' . $table . ' SET ' . implode(', ', array_map(function ($c) { return $c . ' = :' . $c; }, $columns)) . ' WHERE id = :labo_row_id'
		: 'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_map(function ($c) { return ':' . $c; }, $columns)) . ')';
	if ($update) {
		$values['labo_row_id'] = $row_id;
	}
	$db->prepare($sql)->execute($values);
	$id = $update ? (int) $row_id : (int) $db->lastInsertId();

	$context = array(
		'see_as_user_id' => isset($_POST['see_as'], $_SESSION['user']['id']) && $_POST['see_as'] != $_SESSION['user']['id'] ? $_POST['see_as'] : null,
		'generator_id' => $generator_id, 'table' => $table, 'row_id' => $id, 'columns' => $audit_columns
	);
	if (!labo_audit($db, $update ? 'update' : 'insert', $context)
		|| !labo_history_record($db, $update ? 'update' : 'insert', $table, $id, $history_before, labo_history_snapshot($db, $table, $id), $context)) {
		return 'ko-audit_failed';
	}
	labo_written_table($table);
	return $id;
}

// OTHER VIEWS OF A SAVED ROW: the tables written by a save (the module row, its sources, its save action) are noted;
// after the commit, save_row.php sends in the header X-Labo-Modules the modules showing one of them (their table, or a
// join of request_from / request_select); the browser loads again these modules open elsewhere on the screen, or
// warns if they have unsaved changes (js/script.js labRefreshOtherViews)
function labo_written_table ($table = null) {
	static $tables = array();
	if ($table !== null && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', (string) $table)) {
		$tables[$table] = true;
	}
	return array_keys($tables);
}

// ids of the modules (generator lines) showing one of the tables
function labo_modules_showing ($db, array $tables) {
	if (count($tables) === 0) {
		return array();
	}
	$pattern = '/(?<![A-Za-z0-9_])(?:' . implode('|', array_map(function ($t) { return preg_quote($t, '/'); }, $tables)) . ')(?![A-Za-z0-9_])/';
	$ids = array();
	try {
		$rows = $db->query('SELECT id, table_name, request_from, request_select FROM generator WHERE logical_delete = 0')->fetchAll(PDO::FETCH_ASSOC);
	} catch (PDOException $e) {
		return array();
	}
	foreach ($rows as $g) {
		if (in_array((string) $g['table_name'], $tables, true) || preg_match($pattern, (string) $g['request_from'] . ' ' . (string) $g['request_select'])) {
			$ids[] = (int) $g['id'];
		}
	}
	return $ids;
}

// value of a field taken out of the inputs of the module (the save action writes it in another table): the value
// posted, null if not sent or if the field is not an editable field of the user (columns per role: $inputs is the
// display of the roles; read only: display, disabled); the entry is removed from $inputs so that save_row.php doesn't
// log it as "not a column"
function labo_save_take_field (array &$inputs, $column) {
	$editable = false;
	foreach ($inputs as $k => $entry) {
		if (is_array($entry) && isset($entry['column_name']) && $entry['column_name'] === $column) {
			$type = isset($entry['input']['type']) ? $entry['input']['type'] : '';
			$editable = !in_array($type, array('display', 'display_on_db', 'mailto', 'module'), true) && !isset($entry['input']['attributes']['disabled'])
				&& !(isset($entry['attribute']) && strpos((string) $entry['attribute'], 'disabled') !== false);
			unset($inputs[$k]);
		}
	}
	return $editable && isset($_POST[$column]) && is_scalar($_POST[$column]) ? (string) $_POST[$column] : null;
}
