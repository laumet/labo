<?php
// plugin confidential, end of the page (runPlugins('scripts.php'), modules/labo_page.php): for the holders of the pass
// only, the lock of the fields (button on the field under the mouse, or right click) and the window "who can see this
// field": the roles, then the users, with checkboxes (plugin_from_labo_swap.php); the others get nothing
require_once __DIR__ . '/confidential_functions.php';
if (!isset($_SESSION['user']['id']) || !labo_confidential_is_holder($db, (int) $_SESSION['user']['id'])) {
	return;
}
if (empty($_SESSION['confidential_token'])) {
	$_SESSION['confidential_token'] = bin2hex(random_bytes(32));
}
?>
<style>
	row [data-field] { position: relative; }
	row [data-field-access="restricted"] { box-shadow: inset 4px 0 0 #b03a2e; }
	.cf_lock { position: absolute; top: 2px; right: 2px; z-index: 3; width: 1.4rem; height: 1.4rem; padding: 0; border: 0; border-radius: 50%; cursor: pointer;
		background: var(--light) url(icons/locked.svg) center / 0.9rem no-repeat; box-shadow: rgba(0, 0, 0, 0.3) 0 1px 4px; opacity: 0.85; }
	.cf_lock:hover { opacity: 1; }
	.cf_dialog { position: fixed; inset: 0; z-index: 120; display: flex; align-items: center; justify-content: center; background: rgba(31, 31, 61, 0.45); }
	.cf_box { width: min(34rem, calc(100vw - 1rem)); max-height: calc(100vh - 2rem); overflow: auto; padding: 1rem 1.2rem; background: var(--light); color: var(--dark);
		border-radius: var(--pad); box-shadow: rgba(0, 0, 0, 0.3) 0 6px 18px; }
	.cf_box h3 { margin: 0 0 0.3rem; } .cf_box h4 { margin: 0.9rem 0 0.3rem; }
	.cf_field { margin: 0; opacity: 0.7; font-size: 90%; }
	.cf_list { display: flex; flex-direction: column; gap: 0.15rem; max-height: 14rem; overflow: auto; }
	.cf_list label { display: flex; gap: 0.5rem; align-items: center; min-height: 1.8rem; cursor: pointer; }
	.cf_filter { width: 100%; margin-bottom: 0.3rem; padding: 0.3rem 0.5rem; }
	.cf_note { font-size: 90%; opacity: 0.8; }
	.cf_buttons { display: flex; flex-wrap: wrap; gap: 0.5rem; justify-content: flex-end; margin-top: 0.8rem; }
	.cf_buttons button { padding: 0.4rem 0.9rem; border: 0; border-radius: 0.4rem; cursor: pointer; }
	.cf_save { color: var(--light); background: var(--second); }
	.cf_remove { color: var(--light); background: #b03a2e; }
</style>
<script>
(function () {
    const token = <?php echo json_encode($_SESSION['confidential_token']); ?>;
    let lock = document.createElement('button');
    lock.type = 'button';
    lock.className = 'cf_lock';
    labSetText(lock, 'confidential.lock', 'data-i18n-title');

    function post (job, data, done) {
        let f = new FormData();
        f.append('to_do', 'plugin_job');
        f.append('plugin', 'confidential');
        f.append('plugin_job', job);
        f.append('token', token);
        Object.entries(data).forEach(([k, v]) => f.append(k, v));
        ajaxPost(labSwapUrl, f, r => {
            if (r == 'ko-not_logged') { window.location.href = ''; return; }
            if (r.substr(0, 3) != 'ok-') { throwMessage(r.substr(3)); return; }
            done(r.substr(3));
        });
    }

    function checkbox (value, text, checked) {
        let label = document.createElement('label');
        let box = document.createElement('input');
        box.type = 'checkbox';
        box.value = value;
        box.checked = checked;
        let span = document.createElement('span');
        span.textContent = text;
        label.append(box, span);
        return label;
    }

    function open (field) {
        let key = field.getAttribute('data-field');
        post('get', { field: key }, (r) => {
            let data;
            try { data = JSON.parse(r); } catch (e) { return; }
            let parts = key.split(':');
            let d = document.createElement('div');
            d.className = 'cf_dialog';
            let box = document.createElement('div');
            box.className = 'cf_box';
            box.setAttribute('role', 'dialog');
            let h = document.createElement('h3');
            labSetText(h, 'confidential.title');
            let where = document.createElement('p');
            where.className = 'cf_field';
            // title of the column (header of the table), then the stored field
            let row = field.closest('row');
            let header = field.closest('contentcontainer') ? field.closest('contentcontainer').querySelector('headerrow') : null;
            let index = row != null ? [...row.children].indexOf(field) : -1;
            let title = header != null && index >= 0 && header.children[index] ? header.children[index].innerText.trim() : '';
            where.textContent = (title !== '' ? title + ' — ' : '') + parts[2] + ' · ' + parts[0] + ' #' + parts[1];
            let hr = document.createElement('h4');
            labSetText(hr, 'confidential.roles');
            let roles = document.createElement('div');
            roles.className = 'cf_list cf_roles';
            data.roles.forEach(x => roles.appendChild(checkbox(x.short, x.name, x.checked)));
            let hu = document.createElement('h4');
            labSetText(hu, 'confidential.users');
            let filter = document.createElement('input');
            filter.type = 'search';
            filter.className = 'cf_filter';
            labSetText(filter, 'confidential.filter', 'data-i18n-placeholder');
            let users = document.createElement('div');
            users.className = 'cf_list cf_users';
            data.users.forEach(x => users.appendChild(checkbox(x.id, x.name, x.checked)));
            filter.addEventListener('input', () => {
                let q = filter.value.trim().toLowerCase();
                users.querySelectorAll('label').forEach(l => { l.hidden = q !== '' && l.textContent.toLowerCase().indexOf(q) === -1; });
            });
            let note = document.createElement('p');
            note.className = 'cf_note';
            labSetText(note, 'confidential.note');
            let buttons = document.createElement('div');
            buttons.className = 'cf_buttons';
            let cancel = document.createElement('button');
            cancel.type = 'button';
            labSetText(cancel, 'confidential.cancel');
            let remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'cf_remove';
            labSetText(remove, 'confidential.remove');
            remove.hidden = !data.restricted;
            let save = document.createElement('button');
            save.type = 'button';
            save.className = 'cf_save';
            labSetText(save, 'confidential.save');
            buttons.append(cancel, remove, save);
            box.append(h, where, hr, roles, hu, filter, users, note, buttons);
            d.appendChild(box);
            document.body.appendChild(d);
            let close = () => d.remove();
            let send = (r, u) => post('save', { field: key, roles: r, users: u }, () => { close(); setTable(generator); });
            let checked = (list) => [...list.querySelectorAll('input:checked')].map(i => i.value).join(',');
            cancel.addEventListener('click', close);
            d.addEventListener('click', (e) => { if (e.target === d) { close(); } });
            d.addEventListener('keydown', (e) => { if (e.key == 'Escape') { close(); } });
            remove.addEventListener('click', () => send('', ''));
            save.addEventListener('click', () => send(checked(roles), checked(users)));
            save.focus();
        });
    }

    // the lock goes to the field under the mouse (a field of a saved row)
    document.addEventListener('mouseover', (e) => {
        let f = e.target instanceof Element ? e.target.closest('row [data-field]') : null;
        if (f != null && lock.parentElement !== f) { f.appendChild(lock); }
    });
    lock.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); let f = lock.closest('[data-field]'); if (f != null) { open(f); } });
    document.addEventListener('contextmenu', (e) => {
        let f = e.target instanceof Element ? e.target.closest('row [data-field]') : null;
        if (f == null) { return; }
        e.preventDefault();
        open(f);
    });
})();
</script>
