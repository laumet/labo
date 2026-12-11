<?php
require_once __DIR__ . '/schedule_functions.php';
require_once __DIR__ . '/../../modules/inc/save_actions.php';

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
// the bin of the splash of a lesson (modules/icons/del.svg), the tools of the splash are round like the other ones
$ss_icon = ' data-icon-remove="' . $ss_h(labo_icon_url('del')) . '"';
echo '<section class="school-schedule" data-school-schedule="teacher" data-schedule-editable="' . ($ss_editable ? '1' : '0') . '"' . $ss_icon . '>';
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
echo '<div class="school-schedule-week-scroll"><div class="school-schedule-week" data-schedule-week></div></div>';
echo '</section>';
