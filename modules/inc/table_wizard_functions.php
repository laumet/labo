<?php
// TABLE WIZARD: a creation tool of LABO (not a plugin), super-admins only
// creates a table (base columns + the columns described) and, if asked, its module (generator line with a display),
// in page_with_modules on a page with the rights of the roles chosen
//   page:    modules/generator_table_actions/page_table_wizard.php (module without table, file_include = table_wizard)
//   actions: modules/inc/table_wizard.php (to_do table_wizard: preview, create)
//   script:  modules/js/table_wizard.js
// the description sent by the page is never trusted: the plan is built again and checked here for the preview and the creation
require_once __DIR__ . '/plugin_install.php'; // LABO_BASE_COLUMNS, LABO_PLUGIN_COLUMN_TYPE, labo_plugin_table_sql, LABO_PLUGIN_ROW_DEFAULTS
require_once __DIR__ . '/page_modules.php'; // LABO_MENU_BOTTOM
require_once __DIR__ . '/../../inc/crypto_functions.php'; // labo_enc_column

// kinds of field: column type (LABO_PLUGIN_COLUMN_TYPE) and input of the display
const LABO_WIZARD_FIELDS = array(
	'text' => 'VARCHAR(255) NULL DEFAULT NULL',
	'textarea' => 'TEXT NULL',
	'text_editor' => 'LONGTEXT NULL',
	'number' => 'INT NULL DEFAULT NULL',
	'decimal' => 'DECIMAL(10,2) NULL DEFAULT NULL',
	'yes_no' => 'INT NOT NULL DEFAULT 0',
	'select' => 'VARCHAR(100) NULL DEFAULT NULL',
	'link' => 'INT NULL DEFAULT NULL',
	'lang_text' => 'TEXT NULL',
	'json' => 'LONGTEXT NULL'
);
// encrypted column (name ending with _enc, inc/crypto_functions.php): the cipher is a text, longer than the value
const LABO_WIZARD_ENC_FIELDS = array(
	'text' => 'TEXT NULL',
	'textarea' => 'TEXT NULL',
	'text_editor' => 'LONGTEXT NULL',
	'number' => 'TEXT NULL',
	'decimal' => 'TEXT NULL',
	'select' => 'TEXT NULL',
	'lang_text' => 'TEXT NULL',
	'json' => 'LONGTEXT NULL'
);
const LABO_WIZARD_MAX_COLUMNS = 60;
const LABO_WIZARD_BASE_COLUMNS = array('id', 'creation_date', 'modification_date', 'logical_delete', 'can_not_be_deleted');
// model of every table (account/inc/first_setup.php): a new table is "CREATE TABLE x LIKE base", then its columns are added,
// so all tables keep the same base columns (id, dates, logical_delete...) even when base is changed
const LABO_WIZARD_MODEL_TABLE = 'base';

// base columns of a new table: the columns of the table base, LABO_WIZARD_BASE_COLUMNS without it
function labo_wizard_base_columns ($ctx) {
	return isset($ctx['tables'][LABO_WIZARD_MODEL_TABLE]) ? $ctx['tables'][LABO_WIZARD_MODEL_TABLE] : LABO_WIZARD_BASE_COLUMNS;
}

// statements creating the table: from the table base when it exists
function labo_wizard_table_statements ($table, $columns, $ctx) {
	if (!isset($ctx['tables'][LABO_WIZARD_MODEL_TABLE])) {
		return array(labo_plugin_table_sql($table, $columns));
	}
	$add = array();
	foreach ($columns as $column => $type) {
		$add[] = "\n\tADD COLUMN `" . $column . '` ' . $type;
	}
	return array(
		'CREATE TABLE `' . $table . '` LIKE `' . LABO_WIZARD_MODEL_TABLE . '`',
		'ALTER TABLE `' . $table . '`' . implode(',', $add)
	);
}
// names that LABO sends with the values of a row (save_row, get_content...): a column can't have them
const LABO_WIZARD_LABO_NAMES = array('to_do', 'index', 'row_id', 'row', 'labo_page', 'labo_row_id', 'labo_filter_value', 'see_as', 'splash',
	'token', 'plan', 'do', 'plugin', 'plugin_job', 'module_splash', 'filter_on', 'filter_value', 'with', 'wizard');
// SQL words: LABO writes the column names without quotes in its requests
const LABO_WIZARD_SQL_WORDS = array('add', 'all', 'alter', 'analyze', 'and', 'as', 'asc', 'before', 'between', 'bigint', 'both', 'by', 'call', 'cascade', 'case',
	'change', 'char', 'character', 'check', 'collate', 'column', 'condition', 'constraint', 'continue', 'convert', 'create', 'cross', 'current_date',
	'current_time', 'current_timestamp', 'current_user', 'cursor', 'database', 'databases', 'decimal', 'declare', 'default', 'delete', 'desc', 'describe',
	'distinct', 'div', 'double', 'drop', 'each', 'else', 'elseif', 'enclosed', 'escaped', 'except', 'exists', 'exit', 'explain', 'false', 'fetch', 'float',
	'for', 'force', 'foreign', 'from', 'fulltext', 'function', 'grant', 'group', 'having', 'if', 'ignore', 'in', 'index', 'inner', 'inout', 'insert', 'int',
	'integer', 'intersect', 'interval', 'into', 'is', 'iterate', 'join', 'key', 'keys', 'kill', 'leading', 'leave', 'left', 'like', 'limit', 'lines', 'load',
	'lock', 'long', 'loop', 'match', 'mod', 'natural', 'not', 'null', 'numeric', 'of', 'on', 'option', 'or', 'order', 'out', 'outer', 'over', 'partition',
	'precision', 'primary', 'procedure', 'range', 'rank', 'read', 'real', 'recursive', 'references', 'regexp', 'release', 'rename', 'repeat', 'replace',
	'require', 'restrict', 'return', 'revoke', 'right', 'rlike', 'row_number', 'rows', 'schema', 'select', 'separator', 'set', 'show', 'signal', 'smallint',
	'spatial', 'sql', 'table', 'terminated', 'then', 'to', 'trailing', 'trigger', 'true', 'undo', 'union', 'unique', 'unlock', 'unsigned', 'update', 'usage',
	'use', 'using', 'values', 'varchar', 'when', 'where', 'while', 'window', 'with', 'write', 'xor');

// what the wizard needs to know about the database
function labo_wizard_context ($db) {
	$ctx = array('tables' => array(), 'page_mode' => labo_page_mode(), 'roles' => array(), 'pages' => array(),
		'enc_key' => function_exists('labo_enc_available') && labo_enc_available());
	foreach ($db->query('SELECT table_name AS t, column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() ORDER BY table_name, ordinal_position')->fetchAll(PDO::FETCH_ASSOC) as $l) {
		$ctx['tables'][$l['t']][] = $l['c'];
	}
	foreach ($db->query('SELECT id, role_short_name, role_name FROM roles WHERE COALESCE(logical_delete, 0) = 0 ORDER BY tab_order, id')->fetchAll(PDO::FETCH_ASSOC) as $r) {
		$ctx['roles'][(int) $r['id']] = array('short' => $r['role_short_name'], 'name' => $r['role_name']);
	}
	if ($ctx['page_mode']) {
		foreach ($db->query('SELECT id, title FROM pages WHERE COALESCE(logical_delete, 0) = 0 ORDER BY tab_order, id')->fetchAll(PDO::FETCH_ASSOC) as $p) {
			$ctx['pages'][(int) $p['id']] = $p['title'];
		}
	}
	return $ctx;
}

// a name of table or column: lower case letters, digits, _; refused: SQL words, names of LABO, base columns
function labo_wizard_name_ok ($name) {
	return is_string($name) && preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $name) === 1 && !in_array($name, LABO_WIZARD_SQL_WORDS, true);
}

// text shown (label, title): plain text or one text per language of LABO; the same text everywhere => plain text
// returns array(value, ok)
function labo_wizard_text ($value, $max = 255) {
	if (is_string($value)) {
		$value = trim($value);
		return array($value, mb_strlen($value) <= $max);
	}
	if (!is_array($value)) {
		return array('', $value === null);
	}
	$texts = array();
	foreach (LABO_LANGS as $lang) {
		if (isset($value[$lang]) && is_string($value[$lang]) && trim($value[$lang]) !== '') {
			$texts[$lang] = trim($value[$lang]);
			if (mb_strlen($texts[$lang]) > $max) {
				return array('', false);
			}
		}
	}
	if (count($texts) === 0) {
		return array('', true);
	}
	if (count($texts) === count(LABO_LANGS) && count(array_unique($texts)) === 1) {
		return array(reset($texts), true);
	}
	return array($texts, true);
}

// options of a choice list: one per line, "value=text" or "text" (value = text); array of array(value, text)
function labo_wizard_options ($text) {
	$options = array();
	foreach (preg_split('/\r\n|\r|\n/', is_string($text) ? $text : '') as $line) {
		$line = trim($line);
		if ($line === '') {
			continue;
		}
		$parts = explode('=', $line, 2);
		$value = trim($parts[0]);
		$options[] = array($value, count($parts) === 2 ? trim($parts[1]) : $value);
	}
	return $options;
}

// input of the display for a column
function labo_wizard_input ($column, $ctx) {
	$required = !empty($column['required']);
	switch ($column['type']) {
		case 'textarea':
			$input = array('type' => 'textarea', 'rows' => 3);
			break;
		case 'number':
			$input = array('type' => 'number');
			break;
		case 'decimal':
			$input = array('type' => 'number', 'step' => '0.01');
			break;
		case 'yes_no':
			$input = array('type' => 'radio', 'content' => array(
				'0' => array('en' => 'No', 'fr' => 'Non', 'de' => 'Nein'),
				'1' => array('en' => 'Yes', 'fr' => 'Oui', 'de' => 'Ja')
			));
			break;
		case 'select':
			$options = $required ? array() : array('0' => array('value' => '', 'text' => ''));
			foreach (labo_wizard_options(isset($column['options']) ? $column['options'] : '') as $o) {
				$options[(string) count($options)] = array('value' => $o[0], 'text' => $o[1]);
			}
			$input = array('type' => 'select', 'options' => $options);
			break;
		case 'link':
			$input = array('type' => 'db_selector', 'table' => $column['link_table'], 'value_on' => 'id',
				'option_text_on' => $column['link_text'], 'order' => $column['link_text'] . ' ASC');
			if (!$required) {
				// empty choice allowed (saved as NULL, modules/inc/save_row.php)
				$input['null_allowed'] = '';
			}
			break;
		default:
			// text, text_editor, lang_text, json: same name in LABO
			$input = array('type' => $column['type']);
	}
	if ($required && $column['type'] !== 'yes_no') {
		$input['attributes'] = array('required' => '');
	}
	return $input;
}

// plan of the creation from the description sent by the page; errors: texts for the user
//   $req: table, columns [name, label, type, required, options, link_table, link_text],
//         module [create, title, form, can_edit, can_add, can_delete, can_filter, page, page_title, roles, user_type, section]
function labo_wizard_plan ($req, $ctx) {
	$plan = array('errors' => array(), 'table' => '', 'columns' => array(), 'sql' => '', 'statements' => array(), 'display' => array(), 'module' => null);
	$error = function ($key, $values = array()) use (&$plan) {
		$text = labo_t('wizard.error.' . $key);
		foreach ($values as $k => $v) {
			$text = str_replace('{' . $k . '}', (string) $v, $text);
		}
		$plan['errors'][] = $text;
	};
	if (!is_array($req)) {
		$error('request');
		return $plan;
	}

	// table
	$table = isset($req['table']) && is_string($req['table']) ? trim($req['table']) : '';
	$tables_lower = array_map('strtolower', array_keys($ctx['tables']));
	if (!labo_wizard_name_ok($table) || in_array($table, LABO_WIZARD_LABO_NAMES, true)) {
		$error('table_name', array('table' => $table));
	} else if (in_array(strtolower($table), $tables_lower, true)) {
		$error('table_exists', array('table' => $table));
	}
	$plan['table'] = $table;

	// the model table must give what LABO needs in every table
	$base_columns = labo_wizard_base_columns($ctx);
	if (!in_array('id', $base_columns, true) || !in_array('logical_delete', $base_columns, true)) {
		$error('base_table', array('table' => LABO_WIZARD_MODEL_TABLE));
	}

	// columns
	$columns = isset($req['columns']) && is_array($req['columns']) ? array_values($req['columns']) : array();
	if (count($columns) === 0) {
		$error('no_column');
	} else if (count($columns) > LABO_WIZARD_MAX_COLUMNS) {
		$error('too_many_columns', array('max' => LABO_WIZARD_MAX_COLUMNS));
		$columns = array();
	}
	foreach ($columns as $i => $c) {
		$n = $i + 1;
		if (!is_array($c)) {
			$error('column', array('n' => $n));
			continue;
		}
		$name = isset($c['name']) && is_string($c['name']) ? trim($c['name']) : '';
		$type = isset($c['type']) && is_string($c['type']) ? $c['type'] : '';
		if (!labo_wizard_name_ok($name) || in_array(strtolower($name), array_map('strtolower', $base_columns), true) || in_array($name, LABO_WIZARD_LABO_NAMES, true)) {
			$error('column_name', array('n' => $n, 'column' => $name));
			continue;
		}
		if (isset($plan['columns'][$name])) {
			$error('column_twice', array('column' => $name));
			continue;
		}
		if (!isset(LABO_WIZARD_FIELDS[$type])) {
			$error('column_type', array('column' => $name));
			continue;
		}
		// yes / no and links are compared and joined in SQL: they can't be encrypted
		$encrypted = labo_enc_column($name);
		if ($encrypted && !isset(LABO_WIZARD_ENC_FIELDS[$type])) {
			$error('enc_type', array('column' => $name));
			continue;
		}
		list($label, $label_ok) = labo_wizard_text(isset($c['label']) ? $c['label'] : '');
		if (!$label_ok) {
			$error('label', array('column' => $name));
			continue;
		}
		$column = array('name' => $name, 'type' => $type, 'required' => !empty($c['required']), 'options' => isset($c['options']) ? $c['options'] : '');
		if ($type === 'select' && count(labo_wizard_options($column['options'])) === 0) {
			$error('options', array('column' => $name));
			continue;
		}
		if ($type === 'link') {
			$link_table = isset($c['link_table']) && is_string($c['link_table']) ? $c['link_table'] : '';
			$link_text = isset($c['link_text']) && is_string($c['link_text']) ? $c['link_text'] : '';
			if (!isset($ctx['tables'][$link_table]) || !in_array('id', $ctx['tables'][$link_table], true)) {
				$error('link_table', array('column' => $name));
				continue;
			}
			if (!in_array($link_text, $ctx['tables'][$link_table], true) || !labo_wizard_name_ok($link_text)) {
				$error('link_text', array('column' => $name));
				continue;
			}
			$column['link_table'] = $link_table;
			$column['link_text'] = $link_text;
		}
		$plan['columns'][$name] = $encrypted ? LABO_WIZARD_ENC_FIELDS[$type] : LABO_WIZARD_FIELDS[$type];
		$plan['display'][(string) (count($plan['display']) + 1)] = array(
			'column_name' => $name,
			'label' => $label === '' ? $name : $label,
			'input' => labo_wizard_input($column, $ctx)
		);
	}
	if (count($plan['errors']) === 0) {
		$plan['statements'] = labo_wizard_table_statements($table, $plan['columns'], $ctx);
		$plan['sql'] = implode(";\n\n", $plan['statements']) . ';';
	}

	// module (generator line)
	$m = isset($req['module']) && is_array($req['module']) ? $req['module'] : array();
	if (empty($m['create'])) {
		return $plan;
	}
	list($title, $title_ok) = labo_wizard_text(isset($m['title']) ? $m['title'] : '');
	if (!$title_ok) {
		$error('module_title');
	}
	$form = isset($m['form']) && in_array($m['form'], array('table', 'row', 'column'), true) ? $m['form'] : 'table';
	$can_delete = isset($m['can_delete']) ? (int) $m['can_delete'] : 0;
	$module = array(
		'row' => array_merge(LABO_PLUGIN_ROW_DEFAULTS, array(
			'title' => is_array($title) ? json_encode($title, JSON_UNESCAPED_UNICODE) : ($title === '' ? $table : $title),
			'table_name' => $table, 'user_type' => 'sa', 'form' => $form,
			'request_select' => '*', 'request_order' => 'id ASC',
			'display' => json_encode($plan['display'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'can_edit' => empty($m['can_edit']) ? 0 : 1, 'can_add' => empty($m['can_add']) ? 0 : 1,
			'can_delete' => in_array($can_delete, array(0, 1, 2), true) ? $can_delete : 0,
			'can_filter' => empty($m['can_filter']) ? 0 : 1
		)),
		'page' => null, 'roles' => array()
	);

	if ($ctx['page_mode']) {
		// a page of the menu (or a new one) and the roles that get the rights of the module
		$page = isset($m['page']) ? (string) $m['page'] : '';
		if ($page === 'new') {
			list($page_title, $page_title_ok) = labo_wizard_text(isset($m['page_title']) ? $m['page_title'] : '');
			if (!$page_title_ok || $page_title === '') {
				$error('page_title');
			}
			$module['page'] = array('new' => is_array($page_title) ? json_encode($page_title, JSON_UNESCAPED_UNICODE) : $page_title);
		} else if (ctype_digit($page) && isset($ctx['pages'][(int) $page])) {
			$module['page'] = array('id' => (int) $page);
		} else {
			$error('page');
		}
		foreach (isset($m['roles']) && is_array($m['roles']) ? $m['roles'] : array() as $role) {
			if (!isset($ctx['roles'][(int) $role])) {
				$error('role');
				continue;
			}
			$module['roles'][] = (int) $role;
		}
		$module['roles'] = array_values(array_unique($module['roles']));
		if (count($module['roles']) === 0) {
			$error('no_role');
		}
	} else {
		// single_generator_per_page: the menu of a role, in a section
		$user_type = isset($m['user_type']) ? (string) $m['user_type'] : '';
		if (!in_array($user_type, array_column($ctx['roles'], 'short'), true)) {
			$error('role');
		}
		$section = isset($m['section']) && is_numeric($m['section']) ? (int) $m['section'] : 0;
		if ($section < 1 || $section > 9999) {
			$error('section');
		}
		$module['row']['user_type'] = $user_type;
		$module['row']['section'] = $section;
	}
	$plan['module'] = $module;
	return $plan;
}

// creation (the plan has no error): the table, then the module, its page and its rights in one transaction
// a CREATE TABLE can't be in a transaction (MySQL commits it): if the module fails, the table stays (said to the user)
function labo_wizard_create ($db, $plan) {
	if (count($plan['errors']) > 0 || count($plan['statements']) === 0) {
		throw new RuntimeException('wizard.invalid');
	}
	$d_exists = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
	$d_exists->execute(array('t' => $plan['table']));
	if ((int) $d_exists->fetchColumn() > 0) {
		throw new RuntimeException('wizard.table_exists');
	}
	$db->exec($plan['statements'][0]);
	// columns added to the copy of base: if it fails, the new empty table is removed
	try {
		for ($i = 1; $i < count($plan['statements']); $i++) {
			$db->exec($plan['statements'][$i]);
		}
	} catch (Throwable $e) {
		$db->exec('DROP TABLE `' . $plan['table'] . '`');
		labo_log('database', 'Table wizard: columns not added.', array('table' => $plan['table'], 'error' => $e->getMessage()));
		throw new RuntimeException('wizard.table_failed');
	}
	$result = array('table' => $plan['table'], 'generator_id' => null, 'page_id' => null);
	if ($plan['module'] === null) {
		return $result;
	}

	try {
		$db->beginTransaction();
		$row = $plan['module']['row'];
		// only the columns of this installation's generator table
		$row = array_intersect_key($row, array_flip(labo_plugin_table_columns($db, 'generator')));
		if (!labo_page_mode()) {
			$d_position = $db->prepare('SELECT COALESCE(MAX(position_in_section), 0) + 1 FROM generator WHERE user_type = :u AND section = :s');
			$d_position->execute(array('u' => $row['user_type'], 's' => $row['section']));
			$row['position_in_section'] = (int) $d_position->fetchColumn();
		}
		$columns = array_keys($row);
		$i_row = $db->prepare('INSERT INTO generator (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')');
		$i_row->execute($row);
		$result['generator_id'] = (int) $db->lastInsertId();

		if (labo_page_mode()) {
			$page = $plan['module']['page'];
			if (isset($page['new'])) {
				$i_page = $db->prepare('INSERT INTO pages (slug, title, tab_order, enabled) VALUES (:slug, :title, :tab_order, 1)');
				$i_page->execute(array(
					'slug' => labo_wizard_slug($db, $plan['table']),
					'title' => $page['new'],
					// last of the menu above the bottom section (modules/inc/page_modules.php LABO_MENU_BOTTOM)
					'tab_order' => (int) $db->query('SELECT COALESCE(MAX(tab_order), 0) + 1 FROM pages WHERE tab_order < ' . LABO_MENU_BOTTOM)->fetchColumn()
				));
				$result['page_id'] = (int) $db->lastInsertId();
			} else {
				$result['page_id'] = (int) $page['id'];
			}
			$i_module = $db->prepare('INSERT INTO page_modules (page_id, generator_id, position) SELECT :p, :g, COALESCE(MAX(position), 0) + 1 FROM page_modules WHERE page_id = :p2');
			$i_module->execute(array('p' => $result['page_id'], 'g' => $result['generator_id'], 'p2' => $result['page_id']));
			$i_right = $db->prepare('INSERT INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete) VALUES (:r, :g, 1, :e, :a, :d)');
			foreach ($plan['module']['roles'] as $role_id) {
				$i_right->execute(array('r' => $role_id, 'g' => $result['generator_id'],
					'e' => $row['can_edit'], 'a' => $row['can_add'], 'd' => $row['can_delete'] > 0 ? 1 : 0));
			}
		}
		$db->commit();
	} catch (Throwable $e) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_log('database', 'Table wizard: module not created.', array('table' => $plan['table'], 'error' => $e->getMessage()));
		throw new RuntimeException('wizard.module_failed');
	}
	return $result;
}

// slug of a new page: the table name, made unique
function labo_wizard_slug ($db, $base) {
	$d_slug = $db->prepare('SELECT COUNT(*) FROM pages WHERE slug = :s');
	$slug = $base;
	for ($i = 2; ; $i++) {
		$d_slug->execute(array('s' => $slug));
		if ((int) $d_slug->fetchColumn() === 0) {
			return $slug;
		}
		$slug = $base . '_' . $i;
	}
}

// generator line of the wizard itself: a module without table, bottom section of the menu (single_generator_per_page)
function labo_table_wizard_generator_line () {
	return array_merge(LABO_PLUGIN_ROW_DEFAULTS, array(
		'can_not_be_deleted' => 1,
		'title' => '{"en":"Table wizard","fr":"Assistant de tables","de":"Tabellen-Assistent"}',
		'icon' => 'table_wizard', 'table_name' => '', 'file_include' => 'table_wizard', 'user_type' => 'sa',
		'form' => '', 'section' => LABO_MENU_BOTTOM, 'position_in_section' => 1, 'request_select' => ''
	));
}

// page_with_modules: page of the wizard, in the bottom section of the menu
const LABO_TABLE_WIZARD_PAGE = array('slug' => 'table_wizard', 'title' => '{"en":"Table wizard","fr":"Assistant de tables","de":"Tabellen-Assistent"}', 'icon' => 'table_wizard', 'tab_order' => 1000);

// installs the wizard (first setup and maintenance/upgrade_table_wizard.php; safe to run again)
// $page_mode: null = mode of the installation (given by the first setup, the mode being installed)
// returns what was done: array of texts
function labo_table_wizard_install ($db, $dry_run = false, $page_mode = null) {
	$page_mode = $page_mode === null ? labo_page_mode() : $page_mode;
	$done = array();
	$columns = labo_plugin_table_columns($db, 'generator');
	$id = $db->query('SELECT id FROM generator WHERE file_include = "table_wizard" ORDER BY id LIMIT 1')->fetchColumn();
	if ($id === false) {
		$done[] = 'generator line Table wizard: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$line = array_intersect_key(labo_table_wizard_generator_line(), array_flip($columns));
			$keys = array_keys($line);
			$i_line = $db->prepare('INSERT INTO generator (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')');
			$i_line->execute($line);
			$id = $db->lastInsertId();
		}
	} else {
		$done[] = 'generator line Table wizard: already there';
	}
	if (!$page_mode) {
		return $done;
	}
	$page_id = $db->query('SELECT id FROM pages WHERE slug = "' . LABO_TABLE_WIZARD_PAGE['slug'] . '"')->fetchColumn();
	$role_id = $db->query('SELECT id FROM roles WHERE role_short_name = "sa"')->fetchColumn();
	if ($page_id === false) {
		$done[] = 'page Table wizard: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			// only the columns of this installation's pages table (icon: added later)
			$page = array_intersect_key(LABO_TABLE_WIZARD_PAGE + array('can_not_be_deleted' => 1, 'enabled' => 1), array_flip(labo_plugin_table_columns($db, 'pages')));
			$keys = array_keys($page);
			$i_page = $db->prepare('INSERT INTO pages (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')');
			$i_page->execute($page);
			$page_id = $db->lastInsertId();
		}
	} else {
		$done[] = 'page Table wizard: already there';
	}
	if ($role_id === false) {
		$done[] = 'role sa not found: give the rights of the module in LABO';
	} else if (!$dry_run) {
		$db->prepare('INSERT IGNORE INTO page_modules (page_id, generator_id, position) VALUES (:p, :g, 1)')->execute(array('p' => $page_id, 'g' => $id));
		$db->prepare('INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete) VALUES (:r, :g, 1, 1, 1, 1)')->execute(array('r' => $role_id, 'g' => $id));
		$done[] = 'module on the page, rights of sa: ok';
	}
	return $done;
}
