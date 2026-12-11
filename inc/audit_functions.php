<?php
// AUDIT LOG: who did what, when, on which row (never the values): table audit_log, append only, hash chain
//   each line keeps the hash of the line before (prev_hash) and its own hash (hash of its fields + prev_hash):
//   a line changed or removed afterwards breaks the chain (maintenance/audit_check.php)
//   the app DB user should only have INSERT and SELECT on audit_log (readme: "Audit log")
// events: login ok / failed, logout, view of a sensitive module (a table with encrypted columns), insert, update,
// delete, restore, export, pdf, see as preview, person erasure, maintenance task (page Maintenance)
// without the table audit_log (installation not upgraded): the event is written in logs/audit.log
// readme: "Audit log"

require_once __DIR__ . '/history_functions.php'; // content history, written with the audit line of a write

const LABO_AUDIT_TABLE = 'audit_log';
const LABO_AUDIT_ACTIONS = array('login_ok', 'login_failed', 'logout', 'view', 'view_row', 'insert', 'update', 'delete', 'restore',
	'export', 'pdf', 'see_as', 'person_erase', 'maintenance');
// first prev_hash of the chain
const LABO_AUDIT_GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';
// named lock of the chain (GET_LOCK: no right needed on the table, kept until the write is committed)
const LABO_AUDIT_LOCK = 'labo_audit_chain';

// CREATE TABLE of audit_log (first setup and maintenance/upgrade_audit_log.php)
// no logical_delete / modification_date: a line is never changed nor deleted
function labo_audit_table_sql () {
	return 'CREATE TABLE IF NOT EXISTS ' . LABO_AUDIT_TABLE . ' (
		id BIGINT NOT NULL AUTO_INCREMENT,
		creation_date DATETIME NOT NULL,
		actor_user_id INT(11) NULL DEFAULT NULL,
		see_as_user_id INT(11) NULL DEFAULT NULL,
		action VARCHAR(30) NOT NULL,
		generator_id INT(11) NULL DEFAULT NULL,
		table_name VARCHAR(100) NULL DEFAULT NULL,
		row_id VARCHAR(40) NULL DEFAULT NULL,
		columns_changed TEXT NULL,
		ip_hash CHAR(64) NULL DEFAULT NULL,
		prev_hash CHAR(64) NOT NULL,
		hash CHAR(64) NOT NULL,
		PRIMARY KEY (id),
		KEY creation_date (creation_date),
		KEY actor_user_id (actor_user_id),
		KEY table_row (table_name, row_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
}

function labo_audit_table_exists ($db, $reload = false) {
	static $exists = null;
	if ($exists === null || $reload) {
		$d = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
		$d->execute(array('t' => LABO_AUDIT_TABLE));
		$exists = (int) $d->fetchColumn() > 0;
	}
	return $exists;
}

// hash of a line: its fields in a fixed order and the hash of the line before
function labo_audit_hash ($line) {
	$fields = array();
	foreach (array('creation_date', 'actor_user_id', 'see_as_user_id', 'action', 'generator_id', 'table_name', 'row_id', 'columns_changed', 'ip_hash', 'prev_hash') as $k) {
		$fields[] = isset($line[$k]) && $line[$k] !== null ? (string) $line[$k] : '';
	}
	return hash('sha256', json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

// IP of the request, keyed hash (sub-key of LABO_ENC_KEY): the same IP gives the same hash, the IP can't be read back
// without the key: null (a plain hash of an IPv4 is found again in seconds)
function labo_audit_ip_hash ($ip = null) {
	$ip = $ip === null ? (isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '') : (string) $ip;
	$key = labo_enc_key();
	if ($ip === '' || $key === null) {
		return null;
	}
	return bin2hex(sodium_crypto_generichash($ip, sodium_crypto_generichash('labo:audit_ip', $key)));
}

// writes an event; $context: actor_user_id (default: the logged-in user), see_as_user_id, generator_id, table, row_id,
// columns (names of the columns changed, never the values)
// in a transaction of the caller: the line is committed with the write (or rolled back with it), the lock of the
// chain is kept until labo_audit_release() or the end of the request
// returns false if the line could not be written (the caller of a write cancels it)
function labo_audit ($db, $action, array $context = array()) {
	if (!in_array($action, LABO_AUDIT_ACTIONS, true)) {
		labo_log('security', 'Audit: unknown action.', array('action' => (string) $action));
		return false;
	}
	// a past view date is read only (inc/basis_functions.php labo_view_date): no data write
	if (in_array($action, array('insert', 'update', 'delete', 'restore'), true) && function_exists('labo_view_date_read_only') && labo_view_date_read_only()) {
		labo_log('security', 'Write refused: past view date.', array('action' => $action, 'table' => isset($context['table']) ? (string) $context['table'] : ''));
		return false;
	}
	$int = function ($v) { return $v === null || $v === '' || !is_numeric($v) ? null : (int) $v; };
	$columns = isset($context['columns']) && is_array($context['columns']) ? array_values(array_map('strval', $context['columns'])) : array();
	$line = array(
		'creation_date' => date('Y-m-d H:i:s'),
		'actor_user_id' => $int(array_key_exists('actor_user_id', $context) ? $context['actor_user_id'] : (isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : null)),
		'see_as_user_id' => $int(isset($context['see_as_user_id']) ? $context['see_as_user_id'] : null),
		'action' => $action,
		'generator_id' => $int(isset($context['generator_id']) ? $context['generator_id'] : null),
		'table_name' => isset($context['table']) && $context['table'] !== '' ? substr((string) $context['table'], 0, 100) : null,
		'row_id' => isset($context['row_id']) && is_scalar($context['row_id']) && $context['row_id'] !== '' ? substr((string) $context['row_id'], 0, 40) : null,
		'columns_changed' => count($columns) > 0 ? implode(',', $columns) : null,
		'ip_hash' => labo_audit_ip_hash()
	);

	try {
		if (!labo_audit_table_exists($db)) {
			labo_log('audit', 'Audit event (no table audit_log).', $line);
			return true;
		}
		labo_audit_lock($db);
		$prev = $db->query('SELECT hash FROM ' . LABO_AUDIT_TABLE . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
		$line['prev_hash'] = $prev === false ? LABO_AUDIT_GENESIS : (string) $prev;
		$line['hash'] = labo_audit_hash($line);
		$keys = array_keys($line);
		$db->prepare('INSERT INTO ' . LABO_AUDIT_TABLE . ' (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($line);
		if (!$db->inTransaction()) {
			labo_audit_release($db);
		}
		return true;
	} catch (Throwable $e) {
		labo_log('security', 'Audit line not written.', array('action' => $action, 'error' => $e->getMessage()));
		if (!$db->inTransaction()) {
			labo_audit_release($db);
		}
		return false;
	}
}

// lock of the chain: two requests never read the same last hash
function labo_audit_lock ($db) {
	global $labo_audit_locked;
	if (!empty($labo_audit_locked)) {
		return;
	}
	if ((int) $db->query('SELECT GET_LOCK("' . LABO_AUDIT_LOCK . '", 10)')->fetchColumn() !== 1) {
		throw new RuntimeException('audit lock not obtained');
	}
	$labo_audit_locked = true;
	register_shutdown_function(function () use ($db) { labo_audit_release($db); });
}

// after the commit of a write
function labo_audit_release ($db) {
	global $labo_audit_locked;
	if (empty($labo_audit_locked)) {
		return;
	}
	$labo_audit_locked = false;
	try {
		$db->query('SELECT RELEASE_LOCK("' . LABO_AUDIT_LOCK . '")')->fetchColumn();
	} catch (Throwable $e) {
		// the lock ends with the connection
	}
}

// sensitive table: one of its columns is encrypted (name ending with _enc); its views are written in the audit log
function labo_audit_sensitive_table ($db, $table) {
	static $known = array();
	$table = (string) $table;
	if ($table === '' || strpos($table, '/') !== false) {
		return false;
	}
	if (!isset($known[$table])) {
		$d = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name LIKE :c');
		$d->execute(array('t' => $table, 'c' => '%\\' . LABO_ENC_SUFFIX));
		$known[$table] = (int) $d->fetchColumn() > 0;
	}
	return $known[$table];
}

// names of the columns whose value changes: values sent (in clear) against the row in the db (encrypted columns read)
function labo_audit_changed_columns ($db, $table, $row_id, array $new_values) {
	$columns = array_keys($new_values);
	if (count($columns) === 0) {
		return array();
	}
	$d = $db->prepare('SELECT ' . implode(', ', $columns) . ' FROM ' . $table . ' WHERE id = :id');
	$d->execute(array('id' => $row_id));
	$old = $d->fetch(PDO::FETCH_ASSOC);
	$d->closeCursor();
	if (!$old) {
		return $columns;
	}
	$changed = array();
	foreach ($columns as $c) {
		$before = $old[$c];
		if (labo_enc_column($c) && labo_enc_is_cipher($before)) {
			$before = labo_decrypt($before, $c);
		}
		$after = $new_values[$c];
		if ($before === null ? ($after !== null && $after !== '') : ((string) $before !== (string) $after)) {
			$changed[] = $c;
		}
	}
	return $changed;
}

// check of the chain: every line has the hash of its fields and the hash of the line before
// returns array(ok, lines checked, id of the first broken line or null, reason)
function labo_audit_check ($db) {
	$prev = LABO_AUDIT_GENESIS;
	$count = 0;
	$d = $db->query('SELECT * FROM ' . LABO_AUDIT_TABLE . ' ORDER BY id ASC');
	while ($line = $d->fetch(PDO::FETCH_ASSOC)) {
		$count++;
		if ($line['prev_hash'] !== $prev) {
			return array(false, $count, (int) $line['id'], 'prev_hash is not the hash of the line before (a line removed or inserted)');
		}
		if (!hash_equals(labo_audit_hash($line), (string) $line['hash'])) {
			return array(false, $count, (int) $line['id'], 'hash does not match the fields (line changed)');
		}
		$prev = $line['hash'];
	}
	return array(true, $count, null, '');
}

// a write and its audit line in one transaction (delete, restore...): false if the write or the line failed (nothing written)
// insert, update, delete, restore of a row (context table and row_id): its content history too (inc/history_functions.php)
function labo_audit_write ($db, $sql, array $params, $action, array $context) {
	try {
		$db->beginTransaction();
		$history = in_array($action, array('insert', 'update', 'delete', 'restore'), true) && !empty($context['table']) && isset($context['row_id']);
		$before = $history ? labo_history_snapshot($db, $context['table'], $context['row_id']) : null;
		if (!$db->prepare($sql)->execute($params) || !labo_audit($db, $action, $context)
			|| ($history && !labo_history_record($db, $action, $context['table'], $context['row_id'], $before,
				labo_history_snapshot($db, $context['table'], $context['row_id']), $context))) {
			$db->rollBack();
			labo_audit_release($db);
			return false;
		}
		$db->commit();
		labo_audit_release($db);
		return true;
	} catch (Throwable $e) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_audit_release($db);
		labo_log('database', 'Write not done.', array('action' => $action, 'error' => $e->getMessage()));
		return false;
	}
}

// context of an audit line for a module request (generator line found by row_scope.php: $scope_generator)
function labo_audit_module_context ($generator, $row_id = null) {
	return array(
		'see_as_user_id' => isset($_POST['see_as'], $_SESSION['user']['id']) && $_POST['see_as'] != $_SESSION['user']['id'] ? $_POST['see_as'] : null,
		'generator_id' => is_array($generator) && isset($generator['id']) ? $generator['id'] : null,
		'table' => is_array($generator) && isset($generator['table_name']) ? $generator['table_name'] : null,
		'row_id' => $row_id
	);
}

// view of a module (list) or of a row: written only if the table of the module is sensitive (labo_audit_sensitive_table)
// $index: id or text_id of the generator line
function labo_audit_module_view ($db, $index, $action, $row_id = null, $see_as_user_id = null) {
	$d = $db->prepare('SELECT id, table_name FROM generator WHERE id = :id OR text_id = :text_id');
	$d->execute(array('id' => is_numeric($index) ? (int) $index : 0, 'text_id' => (string) $index));
	$generator = $d->fetch(PDO::FETCH_ASSOC);
	$d->closeCursor();
	if (!$generator || !labo_audit_sensitive_table($db, $generator['table_name'])) {
		return;
	}
	labo_audit($db, $action, array('see_as_user_id' => $see_as_user_id, 'generator_id' => $generator['id'],
		'table' => $generator['table_name'], 'row_id' => $row_id));
}

// creates audit_log (first setup, maintenance task upgrade_audit_log; safe to run again); returns texts
function labo_audit_install ($db, $dry_run = false) {
	if (labo_audit_table_exists($db, true)) {
		return array('table ' . LABO_AUDIT_TABLE . ': already there');
	}
	if (!$dry_run) {
		$db->exec(labo_audit_table_sql());
		labo_audit_table_exists($db, true);
	}
	return array('table ' . LABO_AUDIT_TABLE . ': ' . ($dry_run ? 'would be created' : 'created'));
}
