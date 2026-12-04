// LOGS (module without table file_include = logs, modules/generator_table_actions/page_logs.php)
// reads the end of a log file on the server (modules/inc/logs.php), newest line first; text only (textContent)
// events: delegated (labOn, js/labo_events.js)

function labLogsRead(m) {
    let out = m.querySelector('.logs_output');
    let status = m.querySelector('.logs_status');
    let button = m.querySelector('.logs_read');
    let f = new FormData();
    f.append('to_do', 'logs');
    f.append('token', m.dataset.token);
    f.append('file', m.querySelector('.logs_file').value);
    f.append('limit', m.querySelector('.logs_limit').value);
    f.append('filter', m.querySelector('.logs_filter').value.trim());
    let say = (text, ko) => { status.hidden = false; status.textContent = text; status.classList.toggle('logs_ko', !!ko); };
    button.disabled = true;
    say('…');
    ajaxPost(labSwapUrl, f, r => {
        button.disabled = false;
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 2) != 'ok') { say(r.substr(3), true); return; }
        let result;
        try { result = JSON.parse(r.substr(3)); } catch (e) { say(r, true); return; }
        out.replaceChildren();
        if (result.lines.length === 0) { say(labT('logs.empty')); return; }
        say(labT('logs.count').replace('{n}', result.lines.length) + (result.truncated ? ' ' + labT('logs.truncated') : ''));
        let table = document.createElement('table');
        table.className = 'logs_table';
        let head = table.createTHead().insertRow();
        ['logs.time', 'logs.message', 'logs.context'].forEach(k => { let th = document.createElement('th'); th.textContent = labT(k); head.appendChild(th); });
        let body = table.createTBody();
        result.lines.forEach(l => {
            let tr = body.insertRow();
            if (l.raw !== undefined) {
                let td = tr.insertCell();
                td.colSpan = 3;
                td.className = 'logs_raw';
                td.textContent = l.raw;
                return;
            }
            let time = tr.insertCell();
            time.className = 'logs_time';
            time.textContent = l.time.replace('T', ' ').replace(/([+-]\d\d:\d\d)$/, ' ($1)');
            time.title = l.request_id;
            tr.insertCell().textContent = l.message;
            let ctx = tr.insertCell();
            ctx.className = 'logs_context';
            if (l.context !== null && typeof l.context === 'object') {
                Object.entries(l.context).forEach(([k, v]) => {
                    let line = document.createElement('div');
                    let key = document.createElement('b');
                    key.textContent = k + ': ';
                    line.append(key, typeof v === 'string' ? v : JSON.stringify(v));
                    ctx.appendChild(line);
                });
            } else if (l.context !== null) {
                ctx.textContent = String(l.context);
            }
        });
        out.appendChild(table);
    }, false, () => { button.disabled = false; say(labT('maintenance.failed'), true); });
}

labOn('click', '#labo_logs .logs_read', b => labLogsRead(b.closest('#labo_logs')));
labOn('change', '#labo_logs .logs_file, #labo_logs .logs_limit', el => labLogsRead(el.closest('#labo_logs')));
labOn('keydown', '#labo_logs .logs_filter', (el, e) => { if (e.key === 'Enter') { e.preventDefault(); labLogsRead(el.closest('#labo_logs')); } });
