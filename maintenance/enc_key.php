<?php
// key of the encrypted columns (names ending with _enc, inc/crypto_functions.php)
//
//   php maintenance/enc_key.php           prints a new key and where to set it (nothing is written)
//   LABO_ENC_KEY=... php maintenance/enc_key.php --check
//                                         checks the key of the environment (format, encryption round trip)
//
// the key is set like the DB_* variables (Apache SetEnv, env of PHP-FPM...), never in a file of the project nor in the db
// LOST KEY = LOST DATA: keep a copy of the key in a safe place (password manager, offline backup)
// a new key can't read the values written with the old one

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../inc/crypto_functions.php';

if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
	echo "the sodium extension of PHP is missing (PHP 7.2+ has it by default)\n";
	exit(1);
}

if (in_array('--check', $argv, true)) {
	$env = getenv('LABO_ENC_KEY');
	if ($env === false || $env === '') {
		echo "LABO_ENC_KEY is not set in this environment\n";
		exit(1);
	}
	if (!labo_enc_available()) {
		echo "LABO_ENC_KEY is not valid: it must be the base64 of 32 bytes\n";
		exit(1);
	}
	$probe = 'labo ' . bin2hex(random_bytes(8));
	$stored = labo_encrypt($probe, 'check_enc');
	if (labo_decrypt($stored, 'check_enc') !== $probe || labo_decrypt($stored, 'other_enc') !== LABO_ENC_LOCKED) {
		echo "the encryption round trip failed\n";
		exit(1);
	}
	echo "LABO_ENC_KEY ok (the web server must have the same value)\n";
	exit(0);
}

$key = base64_encode(random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES));
echo "new key (shown once, written nowhere):\n\n";
echo "  " . $key . "\n\n";
echo "Apache (virtual host or a conf file outside the project, like the DB_* variables):\n";
echo "  SetEnv LABO_ENC_KEY " . $key . "\n";
echo "PHP-FPM (pool conf):\n";
echo "  env[LABO_ENC_KEY] = " . $key . "\n";
echo "shell, for the maintenance scripts (read it without echo, it stays out of the history):\n";
echo "  read -rs LABO_ENC_KEY && export LABO_ENC_KEY\n\n";
echo "keep a copy in a safe place: if the key is lost, the encrypted values are lost.\n";
echo "never change the key of a database with encrypted values: the old values could not be read anymore.\n";
