<?php
// data management mode page_with_modules: menu pages and module permissions of the logged-in user
// (tables pages, page_modules, module_permissions, created by the first setup in this mode)
//
// rights of a module for a user:
//   - visible if one of the user's roles has can_view = 1 for the module (module_permissions)
//   - can_edit / can_add: one of the user's roles has the right AND the generator line allows it
//   - can_delete: one of the user's roles has the right => the can_delete value of the generator line (1 or 2)
// these rights are about modules only: row scope (request_where) and columns (display) stay defined by the generator line

// group permission lines (one per page x module x role of the user) into pages with their modules
// $lines: page_id, page_title, page_order, generator_id, module_title, table_name, position,
//         perm_view, perm_edit, perm_add, perm_delete, g_edit, g_add, g_delete
function labo_group_page_modules ($lines) {
	$pages = array();
	foreach ($lines as $l) {
		if ((int) $l['perm_view'] !== 1) {
			continue;
		}
		$pid = (int) $l['page_id'];
		$gid = (int) $l['generator_id'];
		if (!isset($pages[$pid])) {
			$pages[$pid] = array(
				'id' => $pid,
				'title' => $l['page_title'],
				'icon' => isset($l['page_icon']) ? (string) $l['page_icon'] : '',
				'order' => (int) $l['page_order'],
				'modules' => array()
			);
		}
		if (!isset($pages[$pid]['modules'][$gid])) {
			$pages[$pid]['modules'][$gid] = array(
				'generator_id' => $gid,
				'title' => $l['module_title'],
				'table_name' => $l['table_name'],
				'icon' => isset($l['module_icon']) ? (string) $l['module_icon'] : '',
				'position' => (int) $l['position'],
				'perm_edit' => 0, 'perm_add' => 0, 'perm_delete' => 0,
				'g_edit' => (int) $l['g_edit'], 'g_add' => (int) $l['g_add'], 'g_delete' => (int) $l['g_delete']
			);
		}
		// several roles: a right given by one of them is enough
		$m = &$pages[$pid]['modules'][$gid];
		$m['perm_edit'] = max($m['perm_edit'], (int) $l['perm_edit']);
		$m['perm_add'] = max($m['perm_add'], (int) $l['perm_add']);
		$m['perm_delete'] = max($m['perm_delete'], (int) $l['perm_delete']);
		unset($m);
	}

	// effective rights, order of pages and modules
	foreach ($pages as $pid => $p) {
		foreach ($p['modules'] as $gid => $m) {
			$pages[$pid]['modules'][$gid] = array(
				'generator_id' => $m['generator_id'],
				'title' => $m['title'],
				'table_name' => $m['table_name'],
				'icon' => $m['icon'],
				'position' => $m['position'],
				'can_edit' => ($m['perm_edit'] === 1 && $m['g_edit'] === 1) ? 1 : 0,
				'can_add' => ($m['perm_add'] === 1 && $m['g_add'] === 1) ? 1 : 0,
				'can_delete' => $m['perm_delete'] === 1 ? $m['g_delete'] : 0
			);
		}
		uasort($pages[$pid]['modules'], function ($a, $b) {
			return array($a['position'], $a['generator_id']) <=> array($b['position'], $b['generator_id']);
		});
		// icon of the page in the menu: column icon of the pages table, else icon of its first module that has one
		if ($pages[$pid]['icon'] === '') {
			foreach ($pages[$pid]['modules'] as $m) {
				if ($m['icon'] !== '') {
					$pages[$pid]['icon'] = $m['icon'];
					break;
				}
			}
		}
	}
	uasort($pages, function ($a, $b) {
		return array($a['order'], $a['id']) <=> array($b['order'], $b['id']);
	});
	return $pages;
}

// session authorizations from the grouped pages:
//   authorized[generator_id] (same format as single_generator_per_page) and authorized_pages[page_id] = module ids in order
function labo_page_authorizations ($pages) {
	$authorized = array();
	$authorized_pages = array();
	foreach ($pages as $pid => $p) {
		$authorized_pages[$pid] = array();
		foreach ($p['modules'] as $gid => $m) {
			$authorized_pages[$pid][] = array('generator_id' => $gid, 'title' => $m['title']);
			$authorized[$gid] = array(
				'table_name' => $m['table_name'],
				'can_edit' => $m['can_edit'],
				'can_add' => $m['can_add'],
				'can_delete' => $m['can_delete']
			);
		}
	}
	return array($authorized, $authorized_pages);
}

// actions on the rows of a module: sent from a module shown in a page, so they carry the page id too
const LABO_PAGE_ROW_ACTIONS = array('get_empty_row', 'get_row', 'save_row', 'delete_row', 'restore_row');

// access check of a request index (used by check_hability.php for every read and write)
// returns array('type' => 'homepage' | 'page' | 'module', ...) or null if not authorized
//   page: only to read the page (to_do get_content); module: the authorization of the module
//   $page: id of the page the module is shown in (POST labo_page); required for LABO_PAGE_ROW_ACTIONS, and when given
//   the module must be one of the modules of this page the user can view
function labo_check_page_index ($index, $to_do, $authorized, $authorized_pages, $display_roles, $page = null) {
	$index = (string) $index;
	if ($index === '') {
		return null;
	}
	if (strpos($index, 'homepage_') === 0) {
		return in_array(substr($index, 9), is_array($display_roles) ? $display_roles : array(), true) ? array('type' => 'homepage') : null;
	}
	if (strpos($index, 'page_') === 0) {
		$pid = substr($index, 5);
		if ($to_do !== 'get_content' || !ctype_digit($pid) || !isset($authorized_pages[(int) $pid])) {
			return null;
		}
		return array('type' => 'page', 'page_id' => (int) $pid, 'modules' => $authorized_pages[(int) $pid]);
	}
	if (ctype_digit($index) && isset($authorized[(int) $index])) {
		$page = $page === null ? '' : (string) $page;
		if ($page === '') {
			if (in_array($to_do, LABO_PAGE_ROW_ACTIONS, true)) {
				return null;
			}
			return array('type' => 'module', 'authorisation' => $authorized[(int) $index], 'page_id' => null);
		}
		if (!ctype_digit($page) || !isset($authorized_pages[(int) $page]) ||
			!in_array((int) $index, array_map('intval', array_column($authorized_pages[(int) $page], 'generator_id')), true)
		) {
			return null;
		}
		return array('type' => 'module', 'authorisation' => $authorized[(int) $index], 'page_id' => (int) $page);
	}
	return null;
}

// real roles of the logged-in user (never the "see as" user)
function labo_session_user_roles () {
	$roles = array();
	if (isset($_SESSION['roles']) && is_array($_SESSION['roles'])) {
		foreach ($_SESSION['roles'] as $k => $r) {
			if ($k !== 'max_level' && is_string($r) && $r !== '') {
				$roles[] = $r;
			}
		}
	}
	return $roles;
}

// pages of the menu for the logged-in user, and the session authorizations
function labo_define_pages_menu () {
	global $db;

	$roles = labo_session_user_roles();
	$_SESSION['authorized'] = array();
	$_SESSION['authorized_pages'] = array();
	if (count($roles) === 0) {
		return array();
	}

	$in = array();
	$values = array();
	foreach ($roles as $i => $r) {
		$in[] = ':r' . $i;
		$values['r' . $i] = $r;
	}
	$d_lines = $db->prepare('
		SELECT p.id AS page_id, p.title AS page_title, p.icon AS page_icon, p.tab_order AS page_order,
			g.id AS generator_id, COALESCE(NULLIF(pm.title, ""), g.title) AS module_title, g.table_name, g.icon AS module_icon, pm.position,
			mp.can_view AS perm_view, mp.can_edit AS perm_edit, mp.can_add AS perm_add, mp.can_delete AS perm_delete,
			g.can_edit AS g_edit, g.can_add AS g_add, g.can_delete AS g_delete
		FROM pages AS p
		INNER JOIN page_modules AS pm ON pm.page_id = p.id AND pm.logical_delete = 0
		INNER JOIN generator AS g ON g.id = pm.generator_id AND g.logical_delete = 0
		INNER JOIN module_permissions AS mp ON mp.generator_id = g.id AND mp.logical_delete = 0
		INNER JOIN roles AS r ON r.id = mp.role_id AND r.logical_delete = 0
		WHERE p.enabled = 1 AND p.logical_delete = 0 AND r.role_short_name IN (' . implode(', ', $in) . ')
	');
	$d_lines->execute($values);
	$pages = labo_group_page_modules($d_lines->fetchAll(PDO::FETCH_ASSOC));

	list($_SESSION['authorized'], $_SESSION['authorized_pages']) = labo_page_authorizations($pages);
	return $pages;
}

// bottom section of the menu (always visible, the entries above scroll): no column of its own, a value of 999 or more
//   page_with_modules: pages.tab_order >= 999 (still ordered by tab_order in the bottom section)
//   single_generator_per_page: generator.section >= 999
const LABO_MENU_BOTTOM = 999;

function labo_menu_is_bottom ($value) {
	return is_numeric($value) && (int) $value >= LABO_MENU_BOTTOM;
}

// pages not in the menu (page_with_modules): pages.tab_order below 0; still pages of the user (rights, session
// authorizations): opened in a splash by another page or by the search (js/module_splash.js labPageSplashOpen)
function labo_menu_is_hidden ($value) {
	return is_numeric($value) && (int) $value < 0;
}

// content of a menu entry (bloc): title, then its icon (column icon of the generator, modules/inc/save_actions.php)
// $icon: name of the icon (users, plugin:x) or a web address (home icon of LABO); '' => no icon
// when the menu is too narrow for the titles, css shows only the icons (.bloc_letters: first letters, if no icon)
// $i18n: text key of the title (on the span: labTranslate replaces the text of the element, never the icon)
// $lang_attr: data-lang-text of a translated title (labo_text_attr), the title given being the text of the page language
function labo_menu_bloc_content ($title, $icon = '', $i18n = '', $lang_attr = '') {
	require_once __DIR__ . '/save_actions.php';
	$url = strpos($icon, '/') !== false ? $icon : labo_icon_url($icon);
	$text = trim(strip_tags($title));
	$letters = function_exists('mb_substr') ? mb_strtoupper(mb_substr($text, 0, 2)) : strtoupper(substr($text, 0, 2));
	$html = '<span class="bloc_title"' . ($i18n !== '' ? ' data-i18n="' . htmlspecialchars($i18n, ENT_QUOTES, 'UTF-8') . '"' : '') . $lang_attr . '>' . $title . '</span>';
	if ($url !== '') {
		$html .= '<blocicon style="--icon: url(\'' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '\')"></blocicon>';
	} else {
		$html .= '<blocicon class="bloc_letters">' . htmlspecialchars($letters, ENT_QUOTES, 'UTF-8') . '</blocicon>';
	}
	return $html;
}

// DISPLAY OF THE MODULES OF A PAGE (page_with_modules): column pages.display, "mode|complement"
//   empty or 1             tabs: one tab per module in the top bar (default)
//   2                      sections: the modules one under the other, each one a title line that opens and closes
//                          it; all open
//   2|first                sections, the first one open
//   2|none                 sections, all closed
//   2|module,module,...    sections, only the modules listed open (generator id or text_id), the others show their
//                          title line only; a closed section loads its module when it is opened
// field of the module Pages: a select with these choices (labo_page_display_field, account/inc/first_setup.php), a list of modules written in the
// database stays as an option of its own (keep_unknown_value)
//   another value          tabs (a mode to come is read as tabs until it exists)
// the sections a user opens or closes stay so for the session (js/script.js labSections*)
// readme: "Display of the modules of a page"
const LABO_PAGE_DISPLAY_MODES = array('1' => 'tabs', '2' => 'sections');

// array('mode' => 'tabs' | 'sections', 'open' => null (all) or list of generator ids / text_ids)
function labo_page_display ($value) {
	$value = is_scalar($value) ? trim((string) $value) : '';
	$parts = explode('|', $value, 2);
	$mode = isset(LABO_PAGE_DISPLAY_MODES[$parts[0]]) ? LABO_PAGE_DISPLAY_MODES[$parts[0]] : 'tabs';
	$open = null;
	if ($mode === 'sections' && isset($parts[1]) && trim($parts[1]) !== '') {
		$open = array();
		foreach (explode(',', $parts[1]) as $m) {
			$m = trim($m);
			if (preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $m)) {
				$open[] = $m;
			}
		}
	}
	return array('mode' => $mode, 'open' => $open);
}

// the column pages.display exists (installation made before it: task upgrade_page_display of the page Maintenance)
function labo_pages_have_display ($db) {
	static $has = null;
	if ($has === null) {
		$d = $db->query('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = "pages" AND column_name = "display"');
		$has = (int) $d->fetchColumn() === 1;
	}
	return $has;
}

// display of a page (tabs if the column is missing)
function labo_page_display_of ($db, $page_id) {
	if (!labo_pages_have_display($db)) {
		return labo_page_display('');
	}
	$d = $db->prepare('SELECT display FROM pages WHERE id = :id');
	$d->execute(array('id' => (int) $page_id));
	$value = $d->fetchColumn();
	$d->closeCursor();
	return labo_page_display($value === false ? '' : $value);
}

// generator ids of the modules open on a sections page: $asked (POST sections: ids the user has open, comma list) or
// else the definition ('open' of labo_page_display); $modules: generator id => text_id of the modules of the page
function labo_page_sections_open (array $display, array $modules, $asked = null) {
	if (is_string($asked) && preg_match('/^[0-9,]{0,2000}$/D', $asked)) {
		return array_values(array_intersect(array_keys($modules), array_map('intval', array_filter(explode(',', $asked), 'strlen'))));
	}
	if ($display['open'] === null) {
		return array_keys($modules);
	}
	if ($display['open'] === array('first')) {
		return count($modules) > 0 ? array((int) array_keys($modules)[0]) : array();
	}
	if ($display['open'] === array('none')) {
		return array();
	}
	$open = array();
	foreach ($modules as $gid => $text_id) {
		if (in_array((string) $gid, $display['open'], true) || ($text_id !== null && $text_id !== '' && in_array((string) $text_id, $display['open'], true))) {
			$open[] = (int) $gid;
		}
	}
	return $open;
}

