<?php
// upgrade of an existing installation (safe to run again): the audit log and the persons
// - table audit_log (inc/audit_functions.php), table person (inc/person_functions.php)
// - generator line "Persons" (text_id person); page_with_modules: page "Persons" with the module, rights of sa
// then, as an administrator of MariaDB, limit the app DB user on audit_log (readme: "Audit log")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_person_audit.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../inc/basis_functions.php';
require __DIR__ . '/../core/connect_db.php';
require __DIR__ . '/../account/inc/first_setup.php'; // LABO_BASE_COLUMNS
require __DIR__ . '/../inc/person_functions.php';

$dry_run = in_array('--dry-run', $argv, true);
foreach (labo_person_audit_install($db, LABO_BASE_COLUMNS, $dry_run) as $line) {
	echo $line . "\n";
}
