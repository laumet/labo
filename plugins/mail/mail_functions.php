<?php
// removes line breaks and control characters: a value can't add its own mail headers
function plugin_mail_header_value ($value) {
	return is_string($value) ? trim(preg_replace('/[\x00-\x1F\x7F]+/', '', strip_tags($value))) : '';
}

// list of addresses separated by commas => clean array, without empty values
function plugin_mail_addresses ($list) {
	if (!is_string($list)) { return []; }
	return array_values(array_filter(array_map(function ($a) {
		return preg_replace('/[\s\x00-\x1F\x7F]+/', '', $a);
	}, explode(',', $list)), 'strlen'));
}

// same minimum level for the button and the actions; no level set => refused
function plugin_mail_allowed ($level) {
	$file = __DIR__ . '/mail_default.json';
	$settings = is_file($file) ? json_decode(file_get_contents($file), true) : null;
	if (!is_array($settings) || !isset($settings['mail_level_min']) || !is_numeric($settings['mail_level_min']) || !is_numeric($level)) {
		return false;
	}
	return (int) $level >= (int) $settings['mail_level_min'];
}
