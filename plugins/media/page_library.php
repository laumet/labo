<?php
// Standalone media library and playlists; access to items and all writes are checked again by the plugin actions.
$media_me = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : 0;
$media_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles']) ? $_SESSION['roles'] : array();
$media_admin = in_array('ad', $media_roles, true) || in_array('sa', $media_roles, true);
if ($media_me < 1) {
	echo '<p>Sign in to use the media library.</p>';
	return;
}
if (empty($_SESSION['media_library_csrf'])) {
	$_SESSION['media_library_csrf'] = bin2hex(random_bytes(32));
}
$media_h = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
?>
<link rel="stylesheet" href="<?php echo $media_h(labo_url('plugins/media/media.css')); ?>">
<div class="media-library" data-csrf="<?php echo $media_h($_SESSION['media_library_csrf']); ?>" data-admin="<?php echo $media_admin ? '1' : '0'; ?>" data-endpoint="<?php echo $media_h(labo_url('labo_swap.php')); ?>">
	<h2>Media library</h2>
	<form class="media-upload">
		<label>Title <input name="title" type="text" maxlength="200" required></label>
		<label>Audio or video file <input name="media_file" type="file" accept="audio/*,video/*" required></label>
		<?php if ($media_admin) { ?>
			<label>Licensed simultaneous uses <input name="licensed_copies" type="number" min="1" max="1000" value="1" required></label>
			<label class="media-share"><input name="shared" type="checkbox" checked> Share with everyone</label>
		<?php } ?>
		<button type="submit">Upload</button>
	</form>
	<p class="media-status" role="status" aria-live="polite"></p>
	<section class="media-library-items">
		<h3>Available media</h3>
		<div class="media-items"></div>
	</section>
	<section class="media-playlists">
		<h3>My playlists</h3>
		<form class="media-playlist-create">
			<label>New playlist <input name="title" type="text" maxlength="120" required></label>
			<button type="submit">Create playlist</button>
		</form>
		<label>Playlist
			<select class="media-playlist-select"><option value="">Select a playlist</option></select>
		</label>
		<div class="media-playlist-items"></div>
	</section>
	<section class="media-player-wrap">
		<h3>Player</h3>
		<audio class="media-player" controls preload="none"></audio>
		<video class="media-player-video" controls preload="none" playsinline></video>
	</section>
</div>
