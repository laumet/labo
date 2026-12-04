<?php
// assist request (labo_swap.php, to_do = assist), the user is connected, $db is connected
// POST service = translate: text, from (language of the text), to (languages wanted, separated by commas)
//      answer ok-{"texts": {"en": "...", "de": "..."}}
// POST service = generate (input ai): prompt, format (text, textarea, number)
//      answer ok-{"value": "..."}, in the language of the page
// errors: ko-assist_... (texts of lang/xx.json: assist....)
// the texts and prompts are never logged: only the service, the provider, the sizes and the duration
require_once __DIR__ . '/assist_functions.php';

$service = isset($_POST['service']) && is_string($_POST['service']) ? $_POST['service'] : '';
$providers = labo_assist_providers();
if (!isset($providers[$service])) {
	exit('ko-assist_not_available');
}
if (!labo_assist_allowed()) {
	exit('ko-assist_not_allowed');
}
$settings = labo_assist_settings();
$length = function ($t) { return function_exists('mb_strlen') ? mb_strlen($t) : strlen($t); };

// arguments of the provider, checked
if ($service === 'translate') {
	$text = isset($_POST['text']) && is_string($_POST['text']) ? trim($_POST['text']) : '';
	$from = isset($_POST['from']) && is_string($_POST['from']) ? $_POST['from'] : '';
	$to = isset($_POST['to']) && is_string($_POST['to']) ? array_values(array_unique(array_filter(explode(',', $_POST['to'])))) : array();
	if ($text === '' || !in_array($from, LABO_LANGS, true) || !$to || array_diff($to, LABO_LANGS) || in_array($from, $to, true)) {
		exit('ko-assist_bad_request');
	}
	$args = array($text, $from, $to);
	$log_extra = array('chars' => strlen($text), 'from' => $from, 'to' => implode(',', $to));
} else {
	$text = isset($_POST['prompt']) && is_string($_POST['prompt']) ? trim($_POST['prompt']) : '';
	$format = isset($_POST['format']) && is_string($_POST['format']) ? $_POST['format'] : '';
	if ($text === '' || !in_array($format, LABO_ASSIST_FORMATS, true)) {
		exit('ko-assist_bad_request');
	}
	$args = array($text, $format, labo_lang());
	$log_extra = array('chars' => strlen($text), 'format' => $format, 'lang' => labo_lang());
}
if ($length($text) > $settings['max_length']) {
	exit('ko-assist_too_long');
}
if (!labo_assist_take_call()) {
	exit('ko-assist_limit');
}

$start = microtime(true);
$log = array_merge(array('service' => $service, 'provider' => $providers[$service]['name'], 'user_id' => (int) $_SESSION['user']['id']), $log_extra);
try {
	$result = call_user_func_array($providers[$service]['callable'], $args);
} catch (Throwable $e) {
	$log['error'] = $e->getMessage();
	$log['ms'] = (int) round((microtime(true) - $start) * 1000);
	labo_log('plugin', 'Assist call failed.', $log);
	exit('ko-assist_failed');
}
$log['ms'] = (int) round((microtime(true) - $start) * 1000);

if ($service === 'translate') {
	$texts = labo_assist_clean_translation($result, $to);
	$log['returned'] = implode(',', array_keys($texts));
	labo_log('plugin', 'Assist call.', $log);
	if (!$texts) {
		exit('ko-assist_failed');
	}
	exit('ok-' . json_encode(array('texts' => $texts), JSON_UNESCAPED_UNICODE));
}

$value = labo_assist_clean_generated($result, $format);
$log['returned'] = $value === null ? 0 : strlen($value);
labo_log('plugin', 'Assist call.', $log);
if ($value === null) {
	exit('ko-assist_failed');
}
exit('ok-' . json_encode(array('value' => $value), JSON_UNESCAPED_UNICODE));
