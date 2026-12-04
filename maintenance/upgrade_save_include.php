<?php
// upgrade of an existing installation: the save_include column of the generator contains a name instead of a path
// (see modules/inc/save_actions.php); other values that LABO can't run anymore are listed and not changed
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_save_include.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('upgrade_save_include', $argv);
