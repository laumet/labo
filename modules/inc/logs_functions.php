<?php
// LOGS: read the log files of logs/ (core/logger.php: one JSON line per event, channels database, security, audit...)
// in LABO, super-admins only: module without table (file_include = logs) on the page Maintenance
//   page:    modules/generator_table_actions/page_logs.php; actions: modules/inc/logs.php (to_do logs); script: js/logs.js
// read only: the files are never changed here; the newest lines first, the end of the file only (big files)
// readme: "Logs"
require_once __DIR__ . '/plugin_install.php'; // LABO_PLUGIN_ROW_DEFAULTS, labo_plugin_table_columns, labo_install_page_module
require_once __DIR__ . '/page_modules.php'; // LABO_MENU_BOTTOM

const LABO_LOGS_LIMITS = array(100, 500, 2000);
// bytes read from the end of a file at most (filter: more, the lines asked can be far)
const LABO_LOGS_READ_MAX = 4194304;
const LABO_LOGS_READ_MAX_FILTER = 16777216;

function labo_logs_dir ($root = null) {
	return ($root === null ? __DIR__ . '/../..' : rtrim($root, '/')) . '/logs';
}

// log files: name (without .log) => size in bytes, last change (timestamp); only names of the logger (a-z, 0-9, _ -)
function labo_logs_files ($root = null) {
	$files = array();
	foreach (glob(labo_logs_dir($root) . '/*.log') ?: array() as $path) {
		$name = basename($path, '.log');
		if (preg_match('/^[a-z0-9_-]{1,40}$/', $name) && is_file($path) && is_readable($path)) {
			$files[$name] = array('size' => filesize($path), 'mtime' => filemtime($path));
		}
	}
	ksort($files);
	return $files;
}

// path of a log file from its name, null if not a log file (never a path given by the user)
function labo_logs_path ($name, $root = null) {
	if (!is_string($name) || !array_key_exists($name, labo_logs_files($root))) {
		return null;
	}
	return labo_logs_dir($root) . '/' . $name . '.log';
}

// the last lines of a file, newest first; $filter: text found in the line (case ignored), '' = all
// returns array('lines' => array of entries, 'truncated' => true if the start of the file was not read)
// entry: time, request_id, message, context (array or null) of a JSON line, or raw (a line that isn't JSON)
function labo_logs_read ($path, $limit, $filter = '') {
	$limit = max(1, min((int) $limit, max(LABO_LOGS_LIMITS)));
	$filter = trim((string) $filter);
	$max = $filter === '' ? LABO_LOGS_READ_MAX : LABO_LOGS_READ_MAX_FILTER;
	// the logger writes the accents escaped (\u00e9): the text is looked for as typed and as written in JSON
	$needles = array();
	if ($filter !== '') {
		$needles[] = $filter;
		$escaped = substr((string) json_encode($filter, JSON_UNESCAPED_SLASHES), 1, -1);
		if ($escaped !== $filter) {
			$needles[] = $escaped;
		}
	}
	$found = function ($line) use ($needles) {
		foreach ($needles as $n) {
			if (mb_stripos($line, $n, 0, 'UTF-8') !== false) {
				return true;
			}
		}
		return count($needles) === 0;
	};
	$entries = array();
	$h = @fopen($path, 'rb');
	if ($h === false) {
		return array('lines' => array(), 'truncated' => false);
	}
	$size = (int) filesize($path);
	$pos = $size;
	$read = 0;
	$rest = '';
	$chunk = 65536;
	while ($pos > 0 && count($entries) < $limit && $read < $max) {
		$len = min($chunk, $pos);
		$pos -= $len;
		fseek($h, $pos);
		$buffer = fread($h, $len) . $rest;
		$read += $len;
		$lines = explode("\n", $buffer);
		// first piece: maybe the end of a line that starts before, kept for the next chunk
		$rest = $pos > 0 ? array_shift($lines) : '';
		for ($i = count($lines) - 1; $i >= 0 && count($entries) < $limit; $i--) {
			$line = rtrim($lines[$i], "\r");
			if ($line === '' || !$found($line)) {
				continue;
			}
			$entries[] = labo_logs_entry($line);
		}
	}
	if ($pos === 0 && $rest !== '' && count($entries) < $limit && $found($rest)) {
		$entries[] = labo_logs_entry(rtrim($rest, "\r"));
	}
	fclose($h);
	return array('lines' => $entries, 'truncated' => $pos > 0 && count($entries) < $limit);
}

function labo_logs_entry ($line) {
	$j = json_decode($line, true);
	if (!is_array($j) || !isset($j['message'])) {
		return array('raw' => mb_substr($line, 0, 4000, 'UTF-8'));
	}
	return array(
		'time' => isset($j['time']) ? (string) $j['time'] : '',
		'request_id' => isset($j['request_id']) ? (string) $j['request_id'] : '',
		'message' => (string) $j['message'],
		'context' => isset($j['context']) ? $j['context'] : null
	);
}

// generator line of the module: without table, bottom section of the menu
function labo_logs_generator_line () {
	return array_merge(LABO_PLUGIN_ROW_DEFAULTS, array(
		'can_not_be_deleted' => 1,
		'title' => '{"en":"Logs","fr":"Journaux","de":"Protokolle"}',
		'icon' => 'logs', 'table_name' => '', 'file_include' => 'logs', 'user_type' => 'sa',
		'form' => '', 'section' => LABO_MENU_BOTTOM, 'position_in_section' => 4, 'request_select' => ''
	));
}

// installs the module (first setup, maintenance task upgrade_logs_module; safe to run again)
// page_with_modules: on the page Maintenance (slug maintenance), rights of sa
function labo_logs_install ($db, $dry_run = false, $page_mode = null) {
	$page_mode = $page_mode === null ? labo_page_mode() : $page_mode;
	$done = array();
	$id = $db->query('SELECT id FROM generator WHERE file_include = "logs" ORDER BY id LIMIT 1')->fetchColumn();
	if ($id === false) {
		$done[] = 'generator line Logs: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$line = array_intersect_key(labo_logs_generator_line(), array_flip(labo_plugin_table_columns($db, 'generator')));
			$keys = array_keys($line);
			$db->prepare('INSERT INTO generator (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($line);
			$id = $db->lastInsertId();
		}
	} else {
		$done[] = 'generator line Logs: already there';
	}
	if (!$page_mode) {
		return $done;
	}
	$page_id = $db->query('SELECT id FROM pages WHERE slug = "maintenance"')->fetchColumn();
	if ($page_id === false) {
		$done[] = 'page Maintenance not found: run the task "Maintenance page" first';
		return $done;
	}
	return array_merge($done, labo_install_page_module($db, $page_id, $id, 'Logs', $dry_run));
}
