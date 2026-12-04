<?php
// maintenance tasks (labo_swap.php, to_do = maintenance), super-admins only (real role, never "see as")
// page: modules/generator_table_actions/page_maintenance.php; tasks: maintenance/maintenance_tasks.php
// every run (simulated or not) is written in the audit log: action maintenance, columns_changed "task" or "task (dry run)"
require_once __DIR__ . '/page_modules.php';
require_once __DIR__ . '/../../maintenance/maintenance_tasks.php';

if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (maintenance)');
}
if (!isset($_POST['token']) || !is_string($_POST['token']) || empty($_SESSION['maintenance_token'])
	|| !hash_equals($_SESSION['maintenance_token'], $_POST['token'])) {
	exit('ko-' . labo_t('maintenance.token'));
}
$m_task = isset($_POST['task']) && is_string($_POST['task']) ? $_POST['task'] : '';
if (!array_key_exists($m_task, labo_maintenance_tasks())) {
	exit('ko-incomplete_request');
}
$m_dry_run = isset($_POST['dry_run']) && $_POST['dry_run'] === '1' && labo_maintenance_tasks()[$m_task]['dry_run'];
$m_input = isset($_POST['input']) && is_string($_POST['input']) ? substr($_POST['input'], 0, 200) : '';

labo_audit($db, 'maintenance', array('columns' => array($m_task . ($m_dry_run ? ' (dry run)' : ''))));
$m_result = labo_maintenance_run($db, $m_task, $m_dry_run, $m_input);
exit('ok-' . json_encode($m_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
