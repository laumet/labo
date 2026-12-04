<?php
// upgrade of an existing installation (safe to run again), page_with_modules: the page Modules and rights
// - generator line "Modules and rights" (module without table, file_include modules_matrix, bottom section of the menu)
// - page "Modules and rights" (slug modules_matrix, bottom section of the menu) with the module, rights of sa
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_modules_matrix.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('upgrade_modules_matrix', $argv);
