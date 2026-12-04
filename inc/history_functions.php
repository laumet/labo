<?php
// CONTENT HISTORY: the values before and after each write of a row (insert, update, delete, restore), so the evolution
// of the content can be followed and an old value found again; table content_history
//   written in the transaction of the write, with its audit line (inc/audit_functions.php): no history, no write
//   one line per write: changes = {"column": {"old": ..., "new": ...}} for the columns whose value changed only
//   encrypted columns (_enc): the stored cipher is kept, never the clear value (read with the key, like the table)
//   columns never kept (password, secret, token in the name): {"old": null, "new": null, "hidden": true}
//   a hard delete keeps the whole row (old values), so it can be read again
// kept as long as wanted: maintenance task history_purge (lines older than N days); right to be forgotten:
// labo_history_erase_row() removes the history of a row
// read by the super-admins: tab "Audit log" of the page Maintenance (modules/inc/audit_view_functions.php)
// readme: "Content history"
require_once __DIR__ . '/crypto_functions.php';

const LABO_HISTORY_TABLE = 'content_history';
// columns never written in the history, nor compared
const LABO_HISTORY_SKIP = array('id', 'creation_date', 'modification_date');
// a column whose name has one of these words: its values are never kept (only "changed")
const LABO_HISTORY_HIDDEN = '/password|secret|token/i';

function labo_history_table_sql () {
	return 'CREATE TABLE IF NOT EXISTS ' . LABO_HISTORY_TABLE . ' (
		id BIGINT NOT NULL AUTO_INCREMENT,
		creation_date DATETIME NOT NULL,
		actor_user_id INT(11) NULL DEFAULT NULL,
		see_as_user_id INT(11) NULL DEFAULT NULL,
		action VARCHAR(10) NOT NULL,
		generator_id INT(11) NULL DEFAULT NULL,
		table_name VARCHAR(100) NOT NULL,
		row_id VARCHAR(40) NOT NULL,
		changes MEDIUMTEXT NOT NULL,
		PRIMARY KEY (id),
		KEY table_row (table_name, row_id),
		KEY creation_date (creation_date)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
}

function labo_history_table_exists ($db, $reload = false) {
	static $exists = null;
	if ($exists === null || $reload) {
		$d = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
		$d->execute(array('t' => LABO_HISTORY_TABLE));
		$exists = (int) $d->fetchColumn() > 0;
	}
	return $exists;
}

// the row as it is in the db (in the transaction of the write: locked until the commit); null if there is none
function labo_history_snapshot ($db, $table, $row_id) {
	if (!labo_history_table_exists($db) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', (string) $table)) {
		return null;
	}
	$d = $db->prepare('SELECT * FROM ' . $table . ' WHERE id = :id FOR UPDATE');
	$d->execute(array('id' => $row_id));
	$row = $d->fetch(PDO::FETCH_ASSOC);
	$d->closeCursor();
	return $row ?: null;
}

// the changes between two states of a row (null: no row): column => old, new; hidden columns without their values
function labo_history_changes ($before, $after) {
	$before = is_array($before) ? $before : array();
	$after = is_array($after) ? $after : array();
	$changes = array();
	foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $c) {
		if (in_array($c, LABO_HISTORY_SKIP, true)) {
			continue;
		}
		$old = array_key_exists($c, $before) ? $before[$c] : null;
		$new = array_key_exists($c, $after) ? $after[$c] : null;
		if (labo_history_same($c, $old, $new)) {
			continue;
		}
		if (preg_match(LABO_HISTORY_HIDDEN, (string) $c)) {
			$changes[$c] = array('old' => null, 'new' => null, 'hidden' => true);
			continue;
		}
		$changes[$c] = array('old' => $old, 'new' => $new);
	}
	return $changes;
}

// same value: as text; an encrypted column saved again has a new cipher for the same value (compared in clear)
function labo_history_same ($column, $old, $new) {
	if ($old === null || $new === null) {
		return $old === $new;
	}
	if ((string) $old === (string) $new) {
		return true;
	}
	if (labo_enc_column($column) && labo_enc_is_cipher($old) && labo_enc_is_cipher($new)) {
		$a = labo_decrypt($old, $column);
		$b = labo_decrypt($new, $column);
		return $a !== LABO_ENC_LOCKED && $b !== LABO_ENC_LOCKED && $a === $b;
	}
	return false;
}

// writes the history of a write (in its transaction); $context: actor_user_id, see_as_user_id, generator_id
// nothing changed (an update with the same values): no line; no table content_history: nothing (true)
// returns false if the line could not be written (the caller cancels the write)
function labo_history_record ($db, $action, $table, $row_id, $before, $after, array $context = array()) {
	try {
		if (!labo_history_table_exists($db)) {
			return true;
		}
		$changes = labo_history_changes($before, $after);
		if (count($changes) === 0) {
			return true;
		}
		$int = function ($v) { return $v === null || $v === '' || !is_numeric($v) ? null : (int) $v; };
		$json = json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		if ($json === false) {
			throw new RuntimeException('changes not encoded');
		}
		$db->prepare('INSERT INTO ' . LABO_HISTORY_TABLE . ' (creation_date, actor_user_id, see_as_user_id, action, generator_id, table_name, row_id, changes)
			VALUES (:d, :a, :s, :act, :g, :t, :r, :c)')->execute(array(
			'd' => date('Y-m-d H:i:s'),
			'a' => $int(array_key_exists('actor_user_id', $context) ? $context['actor_user_id'] : (isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : null)),
			's' => $int(isset($context['see_as_user_id']) ? $context['see_as_user_id'] : null),
			'act' => substr((string) $action, 0, 10),
			'g' => $int(isset($context['generator_id']) ? $context['generator_id'] : null),
			't' => substr((string) $table, 0, 100),
			'r' => substr((string) $row_id, 0, 40),
			'c' => $json
		));
		return true;
	} catch (Throwable $e) {
		labo_log('database', 'History line not written.', array('table' => (string) $table, 'action' => (string) $action, 'error' => $e->getMessage()));
		return false;
	}
}

// history of a row, newest first; values of encrypted columns decrypted if the key is there (else LABO_ENC_LOCKED)
function labo_history_of_row ($db, $table, $row_id, $limit = 200) {
	if (!labo_history_table_exists($db)) {
		return array();
	}
	$d = $db->prepare('SELECT h.*, CONCAT_WS(" ", u.name, u.lastname) AS actor_name, CONCAT_WS(" ", s.name, s.lastname) AS see_as_name
		FROM ' . LABO_HISTORY_TABLE . ' h LEFT JOIN users u ON u.id = h.actor_user_id LEFT JOIN users s ON s.id = h.see_as_user_id
		WHERE h.table_name = :t AND h.row_id = :r ORDER BY h.id DESC LIMIT ' . max(1, min((int) $limit, 2000)));
	$d->execute(array('t' => (string) $table, 'r' => (string) $row_id));
	$lines = array();
	foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $l) {
		$changes = json_decode((string) $l['changes'], true);
		$changes = is_array($changes) ? $changes : array();
		foreach ($changes as $c => $v) {
			foreach (array('old', 'new') as $k) {
				if (isset($v[$k]) && labo_enc_column($c) && labo_enc_is_cipher($v[$k])) {
					$changes[$c][$k] = labo_decrypt($v[$k], $c);
				}
				if (isset($changes[$c][$k]) && is_string($changes[$c][$k]) && mb_strlen($changes[$c][$k], 'UTF-8') > 5000) {
					$changes[$c][$k] = mb_substr($changes[$c][$k], 0, 5000, 'UTF-8') . '…';
				}
			}
		}
		$l['changes'] = $changes;
		$lines[] = $l;
	}
	return $lines;
}

// right to be forgotten: the history of a row is removed (its audit lines stay: they hold no value)
function labo_history_erase_row ($db, $table, $row_id) {
	if (!labo_history_table_exists($db)) {
		return 0;
	}
	$d = $db->prepare('DELETE FROM ' . LABO_HISTORY_TABLE . ' WHERE table_name = :t AND row_id = :r');
	$d->execute(array('t' => (string) $table, 'r' => (string) $row_id));
	return $d->rowCount();
}

// lines older than $days days: counted ($dry_run) or removed
function labo_history_purge ($db, $days, $dry_run) {
	$limit = date('Y-m-d H:i:s', time() - (int) $days * 86400);
	$d = $db->prepare(($dry_run ? 'SELECT COUNT(*) FROM ' : 'DELETE FROM ') . LABO_HISTORY_TABLE . ' WHERE creation_date < :d');
	$d->execute(array('d' => $limit));
	return $dry_run ? (int) $d->fetchColumn() : $d->rowCount();
}

// creates the table (first setup, maintenance task upgrade_content_history; safe to run again)
function labo_history_install ($db, $dry_run = false) {
	if (labo_history_table_exists($db, true)) {
		return array('table ' . LABO_HISTORY_TABLE . ': already there');
	}
	if (!$dry_run) {
		$db->exec(labo_history_table_sql());
		labo_history_table_exists($db, true);
	}
	return array('table ' . LABO_HISTORY_TABLE . ': ' . ($dry_run ? 'would be created' : 'created'));
}
