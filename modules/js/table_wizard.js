// TABLE WIZARD (module without table file_include = table_wizard, modules/generator_table_actions/page_table_wizard.php)
// 1 table name, 2 columns (name, label per language, kind of field, required, options / link), 3 module (title, form, rights,
// page and roles or menu of a role), 4 check (plan of the server: SQL, display, errors) and create
// the server checks everything again (modules/inc/table_wizard.php): the checks here only help the user
// events: delegated (js/labo_events.js); labTableWizardSetup is called by the page when it is shown

const labWizardSel = '#labo_table_wizard';

function labWizard () {
    return document.querySelector(labWizardSel);
}

function labWizardContext (w) {
    if (!w.labContext) {
        try { w.labContext = JSON.parse(w.querySelector('.wizard_context').textContent); } catch (e) { w.labContext = { tables: {}, types: [], base_columns: [] }; }
    }
    return w.labContext;
}

function labTableWizardSetup () {
    let w = labWizard();
    if (w == null || w.dataset.ready) { return; }
    w.dataset.ready = '1';
    labWizardAddColumn(w);
    labWizardShowStep(w, 1);
    labWizardPageChoice(w);
}

// value of a group of inputs per language: '' / plain text (the same everywhere) / {"fr": ..., "en": ...}
function labWizardLangValue (group) {
    let values = {};
    group.querySelectorAll('input[lang]').forEach(i => { if (i.value.trim() !== '') { values[i.lang] = i.value.trim(); } });
    let texts = Object.values(values);
    if (texts.length === 0) { return ''; }
    if (texts.length === group.querySelectorAll('input[lang]').length && texts.every(t => t === texts[0])) { return texts[0]; }
    return values;
}

function labWizardLangInputs (className) {
    let box = document.createElement('span');
    box.className = 'wizard_langs ' + className;
    (typeof labLangs !== 'undefined' ? labLangs : ['en']).forEach(lang => {
        let i = document.createElement('input');
        i.type = 'text';
        i.lang = lang;
        i.placeholder = lang.toUpperCase();
        i.title = lang.toUpperCase();
        i.maxLength = 255;
        box.appendChild(i);
    });
    return box;
}

// name of a column from its label: lower case, no accents, _ between the words
function labWizardSlug (text) {
    let s = String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    if (s !== '' && !/^[a-z]/.test(s)) { s = 'c_' + s; }
    return s.slice(0, 63);
}

function labWizardNameOk (name) {
    return /^[a-z][a-z0-9_]{0,62}$/.test(name);
}

// ENCRYPTION: a column whose name ends with _enc is encrypted (readme: "Encryption")
function labWizardEncName (name, on) {
    let base = name.replace(/_enc$/, '');
    return on && base !== '' ? base.slice(0, 59) + '_enc' : base;
}

// the checkbox follows the name, kinds that can't be encrypted (yes / no, link) uncheck it; warning without key
function labWizardEncSync (row) {
    let w = labWizard();
    let ctx = labWizardContext(w);
    let enc = row.querySelector('.wizard_c_enc');
    let name = row.querySelector('.wizard_c_name');
    let allowed = ctx.enc_types.includes(row.querySelector('.wizard_c_type').value);
    enc.disabled = !allowed;
    if (!allowed && /_enc$/.test(name.value)) { name.value = labWizardEncName(name.value, false); }
    enc.checked = allowed && /_enc$/.test(name.value);
    let warning = w.querySelector('.wizard_enc_warning');
    if (warning) { warning.hidden = ctx.enc_key || !w.querySelector('.wizard_c_enc:checked'); }
}

// STEPS ////////////////////////////////////////////////////////////////

function labWizardShowStep (w, n) {
    w.dataset.step = n;
    w.querySelectorAll('.wizard_step').forEach(s => { s.hidden = s.dataset.step != n; });
    w.querySelectorAll('.wizard_steps li').forEach(li => {
        li.classList.toggle('active', li.dataset.step == n);
        li.classList.toggle('done', li.dataset.step < n);
    });
    w.querySelector('.wizard_prev').hidden = n == 1;
    w.querySelector('.wizard_next').hidden = n == 4;
    if (n == 4) { labWizardPreview(w); }
}

// checks of a step before the next one (message in the step, null if ok)
function labWizardStepError (w, n) {
    let ctx = labWizardContext(w);
    if (n == 1) {
        let name = w.querySelector('.wizard_table').value.trim();
        if (!labWizardNameOk(name)) { return labT('wizard.error.table_name').replace('{table}', name); }
        if (Object.keys(ctx.tables).some(t => t.toLowerCase() === name)) { return labT('wizard.error.table_exists').replace('{table}', name); }
    }
    if (n == 2) {
        let rows = [...w.querySelectorAll('.wizard_column')];
        if (rows.length === 0) { return labT('wizard.error.no_column'); }
        let names = [];
        for (let [i, r] of rows.entries()) {
            let name = r.querySelector('.wizard_c_name').value.trim();
            if (!labWizardNameOk(name) || ctx.base_columns.map(c => c.toLowerCase()).includes(name)) { return labT('wizard.error.column_name').replace('{n}', i + 1).replace('{column}', name); }
            if (names.includes(name)) { return labT('wizard.error.column_twice').replace('{column}', name); }
            if (/_enc$/.test(name) && !ctx.enc_types.includes(r.querySelector('.wizard_c_type').value)) { return labT('wizard.error.enc_type').replace('{column}', name); }
            names.push(name);
        }
    }
    return null;
}

function labWizardStep (w, offset) {
    let n = parseInt(w.dataset.step || '1', 10);
    if (offset > 0) {
        let error = labWizardStepError(w, n);
        let status = w.querySelector('.wizard_step[data-step="' + n + '"] .wizard_status');
        if (status) { status.textContent = error || ''; }
        if (error) { return; }
        // default title of the module: the name of the table
        if (n == 1) {
            let title = w.querySelector('.wizard_module_title input');
            if (title && [...w.querySelectorAll('.wizard_module_title input')].every(i => i.value === '')) {
                w.querySelectorAll('.wizard_module_title input').forEach(i => { i.placeholder = w.querySelector('.wizard_table').value.trim() + ' (' + i.lang.toUpperCase() + ')'; });
            }
        }
    }
    labWizardShowStep(w, Math.min(4, Math.max(1, n + offset)));
}

// COLUMNS //////////////////////////////////////////////////////////////

function labWizardAddColumn (w) {
    let ctx = labWizardContext(w);
    let row = document.createElement('div');
    row.className = 'wizard_column';
    row.innerHTML = '<span class="wizard_c_n"></span>'
        + '<label class="wizard_c_field"><span data-i18n="wizard.columns.label"></span></label>'
        + '<label class="wizard_c_field"><span data-i18n="wizard.columns.name"></span><input type="text" class="wizard_c_name" maxlength="63" autocomplete="off" spellcheck="false" data-auto="1"></label>'
        + '<label class="wizard_c_field"><span data-i18n="wizard.columns.type"></span><select class="wizard_c_type"></select></label>'
        + '<label class="wizard_check"><input type="checkbox" class="wizard_c_required"> <span data-i18n="wizard.columns.required"></span></label>'
        + '<label class="wizard_check" data-i18n-title="wizard.columns.encrypted_help"><input type="checkbox" class="wizard_c_enc"> <span data-i18n="wizard.columns.encrypted"></span></label>'
        + '<span class="wizard_c_tools"><button type="button" class="wizard_c_up">↑</button><button type="button" class="wizard_c_down">↓</button><button type="button" class="wizard_c_remove">✕</button></span>'
        + '<label class="wizard_c_extra wizard_c_options_box" hidden><span data-i18n="wizard.columns.options"></span><textarea class="wizard_c_options" rows="4"></textarea></label>'
        + '<span class="wizard_c_extra wizard_c_link" hidden><label><span data-i18n="wizard.columns.link_table"></span><select class="wizard_c_link_table"></select></label>'
        + '<label><span data-i18n="wizard.columns.link_text"></span><select class="wizard_c_link_text"></select></label></span>';
    row.querySelector('.wizard_c_field').appendChild(labWizardLangInputs('wizard_c_label'));
    row.querySelectorAll('[data-i18n]').forEach(el => labSetText(el, el.dataset.i18n));
    row.querySelectorAll('[data-i18n-title]').forEach(el => labSetText(el, el.dataset.i18nTitle, 'data-i18n-title'));
    row.querySelector('.wizard_c_options').placeholder = labT('wizard.columns.options_placeholder');
    let type = row.querySelector('.wizard_c_type');
    ctx.types.forEach(t => {
        let o = document.createElement('option');
        o.value = t;
        labSetText(o, 'wizard.type.' + t);
        type.appendChild(o);
    });
    // tables that can be linked: with an id
    let linkTable = row.querySelector('.wizard_c_link_table');
    Object.keys(ctx.tables).filter(t => t !== ctx.model_table && ctx.tables[t].includes('id')).forEach(t => {
        let o = document.createElement('option');
        o.value = t;
        o.textContent = t;
        linkTable.appendChild(o);
    });
    w.querySelector('.wizard_columns').appendChild(row);
    labWizardNumber(w);
    return row;
}

function labWizardNumber (w) {
    let rows = [...w.querySelectorAll('.wizard_column')];
    rows.forEach((r, i) => {
        r.querySelector('.wizard_c_n').textContent = i + 1;
        r.querySelector('.wizard_c_up').disabled = i === 0;
        r.querySelector('.wizard_c_down').disabled = i === rows.length - 1;
    });
}

// options of a choice list, link to a table: shown only for these kinds
function labWizardTypeChange (row) {
    let type = row.querySelector('.wizard_c_type').value;
    row.querySelector('.wizard_c_options_box').hidden = type !== 'select';
    row.querySelector('.wizard_c_link').hidden = type !== 'link';
    if (type === 'link') { labWizardLinkTable(row); }
    labWizardEncSync(row);
}

// columns of the linked table for the text of the choices (not the base columns), the first one chosen
function labWizardLinkTable (row) {
    let w = labWizard();
    let ctx = labWizardContext(w);
    let columns = ctx.tables[row.querySelector('.wizard_c_link_table').value] || [];
    let text = row.querySelector('.wizard_c_link_text');
    text.innerHTML = '';
    let shown = columns.filter(c => !ctx.base_columns.includes(c));
    (shown.length > 0 ? shown : columns).forEach(c => {
        let o = document.createElement('option');
        o.value = c;
        o.textContent = c;
        text.appendChild(o);
    });
}

// MODULE ///////////////////////////////////////////////////////////////

function labWizardPageChoice (w) {
    let page = w.querySelector('.wizard_module_page');
    let box = w.querySelector('.wizard_new_page');
    if (page && box) { box.hidden = page.value !== 'new'; }
}

// description sent to the server
function labWizardRequest (w) {
    let request = {
        table: w.querySelector('.wizard_table').value.trim(),
        columns: [...w.querySelectorAll('.wizard_column')].map(r => ({
            name: r.querySelector('.wizard_c_name').value.trim(),
            label: labWizardLangValue(r.querySelector('.wizard_c_label')),
            type: r.querySelector('.wizard_c_type').value,
            required: r.querySelector('.wizard_c_required').checked,
            options: r.querySelector('.wizard_c_options').value,
            link_table: r.querySelector('.wizard_c_link_table').value,
            link_text: r.querySelector('.wizard_c_link_text').value
        })),
        module: { create: w.querySelector('.wizard_module_create').checked }
    };
    if (request.module.create) {
        let m = request.module;
        m.title = labWizardLangValue(w.querySelector('.wizard_module_title'));
        m.form = w.querySelector('.wizard_module_form').value;
        m.can_edit = w.querySelector('.wizard_module_edit').checked;
        m.can_add = w.querySelector('.wizard_module_add').checked;
        m.can_filter = w.querySelector('.wizard_module_filter').checked;
        m.can_delete = parseInt(w.querySelector('.wizard_module_delete').value, 10);
        let page = w.querySelector('.wizard_module_page');
        if (page) {
            m.page = page.value;
            m.page_title = labWizardLangValue(w.querySelector('.wizard_page_title'));
            m.roles = [...w.querySelectorAll('.wizard_module_role:checked')].map(c => c.value);
        } else {
            m.user_type = w.querySelector('.wizard_module_user_type').value;
            m.section = w.querySelector('.wizard_module_section').value;
        }
    }
    return request;
}

// CHECK AND CREATE /////////////////////////////////////////////////////

function labWizardPost (w, what, callback) {
    let f = new FormData();
    f.append('to_do', 'table_wizard');
    f.append('do', what);
    f.append('token', w.dataset.token);
    f.append('wizard', JSON.stringify(labWizardRequest(w)));
    ajaxPost(labSwapUrl, f, r => {
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 2) != 'ok') { throwMessage(r.substr(3)); callback(null); return; }
        try { callback(JSON.parse(r.substr(3))); } catch (e) { throwMessage(r); callback(null); }
    }, false, () => callback(null));
}

function labWizardShowPlan (w, plan) {
    let errors = w.querySelector('.wizard_errors');
    errors.innerHTML = '';
    plan.errors.forEach(e => {
        let p = document.createElement('p');
        p.textContent = e;
        errors.appendChild(p);
    });
    w.querySelector('.wizard_sql').textContent = plan.sql;
    w.querySelector('.wizard_display').textContent = JSON.stringify(plan.display, null, 2);
    // summary: the columns and what they become
    let summary = w.querySelector('.wizard_summary');
    summary.innerHTML = '';
    let request = labWizardRequest(w);
    let h = document.createElement('h3');
    h.textContent = labT('wizard.check.table') + ' ' + request.table;
    let list = document.createElement('ul');
    request.columns.forEach(c => {
        let li = document.createElement('li');
        let label = typeof c.label === 'object' ? (typeof labPickLang === 'function' ? labPickLang(c.label) : Object.values(c.label)[0]) : c.label;
        li.textContent = c.name + (label ? ' « ' + label + ' »' : '') + ' : ' + labT('wizard.type.' + c.type)
            + (c.required ? ', ' + labT('wizard.columns.required').toLowerCase() : '')
            + (/_enc$/.test(c.name) ? ', ' + labT('wizard.columns.encrypted').toLowerCase() : '')
            + (c.type === 'link' ? ' → ' + c.link_table + ' (' + c.link_text + ')' : '');
        list.appendChild(li);
    });
    let module = document.createElement('p');
    module.textContent = plan.module ? labT('wizard.check.with_module') : labT('wizard.check.without_module');
    summary.append(h, list, module);
    w.querySelector('.wizard_create').disabled = plan.errors.length > 0 || w.dataset.created === '1';
}

function labWizardPreview (w) {
    w.querySelector('.wizard_result').textContent = '';
    w.querySelector('.wizard_create').disabled = true;
    labWizardPost(w, 'preview', plan => { if (plan) { labWizardShowPlan(w, plan); } });
}

function labWizardCreate (w) {
    let button = w.querySelector('.wizard_create');
    if (button.disabled) { return; }
    button.disabled = true;
    labWizardPost(w, 'create', plan => {
        if (!plan) { button.disabled = false; return; }
        labWizardShowPlan(w, plan);
        if (!plan.created) { return; }
        w.dataset.created = '1';
        button.disabled = true;
        let result = w.querySelector('.wizard_result');
        result.innerHTML = '';
        let p = document.createElement('p');
        p.textContent = labT(plan.created.generator_id ? 'wizard.done_module' : 'wizard.done_table').replace('{table}', plan.created.table);
        result.appendChild(p);
        if (plan.created.generator_id) {
            // the menu and the rights of the session change: the page is loaded again
            let reload = document.createElement('button');
            reload.type = 'button';
            reload.className = 'wizard_reload';
            labSetText(reload, 'wizard.reload');
            result.appendChild(reload);
        }
    });
}

// EVENTS ///////////////////////////////////////////////////////////////

labOn('click', labWizardSel + ' .wizard_next', () => labWizardStep(labWizard(), 1));
labOn('click', labWizardSel + ' .wizard_prev', () => labWizardStep(labWizard(), -1));
// the done steps can be opened again by their title
labOn('click', labWizardSel + ' .wizard_steps li.done', (li) => labWizardShowStep(labWizard(), parseInt(li.dataset.step, 10)));
labOn('click', labWizardSel + ' .wizard_add_column', () => {
    let row = labWizardAddColumn(labWizard());
    row.querySelector('.wizard_c_label input').focus();
});
labOn('click', labWizardSel + ' .wizard_c_remove', (el) => {
    el.closest('.wizard_column').remove();
    let w = labWizard();
    labWizardNumber(w);
    let warning = w.querySelector('.wizard_enc_warning');
    if (warning) { warning.hidden = labWizardContext(w).enc_key || !w.querySelector('.wizard_c_enc:checked'); }
});
labOn('click', labWizardSel + ' .wizard_c_up', (el) => {
    let row = el.closest('.wizard_column');
    if (row.previousElementSibling) { row.parentElement.insertBefore(row, row.previousElementSibling); labWizardNumber(labWizard()); }
});
labOn('click', labWizardSel + ' .wizard_c_down', (el) => {
    let row = el.closest('.wizard_column');
    if (row.nextElementSibling) { row.parentElement.insertBefore(row.nextElementSibling, row); labWizardNumber(labWizard()); }
});
labOn('change', labWizardSel + ' .wizard_c_type', (el) => labWizardTypeChange(el.closest('.wizard_column')));
labOn('change', labWizardSel + ' .wizard_c_link_table', (el) => labWizardLinkTable(el.closest('.wizard_column')));
// the name follows the label until the user writes it
labOn('input', labWizardSel + ' .wizard_c_label input', (el) => {
    let row = el.closest('.wizard_column');
    let name = row.querySelector('.wizard_c_name');
    if (name.dataset.auto !== '1') { return; }
    let first = [...row.querySelectorAll('.wizard_c_label input')].find(i => i.value.trim() !== '');
    name.value = first ? labWizardEncName(labWizardSlug(first.value), row.querySelector('.wizard_c_enc').checked) : '';
});
labOn('input', labWizardSel + ' .wizard_c_name', (el) => {
    el.dataset.auto = el.value === '' ? '1' : '0';
    el.classList.toggle('invalid', el.value !== '' && !labWizardNameOk(el.value));
    labWizardEncSync(el.closest('.wizard_column'));
});
labOn('change', labWizardSel + ' .wizard_c_enc', (el) => {
    let row = el.closest('.wizard_column');
    let name = row.querySelector('.wizard_c_name');
    name.value = labWizardEncName(name.value, el.checked);
    name.classList.toggle('invalid', name.value !== '' && !labWizardNameOk(name.value));
    labWizardEncSync(row);
});
labOn('input', labWizardSel + ' .wizard_table', (el) => {
    el.classList.toggle('invalid', el.value !== '' && !labWizardNameOk(el.value.trim()));
    el.closest('.wizard_step').querySelector('.wizard_status').textContent = '';
});
labOn('change', labWizardSel + ' .wizard_module_create', (el) => { labWizard().querySelector('.wizard_module').hidden = !el.checked; });
labOn('change', labWizardSel + ' .wizard_module_page', () => labWizardPageChoice(labWizard()));
labOn('click', labWizardSel + ' .wizard_create', () => labWizardCreate(labWizard()));
labOn('click', labWizardSel + ' .wizard_reload', () => updatePage());
