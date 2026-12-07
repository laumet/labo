<?php
// The protected media stream uses file_swap.php as its authenticated entry point.
if (!isset($_GET['media'])) {
	return;
}

require_once __DIR__ . '/media_functions.php';
$media_id = isset($_GET['media']) && is_string($_GET['media']) && ctype_digit($_GET['media']) ? (int) $_GET['media'] : 0;
$token = isset($_GET['t']) && is_string($_GET['t']) && preg_match('/^[a-f0-9]{64}$/D', $_GET['t']) ? $_GET['t'] : '';
$user_id = labo_media_user_id();
if ($media_id < 1 || $token === '' || $user_id < 1 || !labo_media_module_authorized($db)) {
	http_response_code(404);
	exit('Not found.');
}

$d = $db->prepare('SELECT m.storage_name, m.mime_type, p.id AS playback_id
	FROM media_library m JOIN media_playback p ON p.media_id = m.id
	WHERE m.id = :media AND m.logical_delete = 0 AND (m.owner_user_id = 0 OR m.owner_user_id = :user)
	AND p.user_id = :user2 AND p.session_id = :session AND p.token_hash = :token AND p.expires_at > NOW()');
$d->execute(array('media' => $media_id, 'user' => $user_id, 'user2' => $user_id, 'session' => session_id(), 'token' => hash('sha256', $token)));
$media = $d->fetch(PDO::FETCH_ASSOC);
$path = $media ? labo_media_storage_path($media['storage_name']) : null;
if (!$media || $path === null || !is_file($path) || !is_readable($path)) {
	http_response_code(404);
	exit('Not found.');
}

$size = filesize($path);
if ($size === false || $size < 1) {
	http_response_code(404);
	exit('Not found.');
}
$start = 0;
$end = $size - 1;
$status = 200;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/D', $_SERVER['HTTP_RANGE'], $range)) {
	if ($range[1] === '' && $range[2] !== '') {
		$length = min((int) $range[2], $size);
		$start = $size - $length;
	} else {
		$start = $range[1] === '' ? 0 : (int) $range[1];
		$end = $range[2] === '' ? $end : min((int) $range[2], $end);
	}
	if ($start > $end || $start >= $size) {
		http_response_code(416);
		header('Content-Range: bytes */' . $size);
		exit;
	}
	$status = 206;
}

session_write_close();
http_response_code($status);
header('Content-Type: ' . $media['mime_type']);
header('Content-Length: ' . ($end - $start + 1));
header('Accept-Ranges: bytes');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Disposition: inline');
if ($status === 206) {
	header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

$stream = fopen($path, 'rb');
if ($stream === false || fseek($stream, $start) !== 0) {
	if (is_resource($stream)) { fclose($stream); }
	http_response_code(500);
	exit;
}
$remaining = $end - $start + 1;
while ($remaining > 0 && !feof($stream)) {
	$chunk = fread($stream, min(65536, $remaining));
	if ($chunk === false || $chunk === '') { break; }
	echo $chunk;
	$remaining -= strlen($chunk);
	flush();
}
fclose($stream);
exit;
