<?php
// LABO tests: data management modes, installer schema selection, page/module menu grouping, permission checks
// run from the project root:  php tests/run_tests.php
// no database connection: the installer runs against a fake database that records the SQL

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../inc/basis_functions.php';
require __DIR__ . '/../account/inc/first_setup.php';
require __DIR__ . '/../modules/inc/page_modules.php';

$labo_tests_failed = 0;
$labo_tests_count = 0;

function check ($name, $condition) {
	global $labo_tests_failed, $labo_tests_count;
	$labo_tests_count++;
	if ($condition) {
		echo "  ok    $name\n";
	} else {
		$labo_tests_failed++;
		echo "  FAIL  $name\n";
	}
}

function section ($name) {
	echo "\n$name\n";
}

// fake database: records exec/prepare/query, answers the few SELECT of the installer
class FakeStatement {
	public $sql;
	private $db;
	public function __construct ($db, $sql) { $this->db = $db; $this->sql = $sql; }
	public function execute ($values = array()) { $this->db->executed[] = array('sql' => $this->sql, 'values' => $values); return true; }
	public function fetchColumn () { return $this->db->answer($this->sql); }
	// installers read back the lines they add (labo_install_page_module): nothing in a fake db
	public function fetch ($mode = null) { return false; }
	public function fetchAll ($mode = null) {
		// columns of a table (labo_plugin_table_columns): the columns of the generator and pages tables of the first setup
		if (strpos($this->sql, 'information_schema.columns') !== false) {
			return array_merge(array_keys(LABO_PLUGIN_ROW_DEFAULTS), array('can_not_be_deleted', 'slug', 'icon', 'tab_order', 'enabled'));
		}
		return array();
	}
	public function closeCursor () { return true; }
}

class FakeDb {
	public $exec = array();
	public $executed = array();
	public $installed_mode = null;
	private $next_id = 0;
	public function exec ($sql) { $this->exec[] = $sql; return 0; }
	public function prepare ($sql) { return new FakeStatement($this, $sql); }
	public function query ($sql) { $this->exec[] = $sql; return new FakeStatement($this, $sql); }
	public function answer ($sql) {
		if (strpos($sql, 'FROM labo_settings') !== false) {
			return $this->installed_mode === null ? false : $this->installed_mode;
		}
		if (strpos($sql, 'COUNT(*)') !== false) {
			return 0;
		}
		// table wizard, module Persons: not installed yet
		if (strpos($sql, 'table_wizard') !== false || strpos($sql, '"person"') !== false || strpos($sql, '"maintenance"') !== false || strpos($sql, 'modules_matrix') !== false) {
			return false;
		}
		return ++$this->next_id;
	}
	public function lastInsertId () { return ++$this->next_id; }
	public function created_tables () {
		$tables = array();
		foreach ($this->exec as $sql) {
			if (preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $sql, $m)) {
				$tables[] = $m[1];
			}
		}
		return $tables;
	}
	public function executed_with ($needle) {
		return array_values(array_filter($this->executed, function ($e) use ($needle) { return strpos($e['sql'], $needle) !== false; }));
	}
}

// ---------------------------------------------------------------------------
section('1. Settings file (default/labo_settings.json)');

$tmp = tempnam(sys_get_temp_dir(), 'labo_settings_');
$write = function ($content) use ($tmp) { file_put_contents($tmp, $content); };

check('missing file => default single_generator_per_page', labo_configured_data_mode($tmp . '_missing') === 'single_generator_per_page');
$write('{"data_management_mode": "single_generator_per_page"}');
check('single_generator_per_page read', labo_configured_data_mode($tmp) === 'single_generator_per_page');
$write('{"data_management_mode": "page_with_modules"}');
check('page_with_modules read', labo_configured_data_mode($tmp) === 'page_with_modules');
$write('{"other": 1}');
check('missing value => default', labo_configured_data_mode($tmp) === 'single_generator_per_page');
$write('{"data_management_mode": "pages"}');
check('unknown value => invalid (null), not guessed', labo_configured_data_mode($tmp) === null);
$write('{broken json');
check('broken file => invalid (null)', labo_configured_data_mode($tmp) === null);
unlink($tmp);
check('project settings file is valid', labo_configured_data_mode() !== null);

// ---------------------------------------------------------------------------
section('2. Mode resolution (settings file x mode saved at installation)');

check('old installation (nothing saved) + default => single_generator_per_page',
	labo_resolve_data_mode('single_generator_per_page', null) === array('single_generator_per_page', null));
check('old installation + page_with_modules => refused (migration needed)',
	labo_resolve_data_mode('page_with_modules', null) === array(null, 'data_mode_not_installed'));
check('same mode in file and database => used',
	labo_resolve_data_mode('page_with_modules', 'page_with_modules') === array('page_with_modules', null));
check('file changed after installation => refused',
	labo_resolve_data_mode('single_generator_per_page', 'page_with_modules') === array(null, 'data_mode_mismatch'));
check('invalid file => refused',
	labo_resolve_data_mode(null, 'page_with_modules') === array(null, 'data_mode_invalid'));
check('invalid value in database => refused',
	labo_resolve_data_mode('page_with_modules', 'other') === array(null, 'data_mode_invalid'));

// ---------------------------------------------------------------------------
section('3. Installer schema selection');

$legacy_sql = labo_basis_tables_sql('single_generator_per_page');
$page_sql = labo_basis_tables_sql('page_with_modules');
check('single_generator_per_page tables', array_keys($legacy_sql) === array('base', 'labo_settings', 'generator', 'roles', 'users'));
check('page_with_modules tables', array_keys($page_sql) === array('base', 'labo_settings', 'generator', 'roles', 'pages', 'page_modules', 'module_permissions', 'users'));
check('users created last in both modes (its existence ends the first opening)',
	array_key_last($legacy_sql) === 'users' && array_key_last($page_sql) === 'users');
$all_sql = implode("\n", $page_sql);
check('every table utf8mb4 / utf8mb4_unicode_ci', substr_count($all_sql, 'CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci') === count($page_sql));
check('every table CREATE TABLE IF NOT EXISTS (safe to rerun)', substr_count($all_sql, 'CREATE TABLE IF NOT EXISTS') === count($page_sql));
check('no DROP, TRUNCATE or DELETE', preg_match('/\b(DROP|TRUNCATE|DELETE)\b/i', $all_sql) === 0);
check('page_modules: one line per page x module (unique, foreign keys)',
	strpos($page_sql['page_modules'], 'UNIQUE KEY page_generator (page_id, generator_id)') !== false &&
	strpos($page_sql['page_modules'], 'REFERENCES pages (id)') !== false &&
	strpos($page_sql['page_modules'], 'REFERENCES generator (id)') !== false);
check('module_permissions: one line per role x module (unique, foreign keys)',
	strpos($page_sql['module_permissions'], 'UNIQUE KEY role_generator (role_id, generator_id)') !== false &&
	strpos($page_sql['module_permissions'], 'REFERENCES roles (id)') !== false);
check('generator lines: 4 in single_generator_per_page, 7 in page_with_modules',
	count(labo_first_setup_generator_lines('single_generator_per_page')) === 4 &&
	count(labo_first_setup_generator_lines('page_with_modules')) === 7);
$displays_ok = true;
foreach (labo_first_setup_generator_lines('page_with_modules') as $line) {
	$displays_ok = $displays_ok && is_array(json_decode($line['display'], true));
}
check('every generator line has a valid display JSON', $displays_ok);

// ---------------------------------------------------------------------------
section('4. Installer run (fake database)');

$db = new FakeDb();
$db->installed_mode = 'single_generator_per_page';
labo_create_basis_tables('single_generator_per_page');
check('single_generator_per_page: no page tables created (audit_log, content_history after users; person: plugin school)', $db->created_tables() === array('base', 'labo_settings', 'generator', 'roles', 'users', 'audit_log', 'content_history'));
$settings = $db->executed_with('INSERT IGNORE INTO labo_settings');
check('mode saved at installation', count($settings) === 1 && $settings[0]['values']['v'] === 'single_generator_per_page');
check('single_generator_per_page: no page or permission line', count($db->executed_with('page_modules')) === 0);
check('single_generator_per_page: no Modules and rights (no pages nor rights)', count($db->executed_with('modules_matrix')) === 0 && count(array_filter($db->exec, function ($q) { return strpos($q, 'modules_matrix') !== false; })) === 0);

$db = new FakeDb();
$db->installed_mode = 'page_with_modules';
labo_create_basis_tables('page_with_modules');
check('page_with_modules: page tables created before users (audit_log, content_history after users; person: plugin school)', $db->created_tables() === array('base', 'labo_settings', 'generator', 'roles', 'pages', 'page_modules', 'module_permissions', 'users', 'audit_log', 'content_history'));
check('page_with_modules: 7 modules on the Administration page + the table wizard, Maintenance, Modules and rights on their pages (Persons: plugin school)', count($db->executed_with('INSERT IGNORE INTO page_modules')) === 10);
check('page_with_modules: 10 permissions for sa (with the table wizard, Maintenance, Modules and rights)', count($db->executed_with('INSERT IGNORE INTO module_permissions')) === 10);
check('page_with_modules: page of Modules and rights', count(array_filter($db->executed_with('INSERT INTO pages'), function ($e) { return isset($e['values']['slug']) && $e['values']['slug'] === 'modules_matrix'; })) === 1);
check('page_with_modules: page of Maintenance', count(array_filter($db->executed_with('INSERT INTO pages'), function ($e) { return isset($e['values']['slug']) && $e['values']['slug'] === 'maintenance'; })) === 1);
check('page_with_modules: no page of Persons (plugin school)', count(array_filter($db->executed_with('INSERT INTO pages'), function ($e) { return isset($e['values']['slug']) && $e['values']['slug'] === 'person'; })) === 0);
check('page_with_modules: page of the table wizard', count(array_filter($db->executed_with('INSERT INTO pages'), function ($e) { return isset($e['values']['slug']) && $e['values']['slug'] === 'table_wizard'; })) === 1);

$db = new FakeDb();
$db->installed_mode = 'single_generator_per_page';
$stopped = false;
try {
	labo_create_basis_tables('page_with_modules');
} catch (RuntimeException $e) {
	$stopped = $e->getMessage() === 'data_mode_mismatch';
}
check('interrupted first opening with another mode => stopped', $stopped);
check('... before generator, roles or users are created', $db->created_tables() === array('base', 'labo_settings'));

$stopped = false;
try {
	labo_create_basis_tables('pages');
} catch (RuntimeException $e) {
	$stopped = $e->getMessage() === 'data_mode_invalid';
}
check('invalid mode => nothing created', $stopped);

// ---------------------------------------------------------------------------
section('5. Menu grouping (page_with_modules)');

function line ($page, $gid, $view, $edit, $add, $delete, $g = array(1, 1, 1), $order = 0, $position = 0) {
	return array(
		'page_id' => $page, 'page_title' => 'Page ' . $page, 'page_order' => $order,
		'generator_id' => $gid, 'module_title' => 'Module ' . $gid, 'table_name' => 't' . $gid, 'position' => $position,
		'perm_view' => $view, 'perm_edit' => $edit, 'perm_add' => $add, 'perm_delete' => $delete,
		'g_edit' => $g[0], 'g_add' => $g[1], 'g_delete' => $g[2]
	);
}

// "Students" page: module 10 for role A (read only) and role B (edit); module 11 only role B; module 12 not viewable
$pages = labo_group_page_modules(array(
	line(1, 10, 1, 0, 0, 0, array(1, 1, 1), 0, 1),
	line(1, 10, 1, 1, 0, 0, array(1, 1, 1), 0, 1),
	line(1, 11, 1, 1, 1, 1, array(1, 0, 2), 0, 2),
	line(1, 12, 0, 1, 1, 1),
	line(2, 20, 1, 0, 0, 0, array(1, 1, 1), 5),
	line(3, 30, 0, 0, 0, 0)
));
check('one menu entry per page, even with several roles and modules', array_keys($pages) === array(1, 2));
check('page without any viewable module is not in the menu', !isset($pages[3]));
check('modules of a page in order, not viewable ones left out', array_keys($pages[1]['modules']) === array(10, 11));
check('rights of several roles combined (edit given by one role)', $pages[1]['modules'][10]['can_edit'] === 1);
check('role right AND generator line: no add if the generator line forbids it', $pages[1]['modules'][11]['can_add'] === 0);
check('can_delete keeps the generator value (2 = logical delete)', $pages[1]['modules'][11]['can_delete'] === 2);
check('no right given => none', $pages[1]['modules'][10]['can_add'] === 0 && $pages[1]['modules'][10]['can_delete'] === 0);
$ordered = labo_group_page_modules(array(line(7, 1, 1, 0, 0, 0, array(1, 1, 1), 9), line(8, 2, 1, 0, 0, 0, array(1, 1, 1), 1)));
check('pages ordered by tab_order', array_keys($ordered) === array(8, 7));
$icon_lines = array(line(4, 40, 1, 0, 0, 0, array(1, 1, 1), 0, 3), line(4, 41, 1, 0, 0, 0, array(1, 1, 1), 0, 2), line(4, 42, 1, 0, 0, 0, array(1, 1, 1), 0, 1), line(5, 50, 1, 0, 0, 0));
$icon_lines[0]['module_icon'] = 'users'; $icon_lines[1]['module_icon'] = 'demo:orders'; $icon_lines[2]['module_icon'] = null;
$icon_pages = labo_group_page_modules($icon_lines);
check('page without icon: icon of its first module that has one (by position)', $icon_pages[4]['icon'] === 'demo:orders');
check('page without module icon: no icon', $icon_pages[5]['icon'] === '');
$icon_lines[0]['page_icon'] = 'settings'; $icon_lines[1]['page_icon'] = 'settings'; $icon_lines[2]['page_icon'] = 'settings';
check('icon of the pages table first', labo_group_page_modules($icon_lines)[4]['icon'] === 'settings');
check('bottom section of the menu: 999 or more (tab_order of a page, section of a generator line)',
	labo_menu_is_bottom(999) && labo_menu_is_bottom('1000') && !labo_menu_is_bottom(998) && !labo_menu_is_bottom(null) && !labo_menu_is_bottom('bottom'));
check('display of a page: empty, 1 or unknown => tabs; 2 => sections all open; 2|list => sections, these open',
	labo_page_display('')['mode'] === 'tabs' && labo_page_display(null)['mode'] === 'tabs' && labo_page_display('1')['mode'] === 'tabs' && labo_page_display('3|x')['mode'] === 'tabs'
	&& labo_page_display('2') === array('mode' => 'sections', 'open' => null)
	&& labo_page_display('2| school_student_identity, 12 ,bad name') === array('mode' => 'sections', 'open' => array('school_student_identity', '12')));
$pd_modules = array(12 => 'school_student_identity', 13 => 'school_student_comments', 14 => null);
check('display of a page: open sections by text_id or id, all if no list, the sections of the user first (only modules of the page)',
	labo_page_sections_open(labo_page_display('2|school_student_comments,14'), $pd_modules) === array(13, 14)
	&& labo_page_sections_open(labo_page_display('2'), $pd_modules) === array(12, 13, 14)
	&& labo_page_sections_open(labo_page_display('2|school_student_comments'), $pd_modules, '12,99') === array(12)
	&& labo_page_sections_open(labo_page_display('2|school_student_comments'), $pd_modules, '') === array()
	&& labo_page_sections_open(labo_page_display('2|school_student_comments'), $pd_modules, '1 OR 1') === array(13)
	&& labo_page_sections_open(labo_page_display('2|first'), $pd_modules) === array(12) && labo_page_sections_open(labo_page_display('2|none'), $pd_modules) === array());
$pd_field = labo_page_display_field();
check('display of a page: field of the module Pages is a select of the modes, a list of modules kept as an option',
	$pd_field['column_name'] === 'display' && $pd_field['input']['type'] === 'select' && !empty($pd_field['input']['keep_unknown_value'])
	&& array_column($pd_field['input']['options'], 'value') === array('', '2', '2|first', '2|none'));
check('menu: a page with tab_order below 0 is not in the menu',
	labo_menu_is_hidden(-1) && labo_menu_is_hidden('-20') && !labo_menu_is_hidden(0) && !labo_menu_is_hidden(10) && !labo_menu_is_hidden(null) && !labo_menu_is_hidden('x'));

list($authorized, $authorized_pages) = labo_page_authorizations($pages);
check('session authorizations only for viewable modules', array_keys($authorized) === array(10, 11, 20));
check('page lists its modules in order', array_column($authorized_pages[1], 'generator_id') === array(10, 11));

// ---------------------------------------------------------------------------
section('6. Permission checks of requests (page_with_modules)');

$display_roles = array('me');
check('page read with get_content', labo_check_page_index('page_1', 'get_content', $authorized, $authorized_pages, $display_roles)['type'] === 'page');
check('page index refused for writes (save_row)', labo_check_page_index('page_1', 'save_row', $authorized, $authorized_pages, $display_roles) === null);
check('page not authorized', labo_check_page_index('page_3', 'get_content', $authorized, $authorized_pages, $display_roles) === null);
check('authorized module with its page => its rights', labo_check_page_index('11', 'save_row', $authorized, $authorized_pages, $display_roles, '1')['authorisation']['can_add'] === 0);
check('module and page ids returned', labo_check_page_index('11', 'get_empty_row', $authorized, $authorized_pages, $display_roles, '1')['page_id'] === 1);
foreach (LABO_PAGE_ROW_ACTIONS as $row_action) {
	check("row action $row_action without page refused", labo_check_page_index('10', $row_action, $authorized, $authorized_pages, $display_roles) === null);
}
check('module of another page refused (module 20 is not on page 1)', labo_check_page_index('20', 'get_empty_row', $authorized, $authorized_pages, $display_roles, '1') === null);
check('module on its own page accepted (module 20 on page 2)', labo_check_page_index('20', 'get_empty_row', $authorized, $authorized_pages, $display_roles, '2') !== null);
check('page not authorized refused for a module', labo_check_page_index('10', 'save_row', $authorized, $authorized_pages, $display_roles, '3') === null);
check('malformed page refused', labo_check_page_index('10', 'save_row', $authorized, $authorized_pages, $display_roles, '1 OR 1=1') === null);
check('module read (get_content) still allowed without page', labo_check_page_index('10', 'get_content', $authorized, $authorized_pages, $display_roles) !== null);
check('module not viewable (12) refused, even for reading', labo_check_page_index('12', 'get_content', $authorized, $authorized_pages, $display_roles) === null);
check('injected index refused', labo_check_page_index('10 OR 1=1', 'get_content', $authorized, $authorized_pages, $display_roles) === null);
check('malformed page index refused', labo_check_page_index('page_1x', 'get_content', $authorized, $authorized_pages, $display_roles) === null);
check('empty index refused', labo_check_page_index('', 'get_content', $authorized, $authorized_pages, $display_roles) === null);
check('homepage of an own role', labo_check_page_index('homepage_me', 'get_content', $authorized, $authorized_pages, $display_roles)['type'] === 'homepage');
check('homepage of another role refused', labo_check_page_index('homepage_sa', 'get_content', $authorized, $authorized_pages, $display_roles) === null);

$_SESSION = array('roles' => array('me', 'pa', 'max_level' => 10));
check('real roles of the session (max_level left out)', labo_session_user_roles() === array('me', 'pa'));

// ---------------------------------------------------------------------------
section('7. Every read and write action goes through check_hability.php');

$root = __DIR__ . '/..';
foreach (array('modules/inc/get_content.php', 'modules/inc/save_row.php', 'modules/inc/delete_row.php', 'modules/inc/restore_row.php') as $file) {
	check($file . ' includes check_hability.php', preg_match('/(require|include)(_once)?\s*\(?\s*\'inc\/check_hability\.php\'/', file_get_contents($root . '/' . $file)) === 1);
}
$check = file_get_contents($root . '/modules/inc/check_hability.php');
check('check_hability.php stops a request without index (exit, not return)', preg_match('/\$_POST\[\'index\'\][^\n]*\)\s*\{\s*exit\(/', $check) === 1);
check('save_row.php checks the module rights in page_with_modules', strpos(file_get_contents($root . '/modules/inc/save_row.php'), "\$authorisation['can_add'] !== 1") !== false);

// ---------------------------------------------------------------------------
section('8. GENERATOR editor: table_name and form selects (createInput)');

require_once $root . '/modules/inc/constructor_swap_functions.php';

$generator_display = json_decode(labo_first_setup_generator_lines('page_with_modules')[0]['display'], true);
$generator_inputs = array();
foreach ($generator_display as $entry) {
	$generator_inputs[$entry['column_name']] = $entry;
}
check('GENERATOR line: table_name is a db_selector on information_schema.tables',
	$generator_inputs['table_name']['input']['type'] === 'db_selector' &&
	$generator_inputs['table_name']['input']['table'] === 'information_schema.tables' &&
	$generator_inputs['table_name']['label'] === 'table_name ⚠️ AS => tb');
check('GENERATOR line: form is a select (row, column, table)', $generator_inputs['form']['input']['type'] === 'select' &&
	array_column($generator_inputs['form']['input']['options'], 'value') === array('row', 'column', 'table'));
check('GENERATOR line: order of the display kept', array_keys($generator_display)[2] === 3 && $generator_display['9']['column_name'] === 'form' && $generator_display['5']['column_name'] === 'file_include' && $generator_display['2']['column_name'] === 'icon');

$customised = '{"1":{"column_name":"table_name","input":{"type":"textarea"}},"2":{"column_name":"form","input":{"type":"text"}}}';
$upgraded = json_decode(labo_generator_editor_display($customised, true), true);
check('upgrade: customised input kept, text input replaced', $upgraded['2']['input']['type'] === 'textarea' && $upgraded['4']['input']['type'] === 'select');
check('upgrade: invalid display refused', labo_generator_editor_display('{not json', true) === false);

// fake database for db_selector: records the request, answers the given rows
class FakeSelectorStatement {
	public function __construct ($rows) { $this->rows = $rows; }
	public $rows;
	public function execute ($values = array()) { return true; }
	public function fetchAll ($mode = null) { return $this->rows; }
}
class FakeSelectorDb {
	public $sql = array();
	public $rows = array();
	public function prepare ($sql) { $this->sql[] = $sql; return new FakeSelectorStatement($this->rows); }
}
$installer_db = $db;
$db = new FakeSelectorDb();
$db->rows = array(array('name' => 'generator'), array('name' => 'users'));
$display_mode = 'row';

$tb = $generator_inputs['table_name'];
$html = createInput($tb, 'users', 'generator', 1, true);
check('db_selector no_logical_delete: no logical_delete condition',
	end($db->sql) === 'SELECT  table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY name ASC');
check('db_selector: one option per table, value selected', strpos($html, '<option value="users" selected') !== false && strpos($html, '<option value="generator" >') !== false);
check('db_selector: known value not duplicated', strpos($html, 'data-unknown_value') === false);
$html = createInput($tb, '/plugins/pdf/define_content.php', 'generator', 1, true);
check('db_selector keep_unknown_value: plugin path kept and selected', strpos($html, '<option value="/plugins/pdf/define_content.php" selected data-unknown_value>') !== false);
$db->rows = array();
createInput(array('column_name' => 'role_id', 'input' => array('type' => 'db_selector', 'table' => 'roles', 'option_text_on' => 'role_name', 'value_on' => 'id')), 1, 'users', 1, true);
check('db_selector without no_logical_delete: logical_delete condition kept', strpos(end($db->sql), 'WHERE logical_delete = 0') !== false);

$form = $generator_inputs['form'];
$html = createInput($form, 'table', 'generator', 1, true);
check('select: value selected, no unknown option', strpos($html, '<option value="table" selected>') !== false && strpos($html, 'data-unknown_value') === false);
$html = createInput($form, 'table|headertabs§type', 'generator', 1, true);
check('select keep_unknown_value: form with |complement kept (label encoding undone)',
	strpos($html, '<option value="table|headertabs§type" selected data-unknown_value>') !== false && strpos($html, '<option value="table" selected>') === false);
check('select: disabled when not editable', strpos(createInput($form, 'row', 'generator', 1, false), ' disabled') !== false);
$html = createInput(array('column_name' => 'x', 'input' => array('type' => 'select', 'options' => array(array('value' => 'a', 'text' => 'A', 'attributes' => array('data-x' => 'y', 'hidden'))))), 'a', 't', 1, true);
check('select: option attributes as names and values', strpos($html, '<option value="a" selected data-x="y" hidden>') !== false);
check('select without keep_unknown_value: unknown value not added', strpos(createInput(array('column_name' => 'form', 'input' => array_diff_key($form['input'], array('keep_unknown_value' => 1))), 'other', 'generator', 1, true), 'data-unknown_value') === false);

$db = $installer_db;

// ---------------------------------------------------------------------------
section('9. js_include / css_include of the generator lines');

$generator_columns = array_column($generator_display, 'column_name');
check('GENERATOR line: js_include field just after css_include',
	array_search('js_include', $generator_columns, true) === array_search('css_include', $generator_columns, true) + 1);
check('GENERATOR line: display numbered from 1 without gap', array_keys($generator_display) === range(1, count($generator_display)));
check('generator table: js_include column after css_include',
	strpos(labo_basis_tables_sql('page_with_modules')['generator'], "css_include TEXT NULL,\n\t\tjs_include TEXT NULL,") !== false);
$upgraded_twice = array_column(json_decode(labo_generator_editor_display(labo_generator_editor_display($customised, true), true), true), 'column_name');
check('upgrade: js_include added once (no css_include => at the end)',
	count(array_keys($upgraded_twice, 'js_include')) === 1 && end($upgraded_twice) === 'js_include');

$cwd = getcwd();
chdir($root . '/modules');
$generator_css = file_get_contents('generator/css/GENERATOR.css');
check('css file-name => content of generator/css/name', generatorIncludeContent('file-GENERATOR.css', 'css', true) === $generator_css);
check('css file:name => content of generator/css/name', generatorIncludeContent('file:GENERATOR.css', 'css', true) === $generator_css);
check('css code => the code itself', generatorIncludeContent('h1 { color: red; }', 'css', true) === 'h1 { color: red; }');
check('js code => the code itself', generatorIncludeContent('console.log(1);', 'js') === 'console.log(1);');
check('js missing file => nothing (not the name as code)', generatorIncludeContent('file:missing.js', 'js') === '');
check('js file out of generator/js refused', generatorIncludeContent('file:../../generator_table_actions/save_users.php', 'js') === '' &&
	generatorIncludeContent('file:../../../core/connect_db.php', 'js') === '');
check('empty include => nothing', generatorIncludeContent(null, 'js') === '' && generatorIncludeContent('', 'css', true) === '');
chdir($cwd);

// ---------------------------------------------------------------------------
section('MicrosoftConnection plugin: configuration and id token checks');
require_once __DIR__ . '/../plugins/MicrosoftConnection/ms_functions.php';

$ms_tenant = '11111111-2222-3333-4444-555555555555';
$ms_client = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$ms_raw = array('tenant_id' => $ms_tenant, 'client_id' => $ms_client, 'client_secret' => 's3cret', 'redirect_uri' => 'https://labo.example/', 'domain_hint' => false);
$ms_config = labo_ms_config_from($ms_raw);
check('complete configuration accepted', is_array($ms_config) && $ms_config['issuer'] === 'https://login.microsoftonline.com/' . $ms_tenant . '/v2.0');
check('missing secret => no configuration (button hidden)', labo_ms_config_from(array_merge($ms_raw, array('client_secret' => false))) === null);
check('tenant "common" refused (any tenant could sign in)', labo_ms_config_from(array_merge($ms_raw, array('tenant_id' => 'common'))) === null);
check('tenant GUID in uppercase accepted', is_array(labo_ms_config_from(array_merge($ms_raw, array('tenant_id' => strtoupper($ms_tenant))))));

$ms_flow = null;
$ms_url = labo_ms_authorize_url($ms_config, 'https://labo.example/', $ms_flow);
parse_str((string) parse_url($ms_url, PHP_URL_QUERY), $ms_params);
check('authorize url on the tenant authority', strpos($ms_url, 'https://login.microsoftonline.com/' . $ms_tenant . '/oauth2/v2.0/authorize?') === 0);
check('authorize url carries state, nonce and PKCE S256 challenge', $ms_params['state'] === $ms_flow['state'] && $ms_params['nonce'] === $ms_flow['nonce'] &&
	$ms_params['code_challenge'] === labo_ms_base64url(hash('sha256', $ms_flow['verifier'], true)) && $ms_params['code_challenge_method'] === 'S256');
check('no prompt parameter (silent sign-in when already signed in to Microsoft)', !isset($ms_params['prompt']));
check('client secret never in the authorize url', strpos($ms_url, 's3cret') === false);

$ms_now = 1800000000;
$ms_claims = array('iss' => $ms_config['issuer'], 'tid' => $ms_tenant, 'aud' => $ms_client, 'nonce' => 'N1', 'exp' => $ms_now + 3600, 'nbf' => $ms_now - 10, 'preferred_username' => 'Jane.Doe@Example.org');
check('valid claims accepted', labo_ms_check_claims($ms_claims, $ms_config, 'N1', $ms_now) === null);
check('other tenant refused', labo_ms_check_claims(array_merge($ms_claims, array('tid' => '99999999-2222-3333-4444-555555555555')), $ms_config, 'N1', $ms_now) === 'wrong_tenant');
check('other issuer refused', labo_ms_check_claims(array_merge($ms_claims, array('iss' => 'https://login.microsoftonline.com/common/v2.0')), $ms_config, 'N1', $ms_now) === 'wrong_issuer');
check('other app refused', labo_ms_check_claims(array_merge($ms_claims, array('aud' => '00000000-0000-0000-0000-000000000000')), $ms_config, 'N1', $ms_now) === 'wrong_audience');
check('wrong nonce refused', labo_ms_check_claims($ms_claims, $ms_config, 'N2', $ms_now) === 'wrong_nonce');
check('expired token refused', labo_ms_check_claims($ms_claims, $ms_config, 'N1', $ms_now + 3600 + 301) === 'expired');
$ms_token = 'x.' . labo_ms_base64url(json_encode($ms_claims)) . '.y';
check('id token payload decoded', labo_ms_id_token_claims($ms_token) === $ms_claims);
check('malformed id token => null', labo_ms_id_token_claims('abc') === null && labo_ms_id_token_claims(null) === null);
check('e-mail from preferred_username, lowercase', labo_ms_claims_email($ms_claims) === 'jane.doe@example.org');
check('email claim preferred', labo_ms_claims_email(array_merge($ms_claims, array('email' => 'j@example.org'))) === 'j@example.org');
check('no e-mail claim => null', labo_ms_claims_email(array('preferred_username' => 'not-an-email')) === null);

$ms_keys_en = array_keys(labo_ms_texts('en'));
sort($ms_keys_en);
$ms_same_keys = count($ms_keys_en) > 0;
foreach (LABO_LANGS as $ms_l) {
	$ms_keys = array_keys(labo_ms_texts($ms_l));
	sort($ms_keys);
	$ms_same_keys = $ms_same_keys && $ms_keys === $ms_keys_en;
}
check('plugin texts: same keys in every LABO language', $ms_same_keys);
$ms_shared_has_keys = false;
foreach (LABO_LANGS as $ms_l) {
	$ms_shared_has_keys = $ms_shared_has_keys || count(array_intersect($ms_keys_en, array_keys(labo_texts($ms_l)))) > 0;
}
check('plugin texts only in the plugin folder (not in lang/)', !$ms_shared_has_keys);
$_SESSION['lang'] = 'fr';
check('plugin text in the page language', labo_ms_t('ms_connection.button') === 'Se connecter avec Microsoft');
check('shared key falls back to lang/', labo_ms_t('first_setup_required') === labo_t('first_setup_required') && labo_ms_t('first_setup_required') !== 'first_setup_required');
unset($_SESSION['lang']);

// ---------------------------------------------------------------------------
section('Save actions (save_include of the generator)');
require_once __DIR__ . '/../modules/inc/save_actions.php';
$sa_root = realpath(__DIR__ . '/..');
check('save action: LABO files found', labo_save_action_file('users') === $sa_root . '/modules/generator_table_actions/save_users.php'
	&& labo_save_action_file('file') === $sa_root . '/modules/generator_table_actions/save_file.php');
$sa_refused = true;
foreach (array('generator/inc/users_save.php', '../inc/save_row', '/etc/passwd', 'users.php', "users\n", '..:users', 'a:b:c', ':users', '', null, array('users'), 'missing', 'mail:missing', 'mail:scripts', 'mail:send_mails') as $sa_name) {
	$sa_refused = $sa_refused && labo_save_action_file($sa_name) === null;
}
check('save action: paths, missing files and invalid names refused', $sa_refused);
$sa_tmp = sys_get_temp_dir() . '/labo_sa_' . getmypid();
mkdir($sa_tmp . '/plugins/my_project', 0700, true);
touch($sa_tmp . '/plugins/my_project/save_orders.php');
symlink(__FILE__, $sa_tmp . '/plugins/my_project/save_link.php');
check('save action: plugin file found', labo_save_action_file('my_project:orders', $sa_tmp) === realpath($sa_tmp . '/plugins/my_project/save_orders.php'));
check('save action: link out of the folder refused', labo_save_action_file('my_project:link', $sa_tmp) === null);
array_map('unlink', glob($sa_tmp . '/plugins/my_project/*'));
foreach (array('/plugins/my_project', '/plugins', '') as $sa_dir) { rmdir($sa_tmp . $sa_dir); }
check('save action: old paths upgraded, other values not changed', labo_save_action_upgrade('generator/inc/users_save.php') === 'users' && labo_save_action_upgrade('users_save') === 'users'
	&& labo_save_action_upgrade('generator/inc/save_file.php') === 'file' && labo_save_action_upgrade('other') === null);
$sa_setup = true;
foreach (array('single_generator_per_page', 'page_with_modules') as $sa_mode) {
	foreach (labo_first_setup_generator_lines($sa_mode) as $sa_line) {
		$sa_setup = $sa_setup && ($sa_line['save_include'] === '' || labo_save_action_file($sa_line['save_include']) !== null);
	}
}
check('file module: LABO file found, other files and paths refused', labo_page_file('plugins') === $sa_root . '/modules/generator_table_actions/page_plugins.php'
	&& labo_page_file('users') === null && labo_page_file('../inc/save_row') === null && labo_page_file('mail:scripts') === null && labo_save_action_file('plugins') === null);
check('save action: first setup uses existing save actions', $sa_setup);

// ---------------------------------------------------------------------------
section('Plugins with generator rows');
require_once __DIR__ . '/../modules/inc/plugin_install.php';
$pi_root = sys_get_temp_dir() . '/labo_pi_' . getmypid();
mkdir($pi_root . '/plugins/shop', 0700, true);
$pi_read = function ($content) use ($pi_root) {
	file_put_contents($pi_root . '/plugins/shop/generator_rows.json', is_string($content) ? $content : json_encode($content));
	return labo_plugin_definition('shop', $pi_root);
};
$pi_row = array('title' => 'Orders', 'table_name' => 'orders', 'display' => array('1' => array('column_name' => 'title')));
$pi_ok = $pi_read(array('tables' => array('orders' => array('title' => 'VARCHAR(255) NULL', 'amount' => 'DECIMAL(10,2) DEFAULT 0')), 'rows' => array('list' => $pi_row)));
check('plugin rows: valid file accepted, display saved as JSON', $pi_ok['errors'] === array() && $pi_ok['rows']['list']['display'] === '{"1":{"column_name":"title"}}');
check('plugin rows: broken JSON refused', count($pi_read('{oops')['errors']) === 1);
$pi_refused = true;
foreach (array('INT, DROP TABLE users', 'INT); DROP TABLE users; --', 'FOO', "INT\n", 'VARCHAR(10) DEFAULT "a\'b"') as $pi_type) {
	$pi_refused = $pi_refused && count($pi_read(array('tables' => array('orders' => array('x' => $pi_type))))['errors']) > 0;
}
check('plugin rows: free SQL in a column type refused', $pi_refused);
check('plugin rows: bad table name, base column, unknown column, missing title, missing save action refused',
	count($pi_read(array('tables' => array('a`b' => array('x' => 'INT'))))['errors']) > 0
	&& count($pi_read(array('tables' => array('orders' => array('id' => 'INT'))))['errors']) > 0
	&& count($pi_read(array('rows' => array('l' => $pi_row + array('source_hash' => 'x'))))['errors']) > 0
	&& count($pi_read(array('rows' => array('l' => array('table_name' => 'orders'))))['errors']) > 0
	&& count($pi_read(array('rows' => array('l' => $pi_row + array('save_include' => 'shop:none'))))['errors']) > 0);
$pi_a = $pi_ok['rows']['list'];
$pi_db = $pi_a + array('source_hash' => labo_plugin_row_hash($pi_a));
$pi_new = array_merge($pi_a, array('title' => 'New'));
$pi_mine = array_merge($pi_db, array('title' => 'Mine'));
check('plugin rows: states new, same, update, edited, conflict', labo_plugin_row_state($pi_a, null) === 'new' && labo_plugin_row_state($pi_a, $pi_db) === 'same'
	&& labo_plugin_row_state($pi_new, $pi_db) === 'update' && labo_plugin_row_state($pi_a, $pi_mine) === 'edited' && labo_plugin_row_state($pi_new, $pi_mine) === 'conflict');
unlink($pi_root . '/plugins/shop/generator_rows.json');
rmdir($pi_root . '/plugins/shop'); rmdir($pi_root . '/plugins'); rmdir($pi_root);

// ---------------------------------------------------------------------------
section('Branding');
$br_root = __DIR__ . '/../branding/';
check('branding: every file is there', array_filter(array('branding.json', labo_brand('logo'), labo_brand('logo_login'), 'colors_login.css', 'colors_labo.css', 'icons/favicon.ico',
	'icons/favicon-16x16.png', 'icons/favicon-32x32.png', 'icons/apple-touch-icon.png', 'icons/android-chrome-192x192.png', 'icons/android-chrome-512x512.png'),
	function ($f) use ($br_root) { return !is_file($br_root . $f); }) === array());
$br_fixed = array();
foreach (LABO_LANGS as $br_l) {
	foreach (array('/../lang/', '/../plugins/MicrosoftConnection/lang/') as $br_dir) {
		$br_fixed = array_merge($br_fixed, preg_grep('/\\bLABO\\b/', json_decode(file_get_contents(__DIR__ . $br_dir . $br_l . '.json'), true)));
	}
}
check('branding: no fixed name in the texts', $br_fixed === array());
check('branding: {name} replaced in the texts', strpos(labo_texts('en')['plugins.back'], labo_brand('name')) !== false
	&& strpos(implode('', labo_texts('fr')) . implode('', labo_ms_texts('de')), '{name}') === false);
check('branding: missing file => default values', labo_brand_settings($br_root . 'missing.json') === LABO_BRAND_DEFAULT);
$br_tmp = tempnam(sys_get_temp_dir(), 'labo_brand_');
file_put_contents($br_tmp, json_encode(array('name' => "My\r\nBcc: x", 'logo' => '../core/x.php', 'logo_login' => 'my-logo.png')));
$br = labo_brand_settings($br_tmp);
check('branding: no line breaks, no path, own file name accepted', $br['name'] === 'My Bcc: x' && $br['logo'] === 'logo.svg' && $br['logo_login'] === 'my-logo.png');
unlink($br_tmp);

// ---------------------------------------------------------------------------
section('Plugins mail and pdf');
// a plugin can be removed: its tests are skipped
if (is_file(__DIR__ . '/../plugins/mail/mail_functions.php')) {
require_once __DIR__ . '/../plugins/mail/mail_functions.php';
check('mail: reply_to without line breaks', plugin_mail_header_value("a@b.ch\r\nBcc: x@y.ch") === 'a@b.chBcc: x@y.ch');
check('mail: addresses cleaned', plugin_mail_addresses(" a@b.ch,\r\nc@d.ch, ,") === array('a@b.ch', 'c@d.ch'));
check('mail: level below minimum or missing refused', !plugin_mail_allowed(19) && !plugin_mail_allowed(null));
check('mail: minimum level accepted', plugin_mail_allowed(20));
}
if (is_file(__DIR__ . '/../plugins/pdf/pdf_functions.php')) {
require_once __DIR__ . '/../plugins/pdf/pdf_functions.php';
$pdf_own = '0_1_2_' . str_repeat('a', 32) . '.pdf';
check('pdf: own file accepted', plugin_pdf_owned($pdf_own, array('plugin_pdf_files' => array($pdf_own))));
check('pdf: other file, path, array refused', !plugin_pdf_owned($pdf_own, array())
	&& !plugin_pdf_owned('../a.pdf', array('plugin_pdf_files' => array('../a.pdf'))) && !plugin_pdf_owned(array($pdf_own), array('plugin_pdf_files' => array($pdf_own))));
$pdf_dir = sys_get_temp_dir() . '/labo_pdf_' . getmypid();
mkdir($pdf_dir);
foreach (array($pdf_own => 400, '0_1_3.pdf' => 400, '0_1_4.pdf' => 10, 'att_1.pdf' => 400, '.htaccess' => 400) as $pdf_f => $pdf_age) {
	touch($pdf_dir . '/' . $pdf_f, time() - $pdf_age);
}
plugin_pdf_clean($pdf_dir);
check('pdf: only old generated files removed', array_values(array_diff(scandir($pdf_dir), array('.', '..'))) === array('.htaccess', '0_1_4.pdf', 'att_1.pdf'));
array_map('unlink', array($pdf_dir . '/.htaccess', $pdf_dir . '/0_1_4.pdf', $pdf_dir . '/att_1.pdf'));
rmdir($pdf_dir);
}

// ---------------------------------------------------------------------------
section('Icons of the generator lines (column icon)');

$icon_root = sys_get_temp_dir() . '/labo_icon_test_' . getmypid();
mkdir($icon_root . '/modules/icons', 0777, true);
mkdir($icon_root . '/plugins/demo/icons', 0777, true);
touch($icon_root . '/modules/icons/users.svg');
touch($icon_root . '/plugins/demo/icons/orders.svg');
touch($icon_root . '/plugins/demo/icons/photo.png');
check('icon users => modules/icons/users.svg', labo_icon_file('users', $icon_root) === realpath($icon_root . '/modules/icons/users.svg'));
check('icon demo:orders => plugins/demo/icons/orders.svg', labo_icon_file('demo:orders', $icon_root) === realpath($icon_root . '/plugins/demo/icons/orders.svg'));
check('icon name with spaces or .svg accepted', labo_icon_file(' users.svg ', $icon_root) === realpath($icon_root . '/modules/icons/users.svg'));
check('icon missing, not svg, path or empty refused', labo_icon_file('roles', $icon_root) === null && labo_icon_file('demo:photo', $icon_root) === null
	&& labo_icon_file('../users', $icon_root) === null && labo_icon_file('modules/icons/users.svg', $icon_root) === null && labo_icon_file('', $icon_root) === null);
check('save actions still resolved', labo_save_action_file('users') !== null && labo_page_file('plugins') !== null);
array_map('unlink', array($icon_root . '/modules/icons/users.svg', $icon_root . '/plugins/demo/icons/orders.svg', $icon_root . '/plugins/demo/icons/photo.png'));
foreach (array('/modules/icons', '/modules', '/plugins/demo/icons', '/plugins/demo', '/plugins', '') as $d) { rmdir($icon_root . $d); }
$bloc = labo_menu_bloc_content('Users &amp; roles', '/LABO/modules/icons/home.svg', 'menu.x');
check('menu entry: title in a span with its text key, then the icon', $bloc === '<span class="bloc_title" data-i18n="menu.x">Users &amp; roles</span><blocicon style="--icon: url(\'/LABO/modules/icons/home.svg\')"></blocicon>');
check('menu entry without icon (or missing file): first letters for the narrow menu', labo_menu_bloc_content('Statuts', 'nothing_here') === '<span class="bloc_title">Statuts</span><blocicon class="bloc_letters">ST</blocicon>');
check('generator table has the icon column', strpos(labo_basis_tables_sql('page_with_modules')['generator'], 'icon VARCHAR(100)') !== false);
check('plugin row: empty icon keeps the fingerprint, an icon changes it', labo_plugin_row_hash(array('title' => 'x')) === labo_plugin_row_hash(array('title' => 'x', 'icon' => ''))
	&& labo_plugin_row_hash(array('title' => 'x')) !== labo_plugin_row_hash(array('title' => 'x', 'icon' => 'users')));

// ---------------------------------------------------------------------------
section('User settings (menu width)');

check('menu width in range kept, rounded', labo_user_setting_clean('menu_width', '24.567') === 24.57);
check('menu width out of range or not a number refused', labo_user_setting_clean('menu_width', 9) === null && labo_user_setting_clean('menu_width', 51) === null && labo_user_setting_clean('menu_width', 'x') === null);
check('unknown setting refused', labo_user_setting_clean('color', 20) === null);
$lang_before = isset($_SESSION['lang']) ? $_SESSION['lang'] : null;
$_SESSION['lang'] = 'fr';
check('translated text: language of the page, plain text kept', labo_text(array('fr' => 'Niveau', 'en' => 'Level')) === 'Niveau' && labo_text('Niveau') === 'Niveau' && labo_text(null) === '');
check('translated text: JSON text of a column read too', labo_text('{"en":"Admin","fr":"Administration"}') === 'Administration');
check('translated text: missing or empty language => english, then the first', labo_text(array('en' => 'Level', 'de' => 'Stufe')) === 'Level' && labo_text(array('fr' => '', 'de' => 'Stufe')) === 'Stufe');
check('translated text: an object without language key is not translated', labo_text_langs(array('a' => 'b')) === null && labo_text_langs('{not json') === null && labo_text_langs(array('fr' => array('x'))) === null);
check('translated text: attribute for the switcher, none for a plain text', labo_text_attr(array('fr' => 'Niveau', 'en' => 'Level')) === ' data-lang-text="{&quot;fr&quot;:&quot;Niveau&quot;,&quot;en&quot;:&quot;Level&quot;}"' && labo_text_attr('Niveau') === '' && strpos(labo_text_attr(array('en' => 'x'), 'placeholder'), ' data-lang-placeholder=') === 0);
if ($lang_before === null) { unset($_SESSION['lang']); } else { $_SESSION['lang'] = $lang_before; }
check('closed json: keys from a list or a text', labo_json_keys(array('code', ' label ')) === array('code', 'label') && labo_json_keys('code, label,') === array('code', 'label'));
check('closed json: @langs gives the languages of LABO', labo_json_keys('@langs') === LABO_LANGS && labo_json_keys(array('code', '@langs')) === array_merge(array('code'), LABO_LANGS));
check('closed json: unknown list, doubles and bad values left out', labo_json_keys(array('@nope', 'en', '@langs', array('x'), null)) === LABO_LANGS && labo_json_keys(12) === array());
check('menu zoom 0.5 to 2', labo_user_setting_clean('menu_zoom', 1.33) === 1.33 && labo_user_setting_clean('menu_zoom', 0.4) === null && labo_user_setting_clean('menu_zoom', 2.1) === null);
check('module zoom: one value per generator id, bad ids and values left out', labo_user_setting_clean('module_zoom', array('5' => 1.33, '7' => 0.9, 'x' => 1.2, '8' => 3, '9' => 'a')) === array('5' => 1.33, '7' => 0.9));
check('module zoom: a number or an empty map refused', labo_user_setting_clean('module_zoom', 1.2) === null && labo_user_setting_clean('module_zoom', array()) === null);
check('decode keeps a module zoom map', labo_user_settings_decode('{"module_zoom":{"5":1.5},"menu_zoom":1.2}') === array('module_zoom' => array('5' => 1.5), 'menu_zoom' => 1.2));
check('menu width -1 (hidden) accepted, other negative refused', labo_user_setting_clean('menu_width', -1) === -1.0 && labo_user_setting_clean('menu_width', -2) === null);
check('menu width 0 (only the icons) accepted', labo_user_setting_clean('menu_width', 0) === 0.0 && labo_user_setting_clean('menu_width', '0') === 0.0);
check('decode keeps only valid settings', labo_user_settings_decode('{"menu_width":30,"menu_width_x":1,"other":2}') === array('menu_width' => 30.0));
check('decode of null, bad json or a scalar => empty', labo_user_settings_decode(null) === array() && labo_user_settings_decode('{bad') === array() && labo_user_settings_decode('12') === array());
$saved_session = isset($_SESSION) ? $_SESSION : null;
$_SESSION = array('user' => array('settings' => array('menu_width' => 30.0)));
check('saved width written in the head', labo_user_settings_css() === '<style>body {--menu-w: 30vw;}</style><style id="module_zoom_style" data-zooms="{}"></style>');
$_SESSION = array('user' => array('settings' => array('menu_width' => 0.0)));
check('only the icons => icon width in the head', labo_user_settings_css() === '<style>body {--menu-w: var(--menu-icons-w);}</style><style id="module_zoom_style" data-zooms="{}"></style>');
$_SESSION = array('user' => array('settings' => array('menu_width' => -1.0)));
check('menu hidden => no menu width, the bar keeps the icons width', labo_user_settings_css() === '<style>body {--menu-w: 0px; --bar-left-w: var(--menu-icons-w);}</style><style id="module_zoom_style" data-zooms="{}"></style>');
$_SESSION = array('user' => array('settings' => array('menu_width' => 30.0, 'menu_zoom' => 1.2, 'module_zoom' => array('5' => 1.5))));
check('menu zoom and module zooms written in the head', labo_user_settings_css() === '<style>body {--menu-w: 30vw;--menu-zoom: 1.2;}</style><style id="module_zoom_style" data-zooms="{&quot;5&quot;:1.5}">module[index="5"], editor > wrapper[content="5"] {--module-zoom: 1.5;}</style>');
$_SESSION = array('user' => array());
check('no setting => only the empty style of the module zooms', labo_user_settings_css() === '<style id="module_zoom_style" data-zooms="{}"></style>' && labo_user_setting('menu_width', 20) === 20);
$_SESSION = $saved_session;
check('users table has the settings column', strpos(labo_basis_tables_sql('page_with_modules')['users'], 'settings TEXT') !== false);

section('Assist services (translate)');
require_once __DIR__ . '/../modules/inc/assist_functions.php';
$assist_file = sys_get_temp_dir() . '/labo_assist_test_' . getmypid() . '.json';
file_put_contents($assist_file, '{"assist": {"roles": ["ed"], "limit": 2, "period": 60, "max_length": "x"}}');
check('assist settings: file values, defaults for the missing or bad ones', labo_assist_settings($assist_file) === array('roles' => array('ed'), 'limit' => 2, 'period' => 60, 'max_length' => 2000));
check('assist settings: no file => defaults', labo_assist_settings('/no/such/file.json') === LABO_ASSIST_DEFAULTS);
unlink($assist_file);
function labo_test_translate ($text, $from, $to) { return array('en' => ' Level ', 'de' => '', 'it' => 'x', 'fr' => array('no')); }
check('assist: unknown service or not callable refused', labo_assist_register('summarize', 'labo_test_translate') === false && labo_assist_register('translate', 'no_such_function') === false);
check('assist: a provider registered, the first one kept', labo_assist_register('translate', 'labo_test_translate', 'Test') === true && labo_assist_register('translate', 'strtoupper', 'Other') === false && labo_assist_registry()['translate']['name'] === 'Test');
check('assist: only the languages asked, trimmed, not empty', labo_assist_clean_translation(labo_test_translate('Niveau', 'fr', array('en', 'de')), array('en', 'de', 'fr')) === array('en' => 'Level') && labo_assist_clean_translation('text', array('en')) === array());
$saved_session = $_SESSION;
$_SESSION = array('roles' => array('ad'));
check('assist: allowed for the default roles sa / ad', labo_assist_allowed() === true);
$_SESSION = array('roles' => array('ed', 'max_level' => 3));
check('assist: not allowed for another role, no service shown', labo_assist_allowed() === false && labo_assist_available() === array());
$_SESSION = array();
$limit = labo_assist_settings()['limit'];
for ($i = 0; $i < $limit; $i++) { labo_assist_take_call(1000); }
check('assist: limit of calls in the period', labo_assist_take_call(1000) === false && labo_assist_take_call(1000 + labo_assist_settings()['period']) === true);
$_SESSION = $saved_session;
check('generate: trimmed, quotes and code block removed', labo_assist_clean_generated("  \"Une belle lampe\"  ", 'textarea') === 'Une belle lampe' && labo_assist_clean_generated("```\nTexte\n```", 'textarea') === 'Texte');
check('generate: text on one line, textarea keeps the lines', labo_assist_clean_generated("Ligne 1\nLigne 2", 'text') === 'Ligne 1 Ligne 2' && labo_assist_clean_generated("A\n\nB", 'textarea') === "A\n\nB");
check('generate: number = first number, decimal comma, else refused', labo_assist_clean_generated('Environ 12,5 kg', 'number') === '12.5' && labo_assist_clean_generated("1'250", 'number') === '1250' && labo_assist_clean_generated('aucun', 'number') === null);
check('generate: empty or not a text refused', labo_assist_clean_generated('  ', 'text') === null && labo_assist_clean_generated(array('x'), 'text') === null);

section('Input ai');
$ai = labo_ai_input_format(array('type' => 'ai', 'as' => 'textarea', 'prompt' => 'Décris {name}'), true);
$ai_data = json_decode(html_entity_decode($ai['attributes']['data-ai'], ENT_QUOTES, 'UTF-8'), true);
check('input ai shown as its "as" type, prompt fixed => not editable by default', $ai['type'] === 'textarea' && $ai_data === array('format' => 'textarea', 'prompt' => 'Décris {name}', 'edit' => false));
$ai = labo_ai_input_format(array('type' => 'ai', 'as' => 'select', 'attributes' => array('maxlength' => '80')), true);
$ai_data = json_decode(html_entity_decode($ai['attributes']['data-ai'], ENT_QUOTES, 'UTF-8'), true);
check('input ai: unknown "as" => text, no prompt => prompt written by the user, attributes kept', $ai['type'] === 'text' && $ai_data['edit'] === true && $ai['attributes']['maxlength'] === '80');
$ai = labo_ai_input_format(array('type' => 'ai', 'prompt' => array('fr' => 'Décris', 'en' => 'Describe'), 'edit_prompt' => 'true'), true);
check('input ai: prompt per language and edit_prompt "true" accepted', strpos($ai['attributes']['data-ai'], '&quot;edit&quot;:true') !== false && strpos($ai['attributes']['data-ai'], 'Describe') !== false);
$ai = labo_ai_input_format(array('type' => 'ai', 'as' => 'number'), false);
check('input ai not editable: no AI data, no button', $ai['type'] === 'number' && !isset($ai['attributes']));

section('Input module (module in a splash)');
$module_display = '{"1":{"column_name":"name","input":{"type":"text"}},"2":{"column_name":"class_id","input":{"type":"select"}},"3":{"formatting":"newline"}}';
check('filter on id always accepted', labo_content_filter_column($module_display, 'id') === 'id');
check('filter on a column shown by the module accepted (json text or array)', labo_content_filter_column($module_display, 'class_id') === 'class_id' && labo_content_filter_column(json_decode($module_display, true), 'name') === 'name');
check('filter on a column not shown refused (no clue about hidden columns)', labo_content_filter_column($module_display, 'password') === null);
check('filter column: only a column name', labo_content_filter_column($module_display, 'id` OR 1=1 -- ') === null && labo_content_filter_column($module_display, 'tb.id') === null && labo_content_filter_column($module_display, '') === null && labo_content_filter_column($module_display, array('id')) === null);
check('filter column: display not valid => only id', labo_content_filter_column('not json', 'name') === null && labo_content_filter_column('not json', 'id') === 'id');
$_SESSION['authorized_pages'] = array(3 => array(array('generator_id' => 7, 'title' => 'A')), 5 => array(array('generator_id' => '12', 'title' => 'B')));
check('page of a module: first page of the user showing it', labo_module_page(12) === 5 && labo_module_page(7) === 3 && labo_module_page(99) === null);
unset($_SESSION['authorized_pages']);
check('page of a module: no pages in the session => null', labo_module_page(12) === null);
section('Table wizard');
require_once __DIR__ . '/../modules/inc/table_wizard_functions.php';
check('every kind of field has an allowed column type', count(array_filter(LABO_WIZARD_FIELDS, function ($t) { return preg_match(LABO_PLUGIN_COLUMN_TYPE, $t) !== 1; })) === 0);
check('names: lower case identifiers, no SQL word', labo_wizard_name_ok('students') && labo_wizard_name_ok('class_2') && !labo_wizard_name_ok('Students') && !labo_wizard_name_ok('2class') && !labo_wizard_name_ok('order') && !labo_wizard_name_ok('a-b') && !labo_wizard_name_ok(str_repeat('a', 64)) && !labo_wizard_name_ok(array('a')));
check('texts: same everywhere => plain, else per language, unknown languages dropped', labo_wizard_text(array('en' => 'Name', 'fr' => 'Name', 'de' => 'Name')) === array('Name', true) && labo_wizard_text(array('en' => 'Name', 'fr' => 'Nom', 'xx' => 'Z')) === array(array('en' => 'Name', 'fr' => 'Nom'), true) && labo_wizard_text(str_repeat('a', 256))[1] === false);
check('options: value=text or text', labo_wizard_options("a=Alpha\n\n b \nc=") === array(array('a', 'Alpha'), array('b', 'b'), array('c', '')));
$wz_ctx = array('page_mode' => true, 'tables' => array('users' => array('id', 'name', 'lastname'), 'Roles' => array('id', 'role_name')), 'roles' => array(1 => array('short' => 'sa', 'name' => 'super-admin')), 'pages' => array(3 => 'Admin'));
$wz_req = array('table' => 'students', 'columns' => array(
	array('name' => 'lastname', 'label' => array('en' => 'Last name', 'fr' => 'Nom', 'de' => 'Nachname'), 'type' => 'text', 'required' => true),
	array('name' => 'level', 'label' => 'Level', 'type' => 'select', 'options' => "1=First\n2=Second"),
	array('name' => 'tutor', 'label' => 'Tutor', 'type' => 'link', 'link_table' => 'users', 'link_text' => 'lastname'),
	array('name' => 'active', 'label' => '', 'type' => 'yes_no')
), 'module' => array('create' => true, 'title' => 'Students', 'form' => 'table', 'can_edit' => true, 'can_add' => true, 'can_delete' => 2, 'page' => 'new', 'page_title' => array('en' => 'School', 'fr' => 'École'), 'roles' => array('1')));
$wz_plan = labo_wizard_plan($wz_req, $wz_ctx);
check('plan: no error for a valid description', $wz_plan['errors'] === array());
check('plan: SQL with the base columns and the columns', strpos($wz_plan['sql'], 'CREATE TABLE IF NOT EXISTS `students`') === 0 && strpos($wz_plan['sql'], '`lastname` VARCHAR(255) NULL DEFAULT NULL') !== false && strpos($wz_plan['sql'], '`tutor` INT NULL DEFAULT NULL') !== false && strpos($wz_plan['sql'], 'logical_delete') !== false);
check('plan: display (label per language, required, choices with an empty one, link with empty choice, yes/no radio, empty label => name)',
	$wz_plan['display']['1']['label'] === array('en' => 'Last name', 'fr' => 'Nom', 'de' => 'Nachname') && $wz_plan['display']['1']['input']['attributes'] === array('required' => '')
	&& $wz_plan['display']['2']['input']['options'] === array('0' => array('value' => '', 'text' => ''), '1' => array('value' => '1', 'text' => 'First'), '2' => array('value' => '2', 'text' => 'Second'))
	&& $wz_plan['display']['3']['input'] === array('type' => 'db_selector', 'table' => 'users', 'value_on' => 'id', 'option_text_on' => 'lastname', 'order' => 'lastname ASC', 'null_allowed' => '')
	&& $wz_plan['display']['4']['input']['type'] === 'radio' && $wz_plan['display']['4']['label'] === 'active');
check('plan: module on a new page with the roles', $wz_plan['module']['row']['table_name'] === 'students' && $wz_plan['module']['row']['can_delete'] === 2 && $wz_plan['module']['page'] === array('new' => '{"en":"School","fr":"École"}') && $wz_plan['module']['roles'] === array(1));
$wz_bad = $wz_req;
$wz_bad['table'] = 'users';
$wz_bad['columns'][] = array('name' => 'lastname', 'type' => 'text');
$wz_bad['columns'][] = array('name' => 'id', 'type' => 'text');
$wz_bad['columns'][] = array('name' => 'to_do', 'type' => 'text');
$wz_bad['columns'][] = array('name' => 'x', 'type' => 'link', 'link_table' => 'users', 'link_text' => 'password');
$wz_bad['columns'][] = array('name' => 'y', 'type' => 'select', 'options' => '');
$wz_bad['columns'][] = array('name' => 'z', 'type' => 'drop table');
$wz_bad['module']['roles'] = array('99');
check('plan: existing table, twice, base column, LABO name, unknown link column, no choice, unknown kind, unknown role: all refused', count(labo_wizard_plan($wz_bad, $wz_ctx)['errors']) === 9 && labo_wizard_plan($wz_bad, $wz_ctx)['sql'] === '');
check('plan: existing table found whatever the case', count(labo_wizard_plan(array_merge($wz_req, array('table' => 'roles')), $wz_ctx)['errors']) === 1);
$wz_single = array_merge($wz_ctx, array('page_mode' => false));
$wz_req['module'] = array('create' => true, 'user_type' => 'sa', 'section' => '5');
$wz_plan = labo_wizard_plan($wz_req, $wz_single);
check('plan single_generator_per_page: menu of a role, section', $wz_plan['errors'] === array() && $wz_plan['module']['row']['user_type'] === 'sa' && $wz_plan['module']['row']['section'] === 5 && $wz_plan['module']['row']['title'] === 'students');
$wz_req['module'] = array('create' => false);
check('plan without module', labo_wizard_plan($wz_req, $wz_ctx)['module'] === null);
check('generator line of the wizard: module without table, bottom of the menu', labo_table_wizard_generator_line()['file_include'] === 'table_wizard' && labo_table_wizard_generator_line()['section'] >= LABO_MENU_BOTTOM && labo_page_file('table_wizard', $root) !== null && labo_icon_file('table_wizard', $root) !== null);

check('save_row never writes the column of an input module',strpos(file_get_contents($root . '/modules/inc/save_row.php'), "\$i['input']['type'] != 'module'") !== false);

section('Encryption (columns ending with _enc)');
require_once $root . '/inc/crypto_functions.php';
require_once $root . '/modules/inc/constructor_swap_functions.php';
putenv('LABO_ENC_KEY');
labo_enc_key(true);
check('enc: column names ending with _enc (case, alias, quotes)', labo_enc_column('notes_enc') && labo_enc_column('s.Notes_ENC') && labo_enc_column('`tb`.`iban_enc`') && !labo_enc_column('enc') && !labo_enc_column('encoding') && !labo_enc_column('notes_enc2') && !labo_enc_column(null));
check('enc: no key => not available, a cipher is shown locked', !labo_enc_available() && labo_decrypt('enc:v1:AAAA', 'notes_enc') === LABO_ENC_LOCKED);
$enc_refused = false;
try { labo_encrypt('secret', 'notes_enc'); } catch (RuntimeException $e) { $enc_refused = $e->getMessage() === 'enc_key_missing'; }
check('enc: no key => encrypt refused (never written in clear)', $enc_refused);
putenv('LABO_ENC_KEY=not a key');
labo_enc_key(true);
check('enc: invalid key => not available', !labo_enc_available());
putenv('LABO_ENC_KEY=' . base64_encode(random_bytes(32)));
labo_enc_key(true);
$enc_a = labo_encrypt('Élève « secret » 42', 'notes_enc');
$enc_b = labo_encrypt('Élève « secret » 42', 'notes_enc');
check('enc: prefix, not the clear text, a new nonce each time', strpos($enc_a, 'enc:v1:') === 0 && strpos($enc_a, 'secret') === false && $enc_a !== $enc_b);
check('enc: round trip (also with an alias of table)', labo_decrypt($enc_a, 'notes_enc') === 'Élève « secret » 42' && labo_decrypt($enc_a, 's.notes_enc') === 'Élève « secret » 42');
check('enc: bound to the column (copied to another column: locked)', labo_decrypt($enc_a, 'iban_enc') === LABO_ENC_LOCKED);
$enc_t = substr($enc_a, 0, -2) . (substr($enc_a, -2, 1) === 'A' ? 'B' : 'A') . substr($enc_a, -1);
check('enc: changed value => locked', labo_decrypt($enc_t, 'notes_enc') === LABO_ENC_LOCKED && labo_decrypt('enc:v1:%%%', 'notes_enc') === LABO_ENC_LOCKED && labo_decrypt('enc:v1:', 'notes_enc') === LABO_ENC_LOCKED);
check('enc: empty and NULL kept, value without prefix returned as it is', labo_encrypt('', 'notes_enc') === '' && labo_encrypt(null, 'notes_enc') === null && labo_decrypt(null, 'notes_enc') === null && labo_decrypt('old clear', 'notes_enc') === 'old clear');
$enc_row = labo_decrypt_row(array('id' => 3, 0 => 3, 'notes_enc' => $enc_a, 1 => $enc_a, 'name' => 'enc:v1:x', 2 => 'enc:v1:x'));
check('enc: row FETCH_BOTH (name and numeric key) decrypted, other columns untouched', $enc_row['notes_enc'] === 'Élève « secret » 42' && $enc_row[1] === 'Élève « secret » 42' && $enc_row['name'] === 'enc:v1:x' && $enc_row[2] === 'enc:v1:x' && labo_decrypt_rows(false) === false && labo_decrypt_row(false) === false);
putenv('LABO_ENC_KEY=' . base64_encode(random_bytes(32)));
labo_enc_key(true);
check('enc: other key => locked', labo_decrypt($enc_a, 'notes_enc') === LABO_ENC_LOCKED);
check('enc: filter of a module on an encrypted column shown (compared once decrypted)', labo_content_filter_column(json_encode(array('1' => array('column_name' => 'notes_enc'))), 'notes_enc') === 'notes_enc' && labo_content_filter_column(json_encode(array('1' => array('column_name' => 'notes_enc'))), 'iban_enc') === null);
$enc_rows = array(array('id' => 1, 'notes_enc' => 'Dupont'), array('id' => 2, 'notes_enc' => 'Dupont-2'), array('id' => 3, 'notes_enc' => LABO_ENC_LOCKED), array('id' => 4, 'notes_enc' => '42'));
check('enc: server-side search on decrypted rows (exact, contains, locked never found)', array_column(labo_enc_filter_rows($enc_rows, 'tb.notes_enc', 'Dupont'), 'id') === array(1) && array_column(labo_enc_filter_rows($enc_rows, 'notes_enc', 42), 'id') === array(4)
	&& array_column(labo_enc_search_rows($enc_rows, 'notes_enc', 'dupONT'), 'id') === array(1, 2) && labo_enc_filter_rows($enc_rows, 'notes_enc', LABO_ENC_LOCKED) === array() && count(labo_enc_search_rows($enc_rows, 'notes_enc', '')) === 4);
$enc_base_ctx = $wz_ctx;
$enc_base_ctx['tables']['base'] = array('id', 'creation_date', 'modification_date', 'logical_delete', 'can_not_be_deleted', 'owner');
$enc_base_plan = labo_wizard_plan(array('table' => 'pupils', 'columns' => array(array('name' => 'lastname', 'label' => 'Name', 'type' => 'text'), array('name' => 'notes_enc', 'label' => 'Notes', 'type' => 'textarea')), 'module' => array('create' => false)), $enc_base_ctx);
check('wizard: new table copied from the table base, then its columns added', $enc_base_plan['errors'] === array() && $enc_base_plan['statements'][0] === 'CREATE TABLE `pupils` LIKE `base`'
	&& strpos($enc_base_plan['statements'][1], 'ALTER TABLE `pupils`') === 0 && strpos($enc_base_plan['statements'][1], 'ADD COLUMN `lastname` VARCHAR(255) NULL DEFAULT NULL') !== false && strpos($enc_base_plan['statements'][1], 'ADD COLUMN `notes_enc` TEXT NULL') !== false);
check('wizard: a column of base can not be added again', count(labo_wizard_plan(array('table' => 'pupils', 'columns' => array(array('name' => 'owner', 'label' => 'x', 'type' => 'text')), 'module' => array('create' => false)), $enc_base_ctx)['errors']) === 1);
$enc_base_ctx['tables']['base'] = array('creation_date');
check('wizard: a table base without id or logical_delete is refused', count(labo_wizard_plan(array('table' => 'pupils', 'columns' => array(array('name' => 'lastname', 'label' => 'x', 'type' => 'text')), 'module' => array('create' => false)), $enc_base_ctx)['errors']) === 1);
$enc_save = file_get_contents($root . '/modules/inc/save_row.php');
check('enc: save_row encrypts, refuses without key, keeps a locked value', strpos($enc_save, 'labo_encrypt(') !== false && strpos($enc_save, "exit('ko-enc_key_missing')") !== false && strpos($enc_save, 'LABO_ENC_LOCKED') !== false);
$enc_req = array('table' => 'secrets', 'columns' => array(
	array('name' => 'notes_enc', 'label' => 'Notes', 'type' => 'textarea'),
	array('name' => 'age_enc', 'label' => 'Age', 'type' => 'number'),
	array('name' => 'body_enc', 'label' => 'Body', 'type' => 'text_editor'),
	array('name' => 'ok_enc', 'label' => 'Ok', 'type' => 'yes_no'),
	array('name' => 'tutor_enc', 'label' => 'Tutor', 'type' => 'link', 'link_table' => 'users', 'link_text' => 'lastname')
), 'module' => array('create' => false));
$enc_plan = labo_wizard_plan($enc_req, $wz_ctx);
check('wizard: encrypted columns stored as text, yes / no and link refused', count($enc_plan['errors']) === 2 && $enc_plan['columns']['notes_enc'] === 'TEXT NULL' && $enc_plan['columns']['age_enc'] === 'TEXT NULL' && $enc_plan['columns']['body_enc'] === 'LONGTEXT NULL');
putenv('LABO_ENC_KEY');
labo_enc_key(true);

section('Phone: columns of the table mode');
$ph_display = array('1' => array('column_name' => 'secret', 'label' => 'x', 'input' => array('type' => 'hidden')), '2' => array('column_name' => 'a', 'label' => 'A', 'input' => array('type' => 'text')),
	'3' => array('formatting' => 'x'), '4' => array('column_name' => 'b', 'label' => 'B', 'input' => array('type' => 'text')), '5' => array('column_name' => 'c', 'label' => 'C', 'input' => array('type' => 'select')));
check('phone: without choice, the first two columns shown (not hidden, not formatting)', labo_phone_columns($ph_display) === array('a', 'b') && labo_phone_columns(json_encode($ph_display)) === array('a', 'b'));
$ph_display['5']['phone'] = true;
$ph_display['2']['phone'] = true;
check('phone: the columns with "phone": true, in the order of the display', labo_phone_columns($ph_display) === array('a', 'c') && labo_phone_columns('') === array());

section('Width of the fields ("width" in the input of the display)');
check('width: CSS lengths and auto, a number in px, the rest refused', labo_input_width(array('type' => 'text', 'width' => '20vw')) === '20vw' && labo_input_width(array('type' => 'textarea', 'width' => ' 12.5em ')) === '12.5em'
	&& labo_input_width(array('type' => 'select', 'width' => '200')) === '200px' && labo_input_width(array('type' => 'text', 'width' => 'auto')) === 'auto' && labo_input_width(array('type' => 'text', 'width' => '50%')) === '50%');
check('width: no CSS injection, nothing for checkboxes, radios or no width', labo_input_width(array('type' => 'text', 'width' => '20vw; color: red')) === null && labo_input_width(array('type' => 'text', 'width' => 'calc(1px)')) === null
	&& labo_input_width(array('type' => 'radio', 'width' => '20vw')) === null && labo_input_width(array('type' => 'text')) === null && labo_input_width('x') === null);
$wd_html = createInput(array('column_name' => 'name', 'input' => array('type' => 'text', 'width' => '20vw', 'attributes' => array('style' => 'color: red'))), 'Anna', 'users', 1, true);
check('width: written as the style of the field, before the style of its attributes', strpos($wd_html, 'style="width: 20vw; color: red"') !== false);
$wd_html = createInput(array('column_name' => 'notes', 'input' => array('type' => 'textarea', 'width' => '30em')), 'x', 'users', 1, true);
check('width: textarea', strpos($wd_html, '<textarea') !== false && strpos($wd_html, 'style="width: 30em;"') !== false);
check('width: no global width of the fields in main.css', strpos(file_get_contents($root . '/modules/css/main.css'), 'textarea {  width: 20em; }') === false);

section('Scope of the writes (modules/inc/row_scope.php)');
require_once $root . '/modules/inc/row_scope.php';
$sc_session = $_SESSION ?? null;
$_SESSION['user'] = array('id' => 7, 'username' => 'x');
$see_as = array('id' => 99);
$sc_gen = array('id' => 3, 'table_name' => 'children', 'request_from' => 'JOIN classes c ON c.id = tb.class_id', 'request_where' => 'c.teacher = :me OR tb.public = 1',
	'request_values' => json_encode(array('me' => 'SESSION=>user|id', 'unused' => 'x')));
$sc_q = labo_row_scope_query($sc_gen, '12');
check('scope: SQL of the module (from, where in brackets, tb.id), only the values it uses', $sc_q['sql'] === 'SELECT tb.id FROM children AS tb JOIN classes c ON c.id = tb.class_id WHERE tb.id = :labo_scope_id AND (c.teacher = :me OR tb.public = 1) LIMIT 1'
	&& $sc_q['values'] === array('me' => 7, 'labo_scope_id' => '12'));
check('scope: values of the logged-in user, never of the "see as" preview (and see as kept)', $sc_q['values']['me'] === 7 && $see_as === array('id' => 99));
check('scope: a module without where checks only the table; a plugin module is not checked here', labo_row_scope_query(array('table_name' => 'children'), 5)['sql'] === 'SELECT tb.id FROM children AS tb WHERE tb.id = :labo_scope_id LIMIT 1'
	&& labo_row_scope_query(array('table_name' => '/plugins/mail'), 5) === null && labo_row_in_scope(null, array('table_name' => '/plugins/mail'), 5) === true);
$sc_gen['request_values'] = json_encode(array('me' => 'SESSION=>user|id', 'meta' => 'y'));
$sc_gen['request_where'] = 'c.teacher = :me AND tb.k = :metadata';
check('scope: a name is not taken for the beginning of another one', !isset(labo_row_scope_query($sc_gen, 1)['values']['meta']));
$see_as = null;
$_SESSION = $sc_session;
foreach (array('save_row.php' => "labo_row_in_scope(\$db, \$generator, \$written_id)", 'delete_row.php' => 'labo_row_in_scope($db, $scope_generator', 'restore_row.php' => 'labo_row_in_scope($db, $scope_generator') as $sc_file => $sc_call) {
	check('scope: ' . $sc_file . ' checks the scope', strpos(file_get_contents($root . '/modules/inc/' . $sc_file), $sc_call) !== false);
}

section('Audit log (inc/audit_functions.php)');
require_once $root . '/inc/audit_functions.php';
$au_line = array('creation_date' => '2026-12-04 10:00:00', 'actor_user_id' => 1, 'see_as_user_id' => null, 'action' => 'update', 'generator_id' => 3,
	'table_name' => 'person', 'row_id' => '5', 'columns_changed' => 'firstname', 'ip_hash' => null, 'prev_hash' => LABO_AUDIT_GENESIS);
$au_hash = labo_audit_hash($au_line);
check('audit: hash of a line is the same when computed again', $au_hash === labo_audit_hash($au_line) && strlen($au_hash) === 64);
check('audit: a field changed or another prev_hash gives another hash', labo_audit_hash(array('row_id' => '6') + $au_line) !== $au_hash
	&& labo_audit_hash(array('prev_hash' => str_repeat('1', 64)) + $au_line) !== $au_hash);
check('audit: null and empty text give the same hash (a NULL read back from the db)', labo_audit_hash(array('see_as_user_id' => '') + $au_line) === $au_hash);
$au_sql = labo_audit_table_sql();
check('audit: table without logical_delete nor modification_date (lines never changed)', strpos($au_sql, 'logical_delete') === false && strpos($au_sql, 'ON UPDATE') === false
	&& strpos($au_sql, 'prev_hash CHAR(64) NOT NULL') !== false);
$au_key = getenv('LABO_ENC_KEY');
putenv('LABO_ENC_KEY');
labo_enc_key(true);
check('audit: no IP hash without LABO_ENC_KEY (a plain hash of an IP is found again)', labo_audit_ip_hash('192.0.2.1') === null);
putenv('LABO_ENC_KEY=' . base64_encode(str_repeat('k', 32)));
labo_enc_key(true);
check('audit: IP hash keyed, same IP same hash, not the plain sha256', labo_audit_ip_hash('192.0.2.1') === labo_audit_ip_hash('192.0.2.1')
	&& labo_audit_ip_hash('192.0.2.1') !== hash('sha256', '192.0.2.1') && labo_audit_ip_hash('192.0.2.1') !== labo_audit_ip_hash('192.0.2.2'));
$au_key === false ? putenv('LABO_ENC_KEY') : putenv('LABO_ENC_KEY=' . $au_key);
labo_enc_key(true);
check('audit: writes in a transaction with the row (save_row, delete, restore)', strpos(file_get_contents($root . '/modules/inc/save_row.php'), "exit('ko-audit_failed')") !== false
	&& substr_count(file_get_contents($root . '/modules/inc/constructor_swap_functions.php'), 'labo_audit_write($db') === 3);
check('audit: login ok / failed and logout written', substr_count(file_get_contents($root . '/account/inc/try_connect.php'), "labo_audit(\$db, 'login_") === 5
	&& strpos(file_get_contents($root . '/index.php'), "labo_audit(\$db, 'logout')") !== false);

section('Person (plugin school, plugins/school/generator_rows.json)');
$pe_def = labo_plugin_definition('school', $root);
$pe_cols = $pe_def['tables']['person'];
$pe_sql = labo_plugin_table_sql('person', $pe_cols, $pe_def['keys']['person']);
check('person: plugin file valid, table person with its keys (user_id unique, foreign key to users)', $pe_def['errors'] === array()
	&& strpos($pe_sql, 'UNIQUE KEY `person_user_id` (`user_id`)') !== false && strpos($pe_sql, 'FOREIGN KEY (`user_id`) REFERENCES `users` (id) ON DELETE SET NULL') !== false
	&& strpos($pe_sql, 'KEY `person_lastname_firstname` (`lastname`, `firstname`)') !== false && strpos(labo_basis_tables_sql('page_with_modules')['users'], 'person') === false);
$pe_display = json_decode($pe_def['rows']['person']['display'], true);
$pe_columns = array_column($pe_display, 'column_name');
check('person: private data encrypted (birth date, private e-mail, phones, street)', count(array_intersect(array('birth_date_enc', 'email_private_enc', 'phone_home_enc', 'phone_mobile_enc', 'street_enc'), array_keys($pe_cols))) === 5);
check('person: every column of the display is a column of the table', count(array_diff($pe_columns, array_keys($pe_cols))) === 0);
check('person: erased_on shown, never edited', $pe_display[(string) (array_search('erased_on', $pe_columns) + 1)]['input']['type'] === 'display');
check('person: module (text_id person, logical delete, sa)', $pe_def['rows']['person']['text_id'] === 'person' && (int) $pe_def['rows']['person']['can_delete'] === 2 && $pe_def['rows']['person']['user_type'] === 'sa');
check('person: no longer in the core', !is_file($root . '/inc/person_functions.php') && strpos(file_get_contents($root . '/account/inc/first_setup.php'), 'labo_person') === false);

$sc_tables = array_keys($pe_def['tables']);
require_once $root . '/plugins/school/schedule_functions.php';
check('school: 20 tables, 22 modules, 7 pages; schedule tables are managed by custom modules',
	count($sc_tables) === 20 && count($pe_def['rows']) === 22 && count($pe_def['pages']) === 7
	&& array_values(array_diff($sc_tables, array_column($pe_def['rows'], 'table_name'))) === array('school_schedule_period', 'school_child_schedule', 'school_lesson', 'school_lesson_student', 'school_lesson_teacher'));
check('school: school administration page is bottom-only and contains settings and daily timetable',
	$pe_def['rows']['school_schedule_admin']['file_include'] === 'school:schedule_admin'
	&& $pe_def['rows']['school_schedule_admin']['user_type'] === 'ad'
	&& (int) $pe_def['rows']['school_schedule_admin']['section'] >= 999
	&& $pe_def['rows']['school_schedule_teacher']['file_include'] === 'school:schedule_teacher'
	&& $pe_def['rows']['school_schedule_teacher']['user_type'] === 'te'
	&& $pe_def['pages']['schedule']['tab_order'] < 999
	&& array_column($pe_def['pages']['schedule']['modules'], 0) === array('school_schedule_teacher')
	&& json_decode($pe_def['pages']['school_settings']['title'], true)['en'] === 'School administration'
	&& $pe_def['pages']['school_settings']['tab_order'] >= 999
	&& array_column($pe_def['pages']['school_settings']['modules'], 0) === array('school_schedule_admin', 'school_year', 'school_site', 'school_class', 'school_function', 'school_position', 'school_enrolment', 'school_child', 'school_staff')
	&& !isset($pe_def['pages']['schedule_admin'])
	&& isset($pe_def['tables']['school_schedule_period']['site_id'], $pe_def['tables']['school_schedule_period']['block_type'], $pe_def['tables']['school_schedule_period']['template_slot'], $pe_def['tables']['school_child_schedule']['period_id'])
	&& is_file($root . '/plugins/school/page_schedule_admin.php')
	&& is_file($root . '/plugins/school/page_schedule_teacher.php'));
$sc_teacher_page = file_get_contents($root . '/plugins/school/page_schedule_teacher.php');
$sc_schedule_js = file_get_contents($root . '/plugins/school/schedule.js');
check('school: teacher schedule starts blank: site and schedule selects empty, the grid only shows lessons of a chosen schedule',
	strpos($sc_teacher_page, 'value="" selected') !== false
	&& strpos($sc_teacher_page, 'data-schedule-entity disabled') !== false
	&& strpos($sc_schedule_js, 'if (!siteId) {') !== false
	&& strpos($sc_schedule_js, 'if (!view) { return; }') !== false);
$sc_plugin_file = file_get_contents($root . '/plugins/school/plugin_from_labo_swap.php');
$sc_lesson_defs = $pe_def['tables'];
check('school: lessons are a text, a class and a period, students and teachers linked by their own tables (one link per pair)',
	isset($sc_lesson_defs['school_lesson']['period_id'], $sc_lesson_defs['school_lesson']['class_id'], $sc_lesson_defs['school_lesson']['content'])
	&& isset($sc_lesson_defs['school_lesson_student']['child_id'], $sc_lesson_defs['school_lesson_teacher']['staff_id'])
	&& strpos(implode(' ', $pe_def['keys']['school_lesson_student']), 'UNIQUE KEY `school_lesson_student_lesson_id_child_id` (`lesson_id`, `child_id`)') !== false
	&& strpos(implode(' ', $pe_def['keys']['school_lesson_teacher']), 'UNIQUE KEY `school_lesson_teacher_lesson_id_staff_id` (`lesson_id`, `staff_id`)') !== false);
check('school: a lesson is saved only from a schedule the user may edit, and the schedule it was saved from stays linked',
	strpos($sc_plugin_file, 'school_schedule_entity_editable') !== false
	&& strpos($sc_plugin_file, "// the lesson stays in the schedule it was saved from") !== false
	&& strpos($sc_plugin_file, "school_schedule_fail('lesson');") !== false);
$sc_template = school_schedule_default_blocks();
$sc_minute = 7 * 60 + 45;
$sc_template_lessons = array();
$sc_template_meal = null;
$sc_template_meal_start = null;
$sc_template_types = array();
foreach ($sc_template as $sc_block) {
	$sc_start = $sc_minute;
	$sc_minute += $sc_block['minutes'];
	$sc_template_types[] = $sc_block['type'];
	if ($sc_block['type'] === 'lesson') { $sc_template_lessons[] = $sc_start; }
	if ($sc_block['type'] === 'meal_break') { $sc_template_meal = $sc_block['minutes']; $sc_template_meal_start = $sc_start; }
}
check('school: first-use daily template has the requested lesson, pause, meal and before/after durations',
	count($sc_template) === 18 && count($sc_template_lessons) === 8 && $sc_template_lessons[0] === 8 * 60
	&& $sc_template_lessons[4] === 13 * 60 + 25 && $sc_template_meal === 105 && $sc_template_meal_start === 11 * 60 + 40
	&& $sc_minute === 17 * 60 + 5
	&& $sc_template_types[0] === 'before_school' && $sc_template_types[8] === 'midday_break' && $sc_template_types[17] === 'after_school'
	&& count(array_filter($sc_template, function ($block) { return $block['type'] === 'short_break' && $block['minutes'] === 5; })) === 4
	&& count(array_filter($sc_template, function ($block) { return $block['type'] === 'long_break' && $block['minutes'] === 15; })) === 2);
check('school: the directory of the persons is the page of the menu, the pages of a person are not in the menu (tab_order < 0)',
	$pe_def['rows']['school_persons']['file_include'] === 'school:persons' && $pe_def['pages']['persons']['tab_order'] > 0
	&& $pe_def['pages']['students']['tab_order'] < 0 && $pe_def['pages']['educational_team']['tab_order'] < 0 && $pe_def['pages']['person']['tab_order'] < 0
	&& $pe_def['pages']['school_settings']['tab_order'] >= 999);
check('school: the page Students in sections, Identity open', $pe_def['pages']['students']['display'] === '2|first' && $pe_def['pages']['educational_team']['display'] === '');
$sc_bad = array();
foreach ($pe_def['rows'] as $sc_id => $sc_row) {
	if ((string) $sc_row['table_name'] === '') { continue; }
	$sc_cols = array_keys($pe_def['tables'][$sc_row['table_name']]);
	foreach (json_decode($sc_row['display'], true) as $sc_e) {
		// a column of the table, a base column or a column of request_select (joined table, alias)
		$sc_selected = preg_match('/(?:\\.|\\bAS\\s+)' . preg_quote($sc_e['column_name'], '/') . '\\b/', (string) $sc_row['request_select']) === 1;
		if (!in_array($sc_e['column_name'], $sc_cols, true) && !in_array($sc_e['column_name'], array('creation_date', 'id'), true) && !$sc_selected) { $sc_bad[] = $sc_id . '.' . $sc_e['column_name']; }
		$sc_t = $sc_e['input']['table'] ?? '';
		if ($sc_e['input']['type'] === 'db_selector' && strpos($sc_t, '(') === 0 && strpos($sc_t, 'logical_delete') === false) { $sc_bad[] = $sc_id . '.' . $sc_e['column_name'] . ' (logical_delete)'; }
	}
}
check('school: every column of a display is a column of its table or of request_select, sub-query selectors have logical_delete', $sc_bad === array());
$sc_save_of = array('school_student_guardians' => 'student_guardian', 'school_student_comments' => 'student_comment');
check('school: the modules showing two tables have their save action (the fields of the other table written with it)', count(array_filter($sc_save_of, function ($a, $r) use ($pe_def, $root) {
	return $pe_def['rows'][$r]['save_include'] !== 'school:' . $a || labo_save_action_file('school:' . $a, $root) === null; }, ARRAY_FILTER_USE_BOTH)) === 0);
require_once $root . '/modules/inc/save_sources.php';
$ss_ok = true;
foreach (array('school_student_identity' => array('school_child', 'child_id', array('entry_date', 'leaving_date')), 'school_team_identity' => array('school_staff', 'staff_id', array('visa', 'email_pro', 'arrival_date'))) as $ss_row => $ss_want) {
	$ss_err = array();
	$ss = labo_save_sources($pe_def['rows'][$ss_row]['display'], $ss_err);
	$ss_ok = $ss_ok && $ss_err === array() && array_keys($ss) === array($ss_want[0]) && $ss[$ss_want[0]]['row'] === $ss_want[1] && $ss[$ss_want[0]]['create'] === 'always'
		&& $ss[$ss_want[0]]['delete'] === 'instead' && $ss[$ss_want[0]]['link'] === array('column' => 'person_id', 'to' => 'person')
		&& array_diff($ss_want[2], array_keys($ss[$ss_want[0]]['fields'])) === array() && labo_save_sources_check($ss, 'person') === array()
		&& (string) $pe_def['rows'][$ss_row]['save_include'] === '' && strpos($pe_def['rows'][$ss_row]['request_select'], 'AS ' . $ss_want[1]) !== false;
}
check('school: the Identity modules write their child / staff line by its source (link to the person, always created, deleted instead of the person)', $ss_ok
	&& !is_file($root . '/plugins/school/save_student_identity.php') && !is_file($root . '/plugins/school/save_team_identity.php'));
check('school: pages Students (Identity, guardians, adult referents, comments) and Educational team, rights given later',
	array_column($pe_def['pages']['students']['modules'], 0) === array('school_student_identity', 'school_student_guardians', 'school_child_staff', 'school_student_comments')
	&& $pe_def['pages']['educational_team']['modules'][0][0] === 'school_team_identity');
check('school: comments encrypted, author set by the server and only the author changes a comment', isset($pe_def['tables']['school_child_comment']['comment_enc'])
	&& strpos(file_get_contents($root . '/plugins/school/save_student_comment.php'), "exit('ko-comment_not_yours')") !== false && labo_t('comment_not_yours') !== 'comment_not_yours');
$sc_order = true;
foreach ($pe_def['keys'] as $sc_table => $sc_keys) {
	foreach ($sc_keys as $sc_k) {
		if (isset($sc_k['foreign']) && $sc_k['references'] !== 'users' && array_search($sc_k['references'], $sc_tables, true) >= array_search($sc_table, $sc_tables, true)) { $sc_order = false; }
	}
}
check('school: a referenced table comes before the table that references it', $sc_order);
check('school: salary class encrypted, no psychological content', isset($pe_def['tables']['school_engagement']['salary_class_enc']) && !isset($pe_def['tables']['school_engagement']['salary_class'])
	&& array_diff(array_keys($pe_def['tables']['school_child_staff']), array('child_id', 'staff_id', 'function_id', 'from_date', 'until_date', '@keys')) === array());
$sc_date = createInput(array('column_name' => 'start_date', 'input' => array('type' => 'date')), '2026-08-17 00:00:00', 't', 1, true);
check('date input: browser date picker, value YYYY-MM-DD', strpos($sc_date, 'type="date"') !== false && strpos($sc_date, 'value="2026-08-17"') !== false
	&& strpos(file_get_contents($root . '/modules/js/generator-display-editor.js'), "'date'") !== false);

section('Search of the top bar (modules/inc/search_functions.php)');
require_once $root . '/modules/inc/search_functions.php';
check('search: text made single-spaced and trimmed, too short refused', labo_search_query("  Du   pont ") === 'Du pont' && labo_search_query(' a ') === null && labo_search_query(array('x')) === null
	&& mb_strlen(labo_search_query(str_repeat('é', 100))) === LABO_SEARCH_MAX_LENGTH);
check('search: words for LIKE, % _ \\ escaped, at most 4', labo_search_words('a%b c_d') === array('%a\\%b%', '%c\\_d%') && count(labo_search_words('a b c d e f')) === 4);
check('search: filters of a page read from POST (generator id => column, value), others refused',
	labo_search_post_filters(array('filters' => '{"12":["child_id",5],"x":["a",1],"13":["a"],"14":[["a"],1]}')) === array(12 => array('column' => 'child_id', 'value' => '5'))
	&& labo_search_post_filters(array('filters' => 'nope')) === array() && labo_search_post_filters(array()) === array());
$se_get = file_get_contents($root . '/modules/inc/get_content.php');
check('search: each module of a page gets its filter or none (a filter never stays for the next module)', substr_count($se_get, '$labo_content_filter = ') === 3 && strpos($se_get, 'labo_search_post_filters($_POST)') !== false);
check('search: action search, field in the top bar only if a plugin offers it, texts', strpos(file_get_contents($root . '/modules/labo_actions.php'), "case 'search'") !== false
	&& strpos(file_get_contents($root . '/modules/inc/top_bar.php'), 'labo_search_available(') !== false
	&& count(array_filter(array('search.open', 'search.placeholder', 'search.none', 'search.filtered', 'search.show_all'), function ($k) { return labo_t($k) === $k; })) === 0);
require_once $root . '/plugins/school/search.php';
$se_values = array();
check('school search: every word in one of the columns, one placeholder per use', labo_school_search_where(array('%a%', '%b%'), array('p.lastname', 'p.firstname'), 'c', $se_values)
	=== '(p.lastname LIKE :c0_0 OR p.firstname LIKE :c0_1) AND (p.lastname LIKE :c1_0 OR p.firstname LIKE :c1_1)' && count($se_values) === 4);
check('school search: filters of a child on the modules of the child (Identity: the person)', labo_school_child_filters(3, 9)['school_student_identity'] === array('id', 9)
	&& labo_school_child_filters(3, 9)['school_student_comments'] === array('child_id', 3) && count(labo_school_child_filters(3, 9)) === 7);

section('Plugin keys and take-over (modules/inc/plugin_install.php)');
$pk_errors = array();
$pk = labo_plugin_table_keys('t', array(array('unique' => array('a', 'b')), array('foreign' => 'a', 'references' => 'users', 'on_delete' => 'cascade')), array('id', 'a', 'b'), $pk_errors);
check('keys: unique and foreign written, on_delete in capitals', $pk_errors === array() && $pk === array('UNIQUE KEY `t_a_b` (`a`, `b`)', 'CONSTRAINT `t_a_fk` FOREIGN KEY (`a`) REFERENCES `users` (id) ON DELETE CASCADE'));
$pk_errors = array();
labo_plugin_table_keys('t', array(array('unique' => array('nope')), array('foreign' => 'a', 'references' => 'users; DROP', 'on_delete' => 'SET NULL'), array('foreign' => 'a', 'references' => 'users', 'on_delete' => 'NO ACTION'), array('sql' => 'x'), 'x'), array('id', 'a'), $pk_errors);
check('keys: unknown column, bad table, bad on_delete, unknown kind refused', count($pk_errors) === 5);
check('keys: a plain table has none', labo_plugin_table_sql('t', array('a' => 'INT')) === 'CREATE TABLE IF NOT EXISTS `t` (' . LABO_BASE_COLUMNS . "\n\t`a` INT,\n\tPRIMARY KEY (id)\n)" . LABO_TABLE_OPTIONS);
check('take-over: shown in the plan and counted as a change', strpos(file_get_contents($root . '/modules/inc/plugin_install.php'), "\$state = \$db_row === null && isset(\$adoptable[\$id]) ? 'adopt'") !== false
	&& labo_t('plugins.row_adopt') !== 'plugins.row_adopt');

$pp_dir = sys_get_temp_dir() . '/labo_pp_' . getmypid();
@mkdir($pp_dir . '/plugins/pp', 0777, true);
file_put_contents($pp_dir . '/plugins/pp/generator_rows.json', json_encode(array('rows' => array('m' => array('title' => 'M', 'table_name' => 't', 'display' => array())),
	'pages' => array('ok' => array('title' => array('en' => 'P'), 'modules' => array('m', array('row' => 'm', 'title' => 'On the page'))), 'Bad slug' => array('title' => 'x', 'modules' => array('m')),
		'unknown' => array('title' => 'x', 'modules' => array('nope')), 'untitled' => array('modules' => array('m'))))));
$pp_def = labo_plugin_definition('pp', $pp_dir);
check('plugin pages: title per language, modules with a title on the page; bad slug, unknown module, no title refused',
	$pp_def['pages']['ok']['modules'] === array(array('m', ''), array('m', 'On the page')) && $pp_def['pages']['ok']['title'] === '{"en":"P"}' && count($pp_def['errors']) === 4);
@unlink($pp_dir . '/plugins/pp/generator_rows.json'); @rmdir($pp_dir . '/plugins/pp'); @rmdir($pp_dir . '/plugins'); @rmdir($pp_dir);
check('save actions: $save_after_write called in the transaction of the row, before its scope check', strpos(file_get_contents($root . '/modules/inc/save_row.php'), '$save_after_write($db, $written_id, $update)') !== false
	&& strpos(file_get_contents($root . '/modules/inc/save_row.php'), '$save_after_write($db') < strpos(file_get_contents($root . '/modules/inc/save_row.php'), 'labo_row_in_scope($db, $generator, $written_id)'));
require_once $root . '/modules/inc/save_related.php';
$_POST = array('a' => 'x', 'b' => 'y', 'c' => 'z');
$sr_inputs = array(array('column_name' => 'a', 'input' => array('type' => 'text')), array('column_name' => 'b', 'input' => array('type' => 'display')), array('column_name' => 'z', 'input' => array('type' => 'text')));
check('save actions: a field taken out of the inputs only if the user may edit it (not read only, not hidden by the roles)',
	labo_save_take_field($sr_inputs, 'a') === 'x' && labo_save_take_field($sr_inputs, 'b') === null && labo_save_take_field($sr_inputs, 'c') === null && count($sr_inputs) === 1);
$ss_err = array();
$ss = labo_save_sources(array(
	array('column_name' => 'a', 'source' => array('table' => 'b_t', 'row' => 'b_id', 'link' => array('column' => 'x_id', 'to' => 'main'))),
	array('column_name' => 'a2', 'source' => array('table' => 'b_t', 'row' => 'b_id', 'column' => 'a_two', 'link' => array('column' => 'x_id', 'to' => 'main'), 'delete' => 'with', 'create' => 'always')),
	array('column_name' => 'c', 'source' => array('table' => 'c_t', 'row' => 'c_id', 'link' => array('column' => 'b_id', 'to' => 'b_t'))),
	array('column_name' => 'h', 'source' => array('table' => 'h_t', 'row' => 'h_id', 'link' => array('column' => 'h_id', 'held_by' => 'main'))),
	array('column_name' => 'r', 'source' => array('table' => 'r_t', 'row' => 'r_id')),
	array('column_name' => 'plain')), $ss_err);
check('sources: entries with a link grouped by table (fields, create, delete given once), entries without link only read', $ss_err === array()
	&& array_keys($ss) === array('b_t', 'c_t', 'h_t') && $ss['b_t']['fields'] === array('a' => 'a', 'a2' => 'a_two') && $ss['b_t']['create'] === 'always' && $ss['b_t']['delete'] === 'with'
	&& $ss['c_t']['create'] === 'if_filled' && $ss['h_t']['link'] === array('column' => 'h_id', 'held_by' => 'main'));
check('sources: order after the table pointed to, held_by never blocks, checked', labo_save_sources_order($ss, 'main') === array('b_t', 'c_t', 'h_t') && labo_save_sources_check($ss, 'main') === array());
$ss_err = array();
labo_save_sources(array(array('column_name' => 'a', 'source' => array('table' => 'b_t', 'row' => 'b_id', 'link' => array('column' => 'x', 'to' => 'main'))),
	array('column_name' => 'b', 'source' => array('table' => 'b_t', 'row' => 'other', 'link' => array('column' => 'x', 'to' => 'main'))),
	array('column_name' => 'c', 'source' => array('table' => 'c; DROP', 'row' => 'c', 'link' => array('column' => 'x', 'to' => 'main'))),
	array('column_name' => 'd', 'source' => array('table' => 'd_t', 'row' => 'd', 'link' => array('column' => 'x', 'to' => 'main', 'held_by' => 'main'))),
	array('column_name' => 'e', 'source' => array('table' => 'e_t', 'row' => 'e', 'link' => array('column' => 'x')))), $ss_err);
check('sources: another row for the same table, bad names, to and held_by together, neither: refused', count($ss_err) === 4);
$ss_loop = array('p' => array('row' => 'p', 'link' => array('column' => 'x', 'to' => 'q'), 'fields' => array()), 'q' => array('row' => 'q', 'link' => array('column' => 'x', 'to' => 'p'), 'fields' => array()));
check('sources: a loop, a link to an unknown table, the table of the module as a source: refused', labo_save_sources_order($ss_loop, 'main') === null && count(labo_save_sources_check($ss_loop, 'main')) === 1
	&& count(labo_save_sources_check(array('p' => array('row' => 'p', 'link' => array('column' => 'x', 'to' => 'nope'), 'fields' => array())), 'main')) === 1
	&& count(labo_save_sources_check(array('main' => array('row' => 'p', 'link' => array('column' => 'x', 'to' => 'main'), 'fields' => array())), 'main')) === 1);
$_POST = array('a' => '1', 'a2' => '2', 'plain' => 'p');
$ss_inputs = array(array('column_name' => 'a', 'input' => array('type' => 'text')), array('column_name' => 'a2', 'input' => array('type' => 'text')), array('column_name' => 'plain', 'input' => array('type' => 'text')));
check('sources: their values taken out of the inputs, the rest stays for the table of the module', labo_save_sources_take($ss_inputs, $ss) === array('b_t' => array('a' => '1', 'a_two' => '2'), 'c_t' => array(), 'h_t' => array())
	&& array_column($ss_inputs, 'column_name') === array('plain'));
$_POST = array();
check('save row: sources taken before the write, written in its transaction before the scope check; duplicates asked before an insert', strpos(file_get_contents($root . '/modules/inc/save_row.php'), 'labo_save_sources_write($db') < strpos(file_get_contents($root . '/modules/inc/save_row.php'), 'labo_row_in_scope($db, $generator, $written_id)')
	&& strpos(file_get_contents($root . '/modules/inc/save_row.php'), 'labo_duplicates_answer(') < strpos(file_get_contents($root . '/modules/inc/save_row.php'), 'beginTransaction'));
$_POST = array('labo_confirm_duplicates' => '1');
require_once $root . '/modules/inc/duplicates.php';
check('duplicates: confirmed by the user, no question', labo_duplicates_answer(null, 'person', array('lastname' => 'a')) === null);
$_POST = array();
$ov_js = file_get_contents($root . '/modules/js/script.js');
check('other views: a saved row sends only its changed fields, its values become the reference, the other views loaded again or noted',
	strpos($ov_js, 's = s.filter(i => labInputChanged(i, rowElement))') !== false && strpos($ov_js, 'labRowCommit(rowElement)') !== false
	&& strpos($ov_js, "getResponseHeader('X-Labo-Modules')") !== false && strpos(file_get_contents($root . '/js/labo_basis.js'), 'callback(req.responseText, req)') !== false
	&& strpos(file_get_contents($root . '/modules/inc/save_row.php'), "header('X-Labo-Modules: '") > strpos(file_get_contents($root . '/modules/inc/save_row.php'), '$db->commit()')
	&& strpos(file_get_contents($root . '/modules/js/field_opener.js'), 'if (!field.isConnected)') !== false
	&& count(array_filter(array('stale.text', 'stale.reload', 'stale.confirm', 'opener.field_gone'), function ($k) { return labo_t($k) === $k; })) === 0);
require_once $root . '/modules/inc/drafts.php';
$dr = array();
check('security save: drafts merged per module and row, a row without field ignored', labo_drafts_put($dr, json_encode(array(
	array('index' => '27', 'row' => '1', 'fields' => array('city' => 'Sion', 'roles' => array('sa', 'te'))),
	array('index' => '27', 'row' => 'new_row_ab12', 'fields' => array('lastname' => 'X')),
	array('index' => '28', 'row' => '3', 'fields' => array()))), 100) === true
	&& $dr['27']['1'] === array('fields' => array('city' => 'Sion', 'roles' => array('sa', 'te')), 'time' => 100) && !isset($dr['28']));
check('security save: bad keys, bad values, not json refused', labo_drafts_put($dr, '[{"index":"27; DROP","row":"1","fields":{"a":"b"}}]', 1) === 'ko-request_not_valid'
	&& labo_drafts_put($dr, '[{"index":"27","row":"1","fields":{"a":{"b":"c"}}}]', 1) === 'ko-request_not_valid'
	&& labo_drafts_put($dr, 'nope', 1) === 'ko-request_not_valid' && count($dr['27']) === 2);
$dr_many = array();
for ($i = 0; $i <= LABO_DRAFTS_MAX_ROWS; $i++) { $dr_many[] = array('index' => '1', 'row' => (string) $i, 'fields' => array('a' => 'b')); }
$dr_big = array();
check('security save: too many rows or too big refused', labo_drafts_put($dr_big, json_encode($dr_many), 1) === 'ko-draft_too_big'
	&& labo_drafts_put($dr_big, json_encode(array(array('index' => '1', 'row' => '1', 'fields' => array('a' => str_repeat('x', LABO_DRAFTS_MAX_BYTES))))), 1) === 'ko-draft_too_big');
check('security save: drafts of the modules asked, removed one by one', array_keys(labo_drafts_of($dr, '27,99,')) === array(27)
	&& (labo_draft_forget($dr, '27', '1') || true) && (labo_draft_forget($dr, 27, 'new_row_ab12') || true) && $dr === array());
check('security save: removed by a save and a delete, offered when a content is shown, prompt when leaving with rows not saved',
	strpos(file_get_contents($root . '/modules/inc/save_row.php'), "labo_draft_forget(\$_SESSION['labo_drafts'], \$_POST['index'], \$_POST['row_id'])") !== false
	&& strpos(file_get_contents($root . '/modules/inc/delete_row.php'), 'labo_draft_forget(') !== false
	&& strpos(file_get_contents($root . '/modules/js/script.js'), 'labDraftOffer(row || editor)') !== false
	&& strpos(file_get_contents($root . '/modules/js/drafts.js'), "addEventListener('beforeunload'") !== false
	&& strpos(file_get_contents($root . '/modules/inc/labo_scripts.php'), 'js/drafts.js') !== false
	&& count(array_filter(array('draft.found', 'draft.restore', 'draft.delete'), function ($k) { return labo_t($k) === $k; })) === 0);
check('delete choice: texts in every language', count(array_filter(array('duplicates.found', 'duplicates.save_anyway', 'delete_choice.question', 'delete_choice.delete', 'delete_choice.cascade', 'delete_choice.cancel', 'delete_choice.will_delete', 'delete_choice.kept', 'delete_choice.confirm', 'delete_choice.not_possible', 'cascade_not_possible'), function ($k) { return labo_t($k) === $k; })) === 0);
$_POST = array();

check('table header: the mouse wheel scrolls the table horizontally (not with Ctrl: zoom)', strpos(file_get_contents($root . '/modules/js/script.js'), "e.target.closest('headerrow')") !== false);
check('audit log tab: the lines read when the tab is opened', strpos(file_get_contents($root . '/modules/js/audit_view.js'), "#labo_audit_view:not([data-read])") !== false);

section('Field access (modules/inc/field_access.php, plugin confidential)');
check('field access: sources of the joined columns read from the display (table, row column, column)',
	labo_field_access_sources(array(array('column_name' => 'city', 'source' => array('table' => 'person', 'row' => 'person_id')), array('column_name' => 'x', 'source' => array('table' => 'bad;', 'row' => 'y'))))
	=== array('city' => array('table' => 'person', 'row' => 'person_id', 'column' => 'city')));
check('field access: key of a cell, of the module row or of the source row', labo_field_access_key('school_guardian', array('id' => 4, 'person_id' => 9), 'city', array('city' => array('table' => 'person', 'row' => 'person_id', 'column' => 'city'))) === 'person:9:city'
	&& labo_field_access_key('person', array('id' => 9), 'city', array()) === 'person:9:city' && labo_field_access_key('person', array('id' => 'new_row_1'), 'city', array()) === null);
$fa_html = createInput(array('column_name' => 'street_enc', 'field_key' => 'person:9:street_enc', 'input' => array('type' => 'text')), LABO_FIELD_RESTRICTED, 'person', 9, true);
check('field access: a hidden field shows "restricted", read only, no input sent back', strpos($fa_html, 'data-field-access="hidden"') !== false && strpos($fa_html, '<input') === false
	&& strpos($fa_html, html_entity_decode(labo_t('field_restricted'), ENT_QUOTES, 'UTF-8')) !== false && strpos($fa_html, 'data-field="person:9:street_enc"') !== false);
check('field access: reads masked (list, one row), writes kept out (save_row, save related)', strpos(file_get_contents($root . '/modules/inc/constructor_swap_functions.php'), 'labo_field_access_mask($db, $selector[\'table_name\'], array($row)') !== false
	&& strpos(file_get_contents($root . '/modules/inc/save_row.php'), 'labo_field_access_writable($db') !== false && strpos(file_get_contents($root . '/modules/inc/save_related.php'), 'labo_field_access_writable($db') !== false);
$cf_def = labo_plugin_definition('confidential', $root);
check('plugin confidential: valid, pass holders and restricted fields, page Confidential, folder closed to the web', $cf_def['errors'] === array() && isset($cf_def['tables']['confidential_holder'], $cf_def['tables']['confidential_field'])
	&& isset($cf_def['pages']['confidential']) && is_file($root . '/plugins/confidential/.htaccess') && strpos(file_get_contents($root . '/plugins/confidential/plugin_from_labo_swap.php'), 'labo_confidential_is_holder($db, $cf_me)') !== false);
check('school: the joined columns give their source (the address of a guardian is the field of the person)',
	labo_field_access_sources(json_decode($pe_def['rows']['school_student_guardians']['display'], true))['street_enc'] === array('table' => 'person', 'row' => 'person_id', 'column' => 'street_enc'));

section('Maintenance (maintenance/maintenance_tasks.php)');
require_once $root . '/maintenance/maintenance_tasks.php';
$mt_tasks = labo_maintenance_tasks();
check('maintenance: every task has its function and its script', count(array_filter($mt_tasks, function ($t) use ($root) {
	return !function_exists($t['run']) || !is_file($root . '/maintenance/' . explode(' ', $t['script'])[0]); })) === 0);
foreach ($mt_tasks as $mt_name => $mt_task) {
	$mt_script = explode(' ', $mt_task['script'])[0];
	if ($mt_script !== 'enc_key.php') {
		check('maintenance: ' . $mt_script . ' runs the task ' . $mt_name . ' (command line only)', strpos(file_get_contents($root . '/maintenance/' . $mt_script), "labo_maintenance_cli('" . $mt_name . "'") !== false
			&& strpos(file_get_contents($root . '/maintenance/' . $mt_script), "PHP_SAPI !== 'cli'") !== false);
	}
	check('maintenance: texts of ' . $mt_name, labo_t('maintenance.task.' . $mt_name) !== 'maintenance.task.' . $mt_name && labo_t('maintenance.task.' . $mt_name . '.help') !== 'maintenance.task.' . $mt_name . '.help');
}
check('maintenance: unknown task refused', labo_maintenance_run(null, 'rm_everything', false) === array('ok' => false, 'lines' => array('unknown task')));
$mt_key = getenv('LABO_ENC_KEY');
putenv('LABO_ENC_KEY');
check('maintenance: key check without key', labo_mt_enc_key_check()['ok'] === false);
putenv('LABO_ENC_KEY=' . base64_encode(str_repeat('k', 32)));
$mt_check = labo_mt_enc_key_check();
check('maintenance: key check with a key, the key never in the lines', $mt_check['ok'] === true && strpos(implode(' ', $mt_check['lines']), base64_encode(str_repeat('k', 32))) === false);
$mt_key === false ? putenv('LABO_ENC_KEY') : putenv('LABO_ENC_KEY=' . $mt_key);
labo_enc_key(true);
$mt_actions = file_get_contents($root . '/modules/inc/maintenance.php');
check('maintenance: actions for the real role sa, with the token of the page, written in the audit log', strpos($mt_actions, "in_array('sa', labo_session_user_roles(), true)") !== false
	&& strpos($mt_actions, "hash_equals(\$_SESSION['maintenance_token']") !== false && strpos($mt_actions, "labo_audit(\$db, 'maintenance'") !== false);
check('maintenance: generator line in the bottom section, sa', labo_maintenance_generator_line()['section'] === LABO_MENU_BOTTOM && labo_maintenance_generator_line()['user_type'] === 'sa'
	&& labo_page_file('maintenance') !== null);

section('Modules and rights (modules/inc/modules_matrix_functions.php)');
require_once $root . '/modules/inc/modules_matrix_functions.php';
check('matrix: generator line in the bottom section, sa, its page file', labo_matrix_generator_line()['section'] === LABO_MENU_BOTTOM && labo_matrix_generator_line()['user_type'] === 'sa'
	&& labo_page_file('modules_matrix') !== null && LABO_MATRIX_PAGE['tab_order'] >= LABO_MENU_BOTTOM);
check('matrix: rights of a missing row are all off', labo_matrix_rights_of(null) === array('can_view' => 0, 'can_edit' => 0, 'can_add' => 0, 'can_delete' => 0));
$mx_actions = file_get_contents($root . '/modules/inc/modules_matrix.php');
check('matrix: actions for the real role sa, with the token of the page', strpos($mx_actions, "in_array('sa', labo_session_user_roles(), true)") !== false
	&& strpos($mx_actions, "hash_equals(\$_SESSION['matrix_token']") !== false);
check('matrix: changes written in the audit log', substr_count(file_get_contents($root . '/modules/inc/modules_matrix_functions.php'), '!labo_audit($db') === 2);

section('Texts per language in display and display_on_db');
$dl_lang = $_SESSION['lang'] ?? null;
$_SESSION['lang'] = 'fr';
$dl_title = '{"en":"Level","fr":"Niveau","de":"Stufe"}';
check('display text: plain value unchanged', labo_display_text('Anna <b>x</b>') === 'Anna <b>x</b>' && labo_display_text(null) === '');
check('display text: text of the page language, the others for the switcher', strpos(labo_display_text($dl_title), '>Niveau</span>') !== false
	&& strpos(labo_display_text($dl_title), 'data-lang-text=') !== false && strpos(labo_display_text($dl_title), 'Stufe') !== false);
$dl_html = createInput(array('column_name' => 'title', 'input' => array('type' => 'display')), '{"en":"Level","fr":"Modèle"}', 'roles', 1, true);
check('display: a lang_text column shows the text of the page language, not the JSON', strpos($dl_html, '>Modèle</span>') !== false && strpos($dl_html, '>{') === false);
$dl_html = createInput(array('column_name' => 'title', 'label' => 'Title', 'input' => array('type' => 'display')), '{"en":"Level","fr":"Modèle"}', 'roles', 1, true);
check('display with a label (value encoded): accents kept as entities, shown right', strpos($dl_html, '>Mod&egrave;le</span>') !== false);
class DlStatement { public $row; function execute ($v = array()) { return true; } function fetch ($m = null) { return $this->row; } function closeCursor () { return true; } }
class DlDb { public $row; function prepare ($sql) { $s = new DlStatement(); $s->row = $this->row; return $s; } }
$dl_db = $db ?? null;
$db = new DlDb();
$db->row = array('id' => 4, 'title' => $dl_title, 'code' => 'L4', 'note_enc' => null);
$dl_format = array('column_name' => 'level_id', 'input' => array('type' => 'display_on_db', 'content_table' => 'levels', 'content_on_field' => 'id', 'content_display' => array('code', '_space', 'title', '_ - ', 'missing')));
$dl_html = createInput($dl_format, '4', 'pupils', 1, true);
check('display_on_db: title in the page language, plain columns and separators kept, missing column skipped', strpos($dl_html, 'L4 <span') !== false && strpos($dl_html, '>Niveau</span> - </div>') !== false);
$_SESSION['lang'] = 'de';
check('display_on_db: other language of the page', strpos(createInput($dl_format, '4', 'pupils', 1, true), '>Stufe</span>') !== false);
$db->row = false;
check('display_on_db: no line found, nothing shown', strpos(createInput($dl_format, '9', 'pupils', 1, true), 'on_db" ></div>') !== false);
$db = $dl_db;
$_SESSION['lang'] = $dl_lang;

section('Movable splashes (modules/js/splash_move.js)');
$sm_js = file_get_contents($root . '/modules/js/splash_move.js');
$sm_scripts = file_get_contents($root . '/modules/inc/labo_scripts.php');
check('splashes: loaded after labo_events.js', strpos($sm_scripts, 'js/splash_move.js') > strpos($sm_scripts, 'js/labo_events.js'));
check('splashes: moved by the title bar of the module splash and of the field splash, not from their tools',
	strpos($sm_js, '.module_splash_head, .lab_opener_head') !== false && strpos($sm_js, 'e.target.closest(labSplashMove.tools)') !== false);
$sm_css = file_get_contents($root . '/modules/css/main.css');
check('splashes: moved => no background, the page around can be used, the box still can', strpos($sm_css, 'modulesplash.splash_moved, .lab_opener_splash.splash_moved { pointer-events: none; }') !== false
	&& strpos($sm_css, '.splash_moved .module_splash_bg, .lab_opener_splash.splash_moved .lab_opener_bg { display: none; }') !== false
	&& strpos($sm_css, '.lab_opener_splash.splash_moved .lab_opener_box { pointer-events: auto;') !== false);

section('Columns and rows per role (modules/inc/constructor_swap_functions.php)');
$pr_session = $_SESSION ?? null;
$_SESSION['roles'] = array('en', 'max_level' => 50);
$see_as = null;
$pr_display = array('1' => array('column_name' => 'name'), '2' => array('column_name' => 'salary', 'roles' => array('di', 'rh')),
	'3' => array('column_name' => 'note', 'roles' => array()), '4' => array('column_name' => 'class', 'roles' => 'en, di'));
check('roles: logged-in user roles without max_level', labo_view_roles() === array('en'));
check('roles: a column for other roles is removed, keys kept; no or empty roles: everybody; "a, b" accepted',
	array_keys(labo_display_for_roles($pr_display)) === array(1, 3, 4));
check('roles: a column for one of the roles is kept', array_keys(labo_display_for_roles($pr_display, array('rh'))) === array(1, 2, 3));
check('roles: sa sees every column', count(labo_display_for_roles($pr_display, array('sa'))) === 4);
$pr_json = json_encode($pr_display);
check('roles: JSON in, JSON out; nothing removed => the same text', json_decode(labo_display_for_roles($pr_json), true) === labo_display_for_roles($pr_display)
	&& labo_display_for_roles($pr_json, array('sa')) === $pr_json && labo_display_for_roles('') === '' && labo_display_for_roles(null) === null);
$_SESSION['roles'] = array('sa', 'max_level' => 100);
$see_as = array('id' => 9, 'name' => 'A', 'lastname' => 'B', 'username' => 'c', 'roles' => 'en,me');
check('roles: "see as" uses the roles of the user previewed (sa previewing a teacher loses the column)', labo_view_roles() === array('en', 'me')
	&& !isset(labo_display_for_roles($pr_display)['2']));
check('roles: ROLE=> gives 1 or 0 with the roles of the preview, other values unchanged',
	stringToSession(array('is_en' => 'ROLE=>en', 'is_di' => 'ROLE=>di', 'x' => 'plain')) === array('is_en' => 1, 'is_di' => 0, 'x' => 'plain'));
$pr_gen = array('table_name' => 'children', 'request_where' => '(:is_di = 1 OR tb.class_id = 3)', 'request_values' => json_encode(array('is_di' => 'ROLE=>sa')));
check('roles: the write scope uses the roles of the logged-in user, not of the preview', labo_row_scope_query($pr_gen, 1)['values']['is_di'] === 1);
$see_as = null;
$_SESSION = $pr_session;
$pr_src = file_get_contents($root . '/modules/inc/constructor_swap_functions.php');
check('roles: defineContent, defineRow, defineEmptyRow read the display of the roles', substr_count($pr_src, 'labo_selector_for_roles($d_selector->fetch(PDO::FETCH_ASSOC))') === 3);
check('roles: save_row writes only the columns of the roles', strpos(file_get_contents($root . '/modules/inc/save_row.php'), '$inputs = labo_display_for_roles($inputs);') !== false);
check('roles: "see as" reads the roles of the user previewed', strpos(file_get_contents($root . '/modules/inc/get_content.php'), 'SELECT id, name, lastname, username, roles FROM users') !== false);
check('roles: field in the visual editor of the display', strpos(file_get_contents($root . '/modules/js/generator-display-editor.js'), "entry.roles = [...new Set(roles)]") !== false);

section('Logs (modules/inc/logs_functions.php)');
require_once $root . '/modules/inc/logs_functions.php';
$lg_root = sys_get_temp_dir() . '/labo_logs_test_' . getmypid();
@mkdir($lg_root . '/logs', 0777, true);
$lg_lines = array();
for ($i = 1; $i <= 3000; $i++) {
	$lg_lines[] = json_encode(array('time' => '2026-12-04T10:00:00+00:00', 'request_id' => 'r' . $i, 'message' => 'Event ' . $i, 'context' => array('n' => $i, 'who' => $i % 100 === 0 ? 'Zoé' : 'x')));
}
$lg_lines[] = 'PHP Warning: not json';
file_put_contents($lg_root . '/logs/database.log', implode("\n", $lg_lines) . "\n");
file_put_contents($lg_root . '/logs/notes.txt', 'x');
file_put_contents($lg_root . '/logs/Bad Name.log', 'x');
check('logs: only the *.log of the logger names are listed', array_keys(labo_logs_files($lg_root)) === array('database'));
check('logs: a path or another name is refused', labo_logs_path('../core/logger', $lg_root) === null && labo_logs_path('notes', $lg_root) === null
	&& labo_logs_path('database', $lg_root) === $lg_root . '/logs/database.log');
$lg_r = labo_logs_read($lg_root . '/logs/database.log', 100);
check('logs: newest line first, a line that is not JSON shown raw', count($lg_r['lines']) === 100 && $lg_r['lines'][0] === array('raw' => 'PHP Warning: not json')
	&& $lg_r['lines'][1]['message'] === 'Event 3000' && $lg_r['lines'][1]['context']['n'] === 3000 && $lg_r['lines'][99]['message'] === 'Event 2902');
$lg_r = labo_logs_read($lg_root . '/logs/database.log', 2000, 'zoé');
check('logs: text filter, case ignored, across the chunks read; whole file read => not truncated', count($lg_r['lines']) === 30
	&& $lg_r['lines'][0]['request_id'] === 'r3000' && $lg_r['lines'][29]['request_id'] === 'r100' && $lg_r['truncated'] === false);
check('logs: the limit is capped', count(labo_logs_read($lg_root . '/logs/database.log', 999999)['lines']) === 2000);
array_map('unlink', glob($lg_root . '/logs/*'));
rmdir($lg_root . '/logs');
rmdir($lg_root);
$lg_line = labo_logs_generator_line();
check('logs: module without table for sa, bottom of the menu, icon there', $lg_line['file_include'] === 'logs' && $lg_line['user_type'] === 'sa' && $lg_line['table_name'] === ''
	&& is_file($root . '/modules/icons/logs.svg') && labo_page_file('logs', $root) !== null);
check('logs: page and action check the real role sa and the token, the read is audited',
	strpos(file_get_contents($root . '/modules/generator_table_actions/page_logs.php'), "in_array('sa', labo_session_user_roles(), true)") !== false
	&& strpos($lg_act = file_get_contents($root . '/modules/inc/logs.php'), "hash_equals(\$_SESSION['maintenance_token'], \$_POST['token'])") !== false
	&& strpos($lg_act, "labo_audit(\$db, 'maintenance'") !== false && strpos(file_get_contents($root . '/modules/labo_actions.php'), "include 'inc/logs.php'") !== false);
check('logs: the script writes text only', strpos(file_get_contents($root . '/modules/js/logs.js'), 'innerHTML') === false);

section('Short name of a role, editable_on_new, pattern');
$rd_setup = json_decode(labo_first_setup_generator_lines('page_with_modules')[1]['display'], true);
check('roles display: short name given on a new row, required, a-z 0-9 _', $rd_setup['2']['input']['editable_on_new'] === true
	&& $rd_setup['2']['input']['attributes']['pattern'] === '[a-z][a-z0-9_]{0,19}' && isset($rd_setup['2']['input']['attributes']['disabled']));
$rd_src = file_get_contents($root . '/modules/inc/save_row.php');
check('save_row: editable_on_new only on an insert; pattern checked on the server', strpos($rd_src, "if (!\$update && isset(\$i['input']) && is_array(\$i['input']) && !empty(\$i['input']['editable_on_new']))") !== false
	&& strpos($rd_src, "exit('ko-invalid_value');") !== false);
check('new row: editable_on_new opens the disabled field', strpos(file_get_contents($root . '/modules/inc/constructor_swap_functions.php'), "if (!empty(\$format_value['input']['editable_on_new'])) {") !== false);
check('maintenance: tasks for the logs module and the roles display, with their scripts', isset(labo_maintenance_tasks()['upgrade_logs_module'], labo_maintenance_tasks()['upgrade_roles_display'])
	&& is_file($root . '/maintenance/upgrade_logs_module.php') && is_file($root . '/maintenance/upgrade_roles_display.php'));

section('Content history (inc/history_functions.php)');
require_once $root . '/inc/history_functions.php';
$hi_key = getenv('LABO_ENC_KEY');
putenv('LABO_ENC_KEY=' . base64_encode(random_bytes(32)));
labo_enc_key(true);
$hi_c1 = labo_encrypt('2010-02-01', 'birth_date_enc');
$hi_c2 = labo_encrypt('2010-02-01', 'birth_date_enc');
$hi_c3 = labo_encrypt('2011-03-04', 'birth_date_enc');
$hi_before = array('id' => 5, 'modification_date' => '2026-01-01', 'lastname' => 'Muster', 'city' => null, 'birth_date_enc' => $hi_c1, 'password' => 'h1', 'n' => 3);
$hi_after = array('id' => 5, 'modification_date' => '2026-12-04', 'lastname' => 'Meier', 'city' => '', 'birth_date_enc' => $hi_c2, 'password' => 'h2', 'n' => '3');
$hi_ch = labo_history_changes($hi_before, $hi_after);
check('history: only the columns changed (id, creation_date, modification_date skipped; 3 = "3"; null => "" is a change)', array_keys($hi_ch) === array('lastname', 'city', 'password')
	&& $hi_ch['lastname'] === array('old' => 'Muster', 'new' => 'Meier') && $hi_ch['city'] === array('old' => null, 'new' => ''));
check('history: an encrypted value saved again (new cipher, same value) is not a change', !isset($hi_ch['birth_date_enc']));
check('history: password, secret, token: "changed" without the values', $hi_ch['password'] === array('old' => null, 'new' => null, 'hidden' => true)
	&& labo_history_changes(array('api_token' => 'a'), array('api_token' => 'b'))['api_token']['hidden'] === true);
$hi_ch = labo_history_changes(array('birth_date_enc' => $hi_c1), array('birth_date_enc' => $hi_c3));
check('history: an encrypted value changed is kept as cipher, never in clear', $hi_ch['birth_date_enc']['old'] === $hi_c1 && $hi_ch['birth_date_enc']['new'] === $hi_c3
	&& strpos(json_encode($hi_ch), '2011-03-04') === false);
check('history: insert (no row before) and hard delete (no row after) keep the whole row', array_keys(labo_history_changes(null, array('id' => 1, 'a' => 'x', 'b' => null))) === array('a')
	&& labo_history_changes(array('a' => 'x', 'b' => 'y'), null) === array('a' => array('old' => 'x', 'new' => null), 'b' => array('old' => 'y', 'new' => null)));
putenv($hi_key === false ? 'LABO_ENC_KEY' : 'LABO_ENC_KEY=' . $hi_key);
labo_enc_key(true);
$hi_sql = labo_history_table_sql();
check('history: table with the row, the actor and the changes', strpos($hi_sql, 'changes MEDIUMTEXT NOT NULL') !== false && strpos($hi_sql, 'KEY table_row (table_name, row_id)') !== false);
$hi_save = file_get_contents($root . '/modules/inc/save_row.php');
check('history: save_row writes it in the transaction, with the audit line', strpos($hi_save, '$history_before = $update ? labo_history_snapshot(') !== false
	&& strpos($hi_save, '|| !labo_history_record($db, $update ? \'update\' : \'insert\'') !== false);
check('history: delete and restore (labo_audit_write), modules matrix', strpos(file_get_contents($root . '/inc/audit_functions.php'), 'labo_history_record($db, $action, $context[\'table\']') !== false
	&& substr_count(file_get_contents($root . '/modules/inc/modules_matrix_functions.php'), 'labo_history_record(') === 2);
check('history: purge task asks the days (30 at least), with a dry run', labo_maintenance_tasks()['history_purge']['input'] === 'days' && labo_maintenance_tasks()['history_purge']['dry_run'] === true
	&& labo_mt_history_purge(new FakeDb(), true, '10')['ok'] === false);

section('Audit log tab (modules/inc/audit_view_functions.php)');
require_once $root . '/modules/inc/audit_view_functions.php';
$av_f = labo_audit_view_filters(array('action' => 'update', 'table' => 'person', 'row_id' => ' 12 ', 'user' => '3', 'from' => '2026-12-01', 'to' => 'x', 'limit' => '500'));
check('audit tab: filters checked', $av_f === array('action' => 'update', 'table' => 'person', 'row_id' => '12', 'user' => 3, 'from' => '2026-12-01', 'to' => '', 'limit' => 500));
$av_f = labo_audit_view_filters(array('action' => 'drop', 'table' => 'a b;', 'user' => '1 OR 1', 'limit' => '99999'));
check('audit tab: an unknown action, a bad table or user, a big limit are refused', $av_f['action'] === '' && $av_f['table'] === '' && $av_f['user'] === 0 && $av_f['limit'] === 100);
$av_line = labo_audit_view_generator_line();
check('audit tab: module without table for sa, icon there', $av_line['file_include'] === 'audit_view' && $av_line['user_type'] === 'sa' && is_file($root . '/modules/icons/audit_view.svg') && labo_page_file('audit_view', $root) !== null);
$av_act = file_get_contents($root . '/modules/inc/audit_view.php');
check('audit tab: real role sa and token checked; a view of a history is audited', strpos($av_act, "in_array('sa', labo_session_user_roles(), true)") !== false
	&& strpos($av_act, "hash_equals(\$_SESSION['maintenance_token'], \$_POST['token'])") !== false && strpos($av_act, "labo_audit(\$db, 'view_row'") !== false);
check('audit tab: the script writes text only', strpos(file_get_contents($root . '/modules/js/audit_view.js'), 'innerHTML') === false);

section('Time zone (core/timezone.php)');
check('time zone: Europe/Zurich by default, set before any date', labo_timezone_name() === (getenv('LABO_TIMEZONE') ?: 'Europe/Zurich') && date_default_timezone_get() === labo_timezone_name());
check('time zone: an unknown LABO_TIMEZONE gives the default', (function () { $old = getenv('LABO_TIMEZONE'); putenv('LABO_TIMEZONE=Bad/Zone'); $r = labo_timezone_name(); putenv($old === false ? 'LABO_TIMEZONE' : 'LABO_TIMEZONE=' . $old); return $r; })() === 'Europe/Zurich');
check('time zone: loaded by the logger and basis_functions; the db connection gets its offset', strpos(file_get_contents($root . '/core/logger.php'), "require_once __DIR__ . '/timezone.php';") !== false
	&& strpos(file_get_contents($root . '/inc/basis_functions.php'), "core/timezone.php") !== false
	&& strpos(file_get_contents($root . '/core/connect_db.php'), "SET time_zone = :tz") !== false && preg_match('/^[+-]\d\d:\d\d$/', labo_db_time_zone()) === 1);

section('Fields of the display that are not columns of the table');
$nc_save = file_get_contents($root . '/modules/inc/save_row.php');
check('save_row: writes only the columns of the table, logs the others', strpos($nc_save, '$not_columns = array_values(array_diff(array_keys($db_values), $table_columns));') !== false
	&& strpos($nc_save, "'Fields of the display that are not columns of the table: not written.'") !== false);
check('row shown: a missing column gives an empty field, no warning', strpos(file_get_contents($root . '/modules/inc/constructor_swap_functions.php'), "array_key_exists(\$format_value['column_name'], \$row) ? \$row[\$format_value['column_name']] : null") !== false);

section('Date of the content');
$vd_saved = isset($_SESSION['labo_view_date']) ? $_SESSION['labo_view_date'] : null;
unset($_SESSION['labo_view_date']);
check('view date: today by default, not read only', labo_view_date() === date('Y-m-d') && !labo_view_date_read_only());
check('view date: only a real date (Y-m-d, 1900-2199)', labo_view_date_valid('2027-02-28') && !labo_view_date_valid('2027-02-30') && !labo_view_date_valid('27-02-28')
	&& !labo_view_date_valid('1899-12-31') && !labo_view_date_valid(array()) && !labo_view_date_valid('2027-02-28 '));
$_SESSION['labo_view_date'] = date('Y-m-d', strtotime('-1 year'));
check('view date: a past date is read only', labo_view_date() === $_SESSION['labo_view_date'] && labo_view_date_read_only());
$_SESSION['labo_view_date'] = date('Y-m-d', strtotime('+6 months'));
check('view date: a future date can be edited', !labo_view_date_read_only());
$_SESSION['labo_view_date'] = 'bad';
check('view date: a bad value in the session gives today', labo_view_date() === date('Y-m-d'));
unset($_SESSION['labo_view_date']);
if ($vd_saved !== null) { $_SESSION['labo_view_date'] = $vd_saved; }
$vd_csf = file_get_contents($root . '/modules/inc/constructor_swap_functions.php');
check('view date: "VIEW_DATE=>" request value, past date without edit / add / delete', strpos($vd_csf, "\$v === 'VIEW_DATE=>'") !== false
	&& substr_count($vd_csf, 'if (labo_view_date_read_only()) {') === 3);
check('view date: writes refused on a past date (actions and audit)', strpos(file_get_contents($root . '/modules/labo_actions.php'), "exit('ko-view_date.refused');") !== false
	&& strpos(file_get_contents($root . '/inc/audit_functions.php'), "labo_view_date_read_only()") !== false);
$vd_def = labo_plugin_definition('school', $root);
check('view date: the school modules with dates follow it', count(array_filter($vd_def['rows'], function ($r) { return strpos((string) $r['request_values'], 'VIEW_DATE=>') !== false; })) === 13
	&& strpos($vd_def['rows']['school_child']['request_where'], '(:va = 1 OR :vd BETWEEN') === 0
	&& json_decode($vd_def['rows']['school_child']['request_values'], true) === array('va' => 'VIEW_DATE_ALL=>', 'vd' => 'VIEW_DATE=>'));
$GLOBALS['labo_view_date_all'] = false;
$vd_read = stringToSession(array('va' => 'VIEW_DATE_ALL=>', 'vd' => 'VIEW_DATE=>'));
$GLOBALS['labo_view_date_all'] = true;
$vd_write = stringToSession(array('va' => 'VIEW_DATE_ALL=>'));
$GLOBALS['labo_view_date_all'] = false;
check('view date: "VIEW_DATE_ALL=>" 0 to read, 1 in the check of a write (a row of another date can be saved)', $vd_read === array('va' => 0, 'vd' => date('Y-m-d')) && $vd_write === array('va' => 1)
	&& strpos(file_get_contents($root . '/modules/inc/row_scope.php'), "\$GLOBALS['labo_view_date_all'] = \$write && !labo_view_date_read_only();") !== false
	&& strpos(file_get_contents($root . '/modules/inc/save_row.php'), "labo_row_in_scope(\$db, \$generator, \$written_id, true)") !== false
	&& strpos(file_get_contents($root . '/modules/inc/save_row.php'), "header('X-Labo-Other-Date: 1');") !== false);

// ---------------------------------------------------------------------------
echo "\n$labo_tests_count tests, $labo_tests_failed failed\n";
exit($labo_tests_failed === 0 ? 0 : 1);
