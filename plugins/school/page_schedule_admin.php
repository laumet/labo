<?php
require_once __DIR__ . '/schedule_functions.php';

if (!school_schedule_can_admin($db)) {
	echo '<p>' . htmlspecialchars(labo_t('school.schedule.error.access'), ENT_QUOTES, 'UTF-8') . '</p>';
	return;
}

school_schedule_ensure_schema($db);
school_schedule_ensure_admin_page($db);
$ss_sites = school_schedule_sites($db, true);
$ss_h = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
$ss_editable = school_schedule_can_edit_page_module($selector);
$ss_deletable = school_schedule_can_delete_page_module($selector);
school_schedule_render_assets();
echo '<section class="school-schedule" data-school-schedule="admin" data-schedule-editable="' . ($ss_editable ? '1' : '0') . '" data-schedule-deletable="' . ($ss_deletable ? '1' : '0') . '">';
echo '<p>' . $ss_h(labo_t('school.schedule.pause_help')) . '</p>';
if (count($ss_sites) === 0) {
	echo '<p>' . $ss_h(labo_t('school.schedule.no_sites')) . '</p>';
	echo '</section>';
	return;
}
echo '<label class="school-schedule-select"><span>' . $ss_h(labo_t('school.schedule.site')) . '</span><select data-schedule-site>';
foreach ($ss_sites as $ss_site) {
	echo '<option value="' . (int) $ss_site['id'] . '">' . $ss_h($ss_site['name']) . '</option>';
}
echo '</select></label>';
echo '<p class="school-schedule-status" data-schedule-status role="status" aria-live="polite"></p>';
echo '<div class="school-schedule-admin-scroll"><div class="school-schedule-template" data-schedule-template></div></div>';
echo '</section>';
