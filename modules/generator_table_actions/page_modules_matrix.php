<?php
// module without table (file_include = modules_matrix): every module on one line, its pages and the rights of the roles
// super-admins only (real role, never "see as"); functions: modules/inc/modules_matrix_functions.php
// actions: modules/inc/modules_matrix.php; script: modules/js/modules_matrix.js
require_once __DIR__ . '/../inc/modules_matrix_functions.php';

if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (modules matrix)');
}
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$t = function ($key, $tag = 'span', $attributes = '') use ($h) {
	return '<' . $tag . ' data-i18n="' . $h($key) . '"' . $attributes . '>' . labo_t($key) . '</' . $tag . '>';
};
// translated title {"fr": ...}: text of the page language, the others for the switcher
$title = function ($value) use ($h) {
	return '<span' . labo_text_attr($value) . '>' . $h(labo_text($value)) . '</span>';
};
if (!labo_page_mode()) {
	echo $t('matrix.single_mode', 'p');
	return;
}
if (empty($_SESSION['matrix_token'])) {
	$_SESSION['matrix_token'] = bin2hex(random_bytes(32));
}
$mx = labo_matrix_data($db);
$mx_pages = array();
foreach ($mx['pages'] as $p) {
	$mx_pages[(int) $p['id']] = $p;
}
$mx_short = array('can_view' => 'matrix.view', 'can_edit' => 'matrix.edit', 'can_add' => 'matrix.add', 'can_delete' => 'matrix.delete');
?>
<div id="labo_modules_matrix" data-token="<?php echo $h($_SESSION['matrix_token']); ?>">
	<?php echo $t('matrix.help', 'p', ' class="matrix_help"'); ?>
	<label class="matrix_filter"><?php echo $t('matrix.filter'); ?> <input type="search" class="matrix_filter_value" autocomplete="off"></label>
	<div class="matrix_scroll">
	<table class="matrix">
		<thead>
			<tr>
				<th rowspan="2"><?php echo $t('matrix.module'); ?></th>
				<th rowspan="2"><?php echo $t('matrix.pages'); ?></th>
<?php foreach ($mx['roles'] as $r) { ?>
				<th colspan="4" class="matrix_role"><?php echo $h($r['role_name'] !== null && $r['role_name'] !== '' ? $r['role_name'] : $r['role_short_name']); ?></th>
<?php } ?>
			</tr>
			<tr>
<?php foreach ($mx['roles'] as $r) { foreach ($mx_short as $right => $key) { ?>
				<th class="matrix_right<?php echo $right === 'can_view' ? ' matrix_first' : ''; ?>"><?php echo $t($key, 'abbr', ' title="' . $h(labo_t($key . '_long')) . '"'); ?></th>
<?php } } ?>
			</tr>
		</thead>
		<tbody>
<?php foreach ($mx['modules'] as $m) {
	$gid = (int) $m['id'];
	$on = isset($mx['on_pages'][$gid]) ? $mx['on_pages'][$gid] : array();
	$what = $m['file_include'] !== null && $m['file_include'] !== '' ? 'file: ' . $m['file_include'] : (string) $m['table_name'];
	// what the generator line itself allows (the rights are combined with it, modules/inc/page_modules.php)
	$allowed = array('can_view' => true, 'can_edit' => (int) $m['can_edit'] === 1, 'can_add' => (int) $m['can_add'] === 1, 'can_delete' => (int) $m['can_delete'] !== 0);
?>
			<tr data-generator="<?php echo $gid; ?>"<?php echo count($on) === 0 ? ' class="matrix_no_page"' : ''; ?>>
				<th class="matrix_module"><?php echo $title($m['title']); ?> <small><?php echo $h('#' . $gid . ' · ' . $what); ?></small></th>
				<td class="matrix_pages">
<?php foreach ($on as $pid) { if (!isset($mx_pages[$pid])) { continue; } ?>
					<span class="matrix_page" data-page="<?php echo $pid; ?>"><?php echo $title($mx_pages[$pid]['title']); ?><button type="button" class="matrix_page_remove" title="<?php echo $h(labo_t('matrix.page_remove')); ?>" data-i18n-title="matrix.page_remove">×</button></span>
<?php } ?>
					<select class="matrix_page_add" aria-label="<?php echo $h(labo_t('matrix.page_add')); ?>">
						<option value=""><?php echo $h(labo_t('matrix.page_add')); ?></option>
<?php foreach ($mx['pages'] as $p) { ?>
						<option value="<?php echo (int) $p['id']; ?>"<?php echo in_array((int) $p['id'], $on, true) ? ' hidden' : ''; ?><?php echo labo_text_attr($p['title']); ?>><?php echo $h(labo_text($p['title'])); ?></option>
<?php } ?>
					</select>
				</td>
<?php foreach ($mx['roles'] as $r) {
	$rid = (int) $r['id'];
	$rights = isset($mx['rights'][$gid][$rid]) ? $mx['rights'][$gid][$rid] : labo_matrix_rights_of(null);
	foreach (LABO_MATRIX_RIGHTS as $right) { ?>
				<td class="matrix_right<?php echo $right === 'can_view' ? ' matrix_first' : ''; ?>"><input type="checkbox" data-role="<?php echo $rid; ?>" data-right="<?php echo $right; ?>"<?php
					echo $rights[$right] === 1 ? ' checked' : '';
					echo $allowed[$right] ? '' : ' class="matrix_not_allowed" title="' . $h(labo_t('matrix.not_allowed')) . '"'; ?> aria-label="<?php echo $h(labo_text($m['title']) . ' – ' . $r['role_short_name'] . ' – ' . labo_t($mx_short[$right] . '_long')); ?>"></td>
<?php } } ?>
			</tr>
<?php } ?>
		</tbody>
	</table>
	</div>
	<p class="matrix_status" role="status"></p>
</div>
