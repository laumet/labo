<?php
if (!isset($_POST['row_id']) ||
	$_POST['row_id'] == null ||
	$_POST['row_id'] == '' ||
	!isset($_POST['index']) ||
	$_POST['index'] == null ||
	$_POST['index'] == ''
) {
	exit ('ko-request_not_valid (save_row 1)');
}

include 'inc/check_hability.php';

require_once 'inc/connect_db.php';

include '../inc/site_default.php';

// scope of the writes: only a row the module shows to the user (modules/inc/row_scope.php)
require_once 'inc/row_scope.php';

// get generator index to check save rights
$d_generator = $db->prepare('SELECT * FROM generator WHERE id = :index');
$d_generator->execute(array('index' => $_POST['index']));
$generator = $d_generator->fetch(PDO::FETCH_ASSOC);
$d_generator->closeCursor();

if (!$generator) {
	exit ('ko-request_not_valid (save_row 2)');
}

// module without table: nothing to save
if (!empty($generator['file_include'])) {
	exit ('ko-request_not_valid (file module)');
}

// if plugin, break the way and go to plugin file 'save.php'
if (strpos($generator['table_name'], '/plugins/') !== false) {
	include '../plugins/' . substr($generator['table_name'], 9) . '/save.php';
	exit();
}

if ($generator['can_edit'] != 1) {
	exit ('ko-not_authorised (save_row)');
}

// page_with_modules: rights of the user for this module (set by check_hability.php from module_permissions)
if (labo_page_mode()) {
	if (!isset($authorisation) || $authorisation['can_edit'] !== 1) {
		exit ('ko-not_authorised (save_row module)');
	}
	if (strpos($_POST['row_id'], 'new_row') !== false && $authorisation['can_add'] !== 1) {
		exit ('ko-not_authorised (save_row module add)');
	}
}

// "see as" is a preview: the row is saved with the rights and the identity of the logged-in user
// (the audit line of the write keeps both, see below)

if ($generator['display'] == null || $generator['display'] == '') {
	exit('ko-impossible_request');
}


// route the request between insert and update !
$update = false;
if (strpos($_POST['row_id'], 'new_row') === false) {
	// the row exists and is one of the rows the module shows to the user
	$d_check_row = $db->prepare('SELECT id FROM ' . $generator['table_name'] . ' WHERE id = :id');
	$d_check_row->execute(array('id' => $_POST['row_id']));
	$check_row = $d_check_row->fetch();
	$d_check_row->closeCursor();
	if (!$check_row) {
		exit ('ko-request_not_valid (save_row 3)');
	}
	if (!labo_row_in_scope($db, $generator, $_POST['row_id'], true)) {
		labo_row_scope_refused($generator, $_POST['row_id'], 'update');
	}
	$update = true;
} 

// fields of the table of the module: written below; fields of other tables: written by their source (save_sources.php)
// or by the save action of the module

// save all inputs from display !!!
$inputs = json_decode($generator['display'], true);
// columns per role: a column the user can't see is never written (constructor_swap_functions.php labo_display_for_roles)
if (is_array($inputs)) {
	$inputs = labo_display_for_roles($inputs);
}

// run if necessary the save action named in the generator (a name, never a path)
if ($generator['save_include'] != null &&
	$generator['save_include'] != '') {
	require_once __DIR__ . '/save_actions.php';
	require_once __DIR__ . '/save_related.php';
	$save_action_file = labo_save_action_file($generator['save_include']);
	if ($save_action_file === null) {
		exit('ko-save_include_file_not_found');
	}
	include $save_action_file;
}

// fields of the other tables of the module (display entries with a source and a link, modules/inc/save_sources.php):
// taken out of the inputs here, written in the transaction after the row of the module
require_once __DIR__ . '/save_sources.php';
$labo_sources_errors = array();
$labo_sources = labo_save_sources($generator['display'], $labo_sources_errors);
if (count($labo_sources) > 0 && count($labo_sources_errors = array_merge($labo_sources_errors, labo_save_sources_check($labo_sources, $generator['table_name']))) > 0) {
	labo_log('core', 'Sources of a module not valid: not saved.', array('generator_id' => (int) $generator['id'], 'errors' => $labo_sources_errors));
	exit('ko-request_not_valid (sources)');
}
$labo_source_values = is_array($inputs) ? labo_save_sources_take($inputs, $labo_sources) : array();

if (is_countable($inputs) && count($inputs) > 0) {
	$db_request = $update ? 'UPDATE ' . $generator['table_name'] . ' SET ' : 'INSERT INTO ' . $generator['table_name'] . ' (';
	$db_values = [];

	// as some formulars can have to times the same column_name only take the first one...
	$inputs_setted = array();
	foreach($inputs as $i) {
		// "editable_on_new": a disabled field (role_short_name of a role) is given once, when the row is added
		if (!$update && isset($i['input']) && is_array($i['input']) && !empty($i['input']['editable_on_new'])) {
			unset($i['input']['attributes']['disabled']);
			unset($i['attribute']);
		}
		if (
				isset($i['column_name']) &&
				$i['column_name'] != 'none' &&
				!in_array($i['column_name'], $inputs_setted ) &&
				isset($_POST[$i['column_name']]) &&
				(
					!isset($i['attribute']) ||
					strpos($i['attribute'], 'disabled') === false
				) &&
				(
					!isset($i['input']['type']) ||
					(
						$i['input']['type'] != 'display' &&
						$i['input']['type'] != 'mailto' &&
						$i['input']['type'] != 'module' &&
						!isset($i['input']['attributes']['disabled'])
					)
				)
			) {

			array_push($inputs_setted, $i['column_name']);
			$db_values[$i['column_name']] = $_POST[$i['column_name']];
			// "pattern" of the input checked here too (the browser check can be skipped): whole value, not empty
			$pattern = isset($i['input']['attributes']['pattern']) && is_string($i['input']['attributes']['pattern']) ? $i['input']['attributes']['pattern'] : '';
			$value = $_POST[$i['column_name']];
			if ($pattern !== '' && is_string($value) && $value !== '') {
				$match = @preg_match('/^(?:' . str_replace('/', '\\/', $pattern) . ')$/u', $value);
				if ($match === 0) {
					exit('ko-invalid_value');
				}
			}
		}
	}

	// only the columns of the table are written: a field of the display that is not one (a column of a joined table,
	// a field added by mistake) is left out and logged, it no longer blocks every save of the module
	$d_table_columns = $db->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t');
	$d_table_columns->execute(array('t' => $generator['table_name']));
	$table_columns = $d_table_columns->fetchAll(PDO::FETCH_COLUMN);
	$not_columns = array_values(array_diff(array_keys($db_values), $table_columns));
	if (count($table_columns) > 0 && count($not_columns) > 0) {
		labo_log('core', 'Fields of the display that are not columns of the table: not written.', array(
			'generator_id' => (int) $generator['id'], 'table' => $generator['table_name'], 'fields' => $not_columns));
		$db_values = array_diff_key($db_values, array_flip($not_columns));
	}
	// a field the user can't see (plugin of field access, modules/inc/field_access.php) is never written
	if ($update) {
		$db_values = labo_field_access_writable($db, $generator['table_name'], $_POST['row_id'], $db_values);
	}

	// an empty field of a numeric or date column (number, empty choice of a db_selector): NULL if the column accepts it
	// (strict mode refuses '' in these columns, the row would not be saved)
	$empty_keys = array_keys(array_filter($db_values, function ($v) { return $v === ''; }));
	if (count($empty_keys) > 0) {
		$d_types = $db->prepare('SELECT column_name AS c, data_type AS t, is_nullable AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t');
		$d_types->execute(array('t' => $generator['table_name']));
		foreach ($d_types->fetchAll(PDO::FETCH_ASSOC) as $col_type) {
			if (in_array($col_type['c'], $empty_keys, true) && $col_type['n'] === 'YES'
				&& in_array(strtolower($col_type['t']), array('tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double', 'date', 'datetime', 'timestamp', 'time', 'year'), true)) {
				$db_values[$col_type['c']] = null;
			}
		}
	}

	// columns ending with _enc: encrypted (inc/crypto_functions.php), never written in clear
	$enc_columns = array_values(array_filter(array_keys($db_values), 'labo_enc_column'));
	// values in clear: the audit log compares them with the row (names of the columns changed, never the values)
	$audit_plain = $db_values;
	// a value shown locked, or a value of the db that can't be read now (no key, other key: the field shows 🔒,
	// a number field shows it empty), is never overwritten
	$enc_current = array();
	if ($update && count($enc_columns) > 0) {
		$d_enc = $db->prepare('SELECT ' . implode(', ', $enc_columns) . ' FROM ' . $generator['table_name'] . ' WHERE id = :id');
		$d_enc->execute(array('id' => $_POST['row_id']));
		$enc_current = $d_enc->fetch(PDO::FETCH_ASSOC) ?: array();
		$d_enc->closeCursor();
	}
	foreach ($enc_columns as $column) {
		$value = $db_values[$column];
		if ($value === LABO_ENC_LOCKED || (isset($enc_current[$column]) && labo_enc_is_cipher($enc_current[$column]) && labo_decrypt($enc_current[$column], $column) === LABO_ENC_LOCKED)) {
			unset($db_values[$column]);
			continue;
		}
		if ($value === null || $value === '') {
			continue;
		}
		if (!labo_enc_available()) {
			labo_log('security', 'Row not saved: LABO_ENC_KEY missing.', array('table' => $generator['table_name'], 'column' => $column));
			exit('ko-enc_key_missing');
		}
		$db_values[$column] = labo_encrypt(is_scalar($value) ? (string) $value : json_encode($value), $column);
	}

	// only locked fields sent: nothing to change
	if ($update && count($db_values) === 0) {
		exit('ok-done');
	}
	$db_fields_1 = implode(', ', array_map(function ($c) use ($update) { return $update ? $c . ' = :' . $c : $c; }, array_keys($db_values)));
	$db_fields_2 = implode(', ', array_map(function ($c) { return ':' . $c; }, array_keys($db_values)));

	// the row id has its own placeholder name: a column "id" in the display would otherwise use :id twice,
	// which native prepares (connect_db.php) refuse (SQLSTATE HY093)
	$db_request .= $update ? 
		$db_fields_1 . ' WHERE id = :labo_row_id' :
		$db_fields_1 . ') VALUES (' . $db_fields_2 . ' )';
	if ($update) {
		$db_values['labo_row_id'] = $_POST['row_id'];
	}
	
	// a new row that looks like an existing one (plugins, modules/inc/duplicates.php): the user confirms first
	if (!$update) {
		require_once __DIR__ . '/duplicates.php';
		$duplicates = labo_duplicates_answer($db, $generator['table_name'], $audit_plain);
		if ($duplicates !== null) {
			exit($duplicates);
		}
	}

	// in a transaction: the row written must still be (update) or be (insert) in the scope of the module,
	// a write can't move a row out of what the user sees, nor add a row he could not see
	try {
		$db->beginTransaction();
		$audit_plain = array_intersect_key($audit_plain, $db_values);
		$audit_columns = $update
			? labo_audit_changed_columns($db, $generator['table_name'], $_POST['row_id'], $audit_plain)
			: array_keys(array_filter($audit_plain, function ($v) { return $v !== null && $v !== ''; }));
		// content history (inc/history_functions.php): the row before the write
		$history_before = $update ? labo_history_snapshot($db, $generator['table_name'], $_POST['row_id']) : null;
		$db_exec = $db->prepare($db_request);
		if (!$db_exec->execute($db_values)) {
			$db->rollBack();
			exit('ko-fail_writing_in_db');
		}
		$written_id = $update ? $_POST['row_id'] : $db->lastInsertId();
		// fields of the other tables of the module (save_sources.php): true, or a ko- answer and nothing is written
		$sources_written = labo_save_sources_write($db, $generator, $written_id, $labo_sources, $labo_source_values);
		if ($sources_written !== true) {
			$db->rollBack();
			labo_audit_release($db);
			exit(is_string($sources_written) && strpos($sources_written, 'ko-') === 0 ? $sources_written : 'ko-fail_writing_in_db');
		}
		// save action with $save_after_write: the other tables of the row (e.g. the child line of a new person), in this
		// transaction (modules/inc/save_related.php); true, or a ko- answer and nothing is written
		if (isset($save_after_write) && is_callable($save_after_write)) {
			$after_write = $save_after_write($db, $written_id, $update);
			if ($after_write !== true) {
				$db->rollBack();
				labo_audit_release($db);
				exit(is_string($after_write) && strpos($after_write, 'ko-') === 0 ? $after_write : 'ko-fail_writing_in_db');
			}
		}
		if (!labo_row_in_scope($db, $generator, $written_id, true)) {
			$db->rollBack();
			labo_row_scope_refused($generator, $written_id, $update ? 'update out of the scope' : 'insert out of the scope');
		}
		// audit log (inc/audit_functions.php) and content history (inc/history_functions.php): committed with the row,
		// or the row is not written
		$audit_context = array(
			'see_as_user_id' => isset($_POST['see_as']) && $_POST['see_as'] != $_SESSION['user']['id'] ? $_POST['see_as'] : null,
			'generator_id' => $generator['id'], 'table' => $generator['table_name'], 'row_id' => $written_id, 'columns' => $audit_columns
		);
		if (!labo_audit($db, $update ? 'update' : 'insert', $audit_context)
			|| !labo_history_record($db, $update ? 'update' : 'insert', $generator['table_name'], $written_id, $history_before,
				labo_history_snapshot($db, $generator['table_name'], $written_id), $audit_context)) {
			$db->rollBack();
			labo_audit_release($db);
			exit('ko-audit_failed');
		}
		$db->commit();
		labo_audit_release($db);
		// the other views of the row on the screen (save_related.php labo_modules_showing)
		labo_written_table($generator['table_name']);
		header('X-Labo-Modules: ' . implode(',', labo_modules_showing($db, labo_written_table())));
		// id of the row written: a page splash opened to add a row (js/module_splash.js after_new) shows it after
		header('X-Labo-Row: ' . (int) $written_id);
		// the row is not one of the rows of the date of the content (e.g. a child who arrives next year): saved, the
		// browser says it is shown from its date (js/script.js saveRow)
		if (!labo_row_in_scope($db, $generator, $written_id)) {
			header('X-Labo-Other-Date: 1');
		}
		// the security save of the row is no longer needed (modules/inc/drafts.php)
		require_once __DIR__ . '/drafts.php';
		if (isset($_SESSION['labo_drafts']) && is_array($_SESSION['labo_drafts'])) {
			labo_draft_forget($_SESSION['labo_drafts'], $_POST['index'], $_POST['row_id']);
		}
	} catch (PDOException $e) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		// 1062: the values already exist in another row (UNIQUE key, e.g. role + module in module_permissions)
		if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
			exit('ko-duplicate_entry');
		}
		labo_log('database', 'Row could not be saved.', array(
			'table' => $generator['table_name'],
			'error' => $e->getMessage()
		));
		exit('ko-fail_writing_in_db');
	}

	if (!empty($generator['reset_session']) && isset($_SESSION[$generator['reset_session']])) {
	    unset($_SESSION[$generator['reset_session']]);
	}
	/*
	echo 'ok-';
	var_dump($db_exec->errorInfo());
	var_dump($db_values);
	echo $db_request;
	*/
	if (isset($return_string) && strpos($return_string, 'updatePage') !== false)  {
		exit('ok-rs-' . $return_string);
	}

	if (isset($return_values)) {
		exit('ok-rv-' . json_encode($return_values));
	}
	if (isset($return_string)) {
		exit('ok-rs-' . $return_string);
	}

	exit('ok-done');
}

exit('ko-no_exiting_before');