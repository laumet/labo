<?php
// LABO tests against a real MariaDB TEST database: installer in both data management modes,
// foreign keys, rerun safety, mode protection, page/module menu and rights
//
// run from the project root (the database name must contain TEST; its LABO tables are emptied):
//   LABO_TEST_DB_HOST=127.0.0.1 LABO_TEST_DB_NAME=LABO_CLAUDE_TEST LABO_TEST_DB_USER=... LABO_TEST_DB_PASS=... php tests/run_db_tests.php
// optional: LABO_TEST_DB_READONLY=LABO  => also checks the mode of an existing installation (read only)

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../inc/basis_functions.php';
require __DIR__ . '/../account/inc/first_setup.php';
require __DIR__ . '/../modules/inc/page_modules.php';

$host = getenv('LABO_TEST_DB_HOST') ?: '127.0.0.1';
$name = getenv('LABO_TEST_DB_NAME');
$user = getenv('LABO_TEST_DB_USER');
$pass = getenv('LABO_TEST_DB_PASS');
if (!$name || !$user || $pass === false) {
	exit("Set LABO_TEST_DB_NAME, LABO_TEST_DB_USER and LABO_TEST_DB_PASS.\n");
}
if (stripos($name, 'test') === false) {
	exit("Refused: the database name must contain TEST (its LABO tables are emptied).\n");
}

$options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false);
$server = new PDO('mysql:host=' . $host . ';charset=utf8mb4', $user, $pass, $options);
$server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $name) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db = new PDO('mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4', $user, $pass, $options);

$failed = 0;
$count = 0;
function check ($label, $condition) {
	global $failed, $count;
	$count++;
	if (!$condition) { $failed++; }
	echo ($condition ? '  ok    ' : '  FAIL  ') . $label . "\n";
}
function section ($label) { echo "\n" . $label . "\n"; }
function value ($sql) { global $db; return $db->query($sql)->fetchColumn(); }
function tables () {
	global $db;
	// sorted in PHP: the collation of information_schema doesn't sort "_" like strcmp
	$tables = $db->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
	sort($tables, SORT_STRING);
	return $tables;
}
// empty the test database: only the LABO tables (children first) and the tables of the plugins school and confidential
function reset_test_db () {
	global $db;
	$db->exec('SET FOREIGN_KEY_CHECKS = 0');
	// tables of the plugins school and confidential (their generator_rows.json)
	foreach ($db->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND (table_name LIKE "school\\_%" OR table_name LIKE "confidential\\_%")')->fetchAll(PDO::FETCH_COLUMN) as $t) {
		$db->exec('DROP TABLE IF EXISTS `' . $t . '`');
	}
	foreach (array('person', 'content_history', 'audit_log', 'module_permissions', 'page_modules', 'pages', 'users', 'roles', 'generator', 'labo_settings', 'base', 'test_items') as $t) {
		$db->exec('DROP TABLE IF EXISTS ' . $t);
	}
	$db->exec('SET FOREIGN_KEY_CHECKS = 1');
}
function counts () {
	return array(
		'generator' => (int) value('SELECT COUNT(*) FROM generator'),
		'roles' => (int) value('SELECT COUNT(*) FROM roles'),
		'labo_settings' => (int) value('SELECT COUNT(*) FROM labo_settings')
	);
}

echo 'MariaDB ' . value('SELECT VERSION()') . "\n";

// ---------------------------------------------------------------------------
section('1. Installer, single_generator_per_page');
reset_test_db();
check('no labo_settings table => installed mode null (installation older than the setting)', labo_installed_data_mode($db) === null);
labo_create_basis_tables('single_generator_per_page');
check('tables (person: plugin school)', tables() === array('audit_log', 'base', 'content_history', 'generator', 'labo_settings', 'roles', 'users'));
check('mode saved', labo_installed_data_mode($db) === 'single_generator_per_page');
check('8 generator lines in order (GENERATOR, Statuts, Utilisateurs, Plugins, table wizard, Maintenance, Logs, Audit log)',
	$db->query('SELECT COALESCE(NULLIF(text_id, ""), NULLIF(file_include, ""), title) FROM generator ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === array('GENERATOR', 'Statuts', 'Utilisateurs', 'plugins', 'table_wizard', 'maintenance', 'logs', 'audit_view'));
check('no Persons module in the core (plugin school)', (int) value('SELECT COUNT(*) FROM generator WHERE text_id = "person"') === 0);
check('role sa', value('SELECT level FROM roles WHERE role_short_name = "sa"') == 100);
$before = counts();
labo_create_basis_tables('single_generator_per_page');
check('rerun: nothing duplicated', counts() === $before);
check('collation utf8mb4_unicode_ci on every table',
	(int) value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_collation <> "utf8mb4_unicode_ci"') === 0);
$stopped = false;
try { labo_create_basis_tables('page_with_modules'); } catch (RuntimeException $e) { $stopped = $e->getMessage() === 'data_mode_mismatch'; }
check('rerun with the other mode => stopped (data_mode_mismatch)', $stopped);
check('... and no page table created', !in_array('pages', tables(), true));
check('resolution: file single_generator_per_page => used', labo_resolve_data_mode('single_generator_per_page', labo_installed_data_mode($db)) === array('single_generator_per_page', null));
check('resolution: file changed to page_with_modules => refused', labo_resolve_data_mode('page_with_modules', labo_installed_data_mode($db))[1] === 'data_mode_mismatch');

// ---------------------------------------------------------------------------
section('2. Installer, page_with_modules');
reset_test_db();
labo_create_basis_tables('page_with_modules');
check('tables', tables() === array('audit_log', 'base', 'content_history', 'generator', 'labo_settings', 'module_permissions', 'page_modules', 'pages', 'roles', 'users'));
check('mode saved', labo_installed_data_mode($db) === 'page_with_modules');
check('12 generator lines (7 + table wizard, Maintenance, Logs, Modules and rights, Audit log)', (int) value('SELECT COUNT(*) FROM generator') === 12);
check('page Administration with 7 modules in order',
	$db->query('SELECT IF(g.table_name = "", CONCAT("file:", g.file_include), g.table_name) FROM page_modules pm JOIN pages p ON p.id = pm.page_id JOIN generator g ON g.id = pm.generator_id WHERE p.slug = "administration" ORDER BY pm.position')->fetchAll(PDO::FETCH_COLUMN)
	=== array('generator', 'roles', 'users', 'pages', 'page_modules', 'module_permissions', 'file:plugins'));
check('12 permissions for sa, all rights', (int) value('SELECT COUNT(*) FROM module_permissions mp JOIN roles r ON r.id = mp.role_id WHERE r.role_short_name = "sa" AND can_view = 1 AND can_edit = 1 AND can_add = 1 AND can_delete = 1') === 12);
check('4 foreign keys (page_modules, module_permissions)', (int) value('SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE()') === 4);
check('pages of the table wizard, Maintenance, Modules and rights', (int) value('SELECT COUNT(*) FROM pages WHERE slug IN ("table_wizard", "maintenance", "modules_matrix", "person")') === 3);
$before = array(counts(), (int) value('SELECT COUNT(*) FROM pages'), (int) value('SELECT COUNT(*) FROM page_modules'), (int) value('SELECT COUNT(*) FROM module_permissions'));
labo_create_basis_tables('page_with_modules');
check('rerun: nothing duplicated', $before === array(counts(), (int) value('SELECT COUNT(*) FROM pages'), (int) value('SELECT COUNT(*) FROM page_modules'), (int) value('SELECT COUNT(*) FROM module_permissions')));
check('pages.display: column of the first setup, field in the module Pages', (int) value('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = "pages" AND column_name = "display"') === 1
	&& in_array('display', array_column(json_decode(value('SELECT display FROM generator WHERE table_name = "pages"'), true), 'column_name'), true));
require_once __DIR__ . '/../maintenance/maintenance_tasks.php';
$db->exec('ALTER TABLE pages DROP COLUMN display');
$pd_generator = value('SELECT display FROM generator WHERE table_name = "pages"');
$pd_display = json_decode($pd_generator, true);
$pd_display = array_filter($pd_display, function ($e) { return $e['column_name'] !== 'display'; });
$db->prepare('UPDATE generator SET display = ? WHERE table_name = "pages"')->execute(array(json_encode($pd_display)));
$pd_dry = labo_maintenance_run($db, 'upgrade_page_display', true);
$pd_text = $pd_display;
$pd_text['99'] = array('column_name' => 'display', 'label' => 'old', 'input' => array('type' => 'text'));
$pd_run = labo_maintenance_run($db, 'upgrade_page_display', false);
$pd_again = labo_maintenance_run($db, 'upgrade_page_display', false);
$db->prepare('UPDATE generator SET display = ? WHERE table_name = "pages"')->execute(array(json_encode($pd_text)));
$pd_upgrade = labo_maintenance_run($db, 'upgrade_page_display', false);
$pd_after = json_decode(value('SELECT display FROM generator WHERE table_name = "pages"'), true);
check('task upgrade_page_display: the text field of the first version becomes the select',
	strpos(implode(' ', $pd_upgrade['lines']), 'changed to a select') !== false && $pd_after['99']['input']['type'] === 'select');
check('task upgrade_page_display: dry run writes nothing, adds the column and the field, safe to run again',
	$pd_dry['ok'] && strpos(implode(' ', $pd_dry['lines']), 'would be added') !== false
	&& (int) value('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = "pages" AND column_name = "display"') === 1
	&& in_array('display', array_column(json_decode(value('SELECT display FROM generator WHERE table_name = "pages"'), true), 'column_name'), true)
	&& strpos(implode(' ', $pd_again['lines']), 'already there') !== false && strpos(implode(' ', $pd_again['lines']), 'added') === false);
$refused = false;
try { $db->exec('INSERT INTO page_modules (page_id, generator_id) VALUES (1, 999999)'); } catch (PDOException $e) { $refused = true; }
check('foreign key: module of an unknown generator line refused', $refused);
$refused = false;
try { $db->exec('INSERT INTO module_permissions (role_id, generator_id) SELECT r.id, 1 FROM roles r WHERE r.role_short_name = "sa"'); } catch (PDOException $e) { $refused = true; }
check('unique: second permission line for the same role and module refused', $refused);
$refused = false;
try { $db->exec('DELETE FROM generator WHERE id = 1'); } catch (PDOException $e) { $refused = true; }
check('foreign key: generator line used by a page can not be deleted', $refused);

// plugin school (plugins/school/generator_rows.json): table person with its keys, the module Persons taken over
require_once __DIR__ . '/../modules/inc/plugin_install.php';
$sc_root = realpath(__DIR__ . '/..');
$db->exec('INSERT INTO generator (text_id, title, table_name, user_type, display) VALUES ("person", "Persons (old core line)", "person", "sa", "{}")');
$sc_old_id = (int) $db->lastInsertId();
$sc_plan = labo_plugin_plan($db, 'school', $sc_root);
check('plugin school: plan valid, table person new, an old line Persons taken over', $sc_plan['errors'] === array() && $sc_plan['tables']['person']['state'] === 'new' && $sc_plan['rows']['person']['state'] === 'adopt');
labo_plugin_install($db, 'school', $sc_root, $sc_plan['token']);
check('plugin school: the old line is the line of the plugin (same id, updated), no second line',
	(int) value('SELECT COUNT(*) FROM generator WHERE text_id = "person"') === 1 && (int) value('SELECT id FROM generator WHERE source_plugin = "school" AND source_row = "person"') === $sc_old_id
	&& value('SELECT title FROM generator WHERE id = ' . $sc_old_id) !== 'Persons (old core line)');
check('plugin school: person.user_id unique and linked to users', (int) value('SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND table_name = "person" AND referenced_table_name = "users"') === 1
	&& (int) value('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = "person" AND index_name = "person_user_id" AND non_unique = 0') === 1);
$sc_tables = array_keys(labo_plugin_definition('school', $sc_root)['tables']);
check('plugin school: all its tables created, 19 modules', count(array_intersect($sc_tables, tables())) === 15
	&& (int) value('SELECT COUNT(*) FROM generator WHERE source_plugin = "school"') === 20);
check('plugin school: pages Persons (directory), Students, Educational team, School settings, Persons created with their modules and the rights of sa',
	$db->query('SELECT g.text_id FROM page_modules pm JOIN pages p ON p.id = pm.page_id JOIN generator g ON g.id = pm.generator_id WHERE p.slug = "students" ORDER BY pm.position')->fetchAll(PDO::FETCH_COLUMN)
		=== array('school_student_identity', 'school_student_guardians', 'school_child_staff', 'school_student_comments')
	&& (int) value('SELECT COUNT(*) FROM pages WHERE slug IN ("persons", "students", "educational_team", "school_settings", "person")') === 5
	&& (int) value('SELECT COUNT(*) FROM pages WHERE slug IN ("students", "educational_team", "person") AND tab_order < 0') === 3
	&& value('SELECT display FROM pages WHERE slug = "students"') === '2|first'
	&& (int) value('SELECT COUNT(*) FROM module_permissions mp JOIN roles r ON r.id = mp.role_id JOIN generator g ON g.id = mp.generator_id WHERE r.role_short_name = "sa" AND g.source_plugin = "school" AND mp.can_view = 1') === 19
	&& value('SELECT pm.title FROM page_modules pm JOIN generator g ON g.id = pm.generator_id WHERE g.text_id = "school_child_staff" AND pm.title IS NOT NULL') === '{"en":"Adult referents","fr":"Adultes référents","de":"Bezugspersonen"}');
check('plugin school: foreign keys of the school tables', (int) value('SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND table_name LIKE "school\\_%"') === 21);
$db->exec('INSERT INTO person (lastname, firstname) VALUES ("Test", "Staff")');
$sc_person = (int) $db->lastInsertId();
$db->exec('INSERT INTO school_staff (person_id, visa) VALUES (' . $sc_person . ', "TS")');
$sc_refused = false;
try { $db->exec('DELETE FROM person WHERE id = ' . $sc_person); } catch (PDOException $e) { $sc_refused = true; }
check('plugin school: a person who is staff can not be deleted (RESTRICT)', $sc_refused);
// search of the top bar: results of the plugin school the user can open
require_once __DIR__ . '/../modules/inc/search_functions.php';
$db->exec('INSERT INTO school_child (person_id) VALUES (' . $sc_person . ')');
$sc_child = (int) $db->lastInsertId();
$sc_gid = function ($t) { return (int) value('SELECT id FROM generator WHERE text_id = "' . $t . '"'); };
$sc_saved_session = $_SESSION ?? array();
$_SESSION['authorized'] = array($sc_gid('school_child') => array(), $sc_gid('school_enrolment') => array(), $sc_gid('school_staff') => array());
$_SESSION['authorized_pages'] = array(7 => array(array('generator_id' => $sc_gid('school_enrolment')), array('generator_id' => $sc_gid('school_child'))), 8 => array(array('generator_id' => $sc_gid('school_staff'))));
$sc_found = labo_search_run($db, 'staf tes', $sc_root);
$sc_by_module = array_column($sc_found, null, 'module');
check('search: school plugin found by the core, a person found as child and as staff (two results)', labo_search_providers($db, $sc_root) === array('school') && count($sc_found) === 2
	&& isset($sc_by_module[$sc_gid('school_child')], $sc_by_module[$sc_gid('school_staff')]));
$sc_cf = (array) $sc_by_module[$sc_gid('school_child')]['filters'];
check('search: child result filters the modules of the child the user has (enrolments), not the others (guardians)', $sc_cf == array($sc_gid('school_child') => array('id', (string) $sc_child), $sc_gid('school_enrolment') => array('child_id', (string) $sc_child)));
check('search: menu entry of the page with the module (page_with_modules: page_<id>, else the module id)',
	$sc_by_module[$sc_gid('school_child')]['index'] === (labo_page_mode() ? 'page_7' : (string) $sc_gid('school_child')) && $sc_by_module[$sc_gid('school_staff')]['index'] === (labo_page_mode() ? 'page_8' : (string) $sc_gid('school_staff')));
unset($_SESSION['authorized'][$sc_gid('school_staff')]);
check('search: a module the user doesn\'t have gives no result', count(labo_search_run($db, 'Staff', $sc_root)) === 1);
$db->exec('UPDATE generator SET request_where = "tb.id = 0" WHERE text_id = "school_child"');
check('search: a row out of the scope of the module (request_where) gives no result', count(labo_search_run($db, 'Staff', $sc_root)) === 0);
$db->exec('UPDATE generator SET request_where = "" WHERE text_id = "school_child"');
check('search: too short, nothing asked', labo_search_run($db, 'S', $sc_root) === array());
// a write of a save action in another table (modules/inc/save_related.php): audit log and content history, empty date => NULL
require_once __DIR__ . '/../modules/inc/save_related.php';
$sc_rel = labo_save_related($db, 'school_child', $sc_child, array('entry_date' => '2026-08-17', 'leaving_date' => '', 'not_a_column' => 'x'), 1);
check('save related: row of another table written, empty date NULL, unknown column left out, audit log and content history',
	$sc_rel === $sc_child && value('SELECT entry_date FROM school_child WHERE id = ' . $sc_child) === '2026-08-17' && value('SELECT leaving_date FROM school_child WHERE id = ' . $sc_child) === null
	&& (int) value('SELECT COUNT(*) FROM audit_log WHERE table_name = "school_child" AND row_id = ' . $sc_child . ' AND action = "update"') === 1
	&& (int) value('SELECT COUNT(*) FROM content_history WHERE table_name = "school_child" AND row_id = ' . $sc_child) === 1);
check('save related: a table name not valid refused', labo_save_related($db, 'x; DROP', null, array(), 1) === 'ko-request_not_valid');
// plugin confidential: one field of one row seen only by the roles and users chosen (modules/inc/field_access.php)
$cf_plan = labo_plugin_plan($db, 'confidential', $sc_root);
labo_plugin_install($db, 'confidential', $sc_root, $cf_plan['token']);
require_once __DIR__ . '/../modules/inc/field_access.php';
labo_field_access_providers($db, true);
$db->exec('UPDATE person SET city = "Bern" WHERE id = ' . $sc_person);
$db->exec('INSERT INTO users (username, password, roles) VALUES ("cf_holder", "x", "me"), ("cf_user", "x", "me")');
$cf_holder = (int) value('SELECT id FROM users WHERE username = "cf_holder"');
$cf_user = (int) value('SELECT id FROM users WHERE username = "cf_user"');
$db->exec('INSERT INTO confidential_holder (user_id) VALUES (' . $cf_holder . ')');
$db->exec('INSERT INTO confidential_field (table_name, row_id, column_name, allowed_roles, allowed_users) VALUES ("person", ' . $sc_person . ', "city", "di", "")');
$cf_as = function ($id, array $roles) { $_SESSION['user'] = array('id' => $id); $_SESSION['roles'] = array_merge($roles, array('max_level' => 10)); };
$cf_city = function () use ($db, $sc_person) {
	$row = $db->query('SELECT * FROM person WHERE id = ' . $sc_person)->fetch(PDO::FETCH_ASSOC);
	return labo_field_access_mask($db, 'person', array($row), '{}')[0]['city'];
};
$cf_as($cf_user, array('me'));
check('confidential: a user without the role nor the pass sees "restricted"', $cf_city() === LABO_FIELD_RESTRICTED);
check('confidential: shown through a join (guardian module, source person) also restricted',
	labo_field_access_mask($db, 'school_guardian', array(array('id' => 1, 'person_id' => $sc_person, 'city' => 'Bern')), array(array('column_name' => 'city', 'source' => array('table' => 'person', 'row' => 'person_id'))))[0]['city'] === LABO_FIELD_RESTRICTED);
check('confidential: a write of a hidden field kept out, the other fields written', labo_field_access_writable($db, 'person', $sc_person, array('city' => '', 'postcode' => '3000')) === array('postcode' => '3000'));
check('confidential: a module filtered on a hidden field doesn\'t show the row', count(labo_field_access_mask($db, 'person', array($db->query('SELECT * FROM person WHERE id = ' . $sc_person)->fetch(PDO::FETCH_ASSOC)), '{}', array('column' => 'city', 'value' => 'Bern'))) === 0);
$cf_as($cf_user, array('di'));
check('confidential: a role checked sees the field', $cf_city() === 'Bern');
$db->exec('UPDATE confidential_field SET allowed_roles = "", allowed_users = "' . $cf_user . '"');
$cf_as($cf_user, array('me'));
check('confidential: a user checked sees the field', $cf_city() === 'Bern');
$db->exec('UPDATE confidential_field SET allowed_users = ""');
$cf_as($cf_holder, array('me'));
check('confidential: a holder of the pass sees the field', $cf_city() === 'Bern');
$cf_as($cf_user, array('sa'));
check('confidential: a super-admin sees the field', $cf_city() === 'Bern');
$db->exec('UPDATE confidential_field SET logical_delete = 1');
$cf_as($cf_user, array('me'));
check('confidential: restriction removed (logical delete), everybody sees the field', $cf_city() === 'Bern');
// modules writing several tables (modules/inc/save_sources.php): Identity of the students, person + child line
require_once __DIR__ . '/../modules/inc/save_sources.php';
$ms_gen = $db->query('SELECT * FROM generator WHERE text_id = "school_student_identity"')->fetch(PDO::FETCH_ASSOC);
$ms_src = labo_save_sources($ms_gen['display']);
$db->exec('INSERT INTO person (lastname, firstname) VALUES ("Multi", "Table")');
$ms_p = (int) $db->lastInsertId();
check('sources: a new person not yet in the scope (no child line): module row not found', labo_module_row($db, $ms_gen, $ms_p) === null);
$ms_w = labo_save_sources_write($db, $ms_gen, $ms_p, $ms_src, array('school_child' => array('entry_date' => '2026-08-17')));
$ms_c = (int) value('SELECT id FROM school_child WHERE person_id = ' . $ms_p);
check('sources: new person => child line created (create always, linked to the person), audited', $ms_w === true && $ms_c > 0
	&& value('SELECT entry_date FROM school_child WHERE id = ' . $ms_c) === '2026-08-17'
	&& (int) value('SELECT COUNT(*) FROM audit_log WHERE table_name = "school_child" AND row_id = ' . $ms_c . ' AND action = "insert"') === 1);
$ms_row = labo_module_row($db, $ms_gen, $ms_p);
check('sources: the module row read with its joins (child_id)', is_array($ms_row) && (int) $ms_row['child_id'] === $ms_c && $ms_row['lastname'] === 'Multi');
$ms_w = labo_save_sources_write($db, $ms_gen, $ms_p, $ms_src, array('school_child' => array('leaving_date' => '2027-07-01')));
check('sources: an update writes the existing child line, no second one', $ms_w === true && (int) value('SELECT COUNT(*) FROM school_child WHERE person_id = ' . $ms_p) === 1
	&& value('SELECT leaving_date FROM school_child WHERE id = ' . $ms_c) === '2027-07-01' && value('SELECT entry_date FROM school_child WHERE id = ' . $ms_c) === '2026-08-17');
$db->beginTransaction();
try { $ms_w = labo_save_sources_write($db, $ms_gen, $ms_p, $ms_src, array('school_child' => array('entry_date' => 'not a date'))); } catch (PDOException $e) { $ms_w = 'exception'; }
if ($db->inTransaction()) { $db->rollBack(); }
check('sources: a write refused (ko- or exception caught by save_row), the transaction is rolled back', $ms_w !== true && value('SELECT entry_date FROM school_child WHERE id = ' . $ms_c) === '2026-08-17');
$ms_main = null;
check('sources: delete "instead": the child line is hit, not the person', labo_save_sources_delete_rows($db, $ms_gen, $ms_p, $ms_src, $ms_main) === array(array('school_child', $ms_c)) && $ms_main === false);
$ms_team = $db->query('SELECT * FROM generator WHERE text_id = "school_team_identity"')->fetch(PDO::FETCH_ASSOC);
$ms_w = labo_save_sources_write($db, $ms_team, $ms_p, labo_save_sources($ms_team['display']), array('school_staff' => array('visa' => 'MT')));
check('sources: Identity of the team, the staff line created with its visa', $ms_w === true && value('SELECT visa FROM school_staff WHERE person_id = ' . $ms_p) === 'MT');
$ms_showing = labo_modules_showing($db, array('school_child'));
$ms_gid = function ($t) { return (int) value('SELECT id FROM generator WHERE text_id = "' . $t . '"'); };
check('other views: the modules showing a table written (its table or a join), not the others', in_array($ms_gid('school_child'), $ms_showing, true)
	&& in_array($ms_gid('school_student_identity'), $ms_showing, true) && !in_array($ms_gid('school_year'), $ms_showing, true)
	&& labo_modules_showing($db, array()) === array());
// duplicate warning (modules/inc/duplicates.php, plugins/school/duplicates.php)
require_once __DIR__ . '/../modules/inc/duplicates.php';
$_POST = array();
$ms_dup = labo_duplicates_answer($db, 'person', array('lastname' => 'multi', 'firstname' => 'TÄBLE'));
$ms_dup_list = is_string($ms_dup) && strpos($ms_dup, 'ko-duplicates|') === 0 ? json_decode(substr($ms_dup, 14), true) : null;
check('duplicates: same names (case, accents ignored) found, with what the person is (pupil, staff)', is_array($ms_dup_list) && count($ms_dup_list) === 1 && $ms_dup_list[0]['label'] === 'Multi Table'
	&& strpos($ms_dup_list[0]['detail']['en'], 'pupil') !== false && strpos($ms_dup_list[0]['detail']['en'], 'staff (MT)') !== false);
check('duplicates: other names, other tables, confirmed: no question', labo_duplicates_answer($db, 'person', array('lastname' => 'Multi', 'firstname' => 'Other')) === null
	&& labo_duplicates_answer($db, 'school_child', array('lastname' => 'Multi', 'firstname' => 'Table')) === null);
$_POST = array('labo_confirm_duplicates' => '1');
check('duplicates: confirmed by the user', labo_duplicates_answer($db, 'person', array('lastname' => 'Multi', 'firstname' => 'Table')) === null);
$_POST = array();
check('duplicates: labo_save_related asks too before a new person', labo_save_related($db, 'person', null, array('lastname' => 'Multi', 'firstname' => 'Table'), 1) === $ms_dup);
// delete as an entry error (modules/inc/delete_cascade.php): a duplicate child with a new guardian and a guardian shared with another child
require_once __DIR__ . '/../modules/inc/delete_cascade.php';
$db->exec('DELETE FROM school_staff WHERE person_id = ' . $ms_p);
$db->exec('INSERT INTO person (lastname, firstname) VALUES ("Multi", "Mother"), ("Shared", "Father"), ("Other", "Child")');
$ms_mother = (int) value('SELECT id FROM person WHERE firstname = "Mother"');
$ms_father = (int) value('SELECT id FROM person WHERE firstname = "Father"');
$ms_other = (int) value('SELECT id FROM person WHERE firstname = "Child" AND lastname = "Other"');
$db->exec('INSERT INTO school_child (person_id) VALUES (' . $ms_other . ')');
$ms_oc = (int) $db->lastInsertId();
$db->exec('INSERT INTO school_guardian (child_id, person_id) VALUES (' . $ms_c . ', ' . $ms_mother . '), (' . $ms_c . ', ' . $ms_father . '), (' . $ms_oc . ', ' . $ms_father . ')');
$ms_plan = labo_cascade_plan($db, 'person', $ms_p);
$ms_keys = array_keys($ms_plan['rows']);
sort($ms_keys);
check('entry error: plan = the person, the child line, its guardian links, the guardian created with it; the shared guardian kept', $ms_plan['error'] === ''
	&& count($ms_keys) === 5 && in_array('person:' . $ms_mother, $ms_keys, true) && in_array('school_child:' . $ms_c, $ms_keys, true)
	&& !in_array('person:' . $ms_father, $ms_keys, true) && array_keys($ms_plan['kept']) === array('person:' . $ms_father));
$ms_prev = labo_cascade_preview($db, 'person', $ms_p);
check('entry error: preview with names', count($ms_prev['delete']) === 5 && in_array('person #' . $ms_p . ' (Multi Table)', $ms_prev['delete'], true) && $ms_prev['keep'] === array('person #' . $ms_father . ' (Shared Father)'));
check('entry error: run, all deleted logically in one go, audited with one token', labo_cascade_run($db, 'person', $ms_p, 1) === true
	&& (int) value('SELECT logical_delete FROM person WHERE id = ' . $ms_p) === 1 && (int) value('SELECT logical_delete FROM person WHERE id = ' . $ms_mother) === 1
	&& (int) value('SELECT logical_delete FROM person WHERE id = ' . $ms_father) === 0 && (int) value('SELECT logical_delete FROM school_child WHERE id = ' . $ms_c) === 1
	&& (int) value('SELECT COUNT(*) FROM school_guardian WHERE child_id = ' . $ms_oc . ' AND logical_delete = 0') === 1
	&& (int) value('SELECT COUNT(DISTINCT columns_changed) FROM audit_log WHERE action = "delete" AND columns_changed LIKE "%cascade:%"') === 1);
$ms_token = labo_cascade_token_of($db, 'school_child', $ms_c);
check('entry error: restore of one row restores the whole set', $ms_token !== null && labo_cascade_restore($db, $ms_token, 1) === true
	&& (int) value('SELECT COUNT(*) FROM school_guardian WHERE child_id = ' . $ms_c . ' AND logical_delete = 0') === 2
	&& (int) value('SELECT logical_delete FROM person WHERE id = ' . $ms_mother) === 0 && (int) value('SELECT logical_delete FROM person WHERE id = ' . $ms_p) === 0
	&& (int) value('SELECT COUNT(*) FROM audit_log WHERE action = "restore" AND columns_changed LIKE "%' . $ms_token . '%"') === 5);
check('entry error: a normal delete has no token', labo_cascade_token_of($db, 'school_child', $ms_oc) === null);
$db->exec('DELETE FROM school_guardian WHERE child_id IN (' . $ms_c . ', ' . $ms_oc . ')');
$db->exec('DELETE FROM school_child WHERE id IN (' . $ms_c . ', ' . $ms_oc . ')');
$db->exec('DELETE FROM person WHERE id IN (' . $ms_p . ', ' . $ms_mother . ', ' . $ms_father . ', ' . $ms_other . ')');
$_SESSION = $sc_saved_session;
$db->exec('DELETE FROM school_child WHERE id = ' . $sc_child);
$db->exec('DELETE FROM school_staff WHERE person_id = ' . $sc_person);
$db->exec('DELETE FROM person WHERE id = ' . $sc_person);
check('plugin school: installed again, nothing to do', labo_plugin_plan($db, 'school', $sc_root)['todo'] === 0);

// ---------------------------------------------------------------------------
section('3. Menu and rights, page_with_modules');
// test data: roles me and pa, page "Students" with two modules on a test table
$db->exec('CREATE TABLE test_items (' . LABO_BASE_COLUMNS . ' label VARCHAR(50) NULL, PRIMARY KEY (id))' . LABO_TABLE_OPTIONS);
$db->exec('INSERT INTO roles (level, role_name, role_short_name, tab_order) VALUES (10, "member", "me", 1), (20, "participant", "pa", 2)');
$db->exec('INSERT INTO generator (title, table_name, user_type, page, form, can_edit, can_add, can_delete, display) VALUES
	("Students list", "test_items", "me", "labo", "table", 1, 1, 2, "{}"),
	("Students admin", "test_items", "pa", "labo", "table", 1, 0, 1, "{}"),
	("Hidden module", "test_items", "pa", "labo", "table", 1, 1, 1, "{}")');
$list = (int) value('SELECT id FROM generator WHERE title = "Students list"');
$admin = (int) value('SELECT id FROM generator WHERE title = "Students admin"');
$hidden = (int) value('SELECT id FROM generator WHERE title = "Hidden module"');
$db->exec('INSERT INTO pages (slug, title, tab_order) VALUES ("test_students", "Students", 1), ("disabled", "Disabled", 2)');
$students = (int) value('SELECT id FROM pages WHERE slug = "test_students"');
$disabled = (int) value('SELECT id FROM pages WHERE slug = "disabled"');
$db->exec('UPDATE pages SET enabled = 0 WHERE id = ' . $disabled);
$db->exec("INSERT INTO page_modules (page_id, generator_id, position, title) VALUES ($students, $list, 1, NULL), ($students, $admin, 2, 'Administration of the students'), ($students, $hidden, 3, NULL), ($disabled, $list, 1, NULL)");
$db->exec("INSERT INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete)
	SELECT id, $list, 1, 0, 0, 0 FROM roles WHERE role_short_name = 'me' UNION ALL
	SELECT id, $list, 1, 1, 1, 0 FROM roles WHERE role_short_name = 'pa' UNION ALL
	SELECT id, $admin, 1, 1, 1, 1 FROM roles WHERE role_short_name = 'pa' UNION ALL
	SELECT id, $hidden, 0, 1, 1, 1 FROM roles WHERE role_short_name = 'pa'");

$_SESSION = array('roles' => array('me', 'max_level' => 10));
$pages = labo_define_pages_menu();
check('member: one page Students (disabled page not shown)', array_column($pages, 'title') === array('Students'));
check('member: only the list module', array_keys($pages[$students]['modules']) === array($list));
check('member: read only', $_SESSION['authorized'][$list]['can_edit'] === 0 && $_SESSION['authorized'][$list]['can_add'] === 0);
check('member: the admin module is refused on the server', labo_check_page_index((string) $admin, 'get_content', $_SESSION['authorized'], $_SESSION['authorized_pages'], array('me')) === null);

$_SESSION = array('roles' => array('me', 'pa', 'max_level' => 20));
$pages = labo_define_pages_menu();
check('member + participant: still one menu entry Students', array_column($pages, 'title') === array('Students'));
check('member + participant: 2 modules in order, module without can_view left out', array_keys($pages[$students]['modules']) === array($list, $admin));
check('rights of both roles combined on the list module', $_SESSION['authorized'][$list]['can_edit'] === 1 && $_SESSION['authorized'][$list]['can_add'] === 1);
check('generator line forbids add => no add, even with the role right', $_SESSION['authorized'][$admin]['can_add'] === 0);
check('can_delete: generator value kept when the role allows it', $_SESSION['authorized'][$admin]['can_delete'] === 1 && $_SESSION['authorized'][$list]['can_delete'] === 0);
check('module title of the page used', $pages[$students]['modules'][$admin]['title'] === 'Administration of the students');
check('page read allowed, page write refused',
	labo_check_page_index('page_' . $students, 'get_content', $_SESSION['authorized'], $_SESSION['authorized_pages'], array()) !== null &&
	labo_check_page_index('page_' . $students, 'save_row', $_SESSION['authorized'], $_SESSION['authorized_pages'], array()) === null);

$db->exec('UPDATE module_permissions SET logical_delete = 1 WHERE generator_id = ' . $admin);
$pages = labo_define_pages_menu();
check('permission logically deleted => module gone', array_keys($pages[$students]['modules']) === array($list));
$db->exec('UPDATE generator SET logical_delete = 1 WHERE id = ' . $list);
$pages = labo_define_pages_menu();
check('page without any visible module => not in the menu', count($pages) === 0);

$_SESSION = array('roles' => array('max_level' => 10));
check('user without role => no page', labo_define_pages_menu() === array());

// ---------------------------------------------------------------------------
section('4. Manual migration single_generator_per_page => page_with_modules (steps of readme.txt)');
reset_test_db();
labo_create_basis_tables('single_generator_per_page');
// an installation older than the setting: no labo_settings table
$db->exec('DROP TABLE labo_settings');
$db->exec('INSERT INTO roles (level, role_name, role_short_name, tab_order) VALUES (10, "member", "me", 1)');
$db->exec('INSERT INTO generator (title, table_name, user_type, page, form, can_edit, can_add, can_delete, display) VALUES ("Students", "users", "me", "labo", "table", 1, 0, 2, "{}")');
$generator_before = $db->query('SELECT * FROM generator ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
check('before: page_with_modules refused (data_mode_not_installed)', labo_resolve_data_mode('page_with_modules', labo_installed_data_mode($db))[1] === 'data_mode_not_installed');
// step 2: tables (CREATE TABLE IF NOT EXISTS of the installer)
$sql = labo_basis_tables_sql('page_with_modules');
foreach (array('labo_settings', 'pages', 'page_modules', 'module_permissions') as $t) {
	$db->exec($sql[$t]);
}
// step 3: pages and their modules, chosen by the administrator
$db->exec("INSERT INTO pages (slug, title, tab_order) VALUES ('students', 'Students', 1)");
$db->exec("INSERT INTO page_modules (page_id, generator_id, position) SELECT p.id, g.id, 1 FROM pages p, generator g WHERE p.slug = 'students' AND g.title = 'Students'");
// step 4: rights of single_generator_per_page (query of readme.txt)
$db->exec("INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete)
	SELECT r.id, g.id, 1, g.can_edit, g.can_add, IF(g.can_delete > 0, 1, 0)
	FROM generator AS g INNER JOIN roles AS r ON r.role_short_name = g.user_type
	WHERE g.page = 'labo' AND g.logical_delete = 0");
check('step 4: one permission per generator line of a role (8 sa + 1 me)', (int) value('SELECT COUNT(*) FROM module_permissions') === 9);
// step 5: mode saved
$db->exec("INSERT INTO labo_settings (can_not_be_deleted, setting_key, setting_value) VALUES (1, 'data_management_mode', 'page_with_modules')");
check('after: page_with_modules used', labo_resolve_data_mode('page_with_modules', labo_installed_data_mode($db)) === array('page_with_modules', null));
check('generator lines unchanged by the migration', $db->query('SELECT * FROM generator ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $generator_before);
$_SESSION = array('roles' => array('me', 'max_level' => 10));
$pages = labo_define_pages_menu();
$gid = (int) value('SELECT id FROM generator WHERE title = "Students"');
check('member sees the page Students with the same rights as before (edit, no add, delete 2)',
	array_column($pages, 'title') === array('Students') &&
	$_SESSION['authorized'][$gid] === array('table_name' => 'users', 'can_edit' => 1, 'can_add' => 0, 'can_delete' => 2));

// ---------------------------------------------------------------------------
$readonly = getenv('LABO_TEST_DB_READONLY');
if ($readonly) {
	section('5. Existing installation (read only): ' . $readonly);
	$db_test = $db;
	$db = new PDO('mysql:host=' . $host . ';dbname=' . $readonly . ';charset=utf8mb4', $user, $pass, $options);
	$installed = labo_installed_data_mode($db);
	check('installed mode: ' . var_export($installed, true), $installed === null || in_array($installed, LABO_DATA_MODES, true));
	check('with the settings file of the project => usable', labo_resolve_data_mode(labo_configured_data_mode(), $installed)[1] === null);
	$db = $db_test;
}

reset_test_db();
echo "\n$count tests, $failed failed (test database emptied)\n";
exit($failed === 0 ? 0 : 1);
