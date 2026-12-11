<?php
// DIRECTORY OF THE PERSONS, plugin school (page_persons.php, plugin_from_labo_swap.php job open_person): the persons the
// logged-in user can open, in three boxes:
//   students => persons of the children shown by the module Identity of the page Students (else the module Children)
//   team     => persons of the staff shown by the module Identity of the page Educational team (else the module Staff)
//   externs  => the other persons: guardians shown by the module Parents and legal guardians (else the module
//               Guardians), and the persons of the module Persons; never a child or a staff member
// A box is there only if the user has one of its modules (session authorizations); the rows are those of the scope of
// the module (row_scope.php labo_scope_ids, one query per module). A click opens the page of the person in a splash
// (modules/js/module_splash.js labPageSplashOpen), with the targets and filters of the search (search.php).
// The + of a box (labo_school_new_person) opens the same page empty, with a new row in its Identity module (Persons for
// the externs); once saved, the splash shows the page of the new person.
require_once __DIR__ . '/../../modules/inc/search_functions.php';
require_once __DIR__ . '/search.php';

const LABO_SCHOOL_BOXES = array('students', 'team', 'externs');

// generator line of a module the user has, else null ($cache: lines already read)
function labo_school_dir_module ($db, $text_id, array &$cache) {
	$g = labo_search_generator($db, $text_id, $cache);
	return labo_search_module_allowed($g) ? $g : null;
}

// person ids of the rows of the first module the user has: array(text_id => column of the person id ('id': the row is
// the person)), null if the user has none of them
function labo_school_dir_persons ($db, array $modules, array &$cache) {
	foreach ($modules as $text_id => $column) {
		$g = labo_school_dir_module($db, $text_id, $cache);
		if ($g === null) {
			continue;
		}
		$ids = labo_scope_ids($db, $g);
		if (!is_array($ids) || count($ids) === 0) {
			return array();
		}
		if ($column === 'id') {
			return $ids;
		}
		$d = $db->query('SELECT DISTINCT ' . $column . ' FROM ' . $g['table_name'] . ' WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')');
		return array_map('intval', array_filter($d->fetchAll(PDO::FETCH_COLUMN), function ($v) { return $v !== null; }));
	}
	return null;
}

// the boxes: box => array of array('id', 'lastname', 'firstname'), only the boxes the user has
function labo_school_directory ($db) {
	$cache = array();
	$ids = array(
		'students' => labo_school_dir_persons($db, array('school_student_identity' => 'id', 'school_child' => 'person_id'), $cache),
		'team' => labo_school_dir_persons($db, array('school_team_identity' => 'id', 'school_staff' => 'person_id'), $cache)
	);
	$guardians = labo_school_dir_persons($db, array('school_student_guardians' => 'person_id', 'school_guardian' => 'person_id'), $cache);
	$persons = labo_school_dir_persons($db, array('person' => 'id'), $cache);
	if ($guardians === null && $persons === null) {
		$ids['externs'] = null;
	} else {
		// a child or a staff member is never an extern
		$roles = $db->query('SELECT person_id FROM school_child WHERE logical_delete = 0 UNION SELECT person_id FROM school_staff WHERE logical_delete = 0')->fetchAll(PDO::FETCH_COLUMN);
		$ids['externs'] = array_values(array_diff(array_unique(array_merge($guardians ?: array(), $persons ?: array())), array_map('intval', $roles)));
	}
	$boxes = array();
	foreach ($ids as $box => $list) {
		if ($list === null) {
			continue;
		}
		$boxes[$box] = array();
		if (count($list) === 0) {
			continue;
		}
		$d = $db->query('SELECT id, lastname, firstname FROM person WHERE logical_delete = 0 AND erased_on IS NULL AND id IN ('
			. implode(',', array_map('intval', array_unique($list))) . ') ORDER BY lastname, firstname, id');
		$boxes[$box] = $d->fetchAll(PDO::FETCH_ASSOC);
	}
	return $boxes;
}

// target of a person opened from a box (kinds preferred by box, then any): the result checked by the core
// (labo_search_target: module of the user, row in its scope), null if the user can't open the person
function labo_school_open_person ($db, $person_id, $box) {
	$prefer = array('students' => array('child'), 'team' => array('staff'), 'externs' => array('guardian', 'person'));
	$order = isset($prefer[$box]) ? $prefer[$box] : array();
	$results = labo_school_results_of_person($db, $person_id);
	usort($results, function ($a, $b) use ($order) {
		$ra = array_search($a['kind'], $order, true);
		$rb = array_search($b['kind'], $order, true);
		return ($ra === false ? 99 : $ra) <=> ($rb === false ? 99 : $rb);
	});
	$cache = array();
	foreach ($results as $result) {
		$target = labo_search_target($db, $result, $cache);
		if ($target !== null) {
			return $target;
		}
	}
	return null;
}

// page splash to add a person to a box: the page of the box with its modules filtered on nothing (id 0) and a new row
// in its first module (after_new: once saved, js shows the page of the new person, plugins/school/scripts.php); null
// if the user can't add a row to that module
function labo_school_new_person ($db, $box) {
	$plans = array(
		'students' => array('school_student_identity', labo_school_child_filters(0, 0)),
		'team' => array('school_team_identity', labo_school_staff_filters(0, 0)),
		'externs' => array('person', array('person' => array('id', 0)))
	);
	if (!isset($plans[$box])) {
		return null;
	}
	$cache = array();
	$g = labo_school_dir_module($db, $plans[$box][0], $cache);
	// a past view date is read only (inc/basis_functions.php labo_view_date)
	if ($g === null || empty($_SESSION['authorized'][(int) $g['id']]['can_add']) || labo_view_date_read_only()) {
		return null;
	}
	$index = labo_search_menu_index($g['id']);
	if ($index === null) {
		return null;
	}
	$filters = array();
	foreach ($plans[$box][1] as $text_id => $filter) {
		$fg = labo_school_dir_module($db, $text_id, $cache);
		$column = $fg !== null ? labo_content_filter_column($fg['display'], $filter[0]) : null;
		if ($column !== null) {
			$filters[(int) $fg['id']] = array($column, (string) $filter[1]);
		}
	}
	$labels = array('students' => 'school.dir_new_student', 'team' => 'school.dir_new_team', 'externs' => 'school.dir_new_extern');
	return array('label' => html_entity_decode(labo_t($labels[$box]), ENT_QUOTES, 'UTF-8'), 'detail' => '', 'index' => $index, 'module' => (int) $g['id'],
		'filters' => (object) $filters, 'add' => true, 'after_new' => 'schoolNewPersonSaved', 'box' => $box);
}
