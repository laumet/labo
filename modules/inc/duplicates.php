<?php
// DUPLICATE WARNING: before a new row is written (save_row.php, save_related.php), the plugins say if it looks like
// rows that already exist (e.g. plugin school: a person with the same last and first name). The save is then refused
// with the answer
//   ko-duplicates|[{"label": .., "detail": .. (text or {"en": ..})}, ...]
// the browser shows the list (js/script.js labDuplicatesConfirm) and saves again with labo_confirm_duplicates=1 if the
// user confirms: the row is then written.
// Plugin: plugins/<name>/duplicates.php defines labo_duplicates_<name>($db, $table, array $values) (values in clear,
// columns of the table) and returns the rows found (at most 10 are shown). Used only when the lines of the plugin are
// installed (generator.source_plugin).
// readme: "Duplicate warning"

const LABO_DUPLICATES_MAX = 10;

function labo_duplicates_providers ($db) {
	static $names = null;
	if ($names !== null) {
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
		if (is_string($name) && preg_match('/^[A-Za-z0-9_]+$/D', $name) && is_file($root . '/plugins/' . $name . '/duplicates.php')) {
			require_once $root . '/plugins/' . $name . '/duplicates.php';
			if (function_exists('labo_duplicates_' . $name)) {
				$names[] = $name;
			}
		}
	}
	return $names;
}

// rows like the new one, given by the plugins: list of array('label', 'detail')
function labo_duplicates_found ($db, $table, array $values) {
	$found = array();
	foreach (labo_duplicates_providers($db) as $name) {
		try {
			$rows = call_user_func('labo_duplicates_' . $name, $db, (string) $table, $values);
		} catch (Throwable $e) {
			labo_log('database', 'Duplicate check of a plugin failed.', array('plugin' => $name, 'error' => $e->getMessage()));
			continue;
		}
		foreach (is_array($rows) ? $rows : array() as $r) {
			if (is_array($r) && isset($r['label']) && is_scalar($r['label'])) {
				$detail = isset($r['detail']) ? $r['detail'] : '';
				$found[] = array('label' => (string) $r['label'], 'detail' => is_array($detail) ? array_filter($detail, 'is_scalar') : (is_scalar($detail) ? (string) $detail : ''));
			}
		}
	}
	return array_slice($found, 0, LABO_DUPLICATES_MAX);
}

// answer of a save: null (no duplicate, or the user confirmed), or the ko-duplicates answer
function labo_duplicates_answer ($db, $table, array $values) {
	if (isset($_POST['labo_confirm_duplicates']) && $_POST['labo_confirm_duplicates'] === '1') {
		return null;
	}
	$found = labo_duplicates_found($db, $table, $values);
	if (count($found) === 0) {
		return null;
	}
	return 'ko-duplicates|' . json_encode($found, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}
