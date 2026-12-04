<?php
// we need email and password
if (!isset($_POST['password']) ||
	$_POST['password'] == null ||
	$_POST['password'] == '' ||
	!isset($_POST['username']) ||
	$_POST['username'] == null ||
	$_POST['username'] == ''
) {
	exit('ko-username_or_pw_missing');
}

// every failed attempt: nothing kept in the session (account_functions.php labo_reset_session)
// audit log (inc/audit_functions.php): the attempts, never the username typed nor the password
if (!$user || !password_verify($_POST['password'], $user['password'])) {
	labo_audit($db, 'login_failed', array('actor_user_id' => $user ? $user['id'] : null));
	labo_reset_session();
	exit('ko-connect_not_possible');
}

// account without any existing role (e.g. "me" of the self-registration): no access, before any code is sent
if (count(labo_user_known_roles($user)) === 0) {
	labo_audit($db, 'login_failed', array('actor_user_id' => $user['id']));
	labo_reset_session();
	exit('ko-no_access');
}

if ($user['two_factors_authentication'] === 1) {
	if (!isset($_POST['secret_code']) || $_POST['secret_code'] == null || $_POST['secret_code'] == '') {
		$sc = generate_secret_code();
		$_SESSION['secret_code'] = $sc;
		$_SESSION['state'] = 'waiting_auth_code';

		send_auth_mail('secret_code', $sc, $_POST['username']);
		
		exit('ok-secret_code_mail_sended');
	} else if (
		$user['two_factors_authentication'] !== 0 &&
		$_SESSION['state'] == 'waiting_auth_code' &&
		isset($_POST['secret_code']) &&
		$_POST['secret_code'] == $_SESSION['secret_code']
	) {
		connect_user($user);
		$_SESSION['state'] = 'connected';
		unset($_SESSION['secret_code']);
		labo_audit($db, 'login_ok', array('actor_user_id' => $user['id']));

		exit('ok-labo_open');
	} else {
		labo_audit($db, 'login_failed', array('actor_user_id' => $user['id']));
		labo_reset_session();
		exit('ko-connect_not_possible');
	}
} else {
	connect_user($user);
	$_SESSION['state'] = 'connected';
	labo_audit($db, 'login_ok', array('actor_user_id' => $user['id']));
	exit('ok-labo_open');
}