<?php
// DUPLICATE WARNING of the plugin school (modules/inc/duplicates.php): a new person (table person, any module: Persons,
// Identity of the students or of the team, a new guardian) with the last and first name of a person that exists
// (collation of the table: case and accents ignored). Detail: birth date (decrypted, the db can't compare it) and what
// the person is: child (last class), staff (visa), guardian of ...

function labo_duplicates_school ($db, $table, array $values) {
	if ($table !== 'person') {
		return array();
	}
	$last = isset($values['lastname']) && is_scalar($values['lastname']) ? trim((string) $values['lastname']) : '';
	$first = isset($values['firstname']) && is_scalar($values['firstname']) ? trim((string) $values['firstname']) : '';
	if ($last === '' || $first === '') {
		return array();
	}
	$d = $db->prepare('SELECT id, lastname, firstname, birth_date_enc FROM person
		WHERE lastname = :l AND firstname = :f AND logical_delete = 0 AND erased_on IS NULL ORDER BY id LIMIT 10');
	$d->execute(array('l' => $last, 'f' => $first));
	$found = array();
	foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $p) {
		$parts = array('en' => array(), 'fr' => array(), 'de' => array());
		$birth = '';
		if ($p['birth_date_enc'] !== null && $p['birth_date_enc'] !== '' && function_exists('labo_decrypt') && labo_enc_available()) {
			$birth = labo_decrypt($p['birth_date_enc'], 'birth_date_enc');
			$birth = $birth === LABO_ENC_LOCKED ? '' : $birth;
		}
		if ($birth !== '') {
			$parts['en'][] = 'born ' . $birth;
			$parts['fr'][] = 'né·e le ' . $birth;
			$parts['de'][] = 'geboren am ' . $birth;
		}
		$c = $db->prepare('SELECT (SELECT CONCAT_WS(" ", cl.name, y.label) FROM school_enrolment e JOIN school_class cl ON cl.id = e.class_id JOIN school_year y ON y.id = cl.year_id
			WHERE e.child_id = c.id AND e.logical_delete = 0 ORDER BY y.start_date DESC LIMIT 1) AS class_name
			FROM school_child c WHERE c.person_id = :p AND c.logical_delete = 0 LIMIT 1');
		$c->execute(array('p' => $p['id']));
		$child = $c->fetch(PDO::FETCH_ASSOC);
		if ($child) {
			$class = $child['class_name'] !== null && $child['class_name'] !== '' ? ' ' . $child['class_name'] : '';
			$parts['en'][] = 'pupil' . $class;
			$parts['fr'][] = 'élève' . $class;
			$parts['de'][] = 'Schüler·in' . $class;
		}
		$s = $db->prepare('SELECT visa FROM school_staff WHERE person_id = :p AND logical_delete = 0 LIMIT 1');
		$s->execute(array('p' => $p['id']));
		$visa = $s->fetchColumn();
		if ($visa !== false) {
			$v = $visa !== null && $visa !== '' ? ' (' . $visa . ')' : '';
			$parts['en'][] = 'staff' . $v;
			$parts['fr'][] = 'personnel' . $v;
			$parts['de'][] = 'Personal' . $v;
		}
		$g = $db->prepare('SELECT CONCAT_WS(" ", pc.firstname, pc.lastname) FROM school_guardian g JOIN school_child c ON c.id = g.child_id AND c.logical_delete = 0
			JOIN person pc ON pc.id = c.person_id WHERE g.person_id = :p AND g.logical_delete = 0 ORDER BY pc.lastname, pc.firstname LIMIT 3');
		$g->execute(array('p' => $p['id']));
		$children = $g->fetchAll(PDO::FETCH_COLUMN);
		if (count($children) > 0) {
			$list = implode(', ', $children);
			$parts['en'][] = 'guardian of ' . $list;
			$parts['fr'][] = 'représentant·e de ' . $list;
			$parts['de'][] = 'erziehungsberechtigt für ' . $list;
		}
		$detail = array();
		foreach ($parts as $l => $t) {
			$detail[$l] = implode(' · ', $t);
		}
		$found[] = array('label' => trim($p['lastname'] . ' ' . $p['firstname']), 'detail' => $detail);
	}
	return $found;
}
