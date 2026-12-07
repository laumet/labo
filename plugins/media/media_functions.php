<?php
const LABO_MEDIA_MAX_TITLE = 200;
const LABO_MEDIA_LEASE_SECONDS = 90;

function labo_media_is_admin () {
	$roles = isset($_SESSION['roles']) && is_array($_SESSION['roles']) ? $_SESSION['roles'] : array();
	return in_array('ad', $roles, true) || in_array('sa', $roles, true);
}

function labo_media_module_authorized ($db) {
	$d = $db->query('SELECT id FROM generator WHERE source_plugin = "media" AND source_row = "library" AND logical_delete = 0 ORDER BY id LIMIT 1');
	$id = $d->fetchColumn();
	return $id !== false && isset($_SESSION['authorized']) && is_array($_SESSION['authorized'])
		&& isset($_SESSION['authorized'][(int) $id]);
}

function labo_media_user_id () {
	return isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : 0;
}

function labo_media_visible_where () {
	return '(owner_user_id = 0 OR owner_user_id = ' . labo_media_user_id() . ')';
}

function labo_media_item_visible ($db, $id, $user_id = null) {
	$user_id = $user_id === null ? labo_media_user_id() : (int) $user_id;
	$d = $db->prepare('SELECT * FROM media_library WHERE id = :id AND logical_delete = 0 AND (owner_user_id = 0 OR owner_user_id = :u)');
	$d->execute(array('id' => (int) $id, 'u' => $user_id));
	$item = $d->fetch(PDO::FETCH_ASSOC);
	return $item ?: null;
}

function labo_media_storage_dir () {
	return __DIR__ . '/storage';
}

function labo_media_storage_path ($storage_name) {
	if (!is_string($storage_name) || !preg_match('/^[a-f0-9]{64}\.(?:mp3|m4a|aac|ogg|oga|opus|wav|webm|mp4|m4v|ogv|mov)$/D', $storage_name)) {
		return null;
	}
	return labo_media_storage_dir() . DIRECTORY_SEPARATOR . $storage_name;
}

function labo_media_mime_info ($tmp_path, $original_name) {
	$extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
	$types = array(
		'mp3' => array('audio', array('audio/mpeg', 'audio/mp3')),
		'm4a' => array('audio', array('audio/mp4', 'video/mp4', 'application/mp4')),
		'aac' => array('audio', array('audio/aac', 'audio/x-aac', 'application/octet-stream')),
		'ogg' => array('audio', array('audio/ogg', 'application/ogg')),
		'oga' => array('audio', array('audio/ogg', 'application/ogg')),
		'opus' => array('audio', array('audio/ogg', 'audio/opus', 'application/ogg')),
		'wav' => array('audio', array('audio/wav', 'audio/x-wav', 'audio/vnd.wave', 'application/octet-stream')),
		'webm' => array('video', array('video/webm', 'audio/webm')),
		'mp4' => array('video', array('video/mp4', 'application/mp4')),
		'm4v' => array('video', array('video/mp4', 'application/mp4')),
		'ogv' => array('video', array('video/ogg', 'application/ogg')),
		'mov' => array('video', array('video/quicktime', 'video/mp4'))
	);
	if (!isset($types[$extension]) || !is_file($tmp_path) || !class_exists('finfo')) {
		return null;
	}
	$finfo = new finfo(FILEINFO_MIME_TYPE);
	$mime = $finfo->file($tmp_path);
	if (!in_array($mime, $types[$extension][1], true)) {
		return null;
	}
	if ($mime === 'application/octet-stream') {
		$mime = $extension === 'wav' ? 'audio/wav' : 'audio/aac';
	} else if ($mime === 'application/ogg') {
		$mime = $extension === 'ogv' ? 'video/ogg' : 'audio/ogg';
	} else if ($mime === 'application/mp4') {
		$mime = in_array($extension, array('m4a'), true) ? 'audio/mp4' : 'video/mp4';
	}
	if ($extension === 'm4a' && $mime === 'video/mp4') {
		$mime = 'audio/mp4';
	}
	if ($extension === 'webm' && $mime === 'audio/webm') {
		$kind = 'audio';
	} else {
		$kind = $types[$extension][0];
	}
	return array('extension' => $extension, 'kind' => $kind, 'mime' => $mime);
}

function labo_media_csrf_valid () {
	return isset($_POST['csrf'], $_SESSION['media_library_csrf']) && is_string($_POST['csrf'])
		&& hash_equals($_SESSION['media_library_csrf'], $_POST['csrf']);
}

function labo_media_positive_id ($value) {
	return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : 0;
}

function labo_media_state ($db, $user_id) {
	$db->exec('DELETE FROM media_playback WHERE expires_at <= NOW()');
	$d = $db->prepare('SELECT m.id, m.title, m.media_kind AS kind, m.owner_user_id, m.licensed_copies AS copies,
		(SELECT COUNT(*) FROM media_playback p WHERE p.media_id = m.id AND p.expires_at > NOW()) AS active
		FROM media_library m
		WHERE m.logical_delete = 0 AND (m.owner_user_id = 0 OR m.owner_user_id = :u)
		ORDER BY m.title, m.id');
	$d->execute(array('u' => (int) $user_id));
	$media = $d->fetchAll(PDO::FETCH_ASSOC);
	foreach ($media as &$item) {
		$item['id'] = (int) $item['id'];
		$item['copies'] = (int) $item['copies'];
		$item['active'] = (int) $item['active'];
		$item['shared'] = (int) $item['owner_user_id'] === 0;
		unset($item['owner_user_id']);
	}
	unset($item);

	$d = $db->prepare('SELECT id, title FROM media_playlist WHERE owner_user_id = :u AND logical_delete = 0 ORDER BY title, id');
	$d->execute(array('u' => (int) $user_id));
	$playlists = $d->fetchAll(PDO::FETCH_ASSOC);
	$d_items = $db->prepare('SELECT m.id, m.title, m.media_kind AS kind, i.position FROM media_playlist_item i
		JOIN media_library m ON m.id = i.media_id
		WHERE i.playlist_id = :p AND m.logical_delete = 0 AND (m.owner_user_id = 0 OR m.owner_user_id = :u)
		ORDER BY i.position, i.id');
	foreach ($playlists as &$playlist) {
		$playlist['id'] = (int) $playlist['id'];
		$d_items->execute(array('p' => $playlist['id'], 'u' => (int) $user_id));
		$playlist['items'] = $d_items->fetchAll(PDO::FETCH_ASSOC);
		foreach ($playlist['items'] as &$item) {
			$item['id'] = (int) $item['id'];
			unset($item['position']);
		}
		unset($item);
	}
	unset($playlist);
	return array('media' => $media, 'playlists' => $playlists);
}

function labo_media_playlist_owned ($db, $playlist_id, $user_id) {
	$d = $db->prepare('SELECT id FROM media_playlist WHERE id = :id AND owner_user_id = :u AND logical_delete = 0');
	$d->execute(array('id' => (int) $playlist_id, 'u' => (int) $user_id));
	return $d->fetchColumn() !== false;
}
