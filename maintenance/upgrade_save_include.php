<?php
// upgrade of an existing installation: the save_include column of the generator contains a name instead of a path
// (see modules/inc/save_actions.php); other values that LABO can't run anymore are listed and not changed
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_save_include.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../modules/inc/save_actions.php';
require __DIR__ . '/../core/connect_db.php';

$dry_run = in_array('--dry-run', $argv, true);
$d_lines = $db->query('SELECT id, title, save_include FROM generator WHERE save_include <> ""');
$u_line = $db->prepare('UPDATE generator SET save_include = :name WHERE id = :id');

foreach ($d_lines->fetchAll(PDO::FETCH_ASSOC) as $line) {
	$label = 'line ' . $line['id'] . ' (' . $line['title'] . '): ';
	$name = labo_save_action_upgrade($line['save_include']);
	if ($name !== null) {
		if (!$dry_run) {
			$u_line->execute(array('name' => $name, 'id' => $line['id']));
		}
		echo $label . $line['save_include'] . ' => ' . $name . ($dry_run ? ' (would be changed)' : '') . "\n";
	} else if (labo_save_action_file($line['save_include']) === null) {
		echo $label . 'NOT FOUND, change it by hand: ' . $line['save_include'] . "\n";
	} else {
		echo $label . 'nothing to change' . "\n";
	}
}
