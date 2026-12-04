<?php
// modules matrix (labo_swap.php, to_do = modules_matrix), super-admins only (real role, never "see as")
//   do = page:  generator, page, on (1/0)          => ok-{"pages": [...]}
//   do = right: generator, role, right, on (1/0)   => ok-{"rights": {...}}
// page: modules/generator_table_actions/page_modules_matrix.php; functions: modules_matrix_functions.php
require_once __DIR__ . '/modules_matrix_functions.php';

if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (modules matrix)');
}
if (!labo_page_mode()) {
	exit('ko-' . labo_t('matrix.single_mode'));
}
if (!isset($_POST['token']) || !is_string($_POST['token']) || empty($_SESSION['matrix_token'])
	|| !hash_equals($_SESSION['matrix_token'], $_POST['token'])) {
	exit('ko-' . labo_t('maintenance.token'));
}
$mx_int = function ($k) { return isset($_POST[$k]) && is_string($_POST[$k]) && ctype_digit($_POST[$k]) ? (int) $_POST[$k] : null; };
$mx_do = isset($_POST['do']) && is_string($_POST['do']) ? $_POST['do'] : '';
$mx_on = isset($_POST['on']) && $_POST['on'] === '1';
try {
	if ($mx_do === 'page' && $mx_int('generator') !== null && $mx_int('page') !== null) {
		exit('ok-' . json_encode(array('pages' => labo_matrix_set_page($db, $mx_int('generator'), $mx_int('page'), $mx_on))));
	}
	if ($mx_do === 'right' && $mx_int('generator') !== null && $mx_int('role') !== null && isset($_POST['right']) && is_string($_POST['right'])) {
		exit('ok-' . json_encode(array('rights' => labo_matrix_set_right($db, $mx_int('role'), $mx_int('generator'), $_POST['right'], $mx_on))));
	}
} catch (Throwable $e) {
	$known = array('matrix.not_found', 'matrix.self_lock', 'matrix.audit_failed');
	if (!in_array($e->getMessage(), $known, true)) {
		labo_log('database', 'Modules matrix: change not saved.', array('do' => $mx_do, 'error' => $e->getMessage()));
	}
	exit('ko-' . labo_t(in_array($e->getMessage(), $known, true) ? $e->getMessage() : 'matrix.failed'));
}
exit('ko-incomplete_request');
