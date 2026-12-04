<?php
// upgrade of an existing installation (safe to run again): the audit log and the persons
// - table audit_log (inc/audit_functions.php), table person (inc/person_functions.php)
// - generator line "Persons" (text_id person); page_with_modules: page "Persons" with the module, rights of sa
// then, as an administrator of MariaDB, protect audit_log (readme: "Audit log")
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_person_audit.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('upgrade_person_audit', $argv);
