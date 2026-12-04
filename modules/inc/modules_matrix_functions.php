<?php
// MODULES MATRIX (page_with_modules): every module (generator line) on one line, the pages it is on and the rights of
// each role, without creating the link rows by hand: ticking writes page_modules / module_permissions
//   page:    modules/generator_table_actions/page_modules_matrix.php (module without table, file_include = modules_matrix)
//   actions: modules/inc/modules_matrix.php (to_do modules_matrix); script: modules/js/modules_matrix.js
// the modules "Modules des pages" and "Permissions des modules" stay for the details (position, title of the tab)
// super-admins only; every change is written in the audit log (insert / update / delete of the link row)
// readme: "Modules matrix"
require_once __DIR__ . '/plugin_install.php'; // LABO_PLUGIN_ROW_DEFAULTS, labo_plugin_table_columns, labo_install_page_module
require_once __DIR__ . '/page_modules.php'; // LABO_MENU_BOTTOM
require_once __DIR__ . '/../../inc/audit_functions.php';

const LABO_MATRIX_RIGHTS = array('can_view', 'can_edit', 'can_add', 'can_delete');

// what the page shows: modules, pages, roles, links
function labo_matrix_data ($db) {
	$modules = $db->query('SELECT id, title, table_name, file_include, can_edit, can_add, can_delete FROM generator WHERE logical_delete = 0 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
	$pages = $db->query('SELECT id, title, tab_order, enabled FROM pages WHERE logical_delete = 0 ORDER BY tab_order, id')->fetchAll(PDO::FETCH_ASSOC);
	$roles = $db->query('SELECT id, role_name, role_short_name FROM roles WHERE logical_delete = 0 ORDER BY tab_order, level DESC, id')->fetchAll(PDO::FETCH_ASSOC);
	$on_pages = array();
	foreach ($db->query('SELECT generator_id, page_id FROM page_modules WHERE logical_delete = 0')->fetchAll(PDO::FETCH_ASSOC) as $l) {
		$on_pages[(int) $l['generator_id']][] = (int) $l['page_id'];
	}
	$rights = array();
	foreach ($db->query('SELECT role_id, generator_id, can_view, can_edit, can_add, can_delete FROM module_permissions WHERE logical_delete = 0')->fetchAll(PDO::FETCH_ASSOC) as $l) {
		$rights[(int) $l['generator_id']][(int) $l['role_id']] = labo_matrix_rights_of($l);
	}
	// modules in the order of the menu: first page they are on, then the modules on no page
	$page_order = array();
	foreach ($pages as $i => $p) {
		$page_order[(int) $p['id']] = $i;
	}
	usort($modules, function ($a, $b) use ($on_pages, $page_order) {
		$first = function ($m) use ($on_pages, $page_order) {
			$orders = array();
			foreach (isset($on_pages[(int) $m['id']]) ? $on_pages[(int) $m['id']] : array() as $pid) {
				if (isset($page_order[$pid])) { $orders[] = $page_order[$pid]; }
			}
			return count($orders) > 0 ? min($orders) : PHP_INT_MAX;
		};
		return array($first($a), (int) $a['id']) <=> array($first($b), (int) $b['id']);
	});
	return array('modules' => $modules, 'pages' => $pages, 'roles' => $roles, 'on_pages' => $on_pages, 'rights' => $rights);
}

function labo_matrix_rights_of ($row) {
	$r = array();
	foreach (LABO_MATRIX_RIGHTS as $k) {
		$r[$k] = $row && (int) $row[$k] === 1 ? 1 : 0;
	}
	return $r;
}

// generator line of the matrix itself: sa keeps its view on it (never locked out)
function labo_matrix_self_id ($db) {
	$id = $db->query('SELECT id FROM generator WHERE file_include = "modules_matrix" AND logical_delete = 0 ORDER BY id LIMIT 1')->fetchColumn();
	return $id === false ? null : (int) $id;
}

function labo_matrix_exists ($db, $table, $id) {
	$d = $db->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE id = :id AND logical_delete = 0');
	$d->execute(array('id' => (int) $id));
	return (int) $d->fetchColumn() > 0;
}

// a module on a page or not; returns the pages of the module after the change
function labo_matrix_set_page ($db, $generator_id, $page_id, $on) {
	if (!labo_matrix_exists($db, 'generator', $generator_id) || !labo_matrix_exists($db, 'pages', $page_id)) {
		throw new RuntimeException('matrix.not_found');
	}
	$db->beginTransaction();
	try {
		$d = $db->prepare('SELECT id, logical_delete FROM page_modules WHERE page_id = :p AND generator_id = :g FOR UPDATE');
		$d->execute(array('p' => $page_id, 'g' => $generator_id));
		$row = $d->fetch(PDO::FETCH_ASSOC);
		$before = $row ? labo_history_snapshot($db, 'page_modules', $row['id']) : null; // content history
		$audit = null;
		if ($on && !$row) {
			$db->prepare('INSERT INTO page_modules (page_id, generator_id, position) SELECT :p, :g, COALESCE(MAX(position), 0) + 1 FROM page_modules WHERE page_id = :p2 AND logical_delete = 0')
				->execute(array('p' => $page_id, 'g' => $generator_id, 'p2' => $page_id));
			$audit = array('insert', $db->lastInsertId(), array('page_id', 'generator_id', 'position'));
		} else if ($on && (int) $row['logical_delete'] === 1) {
			$db->prepare('UPDATE page_modules SET logical_delete = 0 WHERE id = :id')->execute(array('id' => $row['id']));
			$audit = array('restore', $row['id'], array('logical_delete'));
		} else if (!$on && $row && (int) $row['logical_delete'] === 0) {
			$db->prepare('UPDATE page_modules SET logical_delete = 1 WHERE id = :id')->execute(array('id' => $row['id']));
			$audit = array('delete', $row['id'], array('logical_delete'));
		}
		if ($audit !== null && (!labo_audit($db, $audit[0], array('table' => 'page_modules', 'row_id' => $audit[1], 'columns' => $audit[2]))
			|| !labo_history_record($db, $audit[0], 'page_modules', $audit[1], $before, labo_history_snapshot($db, 'page_modules', $audit[1])))) {
			throw new RuntimeException('matrix.audit_failed');
		}
		$db->commit();
		labo_audit_release($db);
	} catch (Throwable $e) {
		if ($db->inTransaction()) { $db->rollBack(); }
		labo_audit_release($db);
		throw $e;
	}
	$d = $db->prepare('SELECT page_id FROM page_modules WHERE generator_id = :g AND logical_delete = 0');
	$d->execute(array('g' => $generator_id));
	return array_map('intval', $d->fetchAll(PDO::FETCH_COLUMN));
}

// one right of a role on a module; edit / add / delete need view (given with them), no view removes them all
// returns the rights of the role on the module after the change
function labo_matrix_set_right ($db, $role_id, $generator_id, $right, $on) {
	if (!in_array($right, LABO_MATRIX_RIGHTS, true)) {
		throw new RuntimeException('matrix.not_found');
	}
	if (!labo_matrix_exists($db, 'generator', $generator_id) || !labo_matrix_exists($db, 'roles', $role_id)) {
		throw new RuntimeException('matrix.not_found');
	}
	// the matrix and its page stay visible for sa
	$self = labo_matrix_self_id($db);
	$sa = $db->query('SELECT id FROM roles WHERE role_short_name = "sa"')->fetchColumn();
	if (!$on && $right === 'can_view' && $self !== null && (int) $generator_id === $self && $sa !== false && (int) $role_id === (int) $sa) {
		throw new RuntimeException('matrix.self_lock');
	}
	$db->beginTransaction();
	try {
		$d = $db->prepare('SELECT * FROM module_permissions WHERE role_id = :r AND generator_id = :g FOR UPDATE');
		$d->execute(array('r' => $role_id, 'g' => $generator_id));
		$row = $d->fetch(PDO::FETCH_ASSOC);
		$history_before = $row ? labo_history_snapshot($db, 'module_permissions', $row['id']) : null; // content history
		$before = $row && (int) $row['logical_delete'] === 0 ? labo_matrix_rights_of($row) : labo_matrix_rights_of(null);
		$after = $before;
		$after[$right] = $on ? 1 : 0;
		if ($on && $right !== 'can_view') {
			$after['can_view'] = 1;
		}
		if (!$on && $right === 'can_view') {
			$after = labo_matrix_rights_of(null);
		}
		$changed = array_keys(array_diff_assoc($after, $before));
		if ($row && (int) $row['logical_delete'] === 1) {
			$changed[] = 'logical_delete';
		}
		if (count($changed) > 0) {
			if ($row) {
				$db->prepare('UPDATE module_permissions SET logical_delete = 0, can_view = :can_view, can_edit = :can_edit, can_add = :can_add, can_delete = :can_delete WHERE id = :id')
					->execute($after + array('id' => $row['id']));
				$audit = array('update', $row['id']);
			} else {
				$db->prepare('INSERT INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete) VALUES (:r, :g, :can_view, :can_edit, :can_add, :can_delete)')
					->execute($after + array('r' => $role_id, 'g' => $generator_id));
				$audit = array('insert', $db->lastInsertId());
			}
			if (!labo_audit($db, $audit[0], array('table' => 'module_permissions', 'row_id' => $audit[1], 'columns' => $changed))
				|| !labo_history_record($db, $audit[0], 'module_permissions', $audit[1], $history_before, labo_history_snapshot($db, 'module_permissions', $audit[1]))) {
				throw new RuntimeException('matrix.audit_failed');
			}
		}
		$db->commit();
		labo_audit_release($db);
	} catch (Throwable $e) {
		if ($db->inTransaction()) { $db->rollBack(); }
		labo_audit_release($db);
		throw $e;
	}
	return $after;
}

// generator line of the matrix: a module without table, bottom section of the menu
function labo_matrix_generator_line () {
	return array_merge(LABO_PLUGIN_ROW_DEFAULTS, array(
		'can_not_be_deleted' => 1,
		'title' => '{"en":"Modules and rights","fr":"Modules et droits","de":"Module und Rechte"}',
		'icon' => 'modules_matrix', 'table_name' => '', 'file_include' => 'modules_matrix', 'user_type' => 'sa',
		'form' => '', 'section' => LABO_MENU_BOTTOM, 'position_in_section' => 3, 'request_select' => ''
	));
}

const LABO_MATRIX_PAGE = array('slug' => 'modules_matrix', 'title' => '{"en":"Modules and rights","fr":"Modules et droits","de":"Module und Rechte"}', 'icon' => 'modules_matrix', 'tab_order' => 1002);

// installs the matrix (first setup in page_with_modules, maintenance task upgrade_modules_matrix; safe to run again)
function labo_matrix_install ($db, $dry_run = false, $page_mode = null) {
	$page_mode = $page_mode === null ? labo_page_mode() : $page_mode;
	if (!$page_mode) {
		return array('single_generator_per_page: no pages nor module rights, nothing to install');
	}
	$done = array();
	$id = $db->query('SELECT id FROM generator WHERE file_include = "modules_matrix" ORDER BY id LIMIT 1')->fetchColumn();
	if ($id === false) {
		$done[] = 'generator line Modules and rights: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$line = array_intersect_key(labo_matrix_generator_line(), array_flip(labo_plugin_table_columns($db, 'generator')));
			$keys = array_keys($line);
			$db->prepare('INSERT INTO generator (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($line);
			$id = $db->lastInsertId();
		}
	} else {
		$done[] = 'generator line Modules and rights: already there';
	}
	$page_id = $db->query('SELECT id FROM pages WHERE slug = "' . LABO_MATRIX_PAGE['slug'] . '"')->fetchColumn();
	if ($page_id === false) {
		$done[] = 'page Modules and rights: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$page = array_intersect_key(LABO_MATRIX_PAGE + array('can_not_be_deleted' => 1, 'enabled' => 1), array_flip(labo_plugin_table_columns($db, 'pages')));
			$keys = array_keys($page);
			$db->prepare('INSERT INTO pages (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($page);
			$page_id = $db->lastInsertId();
		}
	} else {
		$done[] = 'page Modules and rights: already there';
	}
	return array_merge($done, labo_install_page_module($db, $page_id, $id, 'Modules and rights', $dry_run));
}
