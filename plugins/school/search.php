<?php
// SEARCH OF THE TOP BAR, plugin school (modules/inc/search_functions.php): persons by last name and first name (the
// staff also by visa), one result per role of the person:
//   child    => page Students (module Identity; else the module Children), the modules of the child filtered on them
//   staff    => page Educational team (module Identity; else the module Staff), the modules of the staff member filtered
//   guardian => page Students, tab Parents and legal guardians, the modules of the child filtered on the child
//   a person with none of these roles => module Persons
// Only clear columns are searched (an encrypted column can't be); an erased person (erased_on) is never found.
// The core keeps a result only if the user has the module and the row is in its scope (request_where).

const LABO_SCHOOL_SEARCH_LIMIT = 20;

// SQL condition: every word in one of the columns; one placeholder name per use (native prepares, connect_db.php)
function labo_school_search_where (array $words, array $columns, $prefix, array &$values) {
	$and = array();
	foreach ($words as $i => $w) {
		$or = array();
		foreach ($columns as $j => $c) {
			$name = $prefix . $i . '_' . $j;
			$or[] = $c . ' LIKE :' . $name;
			$values[$name] = $w;
		}
		$and[] = '(' . implode(' OR ', $or) . ')';
	}
	return implode(' AND ', $and);
}

function labo_school_search_rows ($db, $sql, array $values) {
	$d = $db->prepare($sql . ' LIMIT ' . LABO_SCHOOL_SEARCH_LIMIT);
	$d->execute($values);
	$rows = $d->fetchAll(PDO::FETCH_ASSOC);
	$d->closeCursor();
	return $rows;
}

// text per language with an addition (class of the child, name of the child)
function labo_school_search_detail (array $texts, $add) {
	$add = trim((string) $add);
	if ($add === '') {
		return $texts;
	}
	foreach ($texts as $l => $t) {
		$texts[$l] = $t . ' · ' . $add;
	}
	return $texts;
}

function labo_school_child_filters ($child_id, $person_id) {
	return array(
		'school_student_identity' => array('id', $person_id),
		'school_student_guardians' => array('child_id', $child_id),
		'school_student_comments' => array('child_id', $child_id),
		'school_child' => array('id', $child_id),
		'school_enrolment' => array('child_id', $child_id),
		'school_guardian' => array('child_id', $child_id),
		'school_child_staff' => array('child_id', $child_id)
	);
}

function labo_school_staff_filters ($staff_id, $person_id) {
	return array(
		'school_team_identity' => array('id', $person_id),
		'school_staff' => array('id', $staff_id),
		'school_qualification' => array('staff_id', $staff_id),
		'school_engagement' => array('staff_id', $staff_id),
		'school_assignment' => array('staff_id', $staff_id),
		'school_child_staff' => array('staff_id', $staff_id)
	);
}

function labo_search_school ($db, $q) {
	$words = labo_search_words($q);
	if (count($words) === 0) {
		return array();
	}
	return labo_school_person_results($db, function (array $columns, $prefix, array &$values) use ($words) {
		return labo_school_search_where($words, $columns, $prefix, $values);
	});
}

// results of one person (directory of the persons, page_persons.php): same targets and filters as the search
function labo_school_results_of_person ($db, $person_id) {
	return labo_school_person_results($db, function (array $columns, $prefix, array &$values) use ($person_id) {
		$values[$prefix . 'pid'] = (int) $person_id;
		return 'p.id = :' . $prefix . 'pid';
	});
}

// results of the persons matching a condition: $cond(columns searched, placeholder prefix, &values) => SQL on p.;
// each result has a kind: child, staff, guardian, person
function labo_school_person_results ($db, callable $cond) {
	$results = array();
	$name = function ($r) { return trim($r['lastname'] . ' ' . $r['firstname']); };
	$person_ok = 'p.logical_delete = 0 AND p.erased_on IS NULL';

	// children, with their last class
	$values = array();
	$where = $cond(array('p.lastname', 'p.firstname'), 'c', $values);
	$rows = labo_school_search_rows($db, '
		SELECT c.id, c.person_id, p.lastname, p.firstname,
			(SELECT CONCAT_WS(" ", cl.name, y.label) FROM school_enrolment e JOIN school_class cl ON cl.id = e.class_id JOIN school_year y ON y.id = cl.year_id
				WHERE e.child_id = c.id AND e.logical_delete = 0 ORDER BY y.start_date DESC LIMIT 1) AS class_name
		FROM school_child c JOIN person p ON p.id = c.person_id
		WHERE c.logical_delete = 0 AND ' . $person_ok . ' AND ' . $where . '
		ORDER BY p.lastname, p.firstname', $values);
	foreach ($rows as $r) {
		$results[] = array('kind' => 'child', 'label' => $name($r), 'detail' => labo_school_search_detail(array('en' => 'Child', 'fr' => 'Enfant', 'de' => 'Kind'), $r['class_name']),
			'targets' => array(array('school_student_identity', (int) $r['person_id']), array('school_child', (int) $r['id'])),
			'filters' => labo_school_child_filters((int) $r['id'], (int) $r['person_id']));
	}

	// staff
	$values = array();
	$where = $cond(array('p.lastname', 'p.firstname', 's.visa'), 's', $values);
	$rows = labo_school_search_rows($db, '
		SELECT s.id, s.person_id, s.visa, p.lastname, p.firstname
		FROM school_staff s JOIN person p ON p.id = s.person_id
		WHERE s.logical_delete = 0 AND ' . $person_ok . ' AND ' . $where . '
		ORDER BY p.lastname, p.firstname', $values);
	foreach ($rows as $r) {
		$sid = (int) $r['id'];
		$results[] = array('kind' => 'staff', 'label' => $name($r) . ($r['visa'] !== null && $r['visa'] !== '' ? ' (' . $r['visa'] . ')' : ''),
			'detail' => array('en' => 'Staff', 'fr' => 'Personnel', 'de' => 'Personal'),
			'targets' => array(array('school_team_identity', (int) $r['person_id']), array('school_staff', $sid)),
			'filters' => labo_school_staff_filters($sid, (int) $r['person_id']));
	}

	// guardians: the page of their child
	$values = array();
	$where = $cond(array('p.lastname', 'p.firstname'), 'g', $values);
	$rows = labo_school_search_rows($db, '
		SELECT g.id, g.child_id, c.person_id AS child_person_id, p.lastname, p.firstname, CONCAT_WS(" ", pc.firstname, pc.lastname) AS child_name
		FROM school_guardian g JOIN person p ON p.id = g.person_id
			JOIN school_child c ON c.id = g.child_id AND c.logical_delete = 0 JOIN person pc ON pc.id = c.person_id
		WHERE g.logical_delete = 0 AND ' . $person_ok . ' AND ' . $where . '
		ORDER BY p.lastname, p.firstname', $values);
	foreach ($rows as $r) {
		$results[] = array('kind' => 'guardian', 'label' => $name($r), 'detail' => array('en' => 'Guardian of ' . $r['child_name'], 'fr' => 'Représentant·e de ' . $r['child_name'], 'de' => 'Erziehungsberechtigt für ' . $r['child_name']),
			'targets' => array(array('school_student_guardians', (int) $r['id']), array('school_guardian', (int) $r['id'])),
			'filters' => labo_school_child_filters((int) $r['child_id'], (int) $r['child_person_id']));
	}

	// persons with none of these roles
	$values = array();
	$where = $cond(array('p.lastname', 'p.firstname'), 'p', $values);
	$rows = labo_school_search_rows($db, '
		SELECT p.id, p.lastname, p.firstname FROM person p
		WHERE ' . $person_ok . ' AND ' . $where . '
			AND NOT EXISTS (SELECT 1 FROM school_child c WHERE c.person_id = p.id AND c.logical_delete = 0)
			AND NOT EXISTS (SELECT 1 FROM school_staff s WHERE s.person_id = p.id AND s.logical_delete = 0)
			AND NOT EXISTS (SELECT 1 FROM school_guardian g WHERE g.person_id = p.id AND g.logical_delete = 0)
		ORDER BY p.lastname, p.firstname', $values);
	foreach ($rows as $r) {
		$results[] = array('kind' => 'person', 'label' => $name($r), 'detail' => array('en' => 'Person', 'fr' => 'Personne', 'de' => 'Person'),
			'module' => 'person', 'row' => (int) $r['id'], 'filters' => array('person' => array('id', (int) $r['id'])));
	}
	return $results;
}
