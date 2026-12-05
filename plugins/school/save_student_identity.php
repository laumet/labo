<?php
// save action of the module Identity of the page Students (school_student_identity, table person): the person and
// its child line (school_child: entry and leaving dates) in one save, one transaction (modules/inc/save_related.php)
// included by save_row.php before the write ($inputs, $generator, $update, $db)
$sc_child_values = array();
foreach (array('entry_date', 'leaving_date') as $sc_column) {
	$sc_value = labo_save_take_field($inputs, $sc_column);
	if ($sc_value !== null) {
		$sc_child_values[$sc_column] = $sc_value;
	}
}
$sc_generator_id = (int) $generator['id'];
$save_after_write = function ($db, $person_id, $update) use ($sc_child_values, $sc_generator_id) {
	$d = $db->prepare('SELECT id FROM school_child WHERE person_id = :p ORDER BY logical_delete ASC, id ASC LIMIT 1');
	$d->execute(array('p' => $person_id));
	$child_id = $d->fetchColumn();
	if ($child_id === false) {
		// a new student: the person and their child line
		$written = labo_save_related($db, 'school_child', null, $sc_child_values + array('person_id' => (int) $person_id), $sc_generator_id);
	} else if (count($sc_child_values) > 0) {
		$written = labo_save_related($db, 'school_child', (int) $child_id, $sc_child_values, $sc_generator_id);
	} else {
		return true;
	}
	return is_int($written) ? true : $written;
};
