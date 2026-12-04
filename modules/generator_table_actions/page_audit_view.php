<?php
// module without table (file_include = audit_view): the audit log and the content history of a row
// (modules/inc/audit_view_functions.php); super-admins only (real role, never "see as")
// actions: modules/inc/audit_view.php; script: modules/js/audit_view.js
require_once __DIR__ . '/../inc/audit_view_functions.php';

if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (audit_view)');
}
if (empty($_SESSION['maintenance_token'])) {
	$_SESSION['maintenance_token'] = bin2hex(random_bytes(32));
}
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$t = function ($key, $tag = 'span', $attributes = '') use ($h) {
	return '<' . $tag . ' data-i18n="' . $h($key) . '"' . $attributes . '>' . labo_t($key) . '</' . $tag . '>';
};
?>
<div id="labo_audit_view" data-token="<?php echo $h($_SESSION['maintenance_token']); ?>">
	<?php echo $t('audit_view.help', 'p', ' class="audit_view_help"'); ?>
<?php if (!labo_audit_table_exists($db, true)) { ?>
	<?php echo $t('audit_view.no_table', 'p'); ?>
<?php } else {
	$choices = labo_audit_view_choices($db);
	if (!labo_history_table_exists($db, true)) { echo $t('audit_view.no_history', 'p', ' class="audit_view_warning"'); }
?>
	<div class="audit_view_tools">
		<label><?php echo $t('audit_view.action'); ?>
			<select class="audit_view_filter" name="action"><option value=""></option>
<?php foreach (LABO_AUDIT_ACTIONS as $a) { ?>
				<option value="<?php echo $h($a); ?>"><?php echo $h($a); ?></option>
<?php } ?>
			</select></label>
		<label><?php echo $t('audit_view.table'); ?>
			<select class="audit_view_filter" name="table"><option value=""></option>
<?php foreach ($choices['tables'] as $tb) { ?>
				<option value="<?php echo $h($tb); ?>"><?php echo $h($tb); ?></option>
<?php } ?>
			</select></label>
		<label><?php echo $t('audit_view.row'); ?>
			<input type="text" class="audit_view_filter" name="row_id" size="6" autocomplete="off"></label>
		<label><?php echo $t('audit_view.user'); ?>
			<select class="audit_view_filter" name="user"><option value=""></option>
<?php foreach ($choices['users'] as $u) { ?>
				<option value="<?php echo (int) $u['id']; ?>"><?php echo $h(trim($u['name']) !== '' ? $u['name'] : $u['username']); ?></option>
<?php } ?>
			</select></label>
		<label><?php echo $t('audit_view.from'); ?>
			<input type="date" class="audit_view_filter" name="from"></label>
		<label><?php echo $t('audit_view.to'); ?>
			<input type="date" class="audit_view_filter" name="to"></label>
		<label><?php echo $t('logs.limit'); ?>
			<select class="audit_view_filter" name="limit">
<?php foreach (LABO_AUDIT_VIEW_LIMITS as $l) { ?>
				<option value="<?php echo (int) $l; ?>"><?php echo (int) $l; ?></option>
<?php } ?>
			</select></label>
		<button type="button" class="audit_view_read"><?php echo $t('logs.read'); ?></button>
	</div>
	<p class="audit_view_status" hidden></p>
	<div class="audit_view_history" hidden></div>
	<div class="audit_view_output"></div>
<?php } ?>
</div>
