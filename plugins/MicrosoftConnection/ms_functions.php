<?php
// MicrosoftConnection plugin: sign in with a Microsoft Entra ID (Azure AD) tenant (OpenID Connect, authorization code + PKCE)
// the tenant parameters are server variables (Apache SetEnv / PHP-FPM env), never stored in the project:
//   MS_TENANT_ID       directory (tenant) ID, a GUID
//   MS_CLIENT_ID       application (client) ID of the app registration, a GUID
//   MS_CLIENT_SECRET   client secret value of the app registration
//   MS_REDIRECT_URI    optional, the redirect URI registered in Entra ID (default: root url of LABO)
//   MS_DOMAIN_HINT     optional, e.g. "example.org": skips Microsoft's account picker for this domain

const LABO_MS_GUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

// session key of a sign-in in progress, and of the message shown on the login panel
const LABO_MS_SESSION_FLOW = 'ms_connection_flow';
const LABO_MS_SESSION_ERROR = 'ms_connection_error';

// a sign-in started more than 10 minutes ago is refused
const LABO_MS_FLOW_LIFETIME = 600;

// configuration from the server variables, null if a required value is missing or invalid
function labo_ms_config () {
	static $config = false;

	if ($config === false) {
		$config = labo_ms_config_from(array(
			'tenant_id' => getenv('MS_TENANT_ID'),
			'client_id' => getenv('MS_CLIENT_ID'),
			'client_secret' => getenv('MS_CLIENT_SECRET'),
			'redirect_uri' => getenv('MS_REDIRECT_URI'),
			'domain_hint' => getenv('MS_DOMAIN_HINT')
		));
	}
	return $config;
}

// checks the raw values (false/'' = missing); separated from getenv() for the tests
function labo_ms_config_from ($raw) {
	foreach (array('tenant_id', 'client_id', 'client_secret') as $k) {
		if (!isset($raw[$k]) || !is_string($raw[$k]) || trim($raw[$k]) === '') {
			return null;
		}
	}
	$tenant_id = strtolower(trim($raw['tenant_id']));
	$client_id = strtolower(trim($raw['client_id']));
	// a GUID tenant: "common" or "organizations" would accept accounts of any tenant
	if (!preg_match(LABO_MS_GUID_PATTERN, $tenant_id) || !preg_match(LABO_MS_GUID_PATTERN, $client_id)) {
		return null;
	}

	$redirect_uri = isset($raw['redirect_uri']) && is_string($raw['redirect_uri']) ? trim($raw['redirect_uri']) : '';
	$domain_hint = isset($raw['domain_hint']) && is_string($raw['domain_hint']) ? trim($raw['domain_hint']) : '';

	return array(
		'tenant_id' => $tenant_id,
		'client_id' => $client_id,
		'client_secret' => $raw['client_secret'],
		'redirect_uri' => $redirect_uri,
		'domain_hint' => $domain_hint,
		'authority' => 'https://login.microsoftonline.com/' . $tenant_id,
		'issuer' => 'https://login.microsoftonline.com/' . $tenant_id . '/v2.0'
	);
}

// redirect URI sent to Microsoft: must be exactly one of the redirect URIs of the app registration
function labo_ms_redirect_uri ($config) {
	if ($config['redirect_uri'] !== '') {
		return $config['redirect_uri'];
	}
	$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
	return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . labo_url();
}

function labo_ms_base64url ($bin) {
	return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

// first step: url of Microsoft's sign-in page; $flow is kept in the session until the answer comes back
// no "prompt" parameter: a user already signed in to Microsoft on this computer comes back without typing anything
function labo_ms_authorize_url ($config, $redirect_uri, &$flow) {
	$verifier = labo_ms_base64url(random_bytes(32));
	$flow = array(
		'state' => labo_ms_base64url(random_bytes(32)),
		'nonce' => labo_ms_base64url(random_bytes(32)),
		'verifier' => $verifier,
		'redirect_uri' => $redirect_uri,
		'started' => time()
	);

	$params = array(
		'client_id' => $config['client_id'],
		'response_type' => 'code',
		'redirect_uri' => $redirect_uri,
		'response_mode' => 'query',
		'scope' => 'openid profile email',
		'state' => $flow['state'],
		'nonce' => $flow['nonce'],
		'code_challenge' => labo_ms_base64url(hash('sha256', $verifier, true)),
		'code_challenge_method' => 'S256'
	);
	if ($config['domain_hint'] !== '') {
		$params['domain_hint'] = $config['domain_hint'];
	}

	return $config['authority'] . '/oauth2/v2.0/authorize?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

// second step: exchanges the code for the tokens (server to server); returns the decoded answer or null
function labo_ms_redeem_code ($config, $flow, $code) {
	$ch = curl_init($config['authority'] . '/oauth2/v2.0/token');
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => http_build_query(array(
			'client_id' => $config['client_id'],
			'client_secret' => $config['client_secret'],
			'grant_type' => 'authorization_code',
			'code' => $code,
			'redirect_uri' => $flow['redirect_uri'],
			'code_verifier' => $flow['verifier'],
			'scope' => 'openid profile email'
		), '', '&'),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 15,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_HTTPHEADER => array('Accept: application/json')
	));
	$body = curl_exec($ch);
	$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
	$curl_error = curl_error($ch);

	if ($body === false || $status !== 200) {
		$answer = is_string($body) ? json_decode($body, true) : null;
		labo_ms_log('Token request refused.', array(
			'http_status' => $status,
			'curl_error' => $curl_error !== '' ? $curl_error : null,
			// error code and AADSTS number only, never the request or the tokens
			'error' => is_array($answer) && isset($answer['error']) ? (string) $answer['error'] : null,
			'error_codes' => is_array($answer) && isset($answer['error_codes']) ? $answer['error_codes'] : null
		));
		return null;
	}
	$answer = json_decode($body, true);
	return is_array($answer) ? $answer : null;
}

// claims of the id token
// the token comes directly from Microsoft's token endpoint over a verified TLS connection, as an answer to this
// confidential client: OpenID Connect Core 3.1.3.7 allows this instead of checking the signature
// the claims are always checked (issuer, audience, tenant, nonce, lifetime)
function labo_ms_id_token_claims ($id_token) {
	if (!is_string($id_token)) {
		return null;
	}
	$parts = explode('.', $id_token);
	if (count($parts) !== 3) {
		return null;
	}
	$payload = base64_decode(strtr($parts[1], '-_', '+/'), true);
	$claims = $payload === false ? null : json_decode($payload, true);
	return is_array($claims) ? $claims : null;
}

// returns the error key, or null when the claims are valid for this tenant, this app and this sign-in
function labo_ms_check_claims ($claims, $config, $nonce, $now = null) {
	$now = $now === null ? time() : $now;
	$leeway = 300;

	if (!is_array($claims)) {
		return 'invalid_token';
	}
	if (!isset($claims['iss']) || $claims['iss'] !== $config['issuer']) {
		return 'wrong_issuer';
	}
	if (!isset($claims['tid']) || strtolower($claims['tid']) !== $config['tenant_id']) {
		return 'wrong_tenant';
	}
	$aud = isset($claims['aud']) ? (array) $claims['aud'] : array();
	if (!in_array($config['client_id'], array_map('strtolower', $aud), true)) {
		return 'wrong_audience';
	}
	if (!isset($claims['nonce']) || !is_string($nonce) || !hash_equals($nonce, (string) $claims['nonce'])) {
		return 'wrong_nonce';
	}
	if (!isset($claims['exp']) || (int) $claims['exp'] + $leeway < $now) {
		return 'expired';
	}
	if (isset($claims['nbf']) && (int) $claims['nbf'] - $leeway > $now) {
		return 'not_yet_valid';
	}
	return null;
}

// e-mail address used to find the LABO user (users.username)
function labo_ms_claims_email ($claims) {
	foreach (array('email', 'preferred_username', 'upn') as $k) {
		if (isset($claims[$k]) && is_string($claims[$k]) && filter_var($claims[$k], FILTER_VALIDATE_EMAIL)) {
			return strtolower($claims[$k]);
		}
	}
	return null;
}

// texts of the plugin: plugins/MicrosoftConnection/lang/xx.json (not in the shared lang/ folder, so that
// copying the plugin folder is enough); english for missing languages
function labo_ms_texts ($lang) {
	static $texts = array();

	if (!isset($texts[$lang])) {
		$texts[$lang] = array();
		$file = __DIR__ . '/lang/' . $lang . '.json';
		if (preg_match('/^[a-z]{2}$/', $lang) && is_file($file)) {
			$content = json_decode(file_get_contents($file), true);
			if (is_array($content)) {
				// {name}: name of the project (branding/branding.json)
				$texts[$lang] = str_replace('{name}', function_exists('labo_brand') ? labo_brand('name') : 'LABO', $content);
			}
		}
	}
	return $texts[$lang];
}

// text of a key in the page language (escaped for html); keys not of the plugin come from the shared lang/ files
function labo_ms_t ($key) {
	$texts = array_merge(labo_ms_texts('en'), labo_ms_texts(labo_lang()));
	return isset($texts[$key]) ? htmlspecialchars($texts[$key], ENT_QUOTES, 'UTF-8') : labo_t($key);
}

function labo_ms_log ($message, $context = array()) {
	if (!function_exists('labo_log')) {
		require_once __DIR__ . '/../../core/logger.php';
	}
	labo_log('auth', 'MicrosoftConnection: ' . $message, array_filter($context, function ($v) { return $v !== null; }));
}
