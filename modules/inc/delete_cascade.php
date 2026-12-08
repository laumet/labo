<?php
// DELETE AS AN ENTRY ERROR (super-admins): a row that should never have been written (a duplicate, a test) is deleted
// with everything linked to it, logically (logical_delete = 1), in one transaction:
//   down: every row that points to a row of the set (foreign keys of the database, any depth), e.g. a person => its
//         child line => its enrolments, guardian links, comments;
//   up:   a row of the table of the start (e.g. person) that a row of the set points to (e.g. a guardian created with
//         the duplicate) joins the set only if nothing outside the set uses it (a parent of another child is kept);
//         never a row of another table (a class, a year are never deleted).
// Preview first (the list of the rows deleted and kept), then the delete. Each row gets an audit line "delete" whose
// columns are logical_delete and cascade:<token>; a restore of one of these rows (restore_row.php, super-admins)
// restores all the rows of the same token.
// readme: "Delete as an entry error"

const LABO_CASCADE_MAX = 500;

// foreign keys of the database to the id of $table: list of array(table, column)
function labo_cascade_refs_to ($db, $table) {
	static $cache = array();
	if (!isset($cache[$table])) {
		$d = $db->prepare('SELECT table_name AS t, column_name AS c FROM information_schema.key_column_usage
			WHERE table_schema = DATABASE() AND referenced_table_schema = DATABASE() AND referenced_table_name = :t AND referenced_column_name = "id"');
		$d->execute(array('t' => $table));
		$cache[$table] = array_map(function ($r) { return array($r['t'], $r['c']); }, $d->fetchAll(PDO::FETCH_ASSOC));
	}
	return $cache[$table];
}

// foreign keys of $table to the id of $to: list of columns
function labo_cascade_refs_from ($db, $table, $to) {
	return array_values(array_map(function ($r) { return $r[1]; }, array_filter(labo_cascade_refs_to($db, $to), function ($r) use ($table) { return $r[0] === $table; })));
}

function labo_cascade_has_logical_delete ($db, $table) {
	static $cache = array();
	if (!isset($cache[$table])) {
		$d = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = "logical_delete"');
		$d->execute(array('t' => $table));
		$cache[$table] = (int) $d->fetchColumn() === 1;
	}
	return $cache[$table];
}

// the rows of a delete as an entry error: array('rows' => "table:id" => array(table, id), 'kept' => same, 'error' => '')
function labo_cascade_plan ($db, $table, $id) {
	$set = array();
	$kept = array();
	$key = function ($t, $i) { return $t . ':' . (int) $i; };
	$todo = array(array($table, (int) $id));
	$set[$key($table, $id)] = array($table, (int) $id);
	// down from the rows of the set, then up to the rows of the start table no longer used, until nothing changes
	for ($round = 0; $round < 20; $round++) {
		while (count($todo) > 0) {
			list($t, $i) = array_shift($todo);
			foreach (labo_cascade_refs_to($db, $t) as $ref) {
				list($rt, $rc) = $ref;
				if (!labo_cascade_has_logical_delete($db, $rt)) {
					$d = $db->prepare('SELECT COUNT(*) FROM `' . $rt . '` WHERE `' . $rc . '` = :i');
					$d->execute(array('i' => $i));
					if ((int) $d->fetchColumn() > 0) {
						return array('rows' => $set, 'kept' => $kept, 'error' => 'table ' . $rt . ' points to it and has no logical delete');
					}
					continue;
				}
				$d = $db->prepare('SELECT id FROM `' . $rt . '` WHERE `' . $rc . '` = :i AND logical_delete = 0');
				$d->execute(array('i' => $i));
				foreach ($d->fetchAll(PDO::FETCH_COLUMN) as $cid) {
					if (!isset($set[$key($rt, $cid)])) {
						$set[$key($rt, $cid)] = array($rt, (int) $cid);
						$todo[] = array($rt, (int) $cid);
					}
				}
			}
			if (count($set) > LABO_CASCADE_MAX) {
				return array('rows' => $set, 'kept' => $kept, 'error' => 'more than ' . LABO_CASCADE_MAX . ' rows');
			}
		}
		// up: rows of the start table pointed to by the set
		$added = false;
		foreach ($set as $row) {
			list($t, $i) = $row;
			foreach (labo_cascade_refs_from($db, $t, $table) as $column) {
				$d = $db->prepare('SELECT `' . $column . '` FROM `' . $t . '` WHERE id = :i');
				$d->execute(array('i' => $i));
				$pid = $d->fetchColumn();
				if ($pid === false || $pid === null || isset($set[$key($table, $pid)]) || isset($kept[$key($table, $pid)])) {
					continue;
				}
				$d = $db->prepare('SELECT COUNT(*) FROM `' . $table . '` WHERE id = :i AND logical_delete = 0');
				$d->execute(array('i' => $pid));
				if ((int) $d->fetchColumn() === 0) {
					continue;
				}
				// used by a row out of the set: kept
				$used = false;
				foreach (labo_cascade_refs_to($db, $table) as $ref) {
					list($rt, $rc) = $ref;
					$d = $db->prepare('SELECT id FROM `' . $rt . '` WHERE `' . $rc . '` = :i' . (labo_cascade_has_logical_delete($db, $rt) ? ' AND logical_delete = 0' : ''));
					$d->execute(array('i' => $pid));
					foreach ($d->fetchAll(PDO::FETCH_COLUMN) as $uid) {
						if (!isset($set[$key($rt, $uid)])) {
							$used = true;
							break 2;
						}
					}
				}
				if ($used) {
					$kept[$key($table, $pid)] = array($table, (int) $pid);
				} else {
					$set[$key($table, $pid)] = array($table, (int) $pid);
					$todo[] = array($table, (int) $pid);
					$added = true;
				}
			}
		}
		if (!$added) {
			break;
		}
	}
	return array('rows' => $set, 'kept' => $kept, 'error' => '');
}

// text of a row for the preview: name columns if the table has them, else table #id
function labo_cascade_label ($db, $table, $id) {
	static $columns = array();
	if (!isset($columns[$table])) {
		$d = $db->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t');
		$d->execute(array('t' => $table));
		$columns[$table] = array_values(array_intersect(array('lastname', 'firstname', 'name', 'label', 'title'), $d->fetchAll(PDO::FETCH_COLUMN)));
	}
	$text = '';
	if (count($columns[$table]) > 0) {
		$d = $db->prepare('SELECT CONCAT_WS(" ", `' . implode('`, `', $columns[$table]) . '`) FROM `' . $table . '` WHERE id = :i');
		$d->execute(array('i' => $id));
		$text = trim((string) $d->fetchColumn());
	}
	return $table . ' #' . (int) $id . ($text !== '' ? ' (' . $text . ')' : '');
}

// preview for the browser: array('delete' => texts, 'keep' => texts, 'error')
function labo_cascade_preview ($db, $table, $id) {
	$plan = labo_cascade_plan($db, $table, $id);
	return array(
		'delete' => array_values(array_map(function ($r) use ($db) { return labo_cascade_label($db, $r[0], $r[1]); }, $plan['rows'])),
		'keep' => array_values(array_map(function ($r) use ($db) { return labo_cascade_label($db, $r[0], $r[1]); }, $plan['kept'])),
		'error' => $plan['error']
	);
}

// delete of the rows, one transaction; true or a ko- text
function labo_cascade_run ($db, $table, $id, $generator_id) {
	$plan = labo_cascade_plan($db, $table, $id);
	if ($plan['error'] !== '') {
		return 'ko-cascade_not_possible';
	}
	$token = 'cascade:' . bin2hex(random_bytes(6));
	try {
		$db->beginTransaction();
		foreach ($plan['rows'] as $row) {
			list($t, $i) = $row;
			$before = labo_history_snapshot($db, $t, $i);
			$db->prepare('UPDATE `' . $t . '` SET logical_delete = 1 WHERE id = :i')->execute(array('i' => $i));
			$context = array('generator_id' => $generator_id, 'table' => $t, 'row_id' => $i, 'columns' => array('logical_delete', $token));
			if (!labo_audit($db, 'delete', $context) || !labo_history_record($db, 'delete', $t, $i, $before, labo_history_snapshot($db, $t, $i), $context)) {
				$db->rollBack();
				labo_audit_release($db);
				return 'ko-audit_failed';
			}
		}
		$db->commit();
		labo_audit_release($db);
	} catch (PDOException $e) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_log('database', 'Delete as an entry error failed.', array('table' => $table, 'row' => (int) $id, 'error' => $e->getMessage()));
		return 'ko-fail_logical_deleting_in_db';
	}
	return true;
}

// token of the last delete of a row if it was a delete as an entry error, else null
function labo_cascade_token_of ($db, $table, $id) {
	if (!function_exists('labo_audit_table_exists') || !labo_audit_table_exists($db)) {
		return null;
	}
	$d = $db->prepare('SELECT columns_changed FROM ' . LABO_AUDIT_TABLE . ' WHERE action = "delete" AND table_name = :t AND row_id = :r ORDER BY id DESC LIMIT 1');
	$d->execute(array('t' => $table, 'r' => (string) (int) $id));
	$columns = (string) $d->fetchColumn();
	return preg_match('/(?:^|,)(cascade:[0-9a-f]{12})(?:,|$)/', $columns, $m) ? $m[1] : null;
}

// restore of all the rows of a delete as an entry error (still deleted), one transaction; true or a ko- text
function labo_cascade_restore ($db, $token, $generator_id) {
	$d = $db->prepare('SELECT DISTINCT table_name, row_id FROM ' . LABO_AUDIT_TABLE . ' WHERE action = "delete" AND columns_changed LIKE :c');
	$d->execute(array('c' => '%' . $token . '%'));
	$rows = $d->fetchAll(PDO::FETCH_ASSOC);
	try {
		$db->beginTransaction();
		foreach ($rows as $r) {
			if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/D', (string) $r['table_name']) || !ctype_digit((string) $r['row_id'])) {
				continue;
			}
			$before = labo_history_snapshot($db, $r['table_name'], (int) $r['row_id']);
			$u = $db->prepare('UPDATE `' . $r['table_name'] . '` SET logical_delete = 0 WHERE id = :i AND logical_delete = 1');
			$u->execute(array('i' => (int) $r['row_id']));
			$context = array('generator_id' => $generator_id, 'table' => $r['table_name'], 'row_id' => (int) $r['row_id'], 'columns' => array('logical_delete', $token));
			if ($u->rowCount() > 0 && (!labo_audit($db, 'restore', $context)
				|| !labo_history_record($db, 'restore', $r['table_name'], (int) $r['row_id'], $before, labo_history_snapshot($db, $r['table_name'], (int) $r['row_id']), $context))) {
				$db->rollBack();
				labo_audit_release($db);
				return 'ko-audit_failed';
			}
		}
		$db->commit();
		labo_audit_release($db);
	} catch (PDOException $e) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_log('database', 'Restore of an entry error failed.', array('token' => $token, 'error' => $e->getMessage()));
		return 'ko-fail_logical_restoring_in_db';
	}
	return true;
}
