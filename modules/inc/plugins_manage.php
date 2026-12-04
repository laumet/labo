<?php
// install / uninstall a plugin (labo_swap.php, to_do = plugins_manage), super-admins only
// the page is the module modules/generator_table_actions/page_plugins.php
require_once __DIR__ . '/page_modules.php';
require_once __DIR__ . '/plugin_install.php';

// real role of the logged-in user (never "see as")
if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (plugins)');
}

$plugins_root = realpath(__DIR__ . '/../..');
$p_name = isset($_POST['plugin']) && is_string($_POST['plugin']) ? $_POST['plugin'] : '';
$p_do = isset($_POST['do']) && is_string($_POST['do']) ? $_POST['do'] : '';
$message = 'plugins.failed';
if (isset($_POST['token']) && is_string($_POST['token']) && !empty($_SESSION['plugins_token'])
	&& hash_equals($_SESSION['plugins_token'], $_POST['token']) && in_array($p_name, labo_plugin_list($db, $plugins_root), true)) {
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
// shown once, when the page is loaded again
$_SESSION['plugins_message'] = $message;
exit('ok-' . $message);
