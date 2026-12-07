<?php
require_once 'inc/connect_db.php';

require_once 'inc/check_hability.php';

require_once 'inc/constructor_swap_functions.php';

require_once 'inc/search_functions.php';

$content = '';
$display_mode = '';
$see_as = false;
if (isset($_POST['see_as']) && $_SESSION['roles']['max_level'] >= 90) {
    // get all values for user (id_name, lastname and username), roles: columns per role, "ROLE=>" (labo_view_roles)
	$d_sa = $db->prepare('SELECT id, name, lastname, username, roles FROM users WHERE id = :id');
    $d_sa->execute(array('id' => $_POST['see_as']));
    $see_as = $d_sa->fetch(PDO::FETCH_ASSOC);
    $d_sa->closeCursor();
}
// audit log (inc/audit_functions.php): a "see as" preview, the views of sensitive modules (table with encrypted columns)
$audit_see_as = $see_as && $see_as['id'] != $_SESSION['user']['id'] ? (int) $see_as['id'] : null;
if ($audit_see_as !== null && $_POST['to_do'] === 'get_content') {
	labo_audit($db, 'see_as', array('see_as_user_id' => $audit_see_as, 'generator_id' => is_numeric($_POST['index']) ? $_POST['index'] : null));
}

// page opened by the search of the top bar: modules filtered on the row found (generator id => column, value)
$search_filters = labo_search_post_filters($_POST);

switch ($_POST['to_do']) {
	case 'get_content' :
		if (strpos($_POST['index'], 'homepage_') !== false) {
			defineHomePageUser(substr($_POST['index'], 9));
		} else if (isset($_POST['module_splash'])) {
			// module opened in a splash by an input module, filtered on a value (js/module_splash.js)
			labo_module_splash_content($_POST['index']);
			labo_audit_module_view($db, $_POST['index'], 'view', null, $audit_see_as);
		} else if (isset($page_access) && $page_access['type'] === 'page' && ($page_display = labo_page_display_of($db, $page_access['page_id']))['mode'] === 'sections') {
			// page_with_modules, display 2 (pages.display, modules/inc/page_modules.php): the modules one under the other,
			// each one a section with its title line; only the open ones are loaded, a closed one is loaded when it is
			// opened (js/script.js labSectionOpen: get_content of the module with labo_page)
			$section_ids = array_map('intval', array_column($page_access['modules'], 'generator_id'));
			$section_text_ids = count($section_ids) > 0
				? $db->query('SELECT id, text_id FROM generator WHERE id IN (' . implode(',', $section_ids) . ')')->fetchAll(PDO::FETCH_KEY_PAIR) : array();
			$section_modules = array();
			foreach ($section_ids as $gid) {
				$section_modules[$gid] = isset($section_text_ids[$gid]) ? $section_text_ids[$gid] : null;
			}
			$sections_open = labo_page_sections_open($page_display, $section_modules, isset($_POST['sections']) ? $_POST['sections'] : null);
			$content .= '<pagesections page="' . (int) $page_access['page_id'] . '">';
			foreach ($page_access['modules'] as $module) {
				$gid = (int) $module['generator_id'];
				$open = in_array($gid, $sections_open, true);
				$tab_langs = labo_text_langs($module['title']);
				$content .= '<pagesection key="module_' . $gid . '"' . ($open ? ' open' : '') . '>';
				$content .= '<pagesectionhead role="button" tabindex="0"><span' . labo_text_attr($tab_langs ? array_map(function ($t) { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }, $tab_langs) : null) . '>'
					. htmlspecialchars(labo_text($module['title']), ENT_QUOTES, 'UTF-8') . '</span></pagesectionhead>';
				$content .= '<module index="' . $gid . '" page="' . (int) $page_access['page_id'] . '" key="module_' . $gid . '"' . ($open ? '' : ' unloaded') . '>';
				if ($open) {
					$labo_content_filter = isset($search_filters[$gid]) ? $search_filters[$gid] : null;
					defineContent($gid);
					labo_audit_module_view($db, $gid, 'view', null, $audit_see_as);
				}
				$content .= '</module></pagesection>';
			}
			$content .= '</pagesections>';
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
				$labo_content_filter = isset($search_filters[(int) $module['generator_id']]) ? $search_filters[(int) $module['generator_id']] : null;
				defineContent($module['generator_id']);
				labo_audit_module_view($db, $module['generator_id'], 'view', null, $audit_see_as);
				$content .= '</module>';
			}
		} else {
			$labo_content_filter = ctype_digit((string) $_POST['index']) && isset($search_filters[(int) $_POST['index']]) ? $search_filters[(int) $_POST['index']] : null;
			defineContent($_POST['index']);
			labo_audit_module_view($db, $_POST['index'], 'view', null, $audit_see_as);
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
			labo_audit_module_view($db, $_POST['index'], 'view_row', $_POST['row'], $audit_see_as);
		} else {
			exit('ko-request_not_valid');
		}
		break;
}

exit('ok-' . $content);