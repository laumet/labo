<?php
// upgrade of an existing installation (safe to run again): the table audit_log (inc/audit_functions.php)
// then, as an administrator of MariaDB, protect audit_log (readme: "Audit log")
// the table person and the module Persons are in the plugin school (plugins/school, module Plugins)
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_audit_log.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('upgrade_audit_log', $argv);
