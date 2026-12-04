<?php
// audit log and content history (labo_swap.php, to_do = audit_view), super-admins only (real role, never "see as")
// op = lines: lines of audit_log (filters); op = history: content history of a row (values: this view is audited)
// page: modules/generator_table_actions/page_audit_view.php; functions: modules/inc/audit_view_functions.php
require_once __DIR__ . '/audit_view_functions.php';

if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (audit_view)');
}
if (!isset($_POST['token']) || !is_string($_POST['token']) || empty($_SESSION['maintenance_token'])
	|| !hash_equals($_SESSION['maintenance_token'], $_POST['token'])) {
	exit('ko-' . labo_t('maintenance.token'));
}
if (!labo_audit_table_exists($db, true)) {
	exit('ko-' . labo_t('audit_view.no_table'));
}
$av_json = function ($v) {
	$j = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit('ok-' . ($j === false ? '{}' : $j));
};
$av_op = isset($_POST['op']) && is_string($_POST['op']) ? $_POST['op'] : '';
if ($av_op === 'lines') {
	$av_json(labo_audit_view_lines($db, labo_audit_view_filters($_POST)));
}
if ($av_op === 'history') {
	$av_table = isset($_POST['table']) && is_string($_POST['table']) && preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $_POST['table']) ? $_POST['table'] : '';
	$av_row = isset($_POST['row_id']) && is_string($_POST['row_id']) ? substr($_POST['row_id'], 0, 40) : '';
	if ($av_table === '' || $av_row === '') {
		exit('ko-incomplete_request');
	}
	// the values of a row are read: written in the audit log like the view of a row
	labo_audit($db, 'view_row', array('table' => $av_table, 'row_id' => $av_row, 'columns' => array('content history')));
	$av_json(array('table' => $av_table, 'row_id' => $av_row, 'lines' => labo_history_of_row($db, $av_table, $av_row)));
}
exit('ko-incomplete_request');
