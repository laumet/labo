<?php
// single entry point for html pages
// logged-in users get the LABO application, everyone else the login page
session_start();

require_once __DIR__ . '/inc/basis_functions.php';

if (isset($_GET['page']) && $_GET['page'] === 'deconnexion') {
	// audit log (inc/audit_functions.php)
	if (isset($_SESSION['user']['id'])) {
		require_once __DIR__ . '/core/connect_db.php';
		labo_audit($db, 'logout');
	}
	$_SESSION = array();
	session_destroy();
	header('Location: ' . labo_url());
	exit;
}

// web app manifest, public like the icons (folder branding/)
if (isset($_GET['page']) && $_GET['page'] === 'manifest') {
	header('Content-Type: application/manifest+json; charset=UTF-8');
	echo json_encode(labo_brand_manifest(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

// plugins handling their own requests before the page is chosen (e.g. MicrosoftConnection sign-in)
runPlugins('index_request.php');

if (labo_is_connected()) {
	require __DIR__ . '/modules/labo_page.php';
} else {
	require __DIR__ . '/account/account_page.php';
}
