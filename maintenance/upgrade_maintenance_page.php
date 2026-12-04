<?php
// upgrade of an existing installation (safe to run again): the page Maintenance (runs these tasks from LABO)
// - generator line "Maintenance" (module without table, file_include maintenance, bottom section of the menu)
// - page_with_modules: page "Maintenance" (slug maintenance, bottom section of the menu) with the module, rights of sa
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_maintenance_page.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('upgrade_maintenance_page', $argv);
