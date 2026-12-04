<?php
// module without table (file_include = maintenance): the maintenance tasks (maintenance/maintenance_tasks.php)
// run with the DB connection of the web server: no DB password to type on a command line
// super-admins only (real role, never "see as"); actions: modules/inc/maintenance.php; script: modules/js/maintenance.js
require_once __DIR__ . '/../inc/page_modules.php';
require_once __DIR__ . '/../../maintenance/maintenance_tasks.php';

if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (maintenance)');
}
if (empty($_SESSION['maintenance_token'])) {
	$_SESSION['maintenance_token'] = bin2hex(random_bytes(32));
}
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$t = function ($key, $tag = 'span', $attributes = '') use ($h) {
	return '<' . $tag . ' data-i18n="' . $h($key) . '"' . $attributes . '>' . labo_t($key) . '</' . $tag . '>';
};
?>
<div id="labo_maintenance" data-token="<?php echo $h($_SESSION['maintenance_token']); ?>">
	<?php echo $t('maintenance.help', 'p', ' class="maintenance_help"'); ?>
<?php foreach (labo_maintenance_tasks() as $name => $task) { ?>
	<div class="maintenance_task" data-task="<?php echo $h($name); ?>">
		<h3><?php echo $t('maintenance.task.' . $name); ?> <code><?php echo $h('maintenance/' . $task['script']); ?></code></h3>
		<?php echo $t('maintenance.task.' . $name . '.help', 'p'); ?>
<?php if (isset($task['input'])) { ?>
		<label class="maintenance_input"><?php echo $t('maintenance.input.' . $task['input']); ?>
			<input type="text" class="maintenance_value" autocomplete="off" spellcheck="false" placeholder="<?php echo $h(isset($task['placeholder']) ? $task['placeholder'] : ''); ?>"></label>
<?php } ?>
		<div class="maintenance_buttons">
<?php if ($task['dry_run']) { ?>
			<button type="button" class="maintenance_run" data-dry-run="1"><?php echo $t('maintenance.dry_run'); ?></button>
<?php } ?>
			<button type="button" class="maintenance_run" data-dry-run="0"><?php echo $t($task['dry_run'] ? 'maintenance.run' : 'maintenance.check'); ?></button>
		</div>
		<pre class="maintenance_output" hidden></pre>
	</div>
<?php } ?>
</div>
