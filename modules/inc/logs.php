<?php
// log files (labo_swap.php, to_do = logs), super-admins only (real role, never "see as"); read only
// page: modules/generator_table_actions/page_logs.php; functions: modules/inc/logs_functions.php
// every read is written in the audit log: action maintenance, columns_changed "logs: file"
require_once __DIR__ . '/logs_functions.php';
require_once __DIR__ . '/../../inc/audit_functions.php';

if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (logs)');
}
if (!isset($_POST['token']) || !is_string($_POST['token']) || empty($_SESSION['maintenance_token'])
	|| !hash_equals($_SESSION['maintenance_token'], $_POST['token'])) {
	exit('ko-' . labo_t('maintenance.token'));
}
$l_name = isset($_POST['file']) && is_string($_POST['file']) ? $_POST['file'] : '';
$l_path = labo_logs_path($l_name);
if ($l_path === null) {
	exit('ko-incomplete_request');
}
$l_limit = isset($_POST['limit']) && in_array((int) $_POST['limit'], LABO_LOGS_LIMITS, true) ? (int) $_POST['limit'] : LABO_LOGS_LIMITS[0];
$l_filter = isset($_POST['filter']) && is_string($_POST['filter']) ? mb_substr($_POST['filter'], 0, 200, 'UTF-8') : '';

labo_audit($db, 'maintenance', array('columns' => array('logs: ' . $l_name)));
$l_result = labo_logs_read($l_path, $l_limit, $l_filter);
$l_json = json_encode($l_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
exit('ok-' . ($l_json === false ? '{"lines":[],"truncated":false}' : $l_json));
