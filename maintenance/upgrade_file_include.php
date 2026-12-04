<?php
// upgrade of an existing installation (safe to run again):
// - column file_include of the generator table (modules without table) and its field in the GENERATOR line
// - generator line "Plugins"; in page_with_modules also on the page Administration, with the rights of sa
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_file_include.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../inc/basis_functions.php';
require __DIR__ . '/../account/inc/first_setup.php';
require __DIR__ . '/../core/connect_db.php';

$dry_run = in_array('--dry-run', $argv, true);
$say = function ($what, $done) use ($dry_run) { echo $what . ': ' . ($done ? 'already there' : ($dry_run ? 'would be added' : 'added')) . "\n"; };

$has_column = (int) $db->query('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = "generator" AND column_name = "file_include"')->fetchColumn() > 0;
if (!$has_column && !$dry_run) {
	$db->exec('ALTER TABLE generator ADD COLUMN file_include VARCHAR(255) NULL DEFAULT NULL AFTER table_name');
}
$say('column generator.file_include', $has_column);

$u_line = $db->prepare('UPDATE generator SET display = :display WHERE id = :id');
foreach ($db->query('SELECT id, display FROM generator WHERE table_name = "generator"')->fetchAll(PDO::FETCH_ASSOC) as $line) {
	$display = labo_generator_editor_display($line['display'], true);
	if ($display === false) {
		echo 'line ' . $line['id'] . ": display is not valid JSON, not changed\n";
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
	$i_line = $db->prepare('INSERT INTO generator (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')');
	$i_line->execute($line);
	$id = $db->lastInsertId();
}

if (labo_page_mode()) {
	$page_id = $db->query('SELECT id FROM pages WHERE slug = "administration"')->fetchColumn();
	$role_id = $db->query('SELECT id FROM roles WHERE role_short_name = "sa"')->fetchColumn();
	if ($page_id === false || $role_id === false) {
		echo "page administration or role sa not found: add the module to a page in LABO\n";
	} else if ($dry_run) {
		echo "page Administration and rights of sa: would be checked\n";
	} else {
		$i_module = $db->prepare('INSERT IGNORE INTO page_modules (page_id, generator_id, position) SELECT :p, :g, COALESCE(MAX(position), 0) + 1 FROM page_modules WHERE page_id = :p2');
		$i_module->execute(array('p' => $page_id, 'g' => $id, 'p2' => $page_id));
		$i_right = $db->prepare('INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete) VALUES (:r, :g, 1, 1, 1, 1)');
		$i_right->execute(array('r' => $role_id, 'g' => $id));
		echo "page Administration and rights of sa: ok\n";
	}
}
