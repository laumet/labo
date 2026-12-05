<?php
// save action of the module Parents and legal guardians of the page Students (school_student_guardians, table
// school_guardian): the link (relation, parental authority, contact order) and the person of the guardian, in one save,
// one transaction (modules/inc/save_related.php); included by save_row.php before the write
//   new link, no guardian chosen      => a new person with the fields typed (a last name is needed)
//   new link, existing guardian chosen => the link only, the person is not changed (a parent of two children)
//   link changed                       => the person of the link updated with the fields (unless another guardian was chosen)
$sc_person_values = array();
foreach (array('lastname', 'firstname', 'phone_mobile_enc', 'phone_home_enc', 'email_private_enc', 'street_enc', 'postcode', 'city') as $sc_column) {
	$sc_value = labo_save_take_field($inputs, $sc_column);
	if ($sc_value !== null) {
		$sc_person_values[$sc_column] = $sc_value;
	}
}
$sc_person_before = null;
if ($update) {
	$sc_d = $db->prepare('SELECT person_id FROM school_guardian WHERE id = :id');
	$sc_d->execute(array('id' => $_POST['row_id']));
	$sc_person_before = $sc_d->fetchColumn();
	$sc_person_before = $sc_person_before === false || $sc_person_before === null ? null : (int) $sc_person_before;
}
$sc_generator_id = (int) $generator['id'];
$save_after_write = function ($db, $link_id, $update) use ($sc_person_values, $sc_person_before, $sc_generator_id) {
	$d = $db->prepare('SELECT person_id FROM school_guardian WHERE id = :id');
	$d->execute(array('id' => $link_id));
	$person_id = $d->fetchColumn();
	if ($person_id === false || $person_id === null) {
		if (!isset($sc_person_values['lastname']) || trim($sc_person_values['lastname']) === '') {
			return 'ko-guardian_name_missing';
		}
		$person_id = labo_save_related($db, 'person', null, $sc_person_values, $sc_generator_id);
		if (!is_int($person_id)) {
			return $person_id;
		}
		$written = labo_save_related($db, 'school_guardian', (int) $link_id, array('person_id' => $person_id), $sc_generator_id);
		return is_int($written) ? true : $written;
	}
	if (!$update || (int) $person_id !== $sc_person_before || count($sc_person_values) === 0) {
		return true;
	}
	$written = labo_save_related($db, 'person', (int) $person_id, $sc_person_values, $sc_generator_id);
	return is_int($written) ? true : $written;
};
