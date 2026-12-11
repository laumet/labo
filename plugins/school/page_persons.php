<?php
// MODULE "Persons" (file_include school:persons): the directory of the persons (directory.php), three boxes that open
// and close (students, educational team, externs), one square per person (last name, first name) and a select with
// all of them, a + per box to add a person; a square or the select opens the page of the person in a splash that can be reduced to the dock
// (scripts.php, modules/js/module_splash.js). Included by defineContent with $db and $selector.
require_once __DIR__ . '/directory.php';

$sd_boxes = labo_school_directory($db);
$sd_h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
$sd_titles = array('students' => 'school.dir_students', 'team' => 'school.dir_team', 'externs' => 'school.dir_externs');
$sd_new = array('students' => 'school.dir_new_student', 'team' => 'school.dir_new_team', 'externs' => 'school.dir_new_extern');

if (count($sd_boxes) === 0) {
	echo '<p data-i18n="school.dir_none">' . $sd_h(labo_t('school.dir_none')) . '</p>';
	return;
}

echo '<div class="school_dir">';
echo '<select class="school_dir_select" aria-label="' . $sd_h(labo_t('school.dir_choose')) . '"><option value="" data-i18n="school.dir_choose">' . $sd_h(labo_t('school.dir_choose')) . '</option>';
foreach ($sd_boxes as $sd_box => $sd_persons) {
	if (count($sd_persons) === 0) { continue; }
	echo '<optgroup label="' . $sd_h(labo_t($sd_titles[$sd_box])) . '" data-i18n-label="' . $sd_titles[$sd_box] . '">';
	foreach ($sd_persons as $sd_p) {
		echo '<option value="' . $sd_box . ':' . (int) $sd_p['id'] . '">' . $sd_h(trim($sd_p['lastname'] . ' ' . $sd_p['firstname'])) . '</option>';
	}
	echo '</optgroup>';
}
echo '</select>';

foreach ($sd_boxes as $sd_box => $sd_persons) {
	// + to add a person, if the user can add a row to the module of the box (directory.php labo_school_new_person)
	$sd_add = labo_school_new_person($db, $sd_box) !== null
		? ' <button type="button" class="school_dir_add" data-box="' . $sd_box . '" title="' . $sd_h(labo_t($sd_new[$sd_box])) . '" data-i18n-title="' . $sd_new[$sd_box] . '" aria-label="' . $sd_h(labo_t($sd_new[$sd_box])) . '"></button>' : '';
	echo '<details class="school_dir_box" data-box="' . $sd_box . '"><summary><span data-i18n="' . $sd_titles[$sd_box] . '">' . $sd_h(labo_t($sd_titles[$sd_box]))
		. '</span> <span class="school_dir_count">' . count($sd_persons) . '</span>' . $sd_add . '</summary><div class="school_dir_squares">';
	foreach ($sd_persons as $sd_p) {
		echo '<button type="button" class="school_dir_person" data-box="' . $sd_box . '" data-person="' . (int) $sd_p['id'] . '">'
			. '<span class="school_dir_last">' . $sd_h($sd_p['lastname']) . '</span><span class="school_dir_first">' . $sd_h($sd_p['firstname']) . '</span></button>';
	}
	echo '</div></details>';
}
echo '</div>';
