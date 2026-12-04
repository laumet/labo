<?php
if (!isset($_POST['row'])) {
	exit('ko-row_not_defined (restore_row 1)');
}

require 'inc/check_hability.php';

require_once 'inc/connect_db.php';

require_once 'inc/constructor_swap_functions.php';

// scope of the writes: only a row the module shows to the user (modules/inc/row_scope.php)
require_once 'inc/row_scope.php';
$scope_generator = labo_scope_generator($db, $_POST['index']);
if ($scope_generator === null) {
	exit('ko-request_not_valid (restore_row scope)');
}
if (!labo_row_in_scope($db, $scope_generator, $_POST['row'])) {
	labo_row_scope_refused($scope_generator, $_POST['row'], 'restore');
}

switch ($_POST['to_do']) {
	case 'restore_row' :
		if ($authorisation && $authorisation['can_delete'] !== 0) {
			restoreRow($authorisation['table_name'], $_POST['row']);
		} else {
			exit('ko-not_authorised (restore_row 2)');
		}
	break;
}
exit('ko-request_not_valid (restore_row 2)');