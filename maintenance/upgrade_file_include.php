<?php
// upgrade of an existing installation (safe to run again):
// - column file_include of the generator table (modules without table) and its field in the GENERATOR line
// - generator line "Plugins"; in page_with_modules also on the page Administration, with the rights of sa
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_file_include.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('upgrade_file_include', $argv);
