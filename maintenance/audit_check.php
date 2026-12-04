<?php
// check of the audit log (inc/audit_functions.php): every line has the hash of its fields and of the line before
// a line changed, removed or inserted afterwards is found (exit code 1)
//
// run from the project root with the DB_* variables of core/connect_db.php (and LABO_ENC_KEY: not needed for the check):
//   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/audit_check.php [--anchor=id:hash]

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../inc/basis_functions.php';
require __DIR__ . '/../core/connect_db.php';

if (!labo_audit_table_exists($db)) {
	echo "table audit_log missing: run maintenance/upgrade_person_audit.php\n";
	exit(1);
}
list($ok, $count, $bad_id, $reason) = labo_audit_check($db);
// anchor: id and hash of a line, kept out of the db at a former check; a log emptied or written again from the start
// is a valid chain, but without this line
foreach ($argv as $arg) {
	if (strpos($arg, '--anchor=') === 0) {
		list($anchor_id, $anchor_hash) = array_pad(explode(':', substr($arg, 9), 2), 2, '');
		$d = $db->prepare('SELECT hash FROM ' . LABO_AUDIT_TABLE . ' WHERE id = :id');
		$d->execute(array('id' => (int) $anchor_id));
		if ($d->fetchColumn() !== $anchor_hash) {
			echo 'audit log BROKEN: the anchor line ' . (int) $anchor_id . " is missing or changed\n";
			exit(1);
		}
	}
}
if ($ok) {
	$last = $db->query('SELECT id, hash FROM ' . LABO_AUDIT_TABLE . ' ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
	echo 'audit log ok: ' . $count . " lines\n";
	if ($last) {
		echo 'anchor to keep out of the db (next check: --anchor=' . $last['id'] . ':' . $last['hash'] . ")\n";
	}
	exit(0);
}
echo 'audit log BROKEN at line id ' . $bad_id . ' (' . $count . ' lines read): ' . $reason . "\n";
exit(1);
