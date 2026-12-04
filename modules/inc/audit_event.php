<?php
// event done in the browser, written in the audit log (inc/audit_functions.php): export of a module (plugins/table_export)
// only for a module of the session (the user could open it); the number of rows is kept in columns_changed ("rows:12")
require_once 'inc/connect_db.php';

$index = isset($_POST['index']) && is_string($_POST['index']) ? $_POST['index'] : '';
$event = isset($_POST['event']) && is_string($_POST['event']) ? $_POST['event'] : '';
if ($event !== 'export' || !ctype_digit($index)) {
	exit('ko-request_not_valid (audit_event)');
}
if (!isset($_SESSION['authorized']) || !is_array($_SESSION['authorized']) || !array_key_exists((int) $index, $_SESSION['authorized'])) {
	exit('ko-not_authorised (audit_event)');
}
$d = $db->prepare('SELECT id, table_name FROM generator WHERE id = :id');
$d->execute(array('id' => (int) $index));
$generator = $d->fetch(PDO::FETCH_ASSOC);
$d->closeCursor();
if (!$generator) {
	exit('ko-request_not_valid (audit_event)');
}
$rows = isset($_POST['rows']) && is_string($_POST['rows']) && ctype_digit($_POST['rows']) ? (int) $_POST['rows'] : 0;
$context = labo_audit_module_context($generator);
$context['columns'] = array('rows:' . $rows);
exit(labo_audit($db, 'export', $context) ? 'ok-done' : 'ko-audit_failed');
