<?php
// ASSIST: services given by a plugin (AI or other), e.g. translate the texts of the language fields
// LABO defines the services, the rights, the limits and the buttons; a plugin only gives the work:
//   plugins/my_plugin/assist_provider.php (loaded by labo_assist_providers):
//       labo_assist_register('translate', 'my_plugin_translate', 'My provider');
//       function my_plugin_translate ($text, $from, $to) { ... return array('en' => '...', 'de' => '...'); }
//   a plugin that is not configured (no API key...) simply doesn't register
// settings (optional) in default/labo_settings.json:
//   "assist": {"roles": ["sa", "ad"], "limit": 30, "period": 600, "max_length": 2000}
//   roles: real roles allowed (never "see as"), limit: calls per user in period seconds, max_length: characters sent

// services known by LABO and the arguments given to the provider
//   translate: callable(string $text, string $from, array $to) => array(lang => text)
//   generate:  callable(string $prompt, string $format, string $lang) => string (value of a field, input ai)
//              format: text (one line), textarea (several lines), number; lang: language of the answer
const LABO_ASSIST_SERVICES = array('translate', 'generate');
const LABO_ASSIST_FORMATS = array('text', 'textarea', 'number');
const LABO_ASSIST_MAX_ANSWER = 10000;

const LABO_ASSIST_DEFAULTS = array('roles' => array('sa', 'ad'), 'limit' => 30, 'period' => 600, 'max_length' => 2000);

// registry of the providers: service => array('callable' => ..., 'name' => ...)
function &labo_assist_registry () {
	static $registry = array();
	return $registry;
}

// called by a plugin in its assist_provider.php; the first provider of a service is kept
function labo_assist_register ($service, $callable, $name = '') {
	$registry = &labo_assist_registry();
	if (!in_array($service, LABO_ASSIST_SERVICES, true) || !is_callable($callable) || isset($registry[$service])) {
		return false;
	}
	$registry[$service] = array('callable' => $callable, 'name' => (string) $name);
	return true;
}

// providers of the plugins, loaded once
function labo_assist_providers () {
	static $loaded = false;
	if (!$loaded) {
		$loaded = true;
		requireOncePlugins('assist_provider.php');
	}
	return labo_assist_registry();
}

// settings of default/labo_settings.json ("assist"), with the defaults
function labo_assist_settings ($file = null) {
	static $cache = array();
	$file = $file === null ? __DIR__ . '/../../default/labo_settings.json' : $file;
	if (!isset($cache[$file])) {
		$settings = LABO_ASSIST_DEFAULTS;
		$content = is_file($file) ? json_decode(file_get_contents($file), true) : null;
		if (is_array($content) && isset($content['assist']) && is_array($content['assist'])) {
			$a = $content['assist'];
			if (isset($a['roles']) && is_array($a['roles'])) { $settings['roles'] = array_values(array_filter($a['roles'], 'is_string')); }
			foreach (array('limit', 'period', 'max_length') as $k) {
				if (isset($a[$k]) && is_int($a[$k]) && $a[$k] > 0) { $settings[$k] = $a[$k]; }
			}
		}
		$cache[$file] = $settings;
	}
	return $cache[$file];
}

// the connected user may use the assist services (real roles)
function labo_assist_allowed () {
	if (!function_exists('labo_session_user_roles')) {
		require_once __DIR__ . '/page_modules.php';
	}
	return count(array_intersect(labo_session_user_roles(), labo_assist_settings()['roles'])) > 0;
}

// services the connected user can use now (written in the head for the buttons)
function labo_assist_available () {
	if (!labo_assist_allowed()) {
		return array();
	}
	return array_keys(labo_assist_providers());
}

// one more call for the user in the period; false when the limit is reached (counted in the session)
function labo_assist_take_call ($now = null) {
	$settings = labo_assist_settings();
	$now = $now === null ? time() : $now;
	$calls = isset($_SESSION['assist_calls']) && is_array($_SESSION['assist_calls']) ? $_SESSION['assist_calls'] : array();
	$calls = array_values(array_filter($calls, function ($t) use ($now, $settings) { return is_int($t) && $t > $now - $settings['period']; }));
	if (count($calls) >= $settings['limit']) {
		$_SESSION['assist_calls'] = $calls;
		return false;
	}
	$calls[] = $now;
	$_SESSION['assist_calls'] = $calls;
	return true;
}

// value generated for a field (service generate): trimmed, one line for text, a number for number; null if not usable
function labo_assist_clean_generated ($result, $format) {
	if (!is_string($result) && !is_int($result) && !is_float($result)) {
		return null;
	}
	$value = trim((string) $result);
	// quotes or a code block around the whole answer
	$value = trim(preg_replace('/^```[a-z]*\s*|\s*```$/i', '', $value));
	if (strlen($value) > 1 && in_array($value[0], array('"', "'", '«'), true) && in_array(substr($value, -1), array('"', "'", '»'), true)) {
		$value = trim(substr($value, 1, -1));
		$value = trim($value, '«» ');
	}
	if ($format === 'number') {
		// first number of the answer, decimal comma accepted
		if (!preg_match('/-?\d+(?:[.,]\d+)?/', str_replace("'", '', $value), $m)) {
			return null;
		}
		return str_replace(',', '.', $m[0]);
	}
	if ($format === 'text') {
		$value = trim(preg_replace('/\s+/u', ' ', $value));
	}
	if ($value === '') {
		return null;
	}
	return function_exists('mb_substr') ? mb_substr($value, 0, LABO_ASSIST_MAX_ANSWER) : substr($value, 0, LABO_ASSIST_MAX_ANSWER);
}

// keeps only the texts asked to the provider: array(lang => trimmed text), languages of $to only
function labo_assist_clean_translation ($result, $to) {
	$texts = array();
	if (!is_array($result)) {
		return $texts;
	}
	foreach ($to as $lang) {
		if (isset($result[$lang]) && is_string($result[$lang]) && trim($result[$lang]) !== '') {
			$texts[$lang] = trim($result[$lang]);
		}
	}
	return $texts;
}
