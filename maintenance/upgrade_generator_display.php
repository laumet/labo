<?php
// upgrade of an existing installation:
// - column js_include of the generator table (after css_include)
// - table_name (tb) and form of the GENERATOR line become selects, js_include field added after css_include
//   (see labo_generator_editor_display in account/inc/first_setup.php)
//   only the inputs still of type text are replaced, labels and order are kept
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_generator_display.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('upgrade_generator_display', $argv);
