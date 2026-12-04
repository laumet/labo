<?php
require_once 'inc/connect_db.php';

require_once 'inc/check_hability.php';

require_once 'inc/constructor_swap_functions.php';

$content = '';
$display_mode = '';
$see_as = false;
if (isset($_POST['see_as']) && $_SESSION['roles']['max_level'] >= 90) {
    // get all values for user (id_name, lastname and username)
	$d_sa = $db->prepare('SELECT id, name, lastname, username FROM users WHERE id = :id');
    $d_sa->execute(array('id' => $_POST['see_as']));
    $see_as = $d_sa->fetch(PDO::FETCH_ASSOC);
    $d_sa->closeCursor();
    $d_sa->closeCursor();
}

switch ($_POST['to_do']) {
	case 'get_content' :
		if (strpos($_POST['index'], 'homepage_') !== false) {
			defineHomePageUser(substr($_POST['index'], 9));
		} else if (isset($_POST['module_splash'])) {
			// module opened in a splash by an input module, filtered on a value (js/module_splash.js)
			labo_module_splash_content($_POST['index']);
		} else if (isset($page_access) && $page_access['type'] === 'page') {
			// page_with_modules: the modules of the page the user can view (checked in check_hability.php), in order
			// one headertab per module, moved to the top bar by js/script.js labSetContent()
			$content .= '<headertabs class="module_tabs">';
			foreach ($page_access['modules'] as $i_module => $module) {
				// translated title {"fr": ..., "en": ...}: text of the page language, the others for the switcher (labo_text)
				$tab_langs = labo_text_langs($module['title']);
				$content .= '<headertab key="module_' . (int) $module['generator_id'] . '"' . ($i_module === 0 ? ' active' : '')
					. labo_text_attr($tab_langs ? array_map(function ($t) { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }, $tab_langs) : null) . '>';
				$content .= htmlspecialchars(labo_text($module['title']), ENT_QUOTES, 'UTF-8') . '</headertab>';
			}
			$content .= '</headertabs>';
			foreach ($page_access['modules'] as $i_module => $module) {
				// page id on each module: the row actions send it with the module id (js/script.js labAppendPage)
				$content .= '<module index="' . (int) $module['generator_id'] . '" page="' . (int) $page_access['page_id'] . '" key="module_' . (int) $module['generator_id'] . '"';
				$content .= $i_module > 0 ? ' class="hidden">' : '>';
				defineContent($module['generator_id']);
				$content .= '</module>';
			}
		} else {
			defineContent($_POST['index']);
		}
	break;
	case 'get_empty_row':
		if ($authorisation['can_add'] === 1) {
			if (isset($generator_row)) {
				defineEmptyRow(false, $generator_row);
			} else {
				defineEmptyRow($_POST['index']);
			}
		} else {
			exit('ko-not_authorised (get_content 1)');
		}
	break;
	case 'get_row' :
		if (isset($_POST['row'])) {
			defineRow($_POST['index'], $_POST['row']);
		} else {
			exit('ko-request_not_valid');
		}
		break;
}

exit('ok-' . $content);