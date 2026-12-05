// AUDIT LOG TAB (module without table file_include = audit_view, modules/generator_table_actions/page_audit_view.php)
// lines of the audit log with filters, and the content history of a row (old -> new values), from modules/inc/audit_view.php
// text only (textContent); events: delegated (labOn, js/labo_events.js)

function labAuditPost(m, data, done) {
    let status = m.querySelector('.audit_view_status');
    let say = (text, ko) => { status.hidden = false; status.textContent = text; status.classList.toggle('audit_view_ko', !!ko); };
    let f = new FormData();
    f.append('to_do', 'audit_view');
    f.append('token', m.dataset.token);
    Object.entries(data).forEach(([k, v]) => f.append(k, v));
    say('…');
    ajaxPost(labSwapUrl, f, r => {
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 2) != 'ok') { say(r.substr(3), true); return; }
        let result;
        try { result = JSON.parse(r.substr(3)); } catch (e) { say(r, true); return; }
        done(result, say);
    }, false, () => say(labT('maintenance.failed'), true));
}

// label: key of the column, shown before the value on a phone (the table is stacked, css data-label)
function labAuditCell(tr, text, cls, label) {
    let td = tr.insertCell();
    if (cls) { td.className = cls; }
    if (label) { td.dataset.label = labT(label); }
    td.textContent = text == null ? '' : String(text);
    return td;
}

function labAuditTable(heads) {
    let table = document.createElement('table');
    table.className = 'audit_view_table';
    let head = table.createTHead().insertRow();
    heads.forEach(k => { let th = document.createElement('th'); th.textContent = labT(k); head.appendChild(th); });
    return table;
}

function labAuditUser(id, name) {
    return id == null ? '' : ((name || '').trim() !== '' ? name.trim() + ' (' + id + ')' : '#' + id);
}

function labAuditRead(m) {
    let data = { op: 'lines' };
    m.querySelectorAll('.audit_view_filter').forEach(el => { data[el.name] = el.value.trim(); });
    labAuditPost(m, data, (result, say) => {
        let out = m.querySelector('.audit_view_output');
        out.replaceChildren();
        if (result.lines.length === 0) { say(labT('logs.empty')); return; }
        say(labT('logs.count').replace('{n}', result.lines.length) + (result.more ? ' ' + labT('audit_view.more') : ''));
        let table = labAuditTable(['logs.time', 'audit_view.user', 'audit_view.action', 'audit_view.module', 'audit_view.table', 'audit_view.row', 'audit_view.columns', 'audit_view.history']);
        let body = table.createTBody();
        result.lines.forEach(l => {
            let tr = body.insertRow();
            labAuditCell(tr, l.creation_date, 'audit_view_time', 'logs.time').title = '#' + l.id;
            let who = labAuditUser(l.actor_user_id, l.actor_name);
            if (l.see_as_user_id != null) { who += ' → ' + labT('audit_view.see_as') + ' ' + labAuditUser(l.see_as_user_id, l.see_as_name); }
            labAuditCell(tr, who, '', 'audit_view.user');
            labAuditCell(tr, l.action, 'audit_view_action audit_view_' + l.action, 'audit_view.action');
            labAuditCell(tr, l.module, '', 'audit_view.module');
            labAuditCell(tr, l.table_name, '', 'audit_view.table');
            labAuditCell(tr, l.row_id, '', 'audit_view.row');
            labAuditCell(tr, (l.columns_changed || '').replace(/,/g, ', '), 'audit_view_columns', 'audit_view.columns');
            let td = tr.insertCell();
            if (l.has_history) {
                let b = document.createElement('button');
                b.type = 'button';
                b.className = 'audit_view_open_history';
                b.dataset.table = l.table_name;
                b.dataset.row = l.row_id;
                b.textContent = labT('audit_view.history');
                td.appendChild(b);
            }
        });
        out.appendChild(table);
    });
}

function labAuditValue(td, v, hidden) {
    if (hidden) { td.textContent = labT('audit_view.hidden'); td.classList.add('audit_view_hidden'); return; }
    if (v === null || v === undefined) { td.textContent = '∅'; td.classList.add('audit_view_null'); return; }
    td.textContent = String(v);
}

function labAuditHistory(m, table, row) {
    labAuditPost(m, { op: 'history', table: table, row_id: row }, (result, say) => {
        let box = m.querySelector('.audit_view_history');
        box.replaceChildren();
        box.hidden = false;
        let title = document.createElement('h3');
        title.textContent = labT('audit_view.history_of') + ' ' + result.table + ' #' + result.row_id;
        let close = document.createElement('button');
        close.type = 'button';
        close.className = 'audit_view_close_history';
        close.textContent = '×';
        close.title = labT('audit_view.close');
        title.appendChild(close);
        box.appendChild(title);
        say(labT('audit_view.history_count').replace('{n}', result.lines.length));
        if (result.lines.length === 0) {
            let p = document.createElement('p');
            p.textContent = labT('audit_view.history_none');
            box.appendChild(p);
            box.scrollIntoView({ block: 'start' });
            return;
        }
        let t = labAuditTable(['logs.time', 'audit_view.user', 'audit_view.action', 'audit_view.column', 'audit_view.old', 'audit_view.new']);
        let body = t.createTBody();
        result.lines.forEach(l => {
            let cols = Object.entries(l.changes);
            cols.forEach(([c, v], i) => {
                let tr = body.insertRow();
                if (i === 0) {
                    tr.className = 'audit_view_first';
                    let who = labAuditUser(l.actor_user_id, l.actor_name);
                    if (l.see_as_user_id != null) { who += ' → ' + labT('audit_view.see_as') + ' ' + labAuditUser(l.see_as_user_id, l.see_as_name); }
                    [l.creation_date, who, l.action].forEach((x, k) => {
                        let td = labAuditCell(tr, x, k === 0 ? 'audit_view_time' : (k === 2 ? 'audit_view_action audit_view_' + l.action : ''));
                        td.rowSpan = cols.length;
                    });
                }
                labAuditCell(tr, c, 'audit_view_column', 'audit_view.column');
                labAuditValue(labAuditCell(tr, '', '', 'audit_view.old'), v.old, v.hidden);
                labAuditValue(labAuditCell(tr, '', '', 'audit_view.new'), v.new, v.hidden);
            });
        });
        box.appendChild(t);
        box.scrollIntoView({ block: 'start' });
    });
}

labOn('click', '#labo_audit_view .audit_view_read', b => labAuditRead(b.closest('#labo_audit_view')));
labOn('change', '#labo_audit_view select.audit_view_filter, #labo_audit_view input[type="date"].audit_view_filter', el => labAuditRead(el.closest('#labo_audit_view')));
labOn('keydown', '#labo_audit_view input[type="text"].audit_view_filter', (el, e) => { if (e.key === 'Enter') { e.preventDefault(); labAuditRead(el.closest('#labo_audit_view')); } });
labOn('click', '#labo_audit_view .audit_view_open_history', b => labAuditHistory(b.closest('#labo_audit_view'), b.dataset.table, b.dataset.row));
labOn('click', '#labo_audit_view .audit_view_close_history', b => { let box = b.closest('.audit_view_history'); box.hidden = true; box.replaceChildren(); });

// the tab opened (page loaded, module shown): the lines are read at once, no filter (newest first, up to the limit chosen)
new MutationObserver(() => {
    document.querySelectorAll('#labo_audit_view:not([data-read])').forEach(m => {
        if (m.querySelector('.audit_view_read') == null) { return; }
        m.setAttribute('data-read', '');
        labAuditRead(m);
    });
}).observe(document.body, { childList: true, subtree: true });
