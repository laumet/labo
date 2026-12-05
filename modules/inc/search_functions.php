<?php
// SEARCH OF THE TOP BAR: a field before "see as" and the languages (modules/inc/top_bar.php, js/search.js) that finds
// rows given by the plugins and opens the page that shows them, its modules filtered on the row found.
// A plugin offers a search with plugins/<name>/search.php, which defines labo_search_<name>($db, $q): a list of
//   array(
//     'label'   => text of the result (plain text, never HTML),
//     'detail'  => plain text or a text per language {"en": .., "fr": .., "de": ..},
//     'module'  => text_id of the module that shows the row found,
//     'row'     => id of the row in the table of this module,
//     or 'targets' => array(array(text_id, row id), ...): modules in order of preference, the first one the user can
//                  open is used (e.g. the module Identity of the page Students, else the module Children)
//     'filters' => array(text_id => array(column, value), ...): the modules of the page filtered (the module of the
//                  row included); a module of the page without a filter shows all its rows
//   )
// The core keeps a result only if the user has the module (session authorizations) and the row is one of the rows
// the module shows to the user (row_scope.php: request_where, request_values). Page opened: in page_with_modules the
// first page of the menu with the module (page_<id>), else the module itself. A filter is refused on a column the
// module doesn't show (labo_content_filter_column). The plugin is used only when its lines are installed.
// readme: "Search of the top bar"
require_once __DIR__ . '/row_scope.php';

const LABO_SEARCH_MIN_LENGTH = 2;
const LABO_SEARCH_MAX_LENGTH = 60;
const LABO_SEARCH_MAX_RESULTS = 20;

// plugins with a search whose lines are installed (generator.source_plugin)
function labo_search_providers ($db, $root) {
	static $cache = array();
	$key = (string) $root;
	if (isset($cache[$key])) {
		return $cache[$key];
	}
	$names = array();
	try {
		$installed = $db->query('SELECT DISTINCT source_plugin FROM generator WHERE source_plugin IS NOT NULL AND logical_delete = 0')->fetchAll(PDO::FETCH_COLUMN);
	} catch (PDOException $e) {
		// installation without plugin lines (column source_plugin added by the first plugin installed)
		$installed = array();
	}
	foreach ($installed as $name) {
		if (is_string($name) && preg_match('/^[A-Za-z0-9_-]+$/D', $name) && is_file($root . '/plugins/' . $name . '/search.php')) {
			$names[] = $name;
		}
	}
	sort($names, SORT_STRING);
	return $cache[$key] = $names;
}

// the search field is shown (top bar)
function labo_search_available ($db, $root) {
	return count(labo_search_providers($db, $root)) > 0;
}

// text searched: spaces made single, trimmed, cut; null if too short
function labo_search_query ($q) {
	if (!is_string($q)) {
		return null;
	}
	$q = trim(preg_replace('/\s+/u', ' ', $q) ?? '');
	if (mb_strlen($q) < LABO_SEARCH_MIN_LENGTH) {
		return null;
	}
	return mb_substr($q, 0, LABO_SEARCH_MAX_LENGTH);
}

// words of a search for the LIKE of the plugins: at most 4, % and _ escaped (\ is the escape of LIKE)
function labo_search_words ($q) {
	$words = array();
	foreach (explode(' ', (string) $q) as $w) {
		if ($w !== '') {
			$words[] = '%' . addcslashes($w, '\\%_') . '%';
		}
	}
	return array_slice($words, 0, 4);
}

// generator line of a text_id ($cache: lines already read by this search)
function labo_search_generator ($db, $text_id, array &$cache) {
	if (!is_string($text_id) || $text_id === '') {
		return null;
	}
	if (!array_key_exists($text_id, $cache)) {
		$d = $db->prepare('SELECT * FROM generator WHERE text_id = :t AND logical_delete = 0 LIMIT 1');
		$d->execute(array('t' => $text_id));
		$cache[$text_id] = $d->fetch(PDO::FETCH_ASSOC) ?: null;
		$d->closeCursor();
	}
	return $cache[$text_id];
}

// the module is one the user has (session authorizations, both modes)
function labo_search_module_allowed ($generator) {
	return is_array($generator) && isset($_SESSION['authorized']) && is_array($_SESSION['authorized'])
		&& isset($_SESSION['authorized'][(int) $generator['id']]);
}

// index of the menu entry that opens the module: page_<id> (first page of the menu with it) or the module id
function labo_search_menu_index ($generator_id) {
	if (!labo_page_mode()) {
		return (string) (int) $generator_id;
	}
	$pages = isset($_SESSION['authorized_pages']) && is_array($_SESSION['authorized_pages']) ? $_SESSION['authorized_pages'] : array();
	foreach ($pages as $pid => $modules) {
		if (is_array($modules) && in_array((int) $generator_id, array_map('intval', array_column($modules, 'generator_id')), true)) {
			return 'page_' . (int) $pid;
		}
	}
	return null;
}

// result of a plugin checked and made ready for the browser, null if the user can't open it
function labo_search_target ($db, $result, array &$cache = array()) {
	if (!is_array($result) || !isset($result['label']) || !is_scalar($result['label'])) {
		return null;
	}
	$targets = isset($result['targets']) && is_array($result['targets']) ? $result['targets']
		: (isset($result['module'], $result['row']) ? array(array($result['module'], $result['row'])) : array());
	$generator = null;
	$index = null;
	foreach ($targets as $target) {
		if (!is_array($target) || count($target) !== 2 || !is_string($target[0]) || !ctype_digit((string) $target[1])) {
			continue;
		}
		$g = labo_search_generator($db, $target[0], $cache);
		if (!labo_search_module_allowed($g) || !labo_row_in_scope($db, $g, (int) $target[1])) {
			continue;
		}
		$index = labo_search_menu_index($g['id']);
		if ($index !== null) {
			$generator = $g;
			break;
		}
	}
	if ($generator === null) {
		return null;
	}
	$filters = array();
	$asked = isset($result['filters']) && is_array($result['filters']) ? $result['filters'] : array();
	foreach ($asked as $text_id => $filter) {
		$g = labo_search_generator($db, (string) $text_id, $cache);
		if (!labo_search_module_allowed($g) || !is_array($filter) || count($filter) !== 2 || !is_scalar($filter[1])) {
			continue;
		}
		$column = labo_content_filter_column($g['display'], $filter[0] ?? null);
		if ($column !== null) {
			$filters[(int) $g['id']] = array($column, (string) $filter[1]);
		}
	}
	$detail = isset($result['detail']) ? $result['detail'] : '';
	if (is_array($detail)) {
		$detail = array_filter($detail, function ($t, $l) { return is_string($l) && preg_match('/^[a-z]{2}$/D', $l) && is_scalar($t); }, ARRAY_FILTER_USE_BOTH);
	} else {
		$detail = is_scalar($detail) ? (string) $detail : '';
	}
	return array('label' => (string) $result['label'], 'detail' => $detail, 'index' => $index, 'module' => (int) $generator['id'], 'filters' => (object) $filters);
}

// search of the logged-in user (never the "see as" user: the session authorizations)
function labo_search_run ($db, $q, $root) {
	$q = labo_search_query($q);
	if ($q === null) {
		return array();
	}
	$out = array();
	$cache = array();
	foreach (labo_search_providers($db, $root) as $name) {
		require_once $root . '/plugins/' . $name . '/search.php';
		$function = 'labo_search_' . str_replace('-', '_', $name);
		if (!function_exists($function)) {
			continue;
		}
		try {
			$results = $function($db, $q);
		} catch (Throwable $e) {
			labo_log('database', 'Search of a plugin failed.', array('plugin' => $name, 'error' => $e->getMessage()));
			continue;
		}
		foreach (is_array($results) ? $results : array() as $result) {
			$item = labo_search_target($db, $result, $cache);
			if ($item !== null) {
				$out[] = $item;
				if (count($out) >= LABO_SEARCH_MAX_RESULTS) {
					break 2;
				}
			}
		}
	}
	return $out;
}

// filters of a page opened by a search (POST filters, JSON {"generator id": [column, value]}): generator id =>
// array('column' => , 'value' => ); the column is checked by defineContent (labo_content_filter_column)
function labo_search_post_filters ($post) {
	if (!isset($post['filters']) || !is_string($post['filters']) || strlen($post['filters']) > 4000) {
		return array();
	}
	$filters = json_decode($post['filters'], true);
	$out = array();
	foreach (is_array($filters) ? $filters : array() as $gid => $f) {
		if (ctype_digit((string) $gid) && is_array($f) && count($f) === 2 && isset($f[0]) && is_string($f[0]) && isset($f[1]) && is_scalar($f[1])) {
			$out[(int) $gid] = array('column' => $f[0], 'value' => (string) $f[1]);
		}
	}
	return $out;
}
