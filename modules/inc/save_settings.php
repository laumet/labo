<?php
// save personal display settings of the connected user (users.settings, JSON)
// included by modules/labo_actions.php (to_do = save_settings), $db is connected
// POST settings: JSON object, e.g. {"menu_width": 24.5} or {"module_zoom": {"5": 1.2}}; a null value removes the setting
// (back to the default), in a map a null entry removes this entry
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
		// map (one value per generator id): the entries sent are merged, an entry null is removed
		if (!empty(LABO_USER_SETTINGS[$key]['map'])) {
			if (!is_array($value)) {
				exit('ko-bad_setting_value');
			}
			$map = isset($settings[$key]) ? $settings[$key] : array();
			foreach ($value as $id => $number) {
				if ($number === null) {
					unset($map[(string) $id]);
				} else {
					$map[(string) $id] = $number;
				}
			}
			$clean = labo_user_setting_clean($key, $map);
			if ($map && ($clean === null || count($clean) !== count($map))) {
				exit('ko-bad_setting_value');
			}
			if ($clean === null) {
				unset($settings[$key]);
			} else {
				$settings[$key] = $clean;
			}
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
