<?php
// save personal display settings of the connected user (users.settings, JSON)
// included by modules/labo_actions.php (to_do = save_settings), $db is connected
// POST settings: JSON object, e.g. {"menu_width": 24.5}; a null value removes the setting (back to the default)
// only the keys of LABO_USER_SETTINGS are accepted, the other settings of the user are kept

if (!isset($_SESSION['user']['id']) || !isset($_POST['settings']) || !is_string($_POST['settings'])) {
	exit('ko-incomplete_request');
}

$changes = json_decode($_POST['settings'], true);
if (!is_array($changes) || !$changes) {
	exit('ko-bad_settings');
}

try {
	$d_settings = $db->prepare('SELECT settings FROM users WHERE id = :id');
	$d_settings->execute(array('id' => $_SESSION['user']['id']));
	$settings = labo_user_settings_decode($d_settings->fetchColumn());

	foreach ($changes as $key => $value) {
		if (!isset(LABO_USER_SETTINGS[$key])) {
			exit('ko-unknown_setting');
		}
		if ($value === null) {
			unset($settings[$key]);
			continue;
		}
		$clean = labo_user_setting_clean($key, $value);
		if ($clean === null) {
			exit('ko-bad_setting_value');
		}
		$settings[$key] = $clean;
	}

	$u_settings = $db->prepare('UPDATE users SET settings = :settings WHERE id = :id');
	$u_settings->execute(array('settings' => $settings ? json_encode($settings) : null, 'id' => $_SESSION['user']['id']));
} catch (PDOException $e) {
	labo_log('database', 'User settings could not be saved.', array(
		'error' => $e->getMessage()
	));
	exit('ko-settings_not_saved');
}

$_SESSION['user']['settings'] = $settings;
exit('ok-settings_saved');
