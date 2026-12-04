// MAINTENANCE (module without table file_include = maintenance, modules/generator_table_actions/page_maintenance.php)
// a button runs a task on the server (modules/inc/maintenance.php), its lines are shown under it
// events: delegated (labOn, js/labo_events.js)

labOn('click', '#labo_maintenance .maintenance_run', (b) => {
    let m = b.closest('#labo_maintenance');
    let task = b.closest('.maintenance_task');
    let dryRun = b.dataset.dryRun === '1';
    let label = task.querySelector('h3 span').textContent;
    if (!dryRun && task.querySelector('[data-dry-run="1"]') && !window.confirm(labT('maintenance.confirm') + '\n' + label)) { return; }
    let out = task.querySelector('.maintenance_output');
    let f = new FormData();
    f.append('to_do', 'maintenance');
    f.append('token', m.dataset.token);
    f.append('task', task.dataset.task);
    f.append('dry_run', dryRun ? '1' : '0');
    let input = task.querySelector('.maintenance_value');
    if (input) { f.append('input', input.value.trim()); }
    task.querySelectorAll('button').forEach(x => x.disabled = true);
    out.hidden = false;
    out.classList.remove('maintenance_ok', 'maintenance_ko');
    out.textContent = '…';
    let done = () => task.querySelectorAll('button').forEach(x => x.disabled = false);
    ajaxPost(labSwapUrl, f, r => {
        done();
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 2) != 'ok') { out.textContent = r.substr(3); out.classList.add('maintenance_ko'); return; }
        let result;
        try { result = JSON.parse(r.substr(3)); } catch (e) { out.textContent = r; out.classList.add('maintenance_ko'); return; }
        // text only (names of the db in the lines)
        out.textContent = (dryRun ? '[' + labT('maintenance.dry_run') + ']\n' : '') + result.lines.join('\n');
        out.classList.add(result.ok ? 'maintenance_ok' : 'maintenance_ko');
    }, false, () => { done(); out.textContent = labT('maintenance.failed'); out.classList.add('maintenance_ko'); });
});
