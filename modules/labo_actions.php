<?php
// actions of the LABO application, all require a logged-in user
// included by labo_swap.php for every action not listed as public, never called directly
chdir(__DIR__);

/*
ini_set('display_errors', 'On');
error_reporting(E_ALL | E_STRICT);
*/

require_once __DIR__ . '/../inc/basis_functions.php';

if (!labo_is_connected()) {
	exit('ko-not_logged');
}

require_once __DIR__ . '/inc/connect_db.php';

// load plugins index functions;
requireOncePlugins('swap_functions.php');

$authorisation = false; // is completed in check_hability.php

if (!isset($_POST['to_do'])) {
	exit('ko-to_do_not_set');
}

// a past view date is read only (inc/basis_functions.php labo_view_date)
if (in_array($_POST['to_do'], array('save_row', 'delete_row', 'restore_row'), true) && labo_view_date_read_only()) {
	exit('ko-view_date.refused');
}

switch ($_POST['to_do']) {
	case 'view_date' :
		// the date the content is shown at: date (Y-m-d), empty or today => today
		$view_date = isset($_POST['date']) && is_string($_POST['date']) ? $_POST['date'] : '';
		if ($view_date === '' || $view_date === date('Y-m-d')) {
			unset($_SESSION['labo_view_date']);
		} else if (labo_view_date_valid($view_date)) {
			$_SESSION['labo_view_date'] = $view_date;
		} else {
			exit('ko-request_not_valid (view_date)');
		}
		exit('ok-' . json_encode(array('date' => labo_view_date(), 'today' => date('Y-m-d'), 'read_only' => labo_view_date_read_only())));
	case 'get_content' :
	case 'get_empty_row':
	case 'get_row':
		include 'inc/get_content.php';
		break;
	case 'save_row' :
		include 'inc/save_row.php';
		break;
	case 'delete_row' :
		include 'inc/delete_row.php';
		break;
	case 'restore_row' :
		include 'inc/restore_row.php';
		break;
	case 'save_settings' :
		include 'inc/save_settings.php';
		break;
	case 'assist' :
		// services given by a plugin (translation...), modules/inc/assist_functions.php
		include 'inc/assist.php';
		break;
	case 'plugins_manage' :
		include 'inc/plugins_manage.php';
		break;
	case 'table_wizard' :
		// creation tool: a table and its module (modules/inc/table_wizard_functions.php)
		include 'inc/table_wizard.php';
		break;
	case 'modules_matrix' :
		// modules, their pages and the rights of the roles on one page, super-admins (modules/inc/modules_matrix_functions.php)
		include 'inc/modules_matrix.php';
		break;
	case 'maintenance' :
		// maintenance tasks, super-admins (maintenance/maintenance_tasks.php)
		include 'inc/maintenance.php';
		break;
	case 'logs' :
		// log files of logs/, read only, super-admins (modules/inc/logs_functions.php)
		include 'inc/logs.php';
		break;
	case 'audit_view' :
		// audit log and content history, read only, super-admins (modules/inc/audit_view_functions.php)
		include 'inc/audit_view.php';
		break;
	case 'search' :
		// search of the top bar: rows given by the plugins (modules/inc/search_functions.php)
		include 'inc/search.php';
		break;
	case 'drafts' :
		// security save: the changes not saved yet, kept in the session (modules/inc/drafts.php)
		include 'inc/drafts.php';
		break;
	case 'audit_event' :
		// event done in the browser (export), written in the audit log
		include 'inc/audit_event.php';
		break;
	case 'plugin_job' :
		if (!isset($_POST['plugin']) || !isset($_POST['plugin_job'])) {
			exit('ko-incomplete_request');
		}
		if (is_dir(__DIR__ . '/../plugins/' . $_POST['plugin']) && is_file(__DIR__ . '/../plugins/' . $_POST['plugin'] . '/plugin_from_labo_swap.php')) {
			include __DIR__ . '/../plugins/' . $_POST['plugin'] . '/plugin_from_labo_swap.php';
		} else {
			exit('ko-incomplete_request_or_file_not_found');
		}
		break;
	case 'get_file_galery_splash':
		include 'inc/file_galery.php';
		break;
	default : 
		exit ('ko-incomplete_request');
		break;
}

exit ('ko-no_exiting_before');