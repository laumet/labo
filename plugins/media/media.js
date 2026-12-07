(function () {
	'use strict';

	let active = null;
	let heartbeat = null;
	let stateLoading = false;

	async function request(root, fields, file) {
		const body = new FormData();
		body.append('to_do', 'plugin_job');
		body.append('plugin', 'media');
		body.append('plugin_job', fields.job);
		body.append('csrf', root.dataset.csrf);
		Object.keys(fields).forEach((key) => {
			if (key !== 'job') { body.append(key, fields[key]); }
		});
		if (file) { body.append('media_file', file); }
		const response = await fetch(root.dataset.endpoint, { method: 'POST', body, credentials: 'same-origin' });
		const text = await response.text();
		if (!response.ok || text.slice(0, 3) !== 'ok-') {
			throw new Error(text.startsWith('ko-') ? text.slice(3) : 'Request failed.');
		}
		return text.slice(3);
	}

	function h(value) {
		return String(value).replace(/[&<>"']/g, (char) => ({
			'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
		})[char]);
	}

	function status(root, message) {
		root.querySelector('.media-status').textContent = message;
	}

	function clearPlayer() {
		if (heartbeat) { window.clearInterval(heartbeat); heartbeat = null; }
		let release = Promise.resolve();
		if (active) {
			const old = active;
			active = null;
			release = fetch(old.root.dataset.endpoint, {
				method: 'POST',
				body: new URLSearchParams({
					to_do: 'plugin_job', plugin: 'media', plugin_job: 'stop',
					csrf: old.root.dataset.csrf, token: old.token
				}),
				credentials: 'same-origin',
				keepalive: true
			}).catch(() => {});
		}
		document.querySelectorAll('.media-player, .media-player-video').forEach((player) => {
			player.pause();
			player.removeAttribute('src');
			player.load();
			player.classList.remove('media-active');
			player.onended = null;
			player.onpause = null;
		});
		return release;
	}

	async function play(root, media, onEnded) {
		await clearPlayer();
		status(root, 'Starting playback…');
		try {
			const reservation = JSON.parse(await request(root, { job: 'start', media_id: media.id }));
			const player = root.querySelector(media.kind === 'video' ? '.media-player-video' : '.media-player');
			const other = root.querySelector(media.kind === 'video' ? '.media-player' : '.media-player-video');
			other.pause();
			other.removeAttribute('src');
			other.classList.remove('media-active');
			player.classList.add('media-active');
			active = { root, token: reservation.token };
			player.src = reservation.url;
			player.onended = async () => {
				await clearPlayer();
				status(root, 'Playback finished.');
				await refresh(root);
				if (onEnded) { await onEnded(); }
			};
			player.onpause = () => {
				if (!player.ended && active && active.token === reservation.token) {
					clearPlayer().then(() => {
						status(root, 'Playback paused; the license is available again.');
						refresh(root);
					});
				}
			};
			await player.play();
			status(root, 'Playing. This licensed copy is reserved until playback stops.');
			await refresh(root);
			heartbeat = window.setInterval(async () => {
				if (!active || active.token !== reservation.token) { return; }
				try {
					await request(root, { job: 'heartbeat', token: reservation.token });
				} catch (error) {
					await clearPlayer();
					status(root, 'Playback reservation expired. Start the media again.');
				}
			}, 20000);
		} catch (error) {
			await clearPlayer();
			status(root, error.message);
		}
	}

	async function refresh(root) {
		if (stateLoading) { return; }
		stateLoading = true;
		try {
			const state = JSON.parse(await request(root, { job: 'state' }));
			const items = root.querySelector('.media-items');
			const select = root.querySelector('.media-playlist-select');
			const selected = select.value;
			items.innerHTML = state.media.map((media) => {
				const usage = media.copies > 0 ? `${media.active}/${media.copies} in use` : 'No licensed copies';
				return `<article class="media-item" data-media="${media.id}">
					<strong class="media-item-title">${h(media.title)}</strong>
					<span>${h(media.kind)} · ${h(usage)}</span>
					<button type="button" data-action="play-media">Play</button>
					<select data-action="add-media" aria-label="Add ${h(media.title)} to playlist">
						<option value="">Add to playlist…</option>
						${state.playlists.map((playlist) => `<option value="${playlist.id}">${h(playlist.title)}</option>`).join('')}
					</select>
					${root.dataset.admin === '1' && media.shared ? `<label>Copies <input data-action="copies" type="number" min="0" max="1000" value="${media.copies}"></label><button type="button" data-action="save-copies">Save</button>` : ''}
				</article>`;
			}).join('') || '<p>No media available yet.</p>';
			select.innerHTML = '<option value="">Select a playlist</option>' + state.playlists.map((playlist) =>
				`<option value="${playlist.id}">${h(playlist.title)}</option>`).join('');
			if (state.playlists.some((playlist) => String(playlist.id) === selected)) { select.value = selected; }
			renderPlaylist(root, state);
		} catch (error) {
			status(root, error.message);
		} finally {
			stateLoading = false;
		}
	}

	function renderPlaylist(root, state) {
		const playlistId = root.querySelector('.media-playlist-select').value;
		const playlist = state.playlists.find((entry) => String(entry.id) === playlistId);
		const target = root.querySelector('.media-playlist-items');
		if (!playlist) { target.innerHTML = ''; return; }
		target.innerHTML = playlist.items.map((media, index) => `<article class="media-playlist-item" data-media="${media.id}">
			<span class="media-item-title">${h(media.title)}</span>
			<button type="button" data-action="play-queue" data-index="${index}">Play</button>
			<button type="button" data-action="remove-media">Remove</button>
		</article>`).join('') || '<p>This playlist is empty.</p>';
		target.insertAdjacentHTML('beforeend', `<button type="button" data-action="delete-playlist" data-playlist="${playlist.id}">Delete playlist</button>`);
	}

	function selectedMedia(state, id) {
		return state.media.find((media) => String(media.id) === String(id));
	}

	document.addEventListener('submit', async (event) => {
		const form = event.target;
		const root = form.closest('.media-library');
		if (!root) { return; }
		event.preventDefault();
		if (form.matches('.media-upload')) {
			const file = form.elements.media_file.files[0];
			if (!file) { status(root, 'Choose an audio or video file.'); return; }
			const fields = { job: 'upload', title: form.elements.title.value };
			if (form.elements.licensed_copies) { fields.licensed_copies = form.elements.licensed_copies.value; }
			if (form.elements.shared) { fields.shared = form.elements.shared.checked ? '1' : '0'; }
			try {
				status(root, 'Uploading…');
				await request(root, fields, file);
				form.reset();
				if (form.elements.licensed_copies) { form.elements.licensed_copies.value = '1'; }
				if (form.elements.shared) { form.elements.shared.checked = true; }
				status(root, 'Upload complete.');
				await refresh(root);
			} catch (error) { status(root, error.message); }
		} else if (form.matches('.media-playlist-create')) {
			try {
				await request(root, { job: 'create_playlist', title: form.elements.title.value });
				form.reset();
				status(root, 'Playlist created.');
				await refresh(root);
			} catch (error) { status(root, error.message); }
		}
	});

	document.addEventListener('change', async (event) => {
		const root = event.target.closest('.media-library');
		if (!root) { return; }
		if (event.target.matches('.media-playlist-select')) {
			try {
				const state = JSON.parse(await request(root, { job: 'state' }));
				renderPlaylist(root, state);
			} catch (error) { status(root, error.message); }
		} else if (event.target.matches('[data-action="add-media"]') && event.target.value) {
			const row = event.target.closest('[data-media]');
			try {
				await request(root, { job: 'add_media', playlist_id: event.target.value, media_id: row.dataset.media });
				status(root, 'Added to playlist.');
				event.target.value = '';
				await refresh(root);
			} catch (error) { status(root, error.message); }
		}
	});

	document.addEventListener('click', async (event) => {
		const button = event.target.closest('[data-action]');
		const root = button && button.closest('.media-library');
		if (!root) { return; }
		const row = button.closest('[data-media]');
		const action = button.dataset.action;
		try {
			if (action === 'play-media') {
				const state = JSON.parse(await request(root, { job: 'state' }));
				const media = selectedMedia(state, row.dataset.media);
				if (media) { await play(root, media); }
			} else if (action === 'play-queue') {
				const state = JSON.parse(await request(root, { job: 'state' }));
				const playlist = state.playlists.find((entry) => String(entry.id) === root.querySelector('.media-playlist-select').value);
				const index = Number(button.dataset.index);
				const advance = (nextIndex) => {
					if (!playlist || nextIndex >= playlist.items.length) { return; }
					play(root, playlist.items[nextIndex], () => advance(nextIndex + 1));
				};
				advance(index);
			} else if (action === 'remove-media') {
				const playlistId = root.querySelector('.media-playlist-select').value;
				await request(root, { job: 'remove_media', playlist_id: playlistId, media_id: row.dataset.media });
				await refresh(root);
				status(root, 'Removed from playlist.');
			} else if (action === 'save-copies') {
				const copies = row.querySelector('[data-action="copies"]').value;
				await request(root, { job: 'set_copies', media_id: row.dataset.media, copies });
				await refresh(root);
				status(root, 'Licensed copy count updated.');
			} else if (action === 'delete-playlist') {
				await request(root, { job: 'delete_playlist', playlist_id: button.dataset.playlist });
				await refresh(root);
				status(root, 'Playlist deleted.');
			}
		} catch (error) { status(root, error.message); }
	});

	document.addEventListener('DOMContentLoaded', () => {
		document.querySelectorAll('.media-library').forEach(refresh);
	});
	new MutationObserver(() => {
		document.querySelectorAll('.media-library:not([data-loaded])').forEach((root) => {
			root.dataset.loaded = '1';
			refresh(root);
		});
	}).observe(document.body, { childList: true, subtree: true });
})();
