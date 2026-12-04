<?php
// table wizard (labo_swap.php, to_do = table_wizard), super-admins only
// do = preview: the plan (SQL, display, errors); do = create: the table and its module
// the page is the module modules/generator_table_actions/page_table_wizard.php, functions: table_wizard_functions.php
require_once __DIR__ . '/page_modules.php';
require_once __DIR__ . '/table_wizard_functions.php';

// real role of the logged-in user (never "see as")
if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (table wizard)');
}
if (!isset($_POST['token']) || !is_string($_POST['token']) || empty($_SESSION['wizard_token'])
	|| !hash_equals($_SESSION['wizard_token'], $_POST['token'])) {
	exit('ko-' . labo_t('wizard.error.token'));
}

$w_do = isset($_POST['do']) && is_string($_POST['do']) ? $_POST['do'] : '';
$w_request = isset($_POST['wizard']) && is_string($_POST['wizard']) && strlen($_POST['wizard']) < 200000 ? json_decode($_POST['wizard'], true) : null;
$w_plan = labo_wizard_plan($w_request, labo_wizard_context($db));
$w_answer = array(
	'errors' => $w_plan['errors'],
	'sql' => $w_plan['sql'],
	'display' => $w_plan['display'],
	'module' => $w_plan['module'] !== null
);

if ($w_do === 'create' && count($w_plan['errors']) === 0) {
	try {
		$w_answer['created'] = labo_wizard_create($db, $w_plan);
		labo_log('audit', 'Table created by the wizard.', array('table' => $w_plan['table'], 'generator_id' => $w_answer['created']['generator_id'], 'user_id' => (int) $_SESSION['user']['id']));
	} catch (Throwable $e) {
		$known = array('wizard.table_exists', 'wizard.module_failed');
		if (!in_array($e->getMessage(), $known, true)) {
			labo_log('database', 'Table wizard: table not created.', array('table' => $w_plan['table'], 'error' => $e->getMessage()));
		}
		$w_answer['errors'][] = labo_t(in_array($e->getMessage(), $known, true) ? $e->getMessage() : 'wizard.failed');
	}
} else if ($w_do !== 'preview' && $w_do !== 'create') {
	exit('ko-incomplete_request');
}
exit('ok-' . json_encode($w_answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
