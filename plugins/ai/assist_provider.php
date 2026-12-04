<?php
// AI plugin: gives the assist services "translate" and "generate" (input ai) of LABO (modules/inc/assist_functions.php)
// with any OpenAI-compatible chat completions API (Infomaniak AI Tools, ...), see plugins/ai/readme.txt
// loaded by labo_assist_providers(); configured by environment variables of the server, never in the project files:
//   AI_API_URL    full URL of the chat completions endpoint
//   AI_API_TOKEN  token of the API (sent as Authorization: Bearer)
//   AI_MODEL      name of the model
//   AI_TIMEOUT    optional, seconds (default 20)
// missing configuration (or no curl): no registration, the translate buttons stay hidden

if (!labo_ai_config() || !function_exists('curl_init')) {
	return;
}
labo_assist_register('translate', 'labo_ai_translate', 'AI ' . parse_url(labo_ai_config()['url'], PHP_URL_HOST));
labo_assist_register('generate', 'labo_ai_generate', 'AI ' . parse_url(labo_ai_config()['url'], PHP_URL_HOST));

// configuration from the environment, null when incomplete or the URL is not https
function labo_ai_config () {
	$url = getenv('AI_API_URL');
	$token = getenv('AI_API_TOKEN');
	$model = getenv('AI_MODEL');
	if (!is_string($url) || !is_string($token) || !is_string($model) || $token === '' || $model === ''
		|| strpos($url, 'https://') !== 0 || filter_var($url, FILTER_VALIDATE_URL) === false) {
		return null;
	}
	$timeout = (int) getenv('AI_TIMEOUT');
	return array('url' => $url, 'token' => $token, 'model' => $model, 'timeout' => $timeout > 0 ? min($timeout, 120) : 20);
}

// names of the languages for the model (codes of LABO_LANGS)
function labo_ai_lang_name ($code) {
	$names = array('en' => 'English', 'fr' => 'French', 'de' => 'German', 'it' => 'Italian', 'es' => 'Spanish', 'pt' => 'Portuguese', 'nl' => 'Dutch', 'rm' => 'Romansh');
	return isset($names[$code]) ? $names[$code] . ' (' . $code . ')' : $code;
}

// translate: $text in $from, returns array(lang => text) for the languages of $to; exception on failure
function labo_ai_translate ($text, $from, $to) {
	$targets = array_map('labo_ai_lang_name', $to);
	$messages = array(
		array('role' => 'system', 'content' => 'You translate short texts of the user interface of a web application (labels, titles, options, help texts). '
			. 'Translate the text given by the user from ' . labo_ai_lang_name($from) . ' into: ' . implode(', ', $targets) . '. '
			. 'Keep the meaning, the tone, the capitalisation style, the punctuation, the line breaks, the HTML tags and the placeholders like {name} or %s. '
			. 'Do not explain anything. Answer only with a JSON object whose keys are the language codes (' . implode(', ', $to) . ') and whose values are the translations.'),
		array('role' => 'user', 'content' => $text)
	);
	$answer = labo_ai_chat($messages, 200 + 4 * strlen($text) * count($to));
	$texts = labo_ai_json_object($answer);
	if ($texts === null) {
		throw new RuntimeException('The answer of the model is not a JSON object.');
	}
	return $texts;
}

// generate: value of a field (input ai) from the prompt of the user / of the display, in $lang
// $format: text (one line), textarea (several lines), number
function labo_ai_generate ($prompt, $format, $lang) {
	$formats = array(
		'text' => array('Answer with a single short line.', 300),
		'textarea' => array('Answer with plain text; several paragraphs are allowed, separated by an empty line. No markdown.', 1500),
		'number' => array('Answer only with a number: digits, an optional minus sign and an optional decimal point, nothing else.', 30)
	);
	$messages = array(
		array('role' => 'system', 'content' => 'You fill a field of a form of a web application. '
			. 'Answer only with the content of the field: no introduction, no explanation, no quotes around it, no markdown. '
			. 'Write in ' . labo_ai_lang_name($lang) . ' unless the request asks for another language. ' . $formats[$format][0]),
		array('role' => 'user', 'content' => $prompt)
	);
	return labo_ai_chat($messages, $formats[$format][1], $format === 'number' ? 0.1 : 0.5);
}

// one call of the chat completions API, returns the text of the answer
function labo_ai_chat ($messages, $max_tokens, $temperature = 0.2) {
	$config = labo_ai_config();
	$body = json_encode(array(
		'model' => $config['model'],
		'messages' => $messages,
		'temperature' => $temperature,
		'max_tokens' => (int) min($max_tokens, 4000)
	), JSON_UNESCAPED_UNICODE);

	$curl = curl_init($config['url']);
	curl_setopt_array($curl, array(
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $body,
		CURLOPT_HTTPHEADER => array('Authorization: Bearer ' . $config['token'], 'Content-Type: application/json', 'Accept: application/json'),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => $config['timeout'],
		CURLOPT_CONNECTTIMEOUT => 10,
		CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
		CURLOPT_FOLLOWLOCATION => false
	));
	$response = curl_exec($curl);
	$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
	$error = curl_error($curl);
	curl_close($curl);

	if ($response === false) {
		throw new RuntimeException('AI API not reachable: ' . $error);
	}
	$data = json_decode($response, true);
	if ($status < 200 || $status >= 300) {
		// message of the API (OpenAI format {"error": {"message": ...}} or other), shortened; the token is never in it
		$message = is_array($data) && isset($data['error']['message']) ? $data['error']['message']
			: (is_array($data) && isset($data['error']['description']) ? $data['error']['description'] : substr(strip_tags((string) $response), 0, 200));
		throw new RuntimeException('AI API HTTP ' . $status . ': ' . (is_string($message) ? substr($message, 0, 300) : 'error'));
	}
	if (!is_array($data) || !isset($data['choices'][0]['message']['content']) || !is_string($data['choices'][0]['message']['content'])) {
		throw new RuntimeException('AI API answer without choices[0].message.content.');
	}
	return $data['choices'][0]['message']['content'];
}

// JSON object in the answer of a model (accepts a ```json block or text around it), null if none
function labo_ai_json_object ($answer) {
	$start = strpos($answer, '{');
	$end = strrpos($answer, '}');
	if ($start === false || $end === false || $end < $start) {
		return null;
	}
	$object = json_decode(substr($answer, $start, $end - $start + 1), true);
	return is_array($object) ? $object : null;
}
