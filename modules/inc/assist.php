<?php
// assist request (labo_swap.php, to_do = assist), the user is connected, $db is connected
// POST service = translate, text, from (language of the text), to (languages wanted, separated by commas)
// answer: ok-{"texts": {"en": "...", "de": "..."}} or ko-assist_... (texts of lang/xx.json: assist....)
// the texts are never logged: only the service, the provider, the size and the duration
require_once __DIR__ . '/assist_functions.php';

$service = isset($_POST['service']) && is_string($_POST['service']) ? $_POST['service'] : '';
$providers = labo_assist_providers();
if (!isset($providers[$service])) {
	exit('ko-assist_not_available');
}
if (!labo_assist_allowed()) {
	exit('ko-assist_not_allowed');
}

$text = isset($_POST['text']) && is_string($_POST['text']) ? trim($_POST['text']) : '';
$from = isset($_POST['from']) && is_string($_POST['from']) ? $_POST['from'] : '';
$to = isset($_POST['to']) && is_string($_POST['to']) ? array_values(array_unique(array_filter(explode(',', $_POST['to'])))) : array();
if ($text === '' || !in_array($from, LABO_LANGS, true) || !$to || array_diff($to, LABO_LANGS) || in_array($from, $to, true)) {
	exit('ko-assist_bad_request');
}
$settings = labo_assist_settings();
if ((function_exists('mb_strlen') ? mb_strlen($text) : strlen($text)) > $settings['max_length']) {
	exit('ko-assist_too_long');
}
if (!labo_assist_take_call()) {
	exit('ko-assist_limit');
}

$start = microtime(true);
$log = array('service' => $service, 'provider' => $providers[$service]['name'], 'user_id' => (int) $_SESSION['user']['id'],
	'chars' => strlen($text), 'from' => $from, 'to' => implode(',', $to));
try {
	$result = call_user_func($providers[$service]['callable'], $text, $from, $to);
} catch (Throwable $e) {
	$log['error'] = $e->getMessage();
	$log['ms'] = (int) round((microtime(true) - $start) * 1000);
	labo_log('plugin', 'Assist call failed.', $log);
	exit('ko-assist_failed');
}
$texts = labo_assist_clean_translation($result, $to);
$log['ms'] = (int) round((microtime(true) - $start) * 1000);
$log['returned'] = implode(',', array_keys($texts));
labo_log('plugin', 'Assist call.', $log);
if (!$texts) {
	exit('ko-assist_failed');
}
exit('ok-' . json_encode(array('texts' => $texts), JSON_UNESCAPED_UNICODE));
