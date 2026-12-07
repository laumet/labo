<?php
// MAINTENANCE TASKS: the work of the maintenance scripts, as functions
//   run by the scripts of this folder (command line, DB_* variables in the environment)
//   and by the page Maintenance of LABO (super-admins, bottom section of the menu: the DB connection of the web server,
//   no password to type; modules/generator_table_actions/page_maintenance.php, modules/inc/maintenance.php)
// a task returns array('ok' => bool, 'lines' => array of texts); $dry_run: nothing is written, what would be done is said
// readme: "Maintenance"
require_once __DIR__ . '/../inc/basis_functions.php';
require_once __DIR__ . '/../account/inc/first_setup.php'; // LABO_BASE_COLUMNS, labo_generator_editor_display, labo_plugins_generator_line
require_once __DIR__ . '/../modules/inc/save_actions.php';
require_once __DIR__ . '/../modules/inc/table_wizard_functions.php';
require_once __DIR__ . '/../inc/crypto_functions.php';
require_once __DIR__ . '/../inc/audit_functions.php';
require_once __DIR__ . '/../modules/inc/modules_matrix_functions.php';
require_once __DIR__ . '/../modules/inc/logs_functions.php';
require_once __DIR__ . '/../modules/inc/audit_view_functions.php';

// the tasks: name => script, function, dry-run possible, input (audit check: anchor)
function labo_maintenance_tasks () {
	return array(
		'upgrade_file_include' => array('script' => 'upgrade_file_include.php', 'run' => 'labo_mt_upgrade_file_include', 'dry_run' => true),
		'upgrade_generator_display' => array('script' => 'upgrade_generator_display.php', 'run' => 'labo_mt_upgrade_generator_display', 'dry_run' => true),
		'upgrade_save_include' => array('script' => 'upgrade_save_include.php', 'run' => 'labo_mt_upgrade_save_include', 'dry_run' => true),
		'upgrade_table_wizard' => array('script' => 'upgrade_table_wizard.php', 'run' => 'labo_mt_upgrade_table_wizard', 'dry_run' => true),
		'upgrade_audit_log' => array('script' => 'upgrade_audit_log.php', 'run' => 'labo_mt_upgrade_audit_log', 'dry_run' => true),
		'upgrade_maintenance_page' => array('script' => 'upgrade_maintenance_page.php', 'run' => 'labo_mt_upgrade_maintenance_page', 'dry_run' => true),
		'upgrade_modules_matrix' => array('script' => 'upgrade_modules_matrix.php', 'run' => 'labo_mt_upgrade_modules_matrix', 'dry_run' => true),
		'upgrade_logs_module' => array('script' => 'upgrade_logs_module.php', 'run' => 'labo_mt_upgrade_logs_module', 'dry_run' => true),
		'upgrade_roles_display' => array('script' => 'upgrade_roles_display.php', 'run' => 'labo_mt_upgrade_roles_display', 'dry_run' => true),
		'upgrade_content_history' => array('script' => 'upgrade_content_history.php', 'run' => 'labo_mt_upgrade_content_history', 'dry_run' => true),
		'upgrade_audit_view' => array('script' => 'upgrade_audit_view.php', 'run' => 'labo_mt_upgrade_audit_view', 'dry_run' => true),
		'upgrade_page_display' => array('script' => 'upgrade_page_display.php', 'run' => 'labo_mt_upgrade_page_display', 'dry_run' => true),
		'history_purge' => array('script' => 'history_purge.php --days=N', 'run' => 'labo_mt_history_purge', 'dry_run' => true, 'input' => 'days', 'placeholder' => '3650'),
		'audit_check' => array('script' => 'audit_check.php', 'run' => 'labo_mt_audit_check', 'dry_run' => false, 'input' => 'anchor', 'placeholder' => '12:9f9d4e20...'),
		'enc_key_check' => array('script' => 'enc_key.php --check', 'run' => 'labo_mt_enc_key_check', 'dry_run' => false)
	);
}

// runs a task by its name; $input: text of the task input (anchor), '' if none
function labo_maintenance_run ($db, $name, $dry_run, $input = '') {
	$tasks = labo_maintenance_tasks();
	if (!isset($tasks[$name])) {
		return array('ok' => false, 'lines' => array('unknown task'));
	}
	$task = $tasks[$name];
	$dry_run = $dry_run && $task['dry_run'];
	try {
		if (isset($task['input'])) {
			// a task with an input: the input (audit check), or dry run and input (history purge)
			return $task['dry_run'] ? call_user_func($task['run'], $db, $dry_run, $input) : call_user_func($task['run'], $db, $input);
		}
		return call_user_func($task['run'], $db, $dry_run);
	} catch (Throwable $e) {
		labo_log('database', 'Maintenance task failed.', array('task' => $name, 'error' => $e->getMessage()));
		return array('ok' => false, 'lines' => array('error: ' . $e->getMessage()));
	}
}

// command line of a script: the task, its lines, exit code
function labo_maintenance_cli ($name, $argv) {
	global $db;
	$input = '';
	foreach ($argv as $arg) {
		if (strpos($arg, '--anchor=') === 0) {
			$input = substr($arg, 9);
		}
		if (strpos($arg, '--days=') === 0) {
			$input = substr($arg, 7);
		}
	}
	$result = labo_maintenance_run($db, $name, in_array('--dry-run', $argv, true), $input);
	foreach ($result['lines'] as $line) {
		echo $line . "\n";
	}
	exit($result['ok'] ? 0 : 1);
}

function labo_mt_column_exists ($db, $table, $column) {
	$d = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
	$d->execute(array('t' => $table, 'c' => $column));
	return (int) $d->fetchColumn() > 0;
}

// column file_include of the generator (modules without table) and its field in the GENERATOR line;
// generator line "Plugins", in page_with_modules on the page Administration with the rights of sa
function labo_mt_upgrade_file_include ($db, $dry_run) {
	$lines = array();
	$say = function ($what, $done) use ($dry_run, &$lines) { $lines[] = $what . ': ' . ($done ? 'already there' : ($dry_run ? 'would be added' : 'added')); };

	$has_column = labo_mt_column_exists($db, 'generator', 'file_include');
	if (!$has_column && !$dry_run) {
		$db->exec('ALTER TABLE generator ADD COLUMN file_include VARCHAR(255) NULL DEFAULT NULL AFTER table_name');
	}
	$say('column generator.file_include', $has_column);

	$u_line = $db->prepare('UPDATE generator SET display = :display WHERE id = :id');
	foreach ($db->query('SELECT id, display FROM generator WHERE table_name = "generator"')->fetchAll(PDO::FETCH_ASSOC) as $line) {
		$display = labo_generator_editor_display($line['display'], true);
		if ($display === false) {
			$lines[] = 'line ' . $line['id'] . ': display is not valid JSON, not changed';
			continue;
		}
		$same = json_decode($display, true) == json_decode($line['display'], true);
		if (!$same && !$dry_run) {
			$u_line->execute(array('display' => $display, 'id' => $line['id']));
		}
		$say('field file_include in line ' . $line['id'], $same);
	}

	$find = 'SELECT id FROM generator WHERE file_include = "plugins" ORDER BY id LIMIT 1';
	$id = ($has_column || !$dry_run) ? $db->query($find)->fetchColumn() : false;
	$say('generator line Plugins', $id !== false);
	if ($id === false && !$dry_run) {
		$line = labo_plugins_generator_line();
		$columns = array_keys($line);
		$db->prepare('INSERT INTO generator (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($line);
		$id = $db->lastInsertId();
	}

	if (labo_page_mode()) {
		$page_id = $db->query('SELECT id FROM pages WHERE slug = "administration"')->fetchColumn();
		$role_id = $db->query('SELECT id FROM roles WHERE role_short_name = "sa"')->fetchColumn();
		if ($page_id === false || $role_id === false) {
			$lines[] = 'page administration or role sa not found: add the module to a page in LABO';
		} else if ($dry_run) {
			$lines[] = 'page Administration and rights of sa: would be checked';
		} else {
			$db->prepare('INSERT IGNORE INTO page_modules (page_id, generator_id, position) SELECT :p, :g, COALESCE(MAX(position), 0) + 1 FROM page_modules WHERE page_id = :p2')
				->execute(array('p' => $page_id, 'g' => $id, 'p2' => $page_id));
			$db->prepare('INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete) VALUES (:r, :g, 1, 1, 1, 1)')
				->execute(array('r' => $role_id, 'g' => $id));
			$lines[] = 'page Administration and rights of sa: ok';
		}
	}
	return array('ok' => true, 'lines' => $lines);
}

// module Statuts (table roles): the short name, locked once saved (users.roles holds it), is given when a role is added
// ("editable_on_new"), required, a-z 0-9 _ (no comma: users.roles is a list separated by commas)
// before: disabled everywhere, never written, a new role failed (role_short_name has no default value)
function labo_mt_upgrade_roles_display ($db, $dry_run) {
	$lines = array();
	$u_line = $db->prepare('UPDATE generator SET display = :display WHERE id = :id');
	foreach ($db->query('SELECT id, title, display FROM generator WHERE table_name = "roles"')->fetchAll(PDO::FETCH_ASSOC) as $line) {
		$label = 'line ' . $line['id'] . ' (' . $line['title'] . '): ';
		$display = json_decode((string) $line['display'], true);
		if (!is_array($display)) {
			$lines[] = $label . 'display is not valid JSON, not changed';
			continue;
		}
		$changed = false;
		$found = false;
		foreach ($display as $k => $entry) {
			if (!is_array($entry) || !isset($entry['column_name']) || $entry['column_name'] !== 'role_short_name' || !isset($entry['input']) || !is_array($entry['input'])) {
				continue;
			}
			$found = true;
			$input = $entry['input'];
			$attributes = isset($input['attributes']) && is_array($input['attributes']) ? $input['attributes'] : array();
			$input['editable_on_new'] = true;
			$attributes += array('required' => '', 'pattern' => '[a-z][a-z0-9_]{0,19}', 'title' => 'a-z, 0-9, _');
			$input['attributes'] = $attributes;
			if ($input != $entry['input']) {
				$display[$k]['input'] = $input;
				$changed = true;
			}
		}
		if (!$found) {
			$lines[] = $label . 'no field role_short_name, not changed';
		} else if (!$changed) {
			$lines[] = $label . 'nothing to change';
		} else {
			if (!$dry_run) {
				$u_line->execute(array('display' => json_encode($display, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'id' => $line['id']));
			}
			$lines[] = $label . ($dry_run ? 'would be upgraded' : 'upgraded') . ': short name given when a role is added';
		}
	}
	if (count($lines) === 0) {
		$lines[] = 'no module on the table roles';
	}
	return array('ok' => true, 'lines' => $lines);
}

// column js_include of the generator; table_name and form of the GENERATOR line as selects, js_include field
// (labo_generator_editor_display: only the inputs still of type text are replaced, labels and order kept)
function labo_mt_upgrade_generator_display ($db, $dry_run) {
	$lines = array();
	if (!labo_mt_column_exists($db, 'generator', 'js_include')) {
		if (!$dry_run) {
			$db->exec('ALTER TABLE generator ADD COLUMN js_include TEXT NULL AFTER css_include');
		}
		$lines[] = 'generator.js_include: ' . ($dry_run ? 'would be added' : 'added');
	} else {
		$lines[] = 'generator.js_include: already there';
	}
	$u_line = $db->prepare('UPDATE generator SET display = :display WHERE id = :id');
	foreach ($db->query('SELECT id, title, display FROM generator WHERE table_name = "generator"')->fetchAll(PDO::FETCH_ASSOC) as $line) {
		$label = 'line ' . $line['id'] . ' (' . $line['title'] . '): ';
		$display = labo_generator_editor_display($line['display'], true);
		if ($display === false) {
			$lines[] = $label . 'display is not valid JSON, not changed';
			continue;
		}
		if (json_decode($display, true) == json_decode($line['display'], true)) {
			$lines[] = $label . 'nothing to change';
			continue;
		}
		if (!$dry_run) {
			$u_line->execute(array('display' => $display, 'id' => $line['id']));
		}
		$lines[] = $label . ($dry_run ? 'would be upgraded' : 'upgraded');
	}
	return array('ok' => true, 'lines' => $lines);
}

// save_include of the generator: a name instead of a path (modules/inc/save_actions.php);
// values LABO can't run anymore are listed and not changed
function labo_mt_upgrade_save_include ($db, $dry_run) {
	$lines = array();
	$ok = true;
	$u_line = $db->prepare('UPDATE generator SET save_include = :name WHERE id = :id');
	foreach ($db->query('SELECT id, title, save_include FROM generator WHERE save_include <> ""')->fetchAll(PDO::FETCH_ASSOC) as $line) {
		$label = 'line ' . $line['id'] . ' (' . $line['title'] . '): ';
		$name = labo_save_action_upgrade($line['save_include']);
		if ($name !== null) {
			if (!$dry_run) {
				$u_line->execute(array('name' => $name, 'id' => $line['id']));
			}
			$lines[] = $label . $line['save_include'] . ' => ' . $name . ($dry_run ? ' (would be changed)' : '');
		} else if (labo_save_action_file($line['save_include']) === null) {
			$lines[] = $label . 'NOT FOUND, change it by hand: ' . $line['save_include'];
			$ok = false;
		} else {
			$lines[] = $label . 'nothing to change';
		}
	}
	if (count($lines) === 0) {
		$lines[] = 'no save_include in the generator lines';
	}
	return array('ok' => $ok, 'lines' => $lines);
}

// the table wizard: its generator line, in page_with_modules its page with the rights of sa
function labo_mt_upgrade_table_wizard ($db, $dry_run) {
	if (!labo_mt_column_exists($db, 'generator', 'file_include')) {
		return array('ok' => false, 'lines' => array('column generator.file_include missing: run upgrade_file_include first'));
	}
	return array('ok' => true, 'lines' => labo_table_wizard_install($db, $dry_run));
}

// table audit_log (inc/audit_functions.php); the table person and the module Persons: plugin school
function labo_mt_upgrade_audit_log ($db, $dry_run) {
	return array('ok' => true, 'lines' => labo_audit_install($db, $dry_run));
}

// the page Maintenance itself (useful from the command line, for an installation without it)
function labo_mt_upgrade_maintenance_page ($db, $dry_run) {
	if (!labo_mt_column_exists($db, 'generator', 'file_include')) {
		return array('ok' => false, 'lines' => array('column generator.file_include missing: run upgrade_file_include first'));
	}
	return array('ok' => true, 'lines' => labo_maintenance_install($db, $dry_run));
}

// the page Modules and rights (page_with_modules): every module, its pages and the rights of the roles
function labo_mt_upgrade_modules_matrix ($db, $dry_run) {
	if (!labo_mt_column_exists($db, 'generator', 'file_include')) {
		return array('ok' => false, 'lines' => array('column generator.file_include missing: run upgrade_file_include first'));
	}
	return array('ok' => true, 'lines' => labo_matrix_install($db, $dry_run));
}

// hash chain of the audit log; $anchor: "id:hash" printed by a former check ('' = none)
function labo_mt_upgrade_logs_module ($db, $dry_run) {
	if (!labo_mt_column_exists($db, 'generator', 'file_include')) {
		return array('ok' => false, 'lines' => array('column generator.file_include missing: run upgrade_file_include first'));
	}
	return array('ok' => true, 'lines' => labo_logs_install($db, $dry_run));
}

// table content_history (inc/history_functions.php): the values before and after each write
function labo_mt_upgrade_content_history ($db, $dry_run) {
	return array('ok' => true, 'lines' => labo_history_install($db, $dry_run));
}

// tab "Audit log" of the page Maintenance (modules/inc/audit_view_functions.php)
function labo_mt_upgrade_audit_view ($db, $dry_run) {
	if (!labo_mt_column_exists($db, 'generator', 'file_include')) {
		return array('ok' => false, 'lines' => array('column generator.file_include missing: run upgrade_file_include first'));
	}
	return array('ok' => true, 'lines' => labo_audit_view_install($db, $dry_run));
}

// page_with_modules: column pages.display (tabs or sections, modules/inc/page_modules.php labo_page_display) and its
// field in the module Pages (the generator lines on the table pages): a select of the modes, a text field of the first
// version becomes the select
function labo_mt_upgrade_page_display ($db, $dry_run) {
	if (!labo_mt_column_exists($db, 'pages', 'id')) {
		return array('ok' => true, 'lines' => array('no table pages (single_generator_per_page): nothing to do'));
	}
	$lines = array();
	if (labo_mt_column_exists($db, 'pages', 'display')) {
		$lines[] = 'column pages.display: already there';
	} else {
		if (!$dry_run) {
			$db->exec('ALTER TABLE pages ADD COLUMN display VARCHAR(255) NULL DEFAULT NULL AFTER enabled');
		}
		$lines[] = 'column pages.display: ' . ($dry_run ? 'would be added' : 'added');
	}
	$entry = labo_page_display_field();
	$u_line = $db->prepare('UPDATE generator SET display = :display WHERE id = :id');
	foreach ($db->query('SELECT id, title, display FROM generator WHERE table_name = "pages"')->fetchAll(PDO::FETCH_ASSOC) as $line) {
		$label = 'module ' . $line['id'] . ' (' . $line['title'] . '): ';
		$display = json_decode((string) $line['display'], true);
		if (!is_array($display)) {
			$lines[] = $label . 'display is not valid JSON, not changed';
			continue;
		}
		$found = null;
		foreach ($display as $k => $e) {
			if (is_array($e) && isset($e['column_name']) && $e['column_name'] === 'display') { $found = $k; }
		}
		if ($found !== null) {
			// the first version of the field was a text: becomes the select
			if (isset($display[$found]['input']['type']) && $display[$found]['input']['type'] === 'select') {
				$lines[] = $label . 'field already there';
				continue;
			}
			$display[$found] = $entry;
			if (!$dry_run) {
				$u_line->execute(array('display' => json_encode($display, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'id' => $line['id']));
			}
			$lines[] = $label . 'field ' . ($dry_run ? 'would be changed' : 'changed') . ' to a select';
			continue;
		}
		$keys = array_filter(array_keys($display), 'is_numeric');
		$display[(string) (count($keys) > 0 ? max($keys) + 1 : 1)] = $entry;
		if (!$dry_run) {
			$u_line->execute(array('display' => json_encode($display, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'id' => $line['id']));
		}
		$lines[] = $label . 'field ' . ($dry_run ? 'would be added' : 'added');
	}
	return array('ok' => true, 'lines' => $lines);
}

// lines of content_history older than $days days removed (dry run: counted)
function labo_mt_history_purge ($db, $dry_run, $days) {
	if (!labo_history_table_exists($db, true)) {
		return array('ok' => false, 'lines' => array('table content_history missing: run upgrade_content_history'));
	}
	$days = trim((string) $days);
	if (!ctype_digit($days) || (int) $days < 30) {
		return array('ok' => false, 'lines' => array('give the number of days to keep (30 or more)'));
	}
	$n = labo_history_purge($db, (int) $days, $dry_run);
	return array('ok' => true, 'lines' => array('lines older than ' . (int) $days . ' days: ' . $n . ($dry_run ? ' would be removed' : ' removed')));
}

function labo_mt_audit_check ($db, $anchor) {
	if (!labo_audit_table_exists($db)) {
		return array('ok' => false, 'lines' => array('table audit_log missing: run upgrade_audit_log'));
	}
	list($ok, $count, $bad_id, $reason) = labo_audit_check($db);
	$anchor = trim((string) $anchor);
	if ($anchor !== '') {
		list($anchor_id, $anchor_hash) = array_pad(explode(':', $anchor, 2), 2, '');
		$d = $db->prepare('SELECT hash FROM ' . LABO_AUDIT_TABLE . ' WHERE id = :id');
		$d->execute(array('id' => (int) $anchor_id));
		if ($d->fetchColumn() !== $anchor_hash) {
			return array('ok' => false, 'lines' => array('audit log BROKEN: the anchor line ' . (int) $anchor_id . ' is missing or changed'));
		}
	}
	if (!$ok) {
		return array('ok' => false, 'lines' => array('audit log BROKEN at line id ' . $bad_id . ' (' . $count . ' lines read): ' . $reason));
	}
	$lines = array('audit log ok: ' . $count . ' lines' . ($anchor !== '' ? ', anchor found' : ''));
	$last = $db->query('SELECT id, hash FROM ' . LABO_AUDIT_TABLE . ' ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
	if ($last) {
		$lines[] = 'anchor to keep out of the db (give it to the next check): ' . $last['id'] . ':' . $last['hash'];
	}
	return array('ok' => true, 'lines' => $lines);
}

// key of the encrypted columns in this environment (format, encryption round trip); the key is never shown
function labo_mt_enc_key_check ($db = null, $unused = false) {
	if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
		return array('ok' => false, 'lines' => array('the sodium extension of PHP is missing (PHP 7.2+ has it by default)'));
	}
	$env = getenv('LABO_ENC_KEY');
	if ($env === false || $env === '') {
		return array('ok' => false, 'lines' => array('LABO_ENC_KEY is not set in this environment'));
	}
	labo_enc_key(true);
	if (!labo_enc_available()) {
		return array('ok' => false, 'lines' => array('LABO_ENC_KEY is not valid: it must be the base64 of 32 bytes'));
	}
	$probe = 'labo ' . bin2hex(random_bytes(8));
	$stored = labo_encrypt($probe, 'check_enc');
	if (labo_decrypt($stored, 'check_enc') !== $probe || labo_decrypt($stored, 'other_enc') !== LABO_ENC_LOCKED) {
		return array('ok' => false, 'lines' => array('the encryption round trip failed'));
	}
	return array('ok' => true, 'lines' => array('LABO_ENC_KEY ok (the web server and the command line must have the same value)'));
}

// generator line of the page Maintenance: a module without table, bottom section of the menu (single_generator_per_page)
function labo_maintenance_generator_line () {
	return array_merge(LABO_PLUGIN_ROW_DEFAULTS, array(
		'can_not_be_deleted' => 1,
		'title' => '{"en":"Maintenance","fr":"Maintenance","de":"Wartung"}',
		'icon' => 'maintenance', 'table_name' => '', 'file_include' => 'maintenance', 'user_type' => 'sa',
		'form' => '', 'section' => LABO_MENU_BOTTOM, 'position_in_section' => 2, 'request_select' => ''
	));
}

// page_with_modules: page of the module, bottom section of the menu
const LABO_MAINTENANCE_PAGE = array('slug' => 'maintenance', 'title' => '{"en":"Maintenance","fr":"Maintenance","de":"Wartung"}', 'icon' => 'maintenance', 'tab_order' => 1001);

// installs the page Maintenance (first setup, task upgrade_maintenance_page; safe to run again)
function labo_maintenance_install ($db, $dry_run = false, $page_mode = null) {
	$page_mode = $page_mode === null ? labo_page_mode() : $page_mode;
	$done = array();
	$id = $db->query('SELECT id FROM generator WHERE file_include = "maintenance" ORDER BY id LIMIT 1')->fetchColumn();
	if ($id === false) {
		$done[] = 'generator line Maintenance: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$line = array_intersect_key(labo_maintenance_generator_line(), array_flip(labo_plugin_table_columns($db, 'generator')));
			$keys = array_keys($line);
			$db->prepare('INSERT INTO generator (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($line);
			$id = $db->lastInsertId();
		}
	} else {
		$done[] = 'generator line Maintenance: already there';
	}
	if (!$page_mode) {
		return $done;
	}
	$page_id = $db->query('SELECT id FROM pages WHERE slug = "' . LABO_MAINTENANCE_PAGE['slug'] . '"')->fetchColumn();
	if ($page_id === false) {
		$done[] = 'page Maintenance: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$page = array_intersect_key(LABO_MAINTENANCE_PAGE + array('can_not_be_deleted' => 1, 'enabled' => 1), array_flip(labo_plugin_table_columns($db, 'pages')));
			$keys = array_keys($page);
			$db->prepare('INSERT INTO pages (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($page);
			$page_id = $db->lastInsertId();
		}
	} else {
		$done[] = 'page Maintenance: already there';
	}
	// module on the page, rights of sa: read back from the db (modules/inc/plugin_install.php)
	$done = array_merge($done, labo_install_page_module($db, $page_id, $id, 'Maintenance', $dry_run));
	return $done;
}
