<?php
// check of the audit log (inc/audit_functions.php): every line has the hash of its fields and of the line before
// a line changed, removed or inserted afterwards is found (exit code 1); --anchor: id:hash printed by a former check
// (a log emptied or written again from its start is found too)
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Maintenance")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/audit_check.php [--anchor=id:hash]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('audit_check', $argv);
