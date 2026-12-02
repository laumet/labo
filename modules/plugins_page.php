<?php
// installation of the plugins, included by index.php (?page=plugins) for logged-in super-admins only
chdir(__DIR__);
require_once __DIR__ . '/inc/connect_db.php';
require_once __DIR__ . '/inc/page_modules.php';
require_once __DIR__ . '/inc/plugin_install.php';

// real role of the logged-in user (never "see as")
if (!labo_is_connected() || !in_array('sa', labo_session_user_roles(), true)) {
	http_response_code(403);
	exit('ko-not_authorized');
}

$plugins_root = realpath(__DIR__ . '/..');
if (empty($_SESSION['plugins_token'])) {
	$_SESSION['plugins_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$p_name = isset($_POST['plugin']) && is_string($_POST['plugin']) ? $_POST['plugin'] : '';
	$p_do = isset($_POST['do']) && is_string($_POST['do']) ? $_POST['do'] : '';
	$message = 'plugins.failed';
	if (isset($_POST['token']) && is_string($_POST['token']) && hash_equals($_SESSION['plugins_token'], $_POST['token'])
		&& in_array($p_name, labo_plugin_list($db, $plugins_root), true)) {
		try {
			if ($p_do === 'install') {
				$replace = isset($_POST['replace']) && is_array($_POST['replace']) ? array_filter($_POST['replace'], 'is_string') : array();
				labo_plugin_install($db, $p_name, $plugins_root, isset($_POST['plan']) ? $_POST['plan'] : null, $replace);
				$message = 'plugins.installed';
			} else if ($p_do === 'uninstall') {
				labo_plugin_uninstall($db, $p_name);
				$message = 'plugins.uninstalled';
			}
			labo_log('audit', 'Plugin ' . $p_do . '.', array('plugin' => $p_name, 'user_id' => (int) $_SESSION['user']['id']));
		} catch (Throwable $e) {
			labo_log('plugin', 'Plugin action failed.', array('plugin' => $p_name, 'do' => $p_do, 'error' => $e->getMessage()));
			if (in_array($e->getMessage(), array('plugins.invalid', 'plugins.changed'), true)) {
				$message = $e->getMessage();
			}
		}
	}
	$_SESSION['plugins_message'] = $message;
	header('Location: ' . labo_url('?page=plugins'));
	exit;
}

$message = isset($_SESSION['plugins_message']) ? $_SESSION['plugins_message'] : null;
unset($_SESSION['plugins_message']);
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$plans = array();
foreach (labo_plugin_list($db, $plugins_root) as $p_name) {
	$plans[] = labo_plugin_plan($db, $p_name, $plugins_root);
}
?>
<!DOCTYPE html>
<html lang="<?php echo labo_lang(); ?>">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo labo_t('plugins.title'); ?></title>
<?php echo labo_brand_head(); ?>
	<style>
		body { font-family: sans-serif; max-width: 50rem; margin: 2rem auto; padding: 0 1rem; color: #222; background: #fff; }
		article { border: 1px solid #bbb; border-radius: 0.5rem; padding: 0 1rem 1rem; margin: 1rem 0; }
		li { margin: 0.4rem 0; }
		.error { color: #b00020; }
		.message { background: #eef; padding: 0.75rem; border-radius: 0.5rem; }
		button { font-size: 1rem; padding: 0.5rem 1rem; margin: 0.5rem 0.5rem 0 0; cursor: pointer; }
		form { display: inline; }
	</style>
</head>
<body>
	<a href="<?php echo $h(labo_url()); ?>"><?php echo labo_t('plugins.back'); ?></a>
	<h1><?php echo labo_t('plugins.title'); ?></h1>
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
<?php } if ($plan['has_file'] && count($plan['errors']) === 0 && $plan['todo'] > 0) { ?>
		<form method="post" id="<?php echo $h($form_id); ?>" action="<?php echo $h(labo_url('?page=plugins')); ?>">
			<input type="hidden" name="token" value="<?php echo $h($_SESSION['plugins_token']); ?>">
			<input type="hidden" name="plugin" value="<?php echo $h($plan['name']); ?>">
			<input type="hidden" name="plan" value="<?php echo $h($plan['token']); ?>">
			<button name="do" value="install"><?php echo labo_t('plugins.install'); ?></button>
		</form>
<?php } if ($plan['visible'] > 0) { ?>
		<form method="post" action="<?php echo $h(labo_url('?page=plugins')); ?>">
			<input type="hidden" name="token" value="<?php echo $h($_SESSION['plugins_token']); ?>">
			<input type="hidden" name="plugin" value="<?php echo $h($plan['name']); ?>">
			<button name="do" value="uninstall"><?php echo labo_t('plugins.uninstall'); ?></button>
		</form>
<?php } ?>
	</article>
<?php } ?>
</body>
</html>
