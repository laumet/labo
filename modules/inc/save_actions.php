<?php
// column save_include of the generator: a name, never a path
//   users              => modules/generator_table_actions/save_users.php
//   my_project:orders  => plugins/my_project/save_orders.php (prefix save_: never mixed up with a hook file)
// returns the file to include, or null if the name is not valid or the file is missing
function labo_save_action_file ($name, $root = null) {
	return labo_action_file('save_', $name, $root);
}

// column file_include of the generator: a module without table, shown by a file
//   plugins           => modules/generator_table_actions/page_plugins.php
//   my_project:stats  => plugins/my_project/page_stats.php
function labo_page_file ($name, $root = null) {
	return labo_action_file('page_', $name, $root);
}

function labo_action_file ($prefix, $name, $root = null) {
	return labo_named_file($name, 'modules/generator_table_actions', '', $prefix, '.php', $root);
}

// column icon of the generator: icon of the line (menu, module tabs), a name, never a path; svg only
//   settings       => modules/icons/settings.svg (the icons of LABO)
//   my_project:x   => plugins/my_project/icons/x.svg
// spaces around the name and the extension .svg are accepted (settings.svg = settings)
function labo_icon_file ($name, $root = null) {
	if (is_string($name)) {
		$name = preg_replace('/\.svg$/i', '', trim($name));
	}
	return labo_named_file($name, 'modules/icons', 'icons/', '', '.svg', $root);
}

// web address of the icon of a generator line, '' if not set or missing (?v= file date, new icon => no old cache)
function labo_icon_url ($name) {
	$file = labo_icon_file($name);
	if ($file === null) {
		// a name is written but gives no file: logged, the menu shows no icon
		if (is_string($name) && trim($name) !== '' && function_exists('labo_log')) {
			labo_log('core', 'Icon not found.', array('icon' => $name));
		}
		return '';
	}
	$root = realpath(__DIR__ . '/../..');
	return labo_url(str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($root) + 1))) . '?v=' . filemtime($file);
}

// file of a name "name" (LABO folder) or "plugin:name" (folder of the plugin + $plugin_sub)
// returns null if the name is not valid or the file is missing
function labo_named_file ($name, $labo_folder, $plugin_sub, $prefix, $extension, $root = null) {
	if (!is_string($name) || !preg_match('/^(?:([A-Za-z0-9_-]+):)?([A-Za-z0-9_-]+)$/D', $name, $m)) {
		return null;
	}
	$root = $root === null ? __DIR__ . '/../..' : $root;
	$folder = $m[1] === '' ? $root . '/' . $labo_folder : $root . '/plugins/' . $m[1] . '/' . rtrim($plugin_sub, '/');
	$file = realpath($folder . '/' . $prefix . $m[2] . $extension);
	$folder = realpath($folder);
	// realpath: a link can't lead out of the folder
	return $file !== false && $folder !== false && is_file($file) && strpos($file, $folder . DIRECTORY_SEPARATOR) === 0 ? $file : null;
}

// old value (path) => new name; null: nothing to change
function labo_save_action_upgrade ($value) {
	$old = array('generator/inc/users_save.php' => 'users', 'users_save' => 'users', 'generator/inc/save_file.php' => 'file', 'save_file' => 'file');
	return is_string($value) && isset($old[$value]) ? $old[$value] : null;
}
