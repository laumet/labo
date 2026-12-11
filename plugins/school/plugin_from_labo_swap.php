<?php
// requests of the plugin school (to_do = plugin_job, plugin = school, modules/labo_actions.php), the logged-in user:
//   plugin_job = open_person  person (id), box (students, team, externs) => the page of the person to open in a splash:
//                             JSON {label, detail, index (page_<id> or module id), module, filters} (directory.php),
//                             checked like a result of the search (module of the user, row in its scope)
//   plugin_job = new_person   box => the page of the box to open empty in a splash, with a new row (directory.php
//                             labo_school_new_person), if the user can add a row to its module
require_once __DIR__ . '/directory.php';

// page Classes (classes_functions.php): plugin_job = classes_list, classes_get, classes_save, classes_delete,
// classes_search, classes_member_add, classes_member_function, classes_member_remove
if (isset($_POST['plugin_job']) && is_string($_POST['plugin_job']) && strpos($_POST['plugin_job'], 'classes_') === 0) {
	require_once __DIR__ . '/classes_functions.php';
	school_classes_job($db, $_POST['plugin_job']);
}

switch (isset($_POST['plugin_job']) ? $_POST['plugin_job'] : '') {
	case 'open_person':
		$sd_person = isset($_POST['person']) && is_string($_POST['person']) && ctype_digit($_POST['person']) ? (int) $_POST['person'] : 0;
		$sd_box = isset($_POST['box']) && in_array($_POST['box'], LABO_SCHOOL_BOXES, true) ? $_POST['box'] : '';
		if ($sd_person === 0 || $sd_box === '') {
			exit('ko-request_not_valid');
		}
		$sd_target = labo_school_open_person($db, $sd_person, $sd_box);
		if ($sd_target === null) {
			exit('ko-not_authorised (open person)');
		}
		exit('ok-' . json_encode($sd_target, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
	case 'new_person':
		$sd_box = isset($_POST['box']) && in_array($_POST['box'], LABO_SCHOOL_BOXES, true) ? $_POST['box'] : '';
		$sd_target = $sd_box !== '' ? labo_school_new_person($db, $sd_box) : null;
		if ($sd_target === null) {
			exit('ko-not_authorised (new person)');
		}
		exit('ok-' . json_encode($sd_target, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
	default:
		exit('ko-request_not_valid');
}
