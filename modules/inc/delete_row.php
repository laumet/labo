<?php
if (!isset($_POST['row'])) {
	exit('ko-row_not_defined (delete_row 1)');
}

require 'inc/check_hability.php';

require_once 'inc/connect_db.php';

require_once 'inc/constructor_swap_functions.php';

// scope of the writes: only a row the module shows to the user (modules/inc/row_scope.php)
require_once 'inc/row_scope.php';
require_once __DIR__ . '/page_modules.php'; // labo_session_user_roles (super-admins)
$scope_generator = labo_scope_generator($db, $_POST['index']);
if ($scope_generator === null) {
	exit('ko-request_not_valid (delete_row scope)');
}
if (!labo_row_in_scope($db, $scope_generator, $_POST['row'], true)) {
	labo_row_scope_refused($scope_generator, $_POST['row'], 'delete');
}

switch ($_POST['to_do']) {
	case 'delete_row' :
		if (!$authorisation || $authorisation['can_delete'] === 0) {
			exit('ko-not_authorised (delete_row 2)');
		}
		// delete as an entry error: the row and everything linked to it, super-admins only, logical (delete_cascade.php)
		if (isset($_POST['cascade']) && in_array($_POST['cascade'], array('preview', 'run'), true)) {
			if (!in_array('sa', labo_session_user_roles(), true)) {
				exit('ko-not_authorised (delete cascade)');
			}
			require_once __DIR__ . '/delete_cascade.php';
			if ($_POST['cascade'] === 'preview') {
				exit('ok-' . json_encode(labo_cascade_preview($db, $authorisation['table_name'], (int) $_POST['row']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
			}
			$cascade = labo_cascade_run($db, $authorisation['table_name'], (int) $_POST['row'], (int) $scope_generator['id']);
			exit($cascade === true ? 'ok-row_logical_deleted' : $cascade);
		}
		// rows of other tables the module deletes with its row or instead of it (source "delete", save_sources.php)
		require_once __DIR__ . '/save_sources.php';
		$delete_main = true;
		$delete_sources = labo_save_sources_delete_rows($db, $scope_generator, (int) $_POST['row'], labo_save_sources($scope_generator['display']), $delete_main);
		foreach ($delete_sources as $source_row) {
			if (!labo_audit_write($db, 'UPDATE `' . $source_row[0] . '` SET logical_delete = 1 WHERE id = :id', array('id' => $source_row[1]), 'delete',
				array('generator_id' => (int) $scope_generator['id'], 'table' => $source_row[0], 'row_id' => $source_row[1], 'columns' => array('logical_delete')))) {
				exit('ko-fail_logical_deleting_in_db');
			}
		}
		$return_string = $delete_main ? deleteRow($authorisation['table_name'], $_POST['row']) : 'ok-row_logical_deleted';
		// the security save of the row is no longer needed (modules/inc/drafts.php)
		require_once __DIR__ . '/drafts.php';
		if (isset($_SESSION['labo_drafts']) && is_array($_SESSION['labo_drafts'])) {
			labo_draft_forget($_SESSION['labo_drafts'], $_POST['index'], $_POST['row']);
		}
	break;
	default :
		exit('ko-request_not_valid (delete_row)');
		break;
}

if (isset($return_string) && strpos($return_string, 'updatePage') !== false) {
		exit('ok-rs-' . $return_string);
}

if (isset($return_values)) {
	exit('ok-rv-' . json_encode($return_values));
}
if (isset($return_string) && $return_string != '' && $return_string != null) {
	exit('ok-rs-' . $return_string);
}

exit('ok-done'); 
