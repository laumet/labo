<?php
// MicrosoftConnection plugin, included by index.php (runPlugins('index_request.php')) before the page is chosen
//   index.php?microsoft_connection=start   sends the visitor to the Microsoft sign-in page of the tenant
//   index.php?code=...&state=...           answer of Microsoft (the redirect URI is the root url of LABO)
// any other request is left to index.php
require_once __DIR__ . '/ms_functions.php';

labo_ms_handle_request();

// $error_key: failed sign-in => nothing is kept from the attempt (empty session, new session id),
// the new session only carries the message shown once on the login panel
function labo_ms_go_home ($error_key = null) {
	if ($error_key !== null) {
		$_SESSION = array();
		session_regenerate_id(true);
		$_SESSION[LABO_MS_SESSION_ERROR] = $error_key;
	}
	header('Location: ' . labo_url());
	exit;
}

function labo_ms_handle_request () {
	global $db, $site_default;

	$start = isset($_GET['microsoft_connection']) && $_GET['microsoft_connection'] === 'start';
	$answer = isset($_GET['state']) && (isset($_GET['code']) || isset($_GET['error'])) && isset($_SESSION[LABO_MS_SESSION_FLOW]);
	if (!$start && !$answer) {
		return;
	}

	if (labo_is_connected()) {
		unset($_SESSION[LABO_MS_SESSION_FLOW]);
		labo_ms_go_home();
	}

	$config = labo_ms_config();
	if ($config === null) {
		labo_ms_log('Server variables missing or invalid (MS_TENANT_ID, MS_CLIENT_ID, MS_CLIENT_SECRET).');
		labo_ms_go_home('ms_connection.not_available');
	}

	// first step: go to Microsoft
	if ($start) {
		$flow = null;
		$url = labo_ms_authorize_url($config, labo_ms_redirect_uri($config), $flow);
		$_SESSION[LABO_MS_SESSION_FLOW] = $flow;
		header('Location: ' . $url);
		exit;
	}

	// second step: answer of Microsoft, the flow can be used only once
	$flow = $_SESSION[LABO_MS_SESSION_FLOW];
	unset($_SESSION[LABO_MS_SESSION_FLOW]);

	if (!is_array($flow) || !is_string($_GET['state']) || !hash_equals($flow['state'], $_GET['state'])) {
		labo_ms_log('State mismatch.');
		labo_ms_go_home('ms_connection.failed');
	}
	if (time() - $flow['started'] > LABO_MS_FLOW_LIFETIME) {
		labo_ms_go_home('ms_connection.expired');
	}
	if (isset($_GET['error'])) {
		// access_denied: the user cancelled or the tenant refused the app (consent, conditional access)
		labo_ms_log('Sign-in refused by Microsoft.', array('error' => substr((string) $_GET['error'], 0, 64)));
		labo_ms_go_home($_GET['error'] === 'access_denied' ? 'ms_connection.cancelled' : 'ms_connection.failed');
	}
	if (!is_string($_GET['code']) || $_GET['code'] === '') {
		labo_ms_go_home('ms_connection.failed');
	}

	$tokens = labo_ms_redeem_code($config, $flow, $_GET['code']);
	if ($tokens === null || !isset($tokens['id_token'])) {
		labo_ms_go_home('ms_connection.failed');
	}

	$claims = labo_ms_id_token_claims($tokens['id_token']);
	$claims_error = labo_ms_check_claims($claims, $config, $flow['nonce']);
	if ($claims_error !== null) {
		labo_ms_log('Id token refused.', array('reason' => $claims_error));
		labo_ms_go_home('ms_connection.failed');
	}

	$email = labo_ms_claims_email($claims);
	if ($email === null) {
		labo_ms_log('No e-mail address in the id token.', array('oid' => isset($claims['oid']) ? $claims['oid'] : null));
		labo_ms_go_home('ms_connection.no_account');
	}

	// the Microsoft account opens an existing LABO account only: accounts are never created here
	require_once __DIR__ . '/../../modules/inc/connect_db.php';
	require_once __DIR__ . '/../../account/inc/account_functions.php';
	include __DIR__ . '/../../inc/site_default.php';

	try {
		$d_user = $db->prepare('SELECT * FROM users WHERE username = :e');
		$d_user->execute(array('e' => $email));
		$user = $d_user->fetch();
		$d_user->closeCursor();
	} catch (PDOException $e) {
		// 42S02: LABO not installed yet, the first administrator is created with the installation account
		if ($e->getCode() === '42S02') {
			labo_ms_go_home('first_setup_required');
		}
		throw $e;
	}
	if (!is_array($user) || count($user) === 0 || (int) $user['must_be_validated'] === 2) {
		labo_ms_log('No LABO account for this Microsoft account.', array('oid' => isset($claims['oid']) ? $claims['oid'] : null));
		labo_ms_go_home('ms_connection.no_account');
	}
	// account without any existing role (e.g. "me" of the old RMR self-registration, "none"): no access
	if (count(labo_user_known_roles($user)) === 0) {
		labo_ms_log('LABO account without any existing role.', array('user_id' => (int) $user['id']));
		labo_ms_go_home('ms_connection.no_access');
	}

	// new session id for the new identity
	session_regenerate_id(true);

	// connect_user() answers the ajax login with exit('ok-site_in_maintenance') when the site is closed for this
	// role: here the visitor must always be sent back to the root url, whatever connect_user() does
	ob_start();
	register_shutdown_function(function () {
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		if (!headers_sent()) {
			header('Location: ' . labo_url());
		}
	});

	connect_user($user);
	$_SESSION['state'] = 'connected';
	// Microsoft did the authentication (and its multi-factor authentication): no LABO e-mail code here
	labo_ms_log('User connected.', array('user_id' => (int) $user['id']));
	exit;
}
