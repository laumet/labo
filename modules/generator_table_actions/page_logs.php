<?php
// module without table (file_include = logs): the log files of logs/ (modules/inc/logs_functions.php)
// super-admins only (real role, never "see as"); actions: modules/inc/logs.php; script: modules/js/logs.js
require_once __DIR__ . '/../inc/logs_functions.php';

if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (logs)');
}
if (empty($_SESSION['maintenance_token'])) {
	$_SESSION['maintenance_token'] = bin2hex(random_bytes(32));
}
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$t = function ($key, $tag = 'span', $attributes = '') use ($h) {
	return '<' . $tag . ' data-i18n="' . $h($key) . '"' . $attributes . '>' . labo_t($key) . '</' . $tag . '>';
};
$files = labo_logs_files();
?>
<div id="labo_logs" data-token="<?php echo $h($_SESSION['maintenance_token']); ?>">
	<?php echo $t('logs.help', 'p', ' class="logs_help"'); ?>
<?php if (count($files) === 0) { ?>
	<?php echo $t('logs.none', 'p'); ?>
<?php } else { ?>
	<div class="logs_tools">
		<label><?php echo $t('logs.file'); ?>
			<select class="logs_file">
<?php foreach ($files as $name => $f) { ?>
				<option value="<?php echo $h($name); ?>"><?php echo $h($name . ' (' . number_format($f['size'] / 1024, 0, '.', "'") . ' kB, ' . date('Y-m-d H:i', $f['mtime']) . ')'); ?></option>
<?php } ?>
			</select></label>
		<label><?php echo $t('logs.limit'); ?>
			<select class="logs_limit">
<?php foreach (LABO_LOGS_LIMITS as $l) { ?>
				<option value="<?php echo (int) $l; ?>"><?php echo (int) $l; ?></option>
<?php } ?>
			</select></label>
		<label><?php echo $t('logs.filter'); ?>
			<input type="search" class="logs_filter" autocomplete="off" spellcheck="false" maxlength="200"></label>
		<button type="button" class="logs_read"><?php echo $t('logs.read'); ?></button>
	</div>
	<p class="logs_status" hidden></p>
	<div class="logs_output"></div>
<?php } ?>
</div>
