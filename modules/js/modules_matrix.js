// MODULES MATRIX (module without table file_include = modules_matrix, modules/generator_table_actions/page_modules_matrix.php)
// every change is saved at once (modules/inc/modules_matrix.php); the answer of the server is shown (rights given with
// "view", removed without it); the menu shows the changes at the next loading of LABO
// events: delegated (labOn, js/labo_events.js)

function labMatrixPost (el, data, callback) {
    let m = el.closest('#labo_modules_matrix');
    let f = new FormData();
    f.append('to_do', 'modules_matrix');
    f.append('token', m.dataset.token);
    f.append('generator', el.closest('tr').dataset.generator);
    Object.keys(data).forEach(k => f.append(k, data[k]));
    let status = m.querySelector('.matrix_status');
    ajaxPost(labSwapUrl, f, r => {
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 2) != 'ok') { throwMessage(r.substr(3)); callback(null); return; }
        try { callback(JSON.parse(r.substr(3))); } catch (e) { throwMessage(r); callback(null); return; }
        status.textContent = labT('matrix.saved');
    }, false, () => { throwMessage(labT('matrix.failed')); callback(null); });
}

// pages of a line from the answer: chips in the order of the select (order of the menu), the select without them
function labMatrixShowPages (tr, pages) {
    let cell = tr.querySelector('.matrix_pages');
    let select = cell.querySelector('.matrix_page_add');
    cell.querySelectorAll('.matrix_page').forEach(c => c.remove());
    select.querySelectorAll('option[value]:not([value=""])').forEach(o => {
        let on = pages.indexOf(parseInt(o.value, 10)) !== -1;
        o.hidden = on;
        if (!on) { return; }
        let chip = document.createElement('span');
        chip.className = 'matrix_page';
        chip.dataset.page = o.value;
        chip.textContent = o.textContent;
        let x = document.createElement('button');
        x.type = 'button';
        x.className = 'matrix_page_remove';
        x.title = labT('matrix.page_remove');
        x.textContent = '×';
        chip.appendChild(x);
        cell.insertBefore(chip, select);
    });
    select.value = '';
    tr.classList.toggle('matrix_no_page', pages.length === 0);
}

labOn('change', '#labo_modules_matrix .matrix_page_add', (s) => {
    if (s.value === '') { return; }
    s.disabled = true;
    labMatrixPost(s, { do: 'page', page: s.value, on: '1' }, a => {
        s.disabled = false;
        if (a) { labMatrixShowPages(s.closest('tr'), a.pages); } else { s.value = ''; }
    });
});

labOn('click', '#labo_modules_matrix .matrix_page_remove', (b) => {
    let chip = b.closest('.matrix_page');
    b.disabled = true;
    labMatrixPost(b, { do: 'page', page: chip.dataset.page, on: '0' }, a => {
        if (a) { labMatrixShowPages(b.closest('tr'), a.pages); } else { b.disabled = false; }
    });
});

labOn('change', '#labo_modules_matrix input[data-right]', (c) => {
    let tr = c.closest('tr');
    let wanted = c.checked;
    c.disabled = true;
    labMatrixPost(c, { do: 'right', role: c.dataset.role, right: c.dataset.right, on: wanted ? '1' : '0' }, a => {
        c.disabled = false;
        if (!a) { c.checked = !wanted; return; }
        Object.keys(a.rights).forEach(k => {
            let box = tr.querySelector('input[data-role="' + c.dataset.role + '"][data-right="' + k + '"]');
            if (box) { box.checked = a.rights[k] === 1; }
        });
    });
});

// filter of the lines on the text of the module (title, table, file)
labOn('input', '#labo_modules_matrix .matrix_filter_value', (i) => {
    let text = i.value.trim().toLowerCase();
    i.closest('#labo_modules_matrix').querySelectorAll('tbody tr').forEach(tr => {
        tr.hidden = text !== '' && tr.querySelector('.matrix_module').textContent.toLowerCase().indexOf(text) === -1;
    });
});
