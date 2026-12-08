// SECURITY SAVE (modules/inc/drafts.php): the changes not saved yet are kept in the session of the server
// - written while the user types (a short pause after a change), before a click in the menu, and when the page is
//   hidden or left (sendBeacon): the rows with an active save button, only their changed fields (labInputChanged)
// - leaving the page (reload, close) with rows not saved: the prompt of the browser asks first
// - a content loaded (setEditor, js/script.js) with rows that have a draft: a note on the module offers to restore
//   them (the values go back into the fields, the rows have to be saved) or to delete them; a new row not saved is
//   added again with its values
// a save or a delete of the row removes its draft on the server (save_row.php, delete_row.php)

const LAB_DRAFT_DELAY = 1500;
let labDraftTimer = null;

// rows with changes not saved, on the whole screen (editor and splashes)
function labDraftDirtyRows () {
    return [...document.querySelectorAll('row')].filter(r => r.querySelector('save:not([not]):not([all])[index][row]'));
}

// key of a row: the index and row of its save button (what save_row.php gets)
function labDraftKey (rowElement) {
    let s = rowElement.querySelector('save[index][row]');
    return s ? { index: s.getAttribute('index'), row: s.getAttribute('row') } : null;
}

function labDraftFieldKey (i) {
    return i.getAttribute('column') || i.getAttribute('name') || null;
}

// value of a field as kept in the draft: text, or a list (multiple select, checkboxes); undefined: not kept
function labDraftValue (i) {
    if (i.tagName == 'CHECKBOXES') {
        return [...i.querySelectorAll('input[type="checkbox"]:checked')].map(c => c.value);
    }
    if (i.tagName == 'SELECT' && i.multiple) { return [...i.selectedOptions].map(o => o.value); }
    if (i.classList && i.classList.contains('text_editor')) {
        let q = window['quill_editor_' + i.id];
        return q ? q.root.innerHTML : undefined;
    }
    if (i.tagName == 'CHECKBOXES_IN_TABLE' || i.type == 'file') { return undefined; }
    if (i.type == 'radio') { return i.checked ? i.value : undefined; }
    return i.value;
}

function labDraftCollect () {
    let drafts = [];
    labDraftDirtyRows().forEach(r => {
        let key = labDraftKey(r);
        if (key == null) { return; }
        let fields = {};
        let inputs = getAllInputs(r.id.substr(4), r) || [];
        inputs.forEach(i => {
            let isNew = key.row.indexOf('new_row') != -1;
            if (!isNew && !labInputChanged(i, r)) { return; }
            // a radio: the checked one of its group
            if (i.type == 'radio' && !i.checked) { return; }
            let k = labDraftFieldKey(i);
            let v = labDraftValue(i);
            if (k != null && v !== undefined) { fields[k] = v; }
        });
        if (Object.keys(fields).length > 0) { drafts.push({ index: key.index, row: key.row, fields: fields }); }
    });
    return drafts;
}

function labDraftForm (op) {
    let f = new FormData();
    f.append('to_do', 'drafts');
    f.append('op', op);
    return f;
}

// now: the drafts sent at once (menu, page hidden); beacon: when the page goes away
function labDraftSync (now = false, beacon = false) {
    clearTimeout(labDraftTimer);
    labDraftTimer = null;
    let drafts = labDraftCollect();
    if (drafts.length == 0) { return; }
    let f = labDraftForm('put');
    f.append('drafts', JSON.stringify(drafts));
    if (beacon && navigator.sendBeacon) { navigator.sendBeacon(labSwapUrl, f); return; }
    ajaxPost(labSwapUrl, f, function (r) {
        if (r.substr(0, 3) != 'ok-' && r != 'ko-not_logged') { console.log('security save:', r); }
    }, false, function () {});
}

function labDraftLater () {
    clearTimeout(labDraftTimer);
    labDraftTimer = setTimeout(() => labDraftSync(true), LAB_DRAFT_DELAY);
}

['input', 'change'].forEach(type => document.addEventListener(type, (e) => {
    if (e.target && e.target.closest && e.target.closest('row')) { labDraftLater(); }
}, true));
// a click in the menu loads another page: the drafts first
document.addEventListener('pointerdown', (e) => {
    if (labDraftTimer !== null && e.target.closest && e.target.closest('menu, #bar_modules')) { labDraftSync(true); }
}, true);
document.addEventListener('visibilitychange', () => { if (document.visibilityState == 'hidden') { labDraftSync(true, true); } });
window.addEventListener('pagehide', () => { labDraftSync(true, true); });
// leaving with rows not saved: the drafts, and the prompt of the browser
window.addEventListener('beforeunload', (e) => {
    if (labDraftDirtyRows().length == 0) { return; }
    labDraftSync(true, true);
    e.preventDefault();
    e.returnValue = '';
});

// modules of a content and where their note goes
function labDraftModules (scope) {
    if (scope.tagName == 'MODULE') { return [scope]; }
    let modules = [...scope.querySelectorAll('module[index]:not([unloaded])')];
    if (modules.length > 0) { return modules; }
    // one module in the editor (single_generator_per_page): no <module>
    let w = scope.querySelector('wrapper');
    return w && typeof generator !== 'undefined' && generator ? [w] : [];
}

function labDraftOffer (scope) {
    let modules = labDraftModules(scope).filter(m => !m.querySelector(':scope > .lab_draft'));
    if (modules.length == 0) { return; }
    let indexes = new Set();
    modules.forEach(m => m.querySelectorAll('save[index][row]').forEach(s => indexes.add(s.getAttribute('index'))));
    modules.forEach(m => m.querySelectorAll('add[index]').forEach(a => indexes.add(a.getAttribute('index'))));
    if (indexes.size == 0) { return; }
    let f = labDraftForm('list');
    f.append('indexes', [...indexes].join(','));
    ajaxPost(labSwapUrl, f, function (r) {
        if (r.substr(0, 3) != 'ok-') { return; }
        let all = {};
        try { all = JSON.parse(r.substr(3)); } catch (e) { return; }
        modules.forEach(m => labDraftNote(m, all));
    }, false, function () {});
}

// drafts of a module that can be restored there: its rows shown, and its new rows if it can add one
function labDraftFor (m, all) {
    let found = [];
    let addButton = m.querySelector('add[function="addRow"][index]');
    Object.keys(all).forEach(index => {
        Object.keys(all[index]).forEach(row => {
            let d = all[index][row];
            if (row.indexOf('new_row') != -1) {
                if (addButton && addButton.getAttribute('index') == index) { found.push({ index, row, d, isNew: true }); }
            } else {
                let s = m.querySelector('save[index="' + CSS.escape(index) + '"][row="' + CSS.escape(row) + '"]');
                if (s && s.closest('row')) { found.push({ index, row, d, isNew: false, rowElement: s.closest('row') }); }
            }
        });
    });
    return found;
}

function labDraftNote (m, all) {
    let found = labDraftFor(m, all);
    if (found.length == 0 || m.querySelector(':scope > .lab_draft')) { return; }
    let time = new Date(Math.max(...found.map(x => x.d.time)) * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    let n = document.createElement('div');
    n.className = 'lab_draft';
    n.setAttribute('role', 'status');
    n.innerHTML = '<span></span><button type="button" data-draft="restore"></button><button type="button" data-draft="delete"></button>';
    n.querySelector('span').textContent = labT('draft.found').replace('{n}', found.length).replace('{time}', time);
    labSetText(n.querySelector('[data-draft="restore"]'), 'draft.restore');
    labSetText(n.querySelector('[data-draft="delete"]'), 'draft.delete');
    n.addEventListener('click', (e) => {
        let b = e.target.closest('button');
        if (!b) { return; }
        n.remove();
        if (b.dataset.draft == 'restore') { labDraftRestore(m, found); } else { labDraftDelete(found); }
    });
    m.prepend(n);
}

function labDraftDelete (found) {
    let f = labDraftForm('delete');
    f.append('keys', JSON.stringify(found.map(x => ({ index: x.index, row: x.row }))));
    ajaxPost(labSwapUrl, f, function () {}, false, function () {});
}

// the values of a draft into the fields of a row; the row is marked to be saved by the events of the fields
function labDraftApply (rowElement, fields) {
    Object.keys(fields).forEach(k => {
        let v = fields[k];
        let els = [...rowElement.querySelectorAll('[column="' + CSS.escape(k) + '"], [name="' + CSS.escape(k) + '"]')]
            .filter(el => !el.closest('.generator-display-editor'));
        if (els.length == 0) { return; }
        let el = els[0];
        if (el.type == 'radio') {
            let r = els.find(x => x.type == 'radio' && x.value == v);
            if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
            return;
        }
        if (el.tagName == 'CHECKBOXES') {
            el.querySelectorAll('input[type="checkbox"]').forEach(c => { c.checked = Array.isArray(v) && v.includes(c.value); });
            let first = el.querySelector('input[type="checkbox"]');
            if (first) { first.dispatchEvent(new Event('change', { bubbles: true })); }
            return;
        }
        if (el.tagName == 'SELECT' && el.multiple && Array.isArray(v)) {
            [...el.options].forEach(o => { o.selected = v.includes(o.value); });
        } else if (el.classList.contains('text_editor')) {
            let q = window['quill_editor_' + el.id];
            if (q) { q.root.innerHTML = v; }
            el.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        } else {
            el.value = v;
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
        // closed field (json, texts per language): its preview (js/field_opener.js)
        let preview = el.parentElement ? el.parentElement.querySelector('.field_opener_preview') : null;
        if (preview && typeof labOpenerPreview === 'function') { labOpenerPreview(el, preview); }
    });
}

function labDraftRestore (m, found) {
    found.filter(x => !x.isNew).forEach(x => labDraftApply(x.rowElement, x.d.fields));
    // a new row: added again (one at a time: the add button waits for the first one to be saved)
    let fresh = found.find(x => x.isNew);
    if (fresh) {
        let addButton = m.querySelector('add[function="addRow"][index]:not([not])');
        if (addButton) {
            let before = new Set([...m.querySelectorAll('row')].map(r => r.id));
            addRow(addButton);
            let tries = 0;
            let wait = setInterval(() => {
                let added = [...m.querySelectorAll('row')].find(r => !before.has(r.id) && r.id.indexOf('new_row') != -1);
                if (added || ++tries > 30) {
                    clearInterval(wait);
                    if (added) {
                        labDraftApply(added, fresh.d.fields);
                        // the draft of the old new row: replaced by the one of this row (written while typing)
                        labDraftDelete([fresh]);
                        labDraftSync(true);
                    }
                }
            }, 100);
        }
    }
}
