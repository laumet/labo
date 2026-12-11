<?php
// MODULE "Classes" (file_include school:classes, page Classes): the classes of a year and the tool in three columns
// (identity, educational team, children), classes_functions.php and classes.js. Included by defineContent with $db.
require_once __DIR__ . '/classes_functions.php';

$sc_rights = school_classes_rights($db);
$sc_h = function ($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); };
$sc_t = function ($key) use ($sc_h) { return ' data-i18n="' . $key . '">' . labo_t($key); };
if (!$sc_rights['view']) {
	echo '<p' . $sc_t('school.classes.error.access') . '</p>';
	return;
}
$sc_years = school_classes_years($db);
$sc_json = function ($v) { return htmlspecialchars(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); };
$sc_css = file_get_contents(__DIR__ . '/classes.css');
$sc_js = file_get_contents(__DIR__ . '/classes.js');
echo '<style>' . $sc_css . '</style><script type="text/labo-generator">' . str_ireplace('</script', '<\/script', (string) $sc_js) . '</script>';

if (count($sc_years) === 0) {
	echo '<p' . $sc_t('school.classes.no_year') . '</p>';
	return;
}
echo '<section class="school_classes" data-rights="' . $sc_json($sc_rights) . '" data-sites="' . $sc_json(school_classes_sites($db)) . '" data-functions="' . $sc_json(school_classes_functions($db)) . '">';
echo '<div class="school_classes_bar"><label><span' . $sc_t('school.classes.year') . '</span> <select class="school_classes_year">';
$sc_year = school_classes_default_year($sc_years);
foreach ($sc_years as $sc_y) {
	echo '<option value="' . (int) $sc_y['id'] . '"' . ((int) $sc_y['id'] === $sc_year ? ' selected' : '') . '>' . $sc_h($sc_y['label']) . '</option>';
}
echo '</select></label>';
if ($sc_rights['add']) {
	echo '<button type="button" class="school_classes_new"' . $sc_t('school.classes.add') . '</button>';
}
echo '</div>';
echo '<div class="school_classes_list" role="list"></div>';

// the tool: three columns
echo '<div class="school_classes_tool" hidden>';
echo '<div class="school_classes_col school_classes_identity"><div class="school_classes_head"><h3' . $sc_t('school.classes.identity') . '</h3></div>';
echo '<label class="school_classes_field"><span' . $sc_t('school.classes.name') . '</span><input type="text" class="school_classes_name" maxlength="50"></label>';
echo '<label class="school_classes_field"><span' . $sc_t('school.classes.site') . '</span><select class="school_classes_site"></select></label>';
echo '<div class="school_classes_field"><span' . $sc_t('school.classes.address') . '</span><p class="school_classes_address"></p></div>';
echo '<div class="school_classes_actions"><button type="button" class="school_classes_save"' . $sc_t('school.classes.save') . '</button>';
if ($sc_rights['delete']) {
	echo '<button type="button" class="school_classes_delete"' . $sc_t('school.classes.delete') . '</button>';
}
echo '</div><p class="school_classes_status" role="status" aria-live="polite"></p></div>';
foreach (array('team' => 'staff', 'children' => 'child') as $sc_col => $sc_kind) {
	echo '<div class="school_classes_col school_classes_members" data-kind="' . $sc_kind . '"><div class="school_classes_head"><h3' . $sc_t('school.classes.' . $sc_col) . '</h3> <span class="school_classes_count"></span>';
	if ($sc_rights['add']) {
		echo '<div class="school_classes_search"><input type="search" autocomplete="off" placeholder="' . labo_t('school.classes.search_' . $sc_kind) . '" data-i18n-placeholder="school.classes.search_' . $sc_kind
			. '" aria-label="' . labo_t('school.classes.search_' . $sc_kind) . '"><div class="school_classes_results" role="listbox" hidden></div></div>';
	}
	echo '</div><p class="school_classes_wait"' . $sc_t('school.classes.save_first') . '</p><ul class="school_classes_people"></ul></div>';
}
echo '</div></section>';
