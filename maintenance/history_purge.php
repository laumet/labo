<?php
// content history (table content_history): the lines older than N days are removed (30 days at least)
// the work is in maintenance_tasks.php (also run by the page Maintenance of LABO, readme: "Content history")
//
// run from the project root with the DB_* variables of core/connect_db.php:
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/history_purge.php --days=3650 [--dry-run]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/maintenance_tasks.php';
require __DIR__ . '/../core/connect_db.php';
labo_maintenance_cli('history_purge', $argv);
