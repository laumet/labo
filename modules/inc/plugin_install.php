<?php
// plugins that bring their own tables and generator rows: plugins/<name>/generator_rows.json (see readme.txt)
// nothing is installed automatically: the module Plugins (modules/generator_table_actions/page_plugins.php) shows the plan, sa installs it
require_once __DIR__ . '/save_actions.php';
require_once __DIR__ . '/../../account/inc/first_setup.php';

// columns a plugin can set, with their default values
const LABO_PLUGIN_ROW_DEFAULTS = array(
	'text_id' => '', 'title' => '', 'icon' => '', 'table_name' => '', 'file_include' => '', 'user_type' => 'sa', 'generator_see_as' => '',
	'page' => 'labo', 'form' => 'table', 'section' => 1, 'position_in_section' => 1,
	'request_select' => '*', 'request_from' => '', 'request_where' => '', 'request_order' => '', 'request_values' => '',
	'display' => '{}', 'css_include' => '', 'js_include' => '', 'save_include' => '',
	'container_start' => '', 'after_start_include' => '', 'before_end_include' => '', 'container_end' => '',
	'counter_rows' => 0, 'can_edit' => 0, 'can_add' => 0, 'can_delete' => 0, 'can_filter' => 0, 'can_refresh' => 0, 'edit_by_row_mode' => 0,
	'conditional_display' => 'null', 'in_case_of_null' => '', 'reset_session' => '',
	'plugin_pdf_button' => 0, 'plugin_pdf_params' => 'null', 'plugin_table_export' => 0
);
// columns that can be written as JSON objects in the file
const LABO_PLUGIN_ROW_JSON = array('display', 'conditional_display', 'plugin_pdf_params', 'request_values');
// columns of the generator that remember where a row comes from
const LABO_PLUGIN_SOURCE_COLUMNS = array(
	'source_plugin' => 'VARCHAR(100) NULL DEFAULT NULL',
	'source_row' => 'VARCHAR(100) NULL DEFAULT NULL',
	'source_hash' => 'CHAR(64) NULL DEFAULT NULL'
);
// allowed column types of plugin tables (never free SQL)
const LABO_PLUGIN_COLUMN_TYPE = '/^(?:INT|BIGINT|DOUBLE|DATE|DATETIME|TIME|TEXT|LONGTEXT|VARCHAR\(\d{1,4}\)|DECIMAL\(\d{1,2}, ?\d{1,2}\))(?: NOT NULL| NULL)?(?: DEFAULT (?:NULL|CURRENT_TIMESTAMP|-?\d+(?:\.\d+)?|"[A-Za-z0-9 _.-]*"))?$/D';

function labo_plugin_names ($root) {
	$names = array();
	foreach (scandir($root . '/plugins') ?: array() as $name) {
		if (preg_match('/^[A-Za-z0-9_-]+$/D', $name) && is_file($root . '/plugins/' . $name . '/generator_rows.json')) {
			$names[] = $name;
		}
	}
	return $names;
}

// fingerprint of a row (null and empty are the same, as in the forms)
function labo_plugin_row_hash ($row) {
	$values = array();
	foreach (array_keys(LABO_PLUGIN_ROW_DEFAULTS) as $c) {
		$values[$c] = isset($row[$c]) ? str_replace("\r\n", "\n", (string) $row[$c]) : '';
	}
	// column added later: rows installed before keep their fingerprint
	if ($values['file_include'] === '') { unset($values['file_include']); }
	if ($values['icon'] === '') { unset($values['icon']); }
	return hash('sha256', json_encode($values));
}

// content of generator_rows.json, checked: array('tables' => , 'rows' => , 'errors' => )
function labo_plugin_definition ($name, $root) {
	$def = array('tables' => array(), 'keys' => array(), 'rows' => array(), 'pages' => array(), 'errors' => array());
	$file = $root . '/plugins/' . $name . '/generator_rows.json';
	$content = is_file($file) ? json_decode(file_get_contents($file), true) : null;
	if (!is_array($content)) {
		$def['errors'][] = 'generator_rows.json: not valid JSON';
		return $def;
	}
	foreach (array('tables', 'rows', 'pages') as $part) {
		if (isset($content[$part]) && !is_array($content[$part])) {
			$def['errors'][] = $part . ': must be an object';
			return $def;
		}
	}

	$identifier = '/^[a-z][a-z0-9_]{0,62}$/D';
	$base_columns = array('id', 'creation_date', 'modification_date', 'logical_delete', 'can_not_be_deleted');
	foreach (isset($content['tables']) ? $content['tables'] : array() as $table => $columns) {
		if (!preg_match($identifier, (string) $table) || !is_array($columns)) {
			$def['errors'][] = 'table ' . $table . ': name or columns not valid';
			continue;
		}
		// "@keys": unique keys, indexes and foreign keys of a new table (checked, never free SQL)
		$keys = isset($columns['@keys']) ? $columns['@keys'] : array();
		unset($columns['@keys']);
		foreach ($columns as $column => $type) {
			if (!preg_match($identifier, (string) $column) || in_array($column, $base_columns, true) || !is_string($type) || !preg_match(LABO_PLUGIN_COLUMN_TYPE, $type)) {
				$def['errors'][] = 'table ' . $table . ', column ' . $column . ': name or type not allowed';
			}
		}
		$def['tables'][$table] = $columns;
		$def['keys'][$table] = labo_plugin_table_keys($table, $keys, array_merge($base_columns, array_keys($columns)), $def['errors']);
	}

	foreach (isset($content['rows']) ? $content['rows'] : array() as $id => $values) {
		if (!preg_match('/^[a-z0-9_-]{1,100}$/D', (string) $id) || !is_array($values)) {
			$def['errors'][] = 'row ' . $id . ': id or content not valid';
			continue;
		}
		$row = LABO_PLUGIN_ROW_DEFAULTS;
		foreach ($values as $column => $value) {
			if (!array_key_exists($column, $row)) {
				$def['errors'][] = 'row ' . $id . ': unknown column ' . $column;
				continue;
			}
			if (is_array($value)) {
				if (!in_array($column, LABO_PLUGIN_ROW_JSON, true)) {
					$def['errors'][] = 'row ' . $id . ': ' . $column . ' must be a simple value';
					continue;
				}
				$value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			}
			$row[$column] = is_bool($value) ? (int) $value : $value;
		}
		foreach (array('title', 'user_type') as $required) {
			if ((string) $row[$required] === '') {
				$def['errors'][] = 'row ' . $id . ': ' . $required . ' is missing';
			}
		}
		// a table, or a file without table
		if (((string) $row['table_name'] === '') === ((string) $row['file_include'] === '')) {
			$def['errors'][] = 'row ' . $id . ': table_name or file_include is needed (only one)';
		}
		if ((string) $row['icon'] !== '' && labo_icon_file($row['icon'], $root) === null) {
			$def['errors'][] = 'row ' . $id . ': icon not found (' . $row['icon'] . ')';
		}
		if ((string) $row['file_include'] !== '' && labo_page_file($row['file_include'], $root) === null) {
			$def['errors'][] = 'row ' . $id . ': file not found (' . $row['file_include'] . ')';
		}
		if (!is_array(json_decode((string) $row['display'], true))) {
			$def['errors'][] = 'row ' . $id . ': display is not valid JSON';
		}
		if ((string) $row['save_include'] !== '' && labo_save_action_file($row['save_include'], $root) === null) {
			$def['errors'][] = 'row ' . $id . ': save action not found (' . $row['save_include'] . ')';
		}
		$def['rows'][(string) $id] = $row;
	}

	// "pages" (page_with_modules): slug => {"title": text or {"en": ..}, "icon": name, "tab_order": n, "display": "1" tabs,
	// "2" sections, "2|text_id,..." sections with these open (pages.display), "modules": [row id, or {"row": row id,
	// "title": title of the module on this page}]}; created with the rights of sa, an existing page (same slug) is kept
	// as it is
	foreach (isset($content['pages']) ? $content['pages'] : array() as $slug => $page) {
		if (!preg_match('/^[a-z0-9_-]{1,100}$/D', (string) $slug) || !is_array($page)) {
			$def['errors'][] = 'page ' . $slug . ': slug or content not valid';
			continue;
		}
		$text = function ($v) { return is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (is_scalar($v) ? (string) $v : ''); };
		$p = array('title' => $text(isset($page['title']) ? $page['title'] : ''), 'icon' => isset($page['icon']) && is_string($page['icon']) ? $page['icon'] : '',
			'tab_order' => isset($page['tab_order']) && is_int($page['tab_order']) ? $page['tab_order'] : 10, 'modules' => array(),
			'display' => isset($page['display']) && is_string($page['display']) ? trim($page['display']) : '');
		// "display": "1" tabs, "2" sections, "2|text_id,text_id" sections with these modules open (labo_page_display)
		if ($p['display'] !== '' && !preg_match('/^[0-9]+(\|[A-Za-z0-9_,-]*)?$/D', $p['display'])) {
			$def['errors'][] = 'page ' . $slug . ': display not valid (1, 2 or 2|module,module)';
		}
		if ($p['title'] === '') {
			$def['errors'][] = 'page ' . $slug . ': title is missing';
		}
		if ($p['icon'] !== '' && labo_icon_file($p['icon'], $root) === null) {
			$def['errors'][] = 'page ' . $slug . ': icon not found (' . $p['icon'] . ')';
		}
		foreach (isset($page['modules']) && is_array($page['modules']) ? $page['modules'] : array() as $m) {
			$row_id = is_array($m) ? (isset($m['row']) ? (string) $m['row'] : '') : (string) $m;
			if (!isset($def['rows'][$row_id])) {
				$def['errors'][] = 'page ' . $slug . ': module ' . $row_id . ' is not a row of the plugin';
				continue;
			}
			$p['modules'][] = array($row_id, is_array($m) && isset($m['title']) ? $text($m['title']) : '');
		}
		if (count($p['modules']) === 0) {
			$def['errors'][] = 'page ' . $slug . ': no module';
		}
		$def['pages'][(string) $slug] = $p;
	}
	return $def;
}

// the installation has pages (page_with_modules): the plugin pages are created only then
function labo_plugin_has_pages ($db) {
	return count(labo_plugin_table_columns($db, 'pages')) > 0 && count(labo_plugin_table_columns($db, 'page_modules')) > 0
		&& count(labo_plugin_table_columns($db, 'module_permissions')) > 0;
}

// "@keys" of a table, checked; returns the clauses of CREATE TABLE, errors added to $errors
//   {"unique": ["col", ...]}  {"index": ["col", ...]}
//   {"foreign": "col", "references": "table", "on_delete": "SET NULL" | "CASCADE" | "RESTRICT"} (to the id of the table)
function labo_plugin_table_keys ($table, $keys, array $columns, array &$errors) {
	$clauses = array();
	if (!is_array($keys)) {
		$errors[] = 'table ' . $table . ', @keys: must be a list';
		return $clauses;
	}
	$identifier = '/^[a-z][a-z0-9_]{0,62}$/D';
	foreach (array_values($keys) as $i => $key) {
		$bad = function ($why) use ($table, $i, &$errors) { $errors[] = 'table ' . $table . ', @keys ' . ($i + 1) . ': ' . $why; };
		if (!is_array($key)) { $bad('not valid'); continue; }
		foreach (array('unique' => 'UNIQUE KEY', 'index' => 'KEY') as $kind => $sql) {
			if (!isset($key[$kind])) { continue; }
			$cols = is_array($key[$kind]) ? array_values($key[$kind]) : array();
			if (count($cols) === 0 || count($cols) > 5 || count(array_diff($cols, $columns)) > 0) { $bad($kind . ': unknown columns'); continue 2; }
			$clauses[] = $sql . ' `' . substr($table . '_' . implode('_', $cols), 0, 60) . '` (`' . implode('`, `', $cols) . '`)';
			continue 2;
		}
		if (isset($key['foreign'])) {
			$on = isset($key['on_delete']) ? strtoupper((string) $key['on_delete']) : 'RESTRICT';
			if (!is_string($key['foreign']) || !in_array($key['foreign'], $columns, true)) { $bad('foreign: unknown column'); continue; }
			if (!isset($key['references']) || !is_string($key['references']) || !preg_match($identifier, $key['references'])) { $bad('references: table not valid'); continue; }
			if (!in_array($on, array('SET NULL', 'CASCADE', 'RESTRICT'), true)) { $bad('on_delete: SET NULL, CASCADE or RESTRICT'); continue; }
			$clauses[] = 'CONSTRAINT `' . substr($table . '_' . $key['foreign'] . '_fk', 0, 60) . '` FOREIGN KEY (`' . $key['foreign'] . '`) REFERENCES `' . $key['references'] . '` (id) ON DELETE ' . $on;
			continue;
		}
		$bad('unique, index or foreign expected');
	}
	return $clauses;
}

// a generator line of LABO (not from a plugin) with the text_id of a plugin row: Install adopts it (it becomes the
// line of the plugin, updated like a line installed by it) instead of adding a second one; by row id
function labo_plugin_adoptable_rows ($db, $name, $def) {
	$has_source = count(array_diff(array_keys(LABO_PLUGIN_SOURCE_COLUMNS), labo_plugin_table_columns($db, 'generator'))) === 0;
	$rows = array();
	foreach ($def['rows'] as $id => $row) {
		if ((string) $row['text_id'] === '') {
			continue;
		}
		$d = $db->prepare('SELECT * FROM generator WHERE text_id = :t' . ($has_source ? ' AND source_plugin IS NULL' : '') . ' ORDER BY id LIMIT 1');
		$d->execute(array('t' => $row['text_id']));
		$found = $d->fetch(PDO::FETCH_ASSOC);
		if ($found) {
			$rows[$id] = $found;
		}
	}
	return $rows;
}

// what to do with a row
//   new       not installed                          => added
//   adopt     a line of LABO with the same text_id   => becomes the line of the plugin, updated
//   same      nothing to do
//   update    new version, not edited by you         => replaced
//   edited    edited by you, no new version          => kept
//   conflict  edited by you and new version          => kept, replaced only if you ask
function labo_plugin_row_state ($new_row, $db_row) {
	if ($db_row === null) { return 'new'; }
	$new = labo_plugin_row_hash($new_row);
	$current = labo_plugin_row_hash($db_row);
	if ($new === $current) { return 'same'; }
	if ($current === $db_row['source_hash']) { return 'update'; }
	return $new === $db_row['source_hash'] ? 'edited' : 'conflict';
}

// names of the columns of a table (empty: the table doesn't exist)
function labo_plugin_table_columns ($db, $table) {
	$d_columns = $db->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t');
	$d_columns->execute(array('t' => $table));
	return $d_columns->fetchAll(PDO::FETCH_COLUMN);
}

// generator rows installed by a plugin, by row id
function labo_plugin_installed_rows ($db, $name) {
	if (count(array_diff(array_keys(LABO_PLUGIN_SOURCE_COLUMNS), labo_plugin_table_columns($db, 'generator'))) > 0) {
		return array();
	}
	$d_rows = $db->prepare('SELECT * FROM generator WHERE source_plugin = :p ORDER BY id');
	$d_rows->execute(array('p' => $name));
	$rows = array();
	foreach ($d_rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$rows[$row['source_row']] = $row;
	}
	return $rows;
}

// plan shown before the installation; token: changes if anything in the plan changes
function labo_plugin_plan ($db, $name, $root) {
	$has_file = is_file($root . '/plugins/' . $name . '/generator_rows.json');
	$def = $has_file ? labo_plugin_definition($name, $root) : array('tables' => array(), 'rows' => array(), 'errors' => array());
	$plan = array('name' => $name, 'has_file' => $has_file, 'errors' => $def['errors'], 'tables' => array(), 'rows' => array(), 'pages' => array(), 'visible' => 0, 'todo' => 0);

	foreach ($def['tables'] as $table => $columns) {
		$existing = labo_plugin_table_columns($db, $table);
		$missing = count($existing) === 0 ? array() : array_values(array_diff(array_keys($columns), $existing));
		$plan['tables'][$table] = array('state' => count($existing) === 0 ? 'new' : 'kept', 'missing' => $missing);
		$plan['todo'] += count($existing) === 0 ? 1 : 0;
	}
	$installed = labo_plugin_installed_rows($db, $name);
	$adoptable = labo_plugin_adoptable_rows($db, $name, $def);
	foreach ($def['rows'] as $id => $row) {
		$db_row = isset($installed[$id]) ? $installed[$id] : null;
		$state = $db_row === null && isset($adoptable[$id]) ? 'adopt' : labo_plugin_row_state($row, $db_row);
		$hidden = $db_row !== null && (int) $db_row['logical_delete'] !== 0;
		$plan['rows'][$id] = array('title' => (string) $row['title'], 'table' => (string) ($row['table_name'] !== '' ? $row['table_name'] : $row['file_include']), 'role' => (string) $row['user_type'],
			'state' => $state, 'hidden' => $hidden);
		$plan['todo'] += in_array($state, array('new', 'adopt', 'update', 'conflict'), true) || $hidden ? 1 : 0;
	}
	foreach ($installed as $id => $db_row) {
		$hidden = (int) $db_row['logical_delete'] !== 0;
		$plan['visible'] += $hidden ? 0 : 1;
		if (!isset($def['rows'][$id])) {
			$plan['rows'][$id] = array('title' => (string) $db_row['title'], 'table' => (string) ($db_row['table_name'] !== '' ? $db_row['table_name'] : $db_row['file_include']), 'role' => (string) $db_row['user_type'],
				'state' => 'removed', 'hidden' => $hidden);
		}
	}
	if (isset($def['pages']) && count($def['pages']) > 0 && labo_plugin_has_pages($db)) {
		foreach ($def['pages'] as $slug => $page) {
			$d = $db->prepare('SELECT COUNT(*) FROM pages WHERE slug = :s');
			$d->execute(array('s' => $slug));
			$state = (int) $d->fetchColumn() > 0 ? 'kept' : 'new';
			$plan['pages'][$slug] = array('title' => $page['title'], 'state' => $state, 'modules' => count($page['modules']));
			$plan['todo'] += $state === 'new' ? 1 : 0;
		}
	}
	$plan['token'] = hash('sha256', json_encode(array($plan, $def, array_map('labo_plugin_row_hash', $installed))));
	return $plan;
}

// columns source_* of installations made before this feature
function labo_plugin_add_source_columns ($db) {
	$existing = labo_plugin_table_columns($db, 'generator');
	if (!in_array('file_include', $existing, true)) {
		$db->exec('ALTER TABLE generator ADD COLUMN file_include VARCHAR(255) NULL DEFAULT NULL AFTER table_name');
	}
	foreach (LABO_PLUGIN_SOURCE_COLUMNS as $column => $type) {
		if (!in_array($column, $existing, true)) {
			$db->exec('ALTER TABLE generator ADD COLUMN ' . $column . ' ' . $type);
		}
	}
	$d_key = $db->query('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = "generator" AND index_name = "plugin_row"');
	if ((int) $d_key->fetchColumn() === 0) {
		$db->exec('ALTER TABLE generator ADD UNIQUE KEY plugin_row (source_plugin, source_row)');
	}
}

// $keys: clauses of labo_plugin_table_keys (only for a new table: an existing table is never changed)
function labo_plugin_table_sql ($table, $columns, $keys = array()) {
	$sql = 'CREATE TABLE IF NOT EXISTS `' . $table . '` (' . LABO_BASE_COLUMNS;
	foreach ($columns as $column => $type) {
		$sql .= "\n\t`" . $column . '` ' . $type . ',';
	}
	$sql .= "\n\tPRIMARY KEY (id)";
	foreach ($keys as $clause) {
		$sql .= ",\n\t" . $clause;
	}
	return $sql . "\n)" . LABO_TABLE_OPTIONS;
}

// install or update; $replace: ids of the edited rows that you accept to lose
function labo_plugin_install ($db, $name, $root, $token, $replace = array()) {
	$plan = labo_plugin_plan($db, $name, $root);
	if (!$plan['has_file'] || count($plan['errors']) > 0) {
		throw new RuntimeException('plugins.invalid');
	}
	if (!is_string($token) || !hash_equals($plan['token'], $token)) {
		throw new RuntimeException('plugins.changed');
	}
	$def = labo_plugin_definition($name, $root);

	// tables first: CREATE and ALTER can't be undone by a transaction
	labo_plugin_add_source_columns($db);
	foreach ($def['tables'] as $table => $columns) {
		$db->exec(labo_plugin_table_sql($table, $columns, isset($def['keys'][$table]) ? $def['keys'][$table] : array()));
	}

	$db->beginTransaction();
	try {
		// lines of LABO adopted: marked as lines of the plugin, as they are (then updated below like an installed line)
		foreach (labo_plugin_adoptable_rows($db, $name, $def) as $id => $db_row) {
			if (isset(labo_plugin_installed_rows($db, $name)[$id])) {
				continue;
			}
			$db->prepare('UPDATE generator SET source_plugin = :p, source_row = :r, source_hash = :h WHERE id = :id')
				->execute(array('p' => $name, 'r' => (string) $id, 'h' => labo_plugin_row_hash($db_row), 'id' => $db_row['id']));
		}
		$installed = labo_plugin_installed_rows($db, $name);
		foreach ($def['rows'] as $id => $row) {
			$db_row = isset($installed[$id]) ? $installed[$id] : null;
			$state = labo_plugin_row_state($row, $db_row);
			$values = $row;
			$values['source_hash'] = labo_plugin_row_hash($row);
			if ($state === 'new') {
				$values['source_plugin'] = $name;
				$values['source_row'] = (string) $id;
				$columns = array_keys($values);
				$i_row = $db->prepare('INSERT INTO generator (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')');
				$i_row->execute($values);
				continue;
			}
			if ($state === 'update' || ($state === 'conflict' && in_array((string) $id, $replace, true))) {
				$set = array();
				foreach (array_keys($values) as $column) {
					$set[] = $column . ' = :' . $column;
				}
				$values['labo_row_id'] = $db_row['id'];
				$u_row = $db->prepare('UPDATE generator SET ' . implode(', ', $set) . ' WHERE id = :labo_row_id');
				$u_row->execute($values);
			} else if ($state === 'same') {
				$u_hash = $db->prepare('UPDATE generator SET source_hash = :h WHERE id = :id');
				$u_hash->execute(array('h' => $values['source_hash'], 'id' => $db_row['id']));
			}
			$u_visible = $db->prepare('UPDATE generator SET logical_delete = 0 WHERE id = :id');
			$u_visible->execute(array('id' => $db_row['id']));
		}
		labo_plugin_install_pages($db, $name, $def);
		$db->commit();
	} catch (Throwable $e) {
		if ($db->inTransaction()) { $db->rollBack(); }
		throw $e;
	}
}

// pages of the plugin not there yet (slug): the page, its modules in order (title on the page), the rights of sa
function labo_plugin_install_pages ($db, $name, array $def) {
	if (!isset($def['pages']) || count($def['pages']) === 0 || !labo_plugin_has_pages($db)) {
		return;
	}
	$installed = labo_plugin_installed_rows($db, $name);
	$sa = $db->query('SELECT id FROM roles WHERE role_short_name = "sa" AND logical_delete = 0')->fetchColumn();
	foreach ($def['pages'] as $slug => $page) {
		$d = $db->prepare('SELECT COUNT(*) FROM pages WHERE slug = :s');
		$d->execute(array('s' => $slug));
		if ((int) $d->fetchColumn() > 0) {
			continue;
		}
		$page_values = array('s' => $slug, 't' => $page['title'], 'i' => $page['icon'] !== '' ? $page['icon'] : null, 'o' => $page['tab_order']);
		// display of the modules (pages.display: tabs or sections), when the installation has the column
		if ($page['display'] !== '' && in_array('display', labo_plugin_table_columns($db, 'pages'), true)) {
			$page_values['d'] = $page['display'];
			$db->prepare('INSERT INTO pages (slug, title, icon, tab_order, display) VALUES (:s, :t, :i, :o, :d)')->execute($page_values);
		} else {
			$db->prepare('INSERT INTO pages (slug, title, icon, tab_order) VALUES (:s, :t, :i, :o)')->execute($page_values);
		}
		$page_id = (int) $db->lastInsertId();
		foreach ($page['modules'] as $position => $m) {
			if (!isset($installed[$m[0]])) {
				continue;
			}
			$gid = (int) $installed[$m[0]]['id'];
			$db->prepare('INSERT INTO page_modules (page_id, generator_id, position, title) VALUES (:p, :g, :o, :t)')
				->execute(array('p' => $page_id, 'g' => $gid, 'o' => $position + 1, 't' => $m[1] !== '' ? $m[1] : null));
			if ($sa !== false) {
				$db->prepare('INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete) VALUES (:r, :g, 1, 1, 1, 1)')
					->execute(array('r' => $sa, 'g' => $gid));
			}
		}
	}
}

// uninstall: the rows are hidden; no row, table or data is deleted
function labo_plugin_uninstall ($db, $name) {
	if (count(labo_plugin_installed_rows($db, $name)) > 0) {
		$u_rows = $db->prepare('UPDATE generator SET logical_delete = 1 WHERE source_plugin = :p');
		$u_rows->execute(array('p' => $name));
	}
}

// plugins of the page: folders with generator_rows.json, and removed folders whose rows are still there
function labo_plugin_list ($db, $root) {
	$names = labo_plugin_names($root);
	if (in_array('source_plugin', labo_plugin_table_columns($db, 'generator'), true)) {
		$names = array_merge($names, $db->query('SELECT DISTINCT source_plugin FROM generator WHERE source_plugin IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN));
	}
	$names = array_values(array_unique($names));
	sort($names);
	return $names;
}

// a module of LABO on its page and the rights of sa (installers: table wizard, Persons, Maintenance; page_with_modules)
// what is really in the db is read back: a line that INSERT IGNORE skipped (foreign key, other line) is said, never "ok";
// a line deleted logically (logical_delete = 1) is restored; returns texts
function labo_install_page_module ($db, $page_id, $generator_id, $label, $dry_run) {
	$done = array();
	if ($page_id === false || $page_id === null || $generator_id === false || $generator_id === null) {
		return array($label . ': module on the page and rights of sa ' . ($dry_run ? 'would be added' : 'NOT added (page or generator line missing)'));
	}
	// the page and the generator line found can be deleted (logical_delete) or switched off: said, the menu would not show them
	$d_page = $db->prepare('SELECT id, slug, logical_delete, enabled FROM pages WHERE id = :id');
	$d_page->execute(array('id' => $page_id));
	$page = $d_page->fetch(PDO::FETCH_ASSOC);
	if ($page && ((int) $page['logical_delete'] !== 0 || (int) $page['enabled'] !== 1)) {
		if (!$dry_run) {
			$db->prepare('UPDATE pages SET logical_delete = 0, enabled = 1 WHERE id = :id')->execute(array('id' => $page_id));
		}
		$done[] = $label . ', page ' . $page['slug'] . ' (id ' . $page_id . '): deleted or switched off, ' . ($dry_run ? 'would be restored' : 'restored');
	}
	$d_generator = $db->prepare('SELECT logical_delete FROM generator WHERE id = :id');
	$d_generator->execute(array('id' => $generator_id));
	if ((int) $d_generator->fetchColumn() !== 0) {
		if (!$dry_run) {
			$db->prepare('UPDATE generator SET logical_delete = 0 WHERE id = :id')->execute(array('id' => $generator_id));
		}
		$done[] = $label . ', generator line ' . $generator_id . ': deleted (logical_delete = 1), ' . ($dry_run ? 'would be restored' : 'restored');
	}
	$links = array(
		'module on the page' => array('table' => 'page_modules', 'where' => 'page_id = :a AND generator_id = :g', 'a' => $page_id,
			'insert' => 'INSERT IGNORE INTO page_modules (page_id, generator_id, position) SELECT :a, :g, COALESCE(MAX(position), 0) + 1 FROM page_modules WHERE page_id = :a2'),
	);
	$role_id = $db->query('SELECT id FROM roles WHERE role_short_name = "sa"')->fetchColumn();
	if ($role_id === false) {
		$done[] = $label . ': role sa not found, give the rights of the module in LABO';
	} else {
		$links['rights of sa'] = array('table' => 'module_permissions', 'where' => 'role_id = :a AND generator_id = :g', 'a' => $role_id,
			'insert' => 'INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete) VALUES (:a, :g, 1, 1, 1, 1)');
	}
	foreach ($links as $what => $link) {
		$find = function () use ($db, $link, $generator_id) {
			$d = $db->prepare('SELECT id, logical_delete FROM ' . $link['table'] . ' WHERE ' . $link['where']);
			$d->execute(array('a' => $link['a'], 'g' => $generator_id));
			return $d->fetch(PDO::FETCH_ASSOC);
		};
		$row = $find();
		if ($row && (int) $row['logical_delete'] === 0) {
			$done[] = $label . ', ' . $what . ': already there';
			continue;
		}
		if ($dry_run) {
			$done[] = $label . ', ' . $what . ': ' . ($row ? 'deleted (logical_delete = 1), would be restored' : 'would be added');
			continue;
		}
		if ($row) {
			$db->prepare('UPDATE ' . $link['table'] . ' SET logical_delete = 0 WHERE id = :id')->execute(array('id' => $row['id']));
			$done[] = $label . ', ' . $what . ': was deleted (logical_delete = 1), restored';
			continue;
		}
		$values = array('a' => $link['a'], 'g' => $generator_id);
		if (strpos($link['insert'], ':a2') !== false) {
			$values['a2'] = $link['a'];
		}
		$db->prepare($link['insert'])->execute($values);
		$done[] = $label . ', ' . $what . ': ' . ($find() ? 'added' : 'NOT added (refused by the db, see the page id ' . $page_id . ' and the generator line ' . $generator_id . ')');
	}
	return $done;
}

// a module without table on the page Maintenance (Logs, Audit log): its generator line (found by file_include),
// in page_with_modules on the page of slug maintenance with the rights of sa; safe to run again
function labo_install_maintenance_module ($db, array $line, $label, $dry_run = false, $page_mode = null) {
	$page_mode = $page_mode === null ? labo_page_mode() : $page_mode;
	$done = array();
	$d = $db->prepare('SELECT id FROM generator WHERE file_include = :f ORDER BY id LIMIT 1');
	$d->execute(array('f' => $line['file_include']));
	$id = $d->fetchColumn();
	if ($id === false) {
		$done[] = 'generator line ' . $label . ': ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$line = array_intersect_key($line, array_flip(labo_plugin_table_columns($db, 'generator')));
			$keys = array_keys($line);
			$db->prepare('INSERT INTO generator (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($line);
			$id = $db->lastInsertId();
		}
	} else {
		$done[] = 'generator line ' . $label . ': already there';
	}
	if (!$page_mode) {
		return $done;
	}
	$page_id = $db->query('SELECT id FROM pages WHERE slug = "maintenance"')->fetchColumn();
	if ($page_id === false) {
		$done[] = 'page Maintenance not found: run the task "Maintenance page" first';
		return $done;
	}
	return array_merge($done, labo_install_page_module($db, $page_id, $id, $label, $dry_run));
}
