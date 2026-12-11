<?php
require_once __DIR__ . '/schedule_functions.php';

if (!school_schedule_can_teach($db)) {
	echo '<p>' . htmlspecialchars(labo_t('school.schedule.error.access'), ENT_QUOTES, 'UTF-8') . '</p>';
	return;
}

school_schedule_ensure_schema($db);
$ss_admin = school_schedule_has_role('sa');
$ss_sites = school_schedule_sites($db, $ss_admin);
$ss_h = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
$ss_editable = school_schedule_can_edit_page_module($selector);
school_schedule_render_assets();
echo '<section class="school-schedule" data-school-schedule="teacher" data-schedule-editable="' . ($ss_editable ? '1' : '0') . '">';
echo '<p>' . $ss_h(labo_t('school.schedule.teacher_help')) . '</p>';
if (count($ss_sites) === 0) {
	echo '<p>' . $ss_h(labo_t('school.schedule.no_teacher_sites')) . '</p>';
	echo '</section>';
	return;
}
echo '<div class="school-schedule-selects">';
echo '<label class="school-schedule-select"><span>' . $ss_h(labo_t('school.schedule.site')) . '</span><select data-schedule-site>';
echo '<option value="" selected>' . $ss_h(labo_t('school.schedule.choose_site')) . '</option>';
foreach ($ss_sites as $ss_site) {
	echo '<option value="' . (int) $ss_site['id'] . '">' . $ss_h($ss_site['name']) . '</option>';
}
echo '</select></label>';
echo '<label class="school-schedule-select"><span>' . $ss_h(labo_t('school.schedule.schedule_of')) . '</span><select data-schedule-entity disabled><option value="">' . $ss_h(labo_t('school.schedule.choose_schedule')) . '</option></select></label>';
echo '<div class="school-schedule-classes" role="group" aria-label="' . $ss_h(labo_t('school.schedule.classes')) . '" data-schedule-classes></div>';
echo '</div>';
echo '<p class="school-schedule-status" data-schedule-status role="status" aria-live="polite"></p>';
echo '<form class="school-schedule-lesson-form" data-schedule-editor hidden>';
echo '<h3 data-schedule-editor-title></h3>';
echo '<p class="school-schedule-lesson-period" data-schedule-editor-period></p>';
echo '<label class="school-schedule-select"><span>' . $ss_h(labo_t('school.schedule.lesson_text')) . '</span><input type="text" maxlength="255" data-lesson-content></label>';
echo '<label class="school-schedule-select"><span>' . $ss_h(labo_t('school.schedule.class')) . '</span><select data-lesson-class><option value="">' . $ss_h(labo_t('school.schedule.no_class')) . '</option></select></label>';
echo '<label class="school-schedule-select"><span>' . $ss_h(labo_t('school.schedule.students')) . '</span><select multiple size="6" data-lesson-students></select></label>';
echo '<label class="school-schedule-select"><span>' . $ss_h(labo_t('school.schedule.teachers')) . '</span><select multiple size="6" data-lesson-teachers></select></label>';
echo '<div class="school-schedule-cell-actions"><button type="submit" data-lesson-save>' . $ss_h(labo_t('school.schedule.save')) . '</button>';
echo '<button type="button" data-lesson-remove>' . $ss_h(labo_t('school.schedule.remove_lesson')) . '</button>';
echo '<button type="button" data-lesson-cancel>' . $ss_h(labo_t('school.schedule.cancel')) . '</button></div>';
echo '</form>';
echo '<div class="school-schedule-week-scroll"><div class="school-schedule-week" data-schedule-week></div></div>';
echo '</section>';
