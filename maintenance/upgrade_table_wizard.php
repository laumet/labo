<?php
// upgrade of an existing installation (safe to run again): the table wizard
// - generator line "Table wizard" (module without table, file_include table_wizard, bottom section of the menu)
// - page_with_modules: page "Table wizard" (slug table_wizard, bottom section of the menu) with the module, rights of sa
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/upgrade_table_wizard.php [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../inc/basis_functions.php';
require __DIR__ . '/../core/connect_db.php';
require __DIR__ . '/../modules/inc/table_wizard_functions.php';

$dry_run = in_array('--dry-run', $argv, true);
$has_column = (int) $db->query('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = "generator" AND column_name = "file_include"')->fetchColumn() > 0;
if (!$has_column) {
	echo "column generator.file_include missing: run maintenance/upgrade_file_include.php first\n";
	exit(1);
}
foreach (labo_table_wizard_install($db, $dry_run) as $line) {
	echo $line . "\n";
}
