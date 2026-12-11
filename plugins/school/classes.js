// CLASSES, plugin school (page_classes.php, classes_functions.php): list of the classes of the year, tool in three
// columns (identity, educational team, children). Run each time the module is loaded (script text/labo-generator):
// the roots not set up yet are set up, the events are delegated once.
(function () {
	const t = key => (typeof labT === 'function' ? labT(key) : key);
	const json = (root, name) => { try { return JSON.parse(root.dataset[name] || 'null'); } catch (e) { return null; } };

	function request (job, values, callback, root) {
		const f = new FormData();
		f.append('to_do', 'plugin_job');
		f.append('plugin', 'school');
		f.append('plugin_job', job);
		Object.entries(values).forEach(([k, v]) => f.append(k, v === null || v === undefined ? '' : String(v)));
		ajaxPost(labSwapUrl, f, r => {
			if (r === 'ko-not_logged') { window.location.href = ''; return; }
			if (r.substr(0, 3) !== 'ok-') {
				const key = r.substr(0, 3) === 'ko-' ? r.substr(3) : 'school.classes.error.generic';
				if (root) { status(root, t(key)); } else { throwMessage(key); }
				return;
			}
			let data = null;
			try { data = JSON.parse(r.substr(3)); } catch (e) { return; }
			callback(data);
		});
	}

	function status (root, text) {
		const s = root.querySelector('.school_classes_status');
		if (s) { s.textContent = text || ''; }
	}

	function el (tag, cls, text) {
		const e = document.createElement(tag);
		if (cls) { e.className = cls; }
		if (text !== undefined) { e.textContent = text; }
		return e;
	}

	// LIST ////////////////////////////////////////////////////////////////////////////////////////////////////////
	function loadList (root) {
		request('classes_list', {year_id: root.querySelector('.school_classes_year').value}, data => {
			const list = root.querySelector('.school_classes_list');
			list.innerHTML = '';
			if (data.classes.length === 0) { list.appendChild(el('p', 'school_classes_none', t('school.classes.none'))); }
			data.classes.forEach(c => {
				const b = el('button', 'school_classes_tile');
				b.type = 'button';
				b.setAttribute('role', 'listitem');
				b.dataset.class = c.id;
				if (root.schoolClass && root.schoolClass.id === c.id) { b.classList.add('active'); }
				b.append(el('strong', '', c.name), el('span', 'school_classes_tile_site', c.site),
					el('span', 'school_classes_tile_counts', t('school.classes.team') + ' ' + c.team + ' · ' + t('school.classes.children') + ' ' + c.children));
				list.appendChild(b);
			});
		});
	}

	// TOOL ////////////////////////////////////////////////////////////////////////////////////////////////////////
	// cls: the class (null: a new one)
	function openTool (root, cls) {
		root.schoolClass = cls;
		const tool = root.querySelector('.school_classes_tool');
		tool.hidden = false;
		status(root, '');
		root.querySelectorAll('.school_classes_tile').forEach(b => b.classList.toggle('active', cls !== null && Number(b.dataset.class) === cls.id));
		const sites = json(root, 'sites') || [];
		const site = root.querySelector('.school_classes_site');
		site.innerHTML = '';
		const empty = el('option', '', t('school.classes.choose_site'));
		empty.value = '';
		site.appendChild(empty);
		sites.forEach(s => { const o = el('option', '', s.name); o.value = s.id; site.appendChild(o); });
		site.value = cls && cls.site_id ? String(cls.site_id) : (sites.length === 1 ? String(sites[0].id) : '');
		root.querySelector('.school_classes_name').value = cls ? cls.name : '';
		showAddress(root);
		const rights = json(root, 'rights') || {};
		const editable = cls ? rights.edit : rights.add;
		root.querySelectorAll('.school_classes_name, .school_classes_site, .school_classes_save').forEach(i => { i.disabled = !editable; });
		const del = root.querySelector('.school_classes_delete');
		if (del) { del.hidden = cls === null; }
		root.querySelectorAll('.school_classes_members').forEach(col => renderMembers(root, col, cls));
		if (cls === null) { root.querySelector('.school_classes_name').focus(); }
	}

	function showAddress (root) {
		const id = Number(root.querySelector('.school_classes_site').value);
		const s = (json(root, 'sites') || []).find(x => x.id === id);
		root.querySelector('.school_classes_address').textContent = s ? (s.address || t('school.classes.no_address')) : '';
	}

	function renderMembers (root, col, cls) {
		const staff = col.dataset.kind === 'staff';
		const people = cls ? (staff ? cls.team : cls.children) : [];
		col.classList.toggle('waiting', cls === null);
		const search = col.querySelector('.school_classes_search input');
		if (search) { search.disabled = cls === null; search.value = ''; }
		hideResults(col);
		col.querySelector('.school_classes_count').textContent = cls ? String(people.length) : '';
		const ul = col.querySelector('.school_classes_people');
		ul.innerHTML = '';
		const rights = json(root, 'rights') || {};
		const functions = json(root, 'functions') || [];
		people.forEach(p => {
			const li = el('li', 'school_classes_person');
			li.dataset.row = p.id;
			const name = el('span', 'school_classes_person_name', p.name);
			li.appendChild(name);
			if (staff && p.visa) { name.appendChild(el('span', 'school_classes_person_detail', ' (' + p.visa + ')')); }
			if (!staff && p.other) { li.appendChild(el('span', 'school_classes_person_detail', t('school.classes.also_in') + ' ' + p.other)); }
			if (staff) {
				const sel = el('select', 'school_classes_function');
				sel.setAttribute('aria-label', t('school.classes.function'));
				const none = el('option', '', t('school.classes.no_function'));
				none.value = '';
				sel.appendChild(none);
				functions.forEach(f => { const o = el('option', '', f.name); o.value = f.id; sel.appendChild(o); });
				sel.value = p.function_id ? String(p.function_id) : '';
				sel.disabled = !rights.edit;
				li.appendChild(sel);
			}
			if (rights.delete) {
				const x = el('button', 'school_classes_remove');
				x.type = 'button';
				x.title = t('school.classes.remove');
				x.setAttribute('aria-label', t('school.classes.remove') + ' ' + p.name);
				li.appendChild(x);
			}
			ul.appendChild(li);
		});
		if (cls && people.length === 0) { ul.appendChild(el('li', 'school_classes_empty', t(staff ? 'school.classes.no_team' : 'school.classes.no_children'))); }
	}

	// the class changed on the server: the tool and the list
	function updated (root, cls) {
		openTool(root, cls);
		loadList(root);
	}

	// SEARCH //////////////////////////////////////////////////////////////////////////////////////////////////////
	function hideResults (col) {
		const r = col.querySelector('.school_classes_results');
		if (r) { r.hidden = true; r.innerHTML = ''; }
	}

	function search (root, col, q) {
		if (root.schoolClass === null || q.trim().length < 2) { hideResults(col); return; }
		const ask = ++col.schoolAsk;
		request('classes_search', {class_id: root.schoolClass.id, kind: col.dataset.kind, q: q}, data => {
			if (ask !== col.schoolAsk) { return; }
			const box = col.querySelector('.school_classes_results');
			box.innerHTML = '';
			if (data.results.length === 0) { box.appendChild(el('p', 'school_classes_noresult', t('school.classes.no_result'))); }
			data.results.forEach(p => {
				const b = el('button', 'school_classes_result');
				b.type = 'button';
				b.setAttribute('role', 'option');
				b.dataset.member = p.id;
				b.disabled = p.in;
				b.append(el('span', '', p.name));
				const detail = p.in ? t('school.classes.already') : (p.detail ? (col.dataset.kind === 'staff' ? p.detail : t('school.classes.also_in') + ' ' + p.detail) : '');
				if (detail) { b.append(el('span', 'school_classes_person_detail', detail)); }
				box.appendChild(b);
			});
			box.hidden = false;
		}, root);
	}

	function addMember (root, col, id) {
		request('classes_member_add', {class_id: root.schoolClass.id, kind: col.dataset.kind, member_id: id}, data => {
			updated(root, data.class);
			const input = col.querySelector('.school_classes_search input');
			if (input) { input.focus(); }
		}, root);
	}

	// SET UP //////////////////////////////////////////////////////////////////////////////////////////////////////
	function setup (root) {
		root.setAttribute('data-ready', '');
		root.schoolClass = null;
		root.querySelectorAll('.school_classes_members').forEach(col => { col.schoolAsk = 0; });
		loadList(root);
	}
	document.querySelectorAll('.school_classes:not([data-ready])').forEach(setup);

	if (window.schoolClassesBound) { return; }
	window.schoolClassesBound = true;
	const rootOf = e => e.closest('.school_classes');

	labOn('change', '.school_classes_year', e => { const root = rootOf(e); root.querySelector('.school_classes_tool').hidden = true; root.schoolClass = null; loadList(root); });
	labOn('click', '.school_classes_new', e => openTool(rootOf(e), null));
	labOn('click', '.school_classes_tile', e => {
		const root = rootOf(e);
		request('classes_get', {class_id: e.dataset.class}, data => openTool(root, data.class));
	});
	labOn('change', '.school_classes_site', e => showAddress(rootOf(e)));
	labOn('click', '.school_classes_save', e => {
		const root = rootOf(e);
		const cls = root.schoolClass;
		request('classes_save', {class_id: cls ? cls.id : '', year_id: root.querySelector('.school_classes_year').value,
			name: root.querySelector('.school_classes_name').value, site_id: root.querySelector('.school_classes_site').value}, data => {
			updated(root, data.class);
			status(root, t('school.classes.saved'));
		}, root);
	});
	labOn('keydown', '.school_classes_name', (e, ev) => { if (ev.key === 'Enter') { rootOf(e).querySelector('.school_classes_save').click(); } });
	labOn('click', '.school_classes_delete', e => {
		const root = rootOf(e);
		if (!root.schoolClass || !confirm(t('school.classes.delete_confirm'))) { return; }
		request('classes_delete', {class_id: root.schoolClass.id}, () => {
			root.schoolClass = null;
			root.querySelector('.school_classes_tool').hidden = true;
			loadList(root);
		}, root);
	});
	labOn('input', '.school_classes_search input', e => {
		const root = rootOf(e);
		const col = e.closest('.school_classes_members');
		clearTimeout(col.schoolTimer);
		col.schoolTimer = setTimeout(() => search(root, col, e.value), 250);
	});
	labOn('keydown', '.school_classes_search input', (e, ev) => {
		const col = e.closest('.school_classes_members');
		if (ev.key === 'Escape') { hideResults(col); }
		if (ev.key === 'Enter') {
			ev.preventDefault();
			const first = col.querySelector('.school_classes_result:not([disabled])');
			if (first) { first.click(); }
		}
		if (ev.key === 'ArrowDown') {
			const first = col.querySelector('.school_classes_result:not([disabled])');
			if (first) { ev.preventDefault(); first.focus(); }
		}
	});
	labOn('click', '.school_classes_result', e => addMember(rootOf(e), e.closest('.school_classes_members'), e.dataset.member));
	labOn('change', '.school_classes_function', e => {
		const root = rootOf(e);
		request('classes_member_function', {class_id: root.schoolClass.id, row_id: e.closest('li').dataset.row, function_id: e.value},
			data => updated(root, data.class), root);
	});
	labOn('click', '.school_classes_remove', e => {
		const root = rootOf(e);
		const col = e.closest('.school_classes_members');
		request('classes_member_remove', {class_id: root.schoolClass.id, kind: col.dataset.kind, row_id: e.closest('li').dataset.row},
			data => updated(root, data.class), root);
	});
	// a click out of a search: its results closed
	labOn('click', 'body', (e, ev) => {
		document.querySelectorAll('.school_classes_members').forEach(col => { if (!ev.target.closest || !col.querySelector('.school_classes_search')?.contains(ev.target)) { hideResults(col); } });
	});
})();
