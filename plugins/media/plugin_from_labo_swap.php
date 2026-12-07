<?php
require_once __DIR__ . '/media_functions.php';

$media_user = labo_media_user_id();
if ($media_user < 1 || !labo_media_csrf_valid()) {
	exit('ko-not_authorised');
}

if (!labo_media_module_authorized($db)) {
	exit('ko-not_authorised');
}

function labo_media_request_text ($key, $maximum) {
	if (!isset($_POST[$key]) || !is_string($_POST[$key])) { return ''; }
	$value = trim($_POST[$key]);
	return mb_substr($value, 0, $maximum, 'UTF-8');
}

switch (isset($_POST['plugin_job']) && is_string($_POST['plugin_job']) ? $_POST['plugin_job'] : '') {
	case 'state':
		exit('ok-' . json_encode(labo_media_state($db, $media_user), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP));

	case 'upload':
		$title = labo_media_request_text('title', LABO_MEDIA_MAX_TITLE);
		if ($title === '' || !isset($_FILES['media_file']) || !is_array($_FILES['media_file'])) {
			exit('ko-A title and media file are required.');
		}
		if ($_FILES['media_file']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['media_file']['tmp_name'])) {
			exit('ko-The upload failed. Check the server upload size limit and try again.');
		}
		$info = labo_media_mime_info($_FILES['media_file']['tmp_name'], $_FILES['media_file']['name']);
		if ($info === null) {
			exit('ko-This file type is not supported or its extension does not match its content.');
		}
		$shared = labo_media_is_admin() && isset($_POST['shared']) && $_POST['shared'] === '1';
		$copies = $shared && isset($_POST['licensed_copies']) && is_string($_POST['licensed_copies']) && ctype_digit($_POST['licensed_copies'])
			? (int) $_POST['licensed_copies'] : 1;
		if ($copies < 1 || $copies > 1000) {
			exit('ko-Licensed simultaneous uses must be between 1 and 1000.');
		}
		$storage_name = bin2hex(random_bytes(32)) . '.' . $info['extension'];
		$storage_path = labo_media_storage_path($storage_name);
		if ($storage_path === null || !is_dir(labo_media_storage_dir()) || !is_writable(labo_media_storage_dir())) {
			labo_log('database', 'Media upload storage is unavailable.', array('user_id' => $media_user));
			exit('ko-Media storage is unavailable. Contact the administrator.');
		}
		if (!move_uploaded_file($_FILES['media_file']['tmp_name'], $storage_path)) {
			labo_log('database', 'Media upload could not be stored.', array('user_id' => $media_user));
			exit('ko-The uploaded file could not be saved.');
		}
		try {
			$d = $db->prepare('INSERT INTO media_library (title, storage_name, media_kind, mime_type, owner_user_id, licensed_copies)
				VALUES (:title, :storage_name, :kind, :mime, :owner, :copies)');
			$d->execute(array('title' => $title, 'storage_name' => $storage_name, 'kind' => $info['kind'], 'mime' => $info['mime'],
				'owner' => $shared ? 0 : $media_user, 'copies' => $shared ? $copies : 1));
		} catch (Throwable $e) {
			@unlink($storage_path);
			labo_log('database', 'Media metadata could not be saved.', array('user_id' => $media_user, 'error' => $e->getMessage()));
			exit('ko-The media could not be added to the library.');
		}
		exit('ok-uploaded');

	case 'set_copies':
		if (!labo_media_is_admin()) { exit('ko-not_authorised'); }
		$id = labo_media_positive_id(isset($_POST['media_id']) ? $_POST['media_id'] : null);
		$value = isset($_POST['copies']) && is_string($_POST['copies']) && ctype_digit($_POST['copies']) ? (int) $_POST['copies'] : -1;
		if (!$id || $value < 0 || $value > 1000) { exit('ko-The copy count is not valid.'); }
		$d = $db->prepare('UPDATE media_library SET licensed_copies = :copies WHERE id = :id AND owner_user_id = 0 AND logical_delete = 0');
		$d->execute(array('copies' => $value, 'id' => $id));
		if (labo_media_item_visible($db, $id) === null) { exit('ko-Shared media not found.'); }
		$d = $db->prepare('SELECT owner_user_id FROM media_library WHERE id = :id AND logical_delete = 0');
		$d->execute(array('id' => $id));
		if ((int) $d->fetchColumn() !== 0) { exit('ko-Shared media not found.'); }
		exit('ok-saved');

	case 'create_playlist':
		$title = labo_media_request_text('title', 120);
		if ($title === '') { exit('ko-A playlist name is required.'); }
		$d = $db->prepare('INSERT INTO media_playlist (owner_user_id, title) VALUES (:u, :title)');
		$d->execute(array('u' => $media_user, 'title' => $title));
		exit('ok-created');

	case 'delete_playlist':
		$id = labo_media_positive_id(isset($_POST['playlist_id']) ? $_POST['playlist_id'] : null);
		if (!$id || !labo_media_playlist_owned($db, $id, $media_user)) { exit('ko-Playlist not found.'); }
		$db->prepare('DELETE FROM media_playlist_item WHERE playlist_id = :id')->execute(array('id' => $id));
		$d = $db->prepare('UPDATE media_playlist SET logical_delete = 1 WHERE id = :id AND owner_user_id = :u');
		$d->execute(array('id' => $id, 'u' => $media_user));
		exit('ok-deleted');

	case 'add_media':
		$playlist_id = labo_media_positive_id(isset($_POST['playlist_id']) ? $_POST['playlist_id'] : null);
		$media_id = labo_media_positive_id(isset($_POST['media_id']) ? $_POST['media_id'] : null);
		if (!$playlist_id || !$media_id || !labo_media_playlist_owned($db, $playlist_id, $media_user)
			|| labo_media_item_visible($db, $media_id) === null) {
			exit('ko-Playlist or media not found.');
		}
		$d = $db->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM media_playlist_item WHERE playlist_id = :p');
		$d->execute(array('p' => $playlist_id));
		$position = (int) $d->fetchColumn();
		$d = $db->prepare('INSERT INTO media_playlist_item (playlist_id, media_id, position) VALUES (:p, :m, :position)');
		$d->execute(array('p' => $playlist_id, 'm' => $media_id, 'position' => $position));
		exit('ok-added');

	case 'remove_media':
		$playlist_id = labo_media_positive_id(isset($_POST['playlist_id']) ? $_POST['playlist_id'] : null);
		$media_id = labo_media_positive_id(isset($_POST['media_id']) ? $_POST['media_id'] : null);
		if (!$playlist_id || !$media_id || !labo_media_playlist_owned($db, $playlist_id, $media_user)) {
			exit('ko-Playlist or media not found.');
		}
		$d = $db->prepare('DELETE FROM media_playlist_item WHERE playlist_id = :p AND media_id = :m ORDER BY id LIMIT 1');
		$d->execute(array('p' => $playlist_id, 'm' => $media_id));
		exit('ok-removed');

	case 'start':
		$media_id = labo_media_positive_id(isset($_POST['media_id']) ? $_POST['media_id'] : null);
		if (!$media_id) { exit('ko-Media not found.'); }
		$token = bin2hex(random_bytes(32));
		try {
			$db->beginTransaction();
			$d = $db->prepare('SELECT id, licensed_copies FROM media_library
				WHERE id = :id AND logical_delete = 0 AND (owner_user_id = 0 OR owner_user_id = :u) FOR UPDATE');
			$d->execute(array('id' => $media_id, 'u' => $media_user));
			$item = $d->fetch(PDO::FETCH_ASSOC);
			if (!$item) {
				$db->rollBack();
				exit('ko-Media not found.');
			}
			$db->prepare('DELETE FROM media_playback WHERE media_id = :id AND expires_at <= NOW()')->execute(array('id' => $media_id));
			$d = $db->prepare('SELECT COUNT(*) FROM media_playback WHERE media_id = :id AND expires_at > NOW()');
			$d->execute(array('id' => $media_id));
			if ((int) $d->fetchColumn() >= (int) $item['licensed_copies'] || (int) $item['licensed_copies'] < 1) {
				$db->rollBack();
				exit('ko-All licensed copies of this media are currently in use.');
			}
			$d = $db->prepare('INSERT INTO media_playback (media_id, user_id, session_id, token_hash, expires_at)
				VALUES (:media, :user, :session, :token, DATE_ADD(NOW(), INTERVAL ' . LABO_MEDIA_LEASE_SECONDS . ' SECOND))');
			$d->execute(array('media' => $media_id, 'user' => $media_user, 'session' => session_id(), 'token' => hash('sha256', $token)));
			$db->commit();
			exit('ok-' . json_encode(array('token' => $token, 'url' => labo_url('file_swap.php?media=' . $media_id . '&t=' . rawurlencode($token))),
				JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
		} catch (Throwable $e) {
			if ($db->inTransaction()) { $db->rollBack(); }
			labo_log('database', 'Media playback could not be reserved.', array('user_id' => $media_user, 'media_id' => $media_id, 'error' => $e->getMessage()));
			exit('ko-Could not reserve a licensed copy.');
		}

	case 'heartbeat':
	case 'stop':
		$token = isset($_POST['token']) && is_string($_POST['token']) && preg_match('/^[a-f0-9]{64}$/D', $_POST['token']) ? $_POST['token'] : '';
		if ($token === '') { exit('ko-Playback token is not valid.'); }
		$token_hash = hash('sha256', $token);
		if ($_POST['plugin_job'] === 'stop') {
			$d = $db->prepare('DELETE FROM media_playback WHERE token_hash = :token AND user_id = :u AND session_id = :session');
			$d->execute(array('token' => $token_hash, 'u' => $media_user, 'session' => session_id()));
			exit('ok-stopped');
		}
		$d = $db->prepare('UPDATE media_playback SET expires_at = DATE_ADD(NOW(), INTERVAL ' . LABO_MEDIA_LEASE_SECONDS . ' SECOND)
			WHERE token_hash = :token AND user_id = :u AND session_id = :session AND expires_at > NOW()');
		$d->execute(array('token' => $token_hash, 'u' => $media_user, 'session' => session_id()));
		if ($d->rowCount() !== 1) { exit('ko-Playback reservation expired.'); }
		exit('ok-alive');

	default:
		exit('ko-request_not_valid');
}
