<?php
// SECURITY SAVE (drafts): the changes not saved yet of the rows on the screen are kept in the session of the server
// (never in the browser: the values can be personal or encrypted data), written while the user types and when the
// page is hidden or left (js/script.js labDraftSync, sendBeacon); when a module shows rows with a draft, a note offers
// to restore them (into the fields, the rows still have to be saved) or to delete them.
//   $_SESSION['labo_drafts'][module index][row id] = array('fields' => column => value, 'time' => unix time)
// a save of the row (save_row.php) or its delete (delete_row.php) removes its draft; the logout empties the session.
// POST op: put (drafts: JSON list of {index, row, fields}), list (indexes: "27,28"), delete (keys: JSON list of
// {index, row}). Only the drafts of the user, in his own session: nothing is read from the database.
// readme: "Security save"

const LABO_DRAFTS_MAX_ROWS = 100;
const LABO_DRAFTS_MAX_FIELDS = 300;
const LABO_DRAFTS_MAX_BYTES = 2000000;

function labo_draft_key_ok ($index, $row) {
	return is_scalar($index) && preg_match('/^[A-Za-z0-9_]{1,64}$/D', (string) $index)
		&& is_scalar($row) && preg_match('/^[A-Za-z0-9_]{1,64}$/D', (string) $row);
}

// a value of a field: text, or a list of texts (multiple select, checkboxes)
function labo_draft_value_ok ($value) {
	if (is_string($value)) {
		return true;
	}
	if (!is_array($value) || count($value) > 500 || array_values($value) !== $value) {
		return false;
	}
	foreach ($value as $v) {
		if (!is_string($v)) {
			return false;
		}
	}
	return true;
}

// drafts given by the browser merged into the session drafts: true or a ko- text
function labo_drafts_put (array &$store, $json, $now) {
	$list = is_string($json) ? json_decode($json, true) : null;
	if (!is_array($list)) {
		return 'ko-request_not_valid';
	}
	foreach ($list as $d) {
		if (!is_array($d) || !isset($d['index'], $d['row'], $d['fields']) || !labo_draft_key_ok($d['index'], $d['row'])
			|| !is_array($d['fields']) || count($d['fields']) > LABO_DRAFTS_MAX_FIELDS) {
			return 'ko-request_not_valid';
		}
		$fields = array();
		foreach ($d['fields'] as $column => $value) {
			if (!is_string($column) || !preg_match('/^[A-Za-z0-9_\-\[\]]{1,128}$/D', $column) || !labo_draft_value_ok($value)) {
				return 'ko-request_not_valid';
			}
			$fields[$column] = $value;
		}
		if (count($fields) === 0) {
			continue;
		}
		$store[(string) $d['index']][(string) $d['row']] = array('fields' => $fields, 'time' => (int) $now);
	}
	$rows = 0;
	foreach ($store as $rows_of) {
		$rows += count($rows_of);
	}
	if ($rows > LABO_DRAFTS_MAX_ROWS || strlen(json_encode($store)) > LABO_DRAFTS_MAX_BYTES) {
		return 'ko-draft_too_big';
	}
	return true;
}

// drafts of the modules asked: index => row => array('fields', 'time')
function labo_drafts_of (array $store, $indexes) {
	$out = array();
	foreach (explode(',', is_string($indexes) ? $indexes : '') as $index) {
		if ($index !== '' && isset($store[$index]) && count($store[$index]) > 0) {
			$out[$index] = $store[$index];
		}
	}
	return $out;
}

function labo_draft_forget (array &$store, $index, $row) {
	$index = (string) $index;
	$row = (string) $row;
	if (isset($store[$index][$row])) {
		unset($store[$index][$row]);
		if (count($store[$index]) === 0) {
			unset($store[$index]);
		}
	}
}

// included by labo_actions.php (to_do drafts)
if (isset($_POST['to_do']) && $_POST['to_do'] === 'drafts') {
	if (!isset($_SESSION['labo_drafts']) || !is_array($_SESSION['labo_drafts'])) {
		$_SESSION['labo_drafts'] = array();
	}
	$op = isset($_POST['op']) ? $_POST['op'] : '';
	if ($op === 'put') {
		$store = $_SESSION['labo_drafts'];
		$put = labo_drafts_put($store, isset($_POST['drafts']) ? $_POST['drafts'] : null, time());
		if ($put !== true) {
			exit($put);
		}
		$_SESSION['labo_drafts'] = $store;
		exit('ok-draft_saved');
	}
	if ($op === 'list') {
		exit('ok-' . json_encode((object) labo_drafts_of($_SESSION['labo_drafts'], isset($_POST['indexes']) ? $_POST['indexes'] : ''),
			JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP));
	}
	if ($op === 'delete') {
		$keys = isset($_POST['keys']) && is_string($_POST['keys']) ? json_decode($_POST['keys'], true) : null;
		if (!is_array($keys)) {
			exit('ko-request_not_valid');
		}
		foreach ($keys as $k) {
			if (is_array($k) && isset($k['index'], $k['row']) && labo_draft_key_ok($k['index'], $k['row'])) {
				labo_draft_forget($_SESSION['labo_drafts'], $k['index'], $k['row']);
			}
		}
		exit('ok-draft_deleted');
	}
	exit('ko-request_not_valid');
}
