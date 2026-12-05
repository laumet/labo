<?php
// module without table (file_include = plugins): installation of the plugins, super-admins only
// included by defineContent (modules/inc/constructor_swap_functions.php); actions: modules/inc/plugins_manage.php
require_once __DIR__ . '/../inc/page_modules.php';
require_once __DIR__ . '/../inc/plugin_install.php';

// real role of the logged-in user (never "see as")
if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (plugins)');
}

$plugins_root = realpath(__DIR__ . '/../..');
if (empty($_SESSION['plugins_token'])) {
	$_SESSION['plugins_token'] = bin2hex(random_bytes(32));
}
$message = isset($_SESSION['plugins_message']) ? $_SESSION['plugins_message'] : null;
unset($_SESSION['plugins_message']);
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$plans = array();
foreach (labo_plugin_list($db, $plugins_root) as $p_name) {
	$plans[] = labo_plugin_plan($db, $p_name, $plugins_root);
}
?>
<style>
	#labo_plugins article { border: 1px solid #bbb; border-radius: 0.5rem; padding: 1rem; margin: 1rem 0; max-width: 50rem; background: var(--light); }
	#labo_plugins ul { margin: 0.4rem 0 0.4rem 2rem; }
	#labo_plugins .error { color: #b00020; }
	#labo_plugins .message { background: var(--main); padding: 0.75rem; border-radius: 0.5rem; max-width: 50rem; }
	#labo_plugins button { padding: 0.5rem 1rem; margin: 0.5rem 0.5rem 0 0; cursor: pointer; }
	#labo_plugins form { display: inline; }
</style>
<div id="labo_plugins">
<?php if ($message !== null) { ?>
	<p class="message"><?php echo labo_t($message); ?></p>
<?php } if (count($plans) === 0) { ?>
	<p><?php echo labo_t('plugins.none'); ?></p>
<?php } if (labo_page_mode()) { ?>
	<p><?php echo labo_t('plugins.page_mode'); ?></p>
<?php }
foreach ($plans as $plan) {
	$form_id = 'f_' . $plan['name'];
?>
	<article>
		<h2><?php echo $h($plan['name']); ?></h2>
<?php foreach ($plan['errors'] as $error) { ?>
		<p class="error"><?php echo $h($error); ?></p>
<?php } if (count($plan['tables']) > 0) { ?>
		<h3><?php echo labo_t('plugins.tables'); ?></h3>
		<ul>
<?php foreach ($plan['tables'] as $table => $t) { ?>
			<li><b><?php echo $h($table); ?></b>: <?php echo labo_t('plugins.table_' . $t['state']);
			if (count($t['missing']) > 0) { echo ' <span class="error">' . labo_t('plugins.missing_columns') . ' ' . $h(implode(', ', $t['missing'])) . '</span>'; } ?></li>
<?php } ?>
		</ul>
<?php } if (count($plan['rows']) > 0) { ?>
		<h3><?php echo labo_t('plugins.rows'); ?></h3>
		<ul>
<?php foreach ($plan['rows'] as $id => $r) { ?>
			<li><b><?php echo $h($r['title']); ?></b> (<?php echo $h($r['table'] . ', ' . $r['role']); ?>): <?php echo labo_t('plugins.row_' . $r['state']);
			if ($r['hidden']) { echo ' (' . labo_t('plugins.hidden') . ')'; }
			if ($r['state'] === 'conflict') { ?>
				<br><label><input type="checkbox" form="<?php echo $h($form_id); ?>" name="replace[]" value="<?php echo $h($id); ?>"> <?php echo labo_t('plugins.replace'); ?></label>
<?php } ?></li>
<?php } ?>
		</ul>
<?php } if (count($plan['pages']) > 0) { ?>
		<h3><?php echo labo_t('plugins.pages'); ?></h3>
		<ul>
<?php foreach ($plan['pages'] as $slug => $pg) { ?>
			<li><b><?php echo $h(labo_text($pg['title'])); ?></b> (<?php echo $h($slug) . ', ' . (int) $pg['modules'] . ' ' . labo_t('plugins.page_modules'); ?>): <?php echo labo_t('plugins.page_' . $pg['state']); ?></li>
<?php } ?>
		</ul>
<?php } if ($plan['has_file'] && count($plan['errors']) === 0 && $plan['todo'] > 0) { ?>
		<form id="<?php echo $h($form_id); ?>">
			<input type="hidden" name="token" value="<?php echo $h($_SESSION['plugins_token']); ?>">
			<input type="hidden" name="plugin" value="<?php echo $h($plan['name']); ?>">
			<input type="hidden" name="plan" value="<?php echo $h($plan['token']); ?>">
			<input type="hidden" name="do" value="install">
			<button><?php echo labo_t('plugins.install'); ?></button>
		</form>
<?php } if ($plan['visible'] > 0) { ?>
		<form>
			<input type="hidden" name="token" value="<?php echo $h($_SESSION['plugins_token']); ?>">
			<input type="hidden" name="plugin" value="<?php echo $h($plan['name']); ?>">
			<input type="hidden" name="do" value="uninstall">
			<button><?php echo labo_t('plugins.uninstall'); ?></button>
		</form>
<?php } ?>
	</article>
<?php } ?>
</div>
<script type="text/labo-generator">
(function () {
	let box = document.getElementById('labo_plugins');
	if (box == null) { return; }
	box.addEventListener('submit', function (e) {
		e.preventDefault();
		let f = new FormData(e.target);
		f.append('to_do', 'plugins_manage');
		e.target.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
		ajaxPost(labSwapUrl, f, function (r) {
			if (r == 'ko-not_logged' || r.substr(0, 2) == 'ok') {
				// the menu can have changed: load the page again, the message is shown there
				updatePage();
			} else {
				throwMessage(r.substr(3));
			}
		});
	});
})();
</script>
