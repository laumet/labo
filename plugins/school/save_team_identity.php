<?php
// save action of the module Identity of the page Educational team (school_team_identity, table person): the person
// and its staff line (school_staff: visa, professional contacts, dates, culture) in one save, one transaction
// (modules/inc/save_related.php); included by save_row.php before the write ($inputs, $generator, $update, $db)
$sc_staff_values = array();
foreach (array('visa', 'email_pro', 'phone_pro', 'language', 'arrival_date', 'charter_signed_on', 'extract_checked_on', 'extract_valid_until', 'culture_responsible') as $sc_column) {
	$sc_value = labo_save_take_field($inputs, $sc_column);
	if ($sc_value !== null) {
		$sc_staff_values[$sc_column] = $sc_value;
	}
}
$sc_generator_id = (int) $generator['id'];
$save_after_write = function ($db, $person_id, $update) use ($sc_staff_values, $sc_generator_id) {
	$d = $db->prepare('SELECT id FROM school_staff WHERE person_id = :p ORDER BY logical_delete ASC, id ASC LIMIT 1');
	$d->execute(array('p' => $person_id));
	$staff_id = $d->fetchColumn();
	if ($staff_id === false) {
		// a new staff member: the person and their staff line
		$written = labo_save_related($db, 'school_staff', null, $sc_staff_values + array('person_id' => (int) $person_id), $sc_generator_id);
	} else if (count($sc_staff_values) > 0) {
		$written = labo_save_related($db, 'school_staff', (int) $staff_id, $sc_staff_values, $sc_generator_id);
	} else {
		return true;
	}
	return is_int($written) ? true : $written;
};
