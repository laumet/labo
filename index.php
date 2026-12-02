<?php
// single entry point for html pages
// logged-in users get the LABO application, everyone else the login page
session_start();

require_once __DIR__ . '/inc/basis_functions.php';

if (isset($_GET['page']) && $_GET['page'] === 'deconnexion') {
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

if (labo_is_connected() && isset($_GET['page']) && $_GET['page'] === 'plugins') {
	// super-admins only (checked there)
	require __DIR__ . '/modules/plugins_page.php';
} else if (labo_is_connected()) {
	require __DIR__ . '/modules/labo_page.php';
} else {
	require __DIR__ . '/account/account_page.php';
}
