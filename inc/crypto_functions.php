<?php
// encryption of the columns whose name ends with _enc (readme: "Encryption")
// - stored as "enc:v1:" + base64url(nonce . cipher), sodium XChaCha20-Poly1305 IETF
// - key: env variable LABO_ENC_KEY (base64 of 32 bytes), never in a file nor in the db
//   (maintenance/enc_key.php generates and checks it)
// - each value is bound to its column name: a value copied to another column can't be read
// - '' and NULL are kept as they are (no cipher for an empty field)
// - without the key, or when a value can't be read: LABO_ENC_LOCKED is shown and never saved back

const LABO_ENC_SUFFIX = '_enc';
const LABO_ENC_PREFIX = 'enc:v1:';
const LABO_ENC_LOCKED = '🔒';

// the column (or "alias.column", `column`) ends with _enc
function labo_enc_column ($name) {
	if (!is_string($name) || $name === '') {
		return false;
	}
	return substr(strtolower(labo_enc_bare_column($name)), -strlen(LABO_ENC_SUFFIX)) === LABO_ENC_SUFFIX;
}

function labo_enc_bare_column ($name) {
	$name = str_replace('`', '', (string) $name);
	$dot = strrpos($name, '.');
	return $dot === false ? $name : substr($name, $dot + 1);
}

// the key (32 bytes) or null; read once by request ($reload: read the environment again, tests)
function labo_enc_key ($reload = false) {
	static $key = false;
	if ($key !== false && !$reload) {
		return $key;
	}
	$key = null;
	$env = getenv('LABO_ENC_KEY');
	if ($env === false || $env === '') {
		return $key;
	}
	if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
		labo_enc_log('Encryption needs the sodium extension of PHP.');
		return $key;
	}
	$raw = base64_decode(trim($env), true);
	if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
		labo_enc_log('LABO_ENC_KEY is not the base64 of 32 bytes.');
		return $key;
	}
	$key = $raw;
	return $key;
}

function labo_enc_available () {
	return labo_enc_key() !== null;
}

function labo_enc_ad ($column) {
	return 'labo:' . strtolower(labo_enc_bare_column($column));
}

// the value is stored encrypted (written by labo_encrypt)
function labo_enc_is_cipher ($value) {
	return is_string($value) && strncmp($value, LABO_ENC_PREFIX, strlen(LABO_ENC_PREFIX)) === 0;
}

// plain text → stored text; throws a RuntimeException without key
function labo_encrypt ($plain, $column) {
	if ($plain === null || $plain === '') {
		return $plain;
	}
	$key = labo_enc_key();
	if ($key === null) {
		throw new RuntimeException('enc_key_missing');
	}
	$nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
	$cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt((string) $plain, labo_enc_ad($column), $nonce, $key);
	return LABO_ENC_PREFIX . sodium_bin2base64($nonce . $cipher, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
}

// stored text → plain text; LABO_ENC_LOCKED when it can't be read (no key, other key, changed value, other column)
// a value without the prefix (written before the column was encrypted) is returned as it is
function labo_decrypt ($stored, $column) {
	if (!labo_enc_is_cipher($stored)) {
		return $stored;
	}
	$key = labo_enc_key();
	if ($key === null) {
		return LABO_ENC_LOCKED;
	}
	try {
		$raw = sodium_base642bin(substr($stored, strlen(LABO_ENC_PREFIX)), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
	} catch (Throwable $e) {
		$raw = '';
	}
	$nonce_bytes = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
	$plain = false;
	if (strlen($raw) > $nonce_bytes) {
		$plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $nonce_bytes), labo_enc_ad($column), substr($raw, 0, $nonce_bytes), $key);
	}
	if ($plain === false) {
		labo_enc_log('A value could not be decrypted.', array('column' => labo_enc_bare_column($column)));
		return LABO_ENC_LOCKED;
	}
	return $plain;
}

// a row of the db (FETCH_ASSOC or FETCH_BOTH): the _enc columns decrypted
// with FETCH_BOTH, the numeric key follows the name of its column
function labo_decrypt_row ($row) {
	if (!is_array($row)) {
		return $row;
	}
	$last_name = null;
	foreach ($row as $k => $v) {
		if (is_string($k)) {
			$last_name = $k;
			if (labo_enc_column($k)) {
				$row[$k] = labo_decrypt($v, $k);
			}
		} elseif ($last_name !== null && labo_enc_column($last_name)) {
			$row[$k] = $row[$last_name];
			$last_name = null;
		}
	}
	return $row;
}

function labo_decrypt_rows ($rows) {
	if (!is_array($rows)) {
		return $rows;
	}
	foreach ($rows as $k => $row) {
		$rows[$k] = labo_decrypt_row($row);
	}
	return $rows;
}

// search on an encrypted column, server side: the rows (already decrypted) whose column equals the value
// (exact, as a SQL filter); limit first the rows read by a condition on clear columns (dates...)
function labo_enc_filter_rows ($rows, $column, $value) {
	if (!is_array($rows)) {
		return $rows;
	}
	$column = labo_enc_bare_column($column);
	$value = (string) $value;
	return array_values(array_filter($rows, function ($row) use ($column, $value) {
		return is_array($row) && isset($row[$column]) && $row[$column] !== LABO_ENC_LOCKED && (string) $row[$column] === $value;
	}));
}

// search in a text: the rows whose encrypted column contains the text (case ignored)
function labo_enc_search_rows ($rows, $column, $text) {
	if (!is_array($rows) || $text === '' || $text === null) {
		return $rows;
	}
	$column = labo_enc_bare_column($column);
	$text = mb_strtolower((string) $text);
	return array_values(array_filter($rows, function ($row) use ($column, $text) {
		return is_array($row) && isset($row[$column]) && $row[$column] !== LABO_ENC_LOCKED && mb_strpos(mb_strtolower((string) $row[$column]), $text) !== false;
	}));
}

// one line in the log by message and request (a module of 200 rows must not write 200 lines)
function labo_enc_log ($message, array $context = array()) {
	static $done = array();
	if (isset($done[$message]) || !function_exists('labo_log')) {
		return;
	}
	$done[$message] = true;
	labo_log('security', $message, $context);
}
