<?php
// upgrade of an existing installation (safe to run again), page_with_modules: display of the modules of a page
// - column pages.display (empty or 1: tabs; 2: sections; 2|module,module: sections, these ones open)
// - its field in the module Pages
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_page_display.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('upgrade_page_display', $argv);
