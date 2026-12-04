// FIELD OPENER ////////////////////////////////////////////////////
// the inputs json (textarea.json_editor) and lang_text (input.lang_text, modules/inc/constructor_swap_functions.php)
// are shown closed: a preview of the value and an edit icon (none when the field can't be edited)
// the icon opens a splash of its own (not the splash of LABO, that can itself contain a form) with a working copy:
//   reset: back to the value at the opening, valid: writes the copy in the field (the row has to be saved), close: nothing
// lang_text: one row per language (labLangs); same text everywhere => plain text, else {"fr": "...", "en": "..."}
// closed json (data-keys, param "keys" of the input json, labo_json_keys in inc/basis_functions.php): one field per key,
//   a value that is not a JSON object (plain text after a change of type text => json) is put in every key
// json of the generator display: the visual editor of js/generator-display-editor.js in the splash
// called by setEditor (js/script.js) for the content or the row just shown

// ASSIST (modules/inc/assist_functions.php): services given by a plugin, listed by the server in <meta name="labo-assist">
function labAssistHas (service) {
    let meta = document.querySelector('meta[name="labo-assist"]');
    return meta !== null && meta.content.split(' ').indexOf(service) !== -1;
}

// translate: fills the empty inputs of a group (input.lang = language) from a filled one
// source: the input given (last focused) if filled, else the language of the page, else the first filled
// done(message, isError) shows the result; the inputs filled get an input event (listeners of the group)
function labAssistTranslate (inputs, source, done) {
    let byLang = {};
    inputs.forEach((i) => { if (i.lang && !i.readOnly && !i.disabled) { byLang[i.lang] = i; } });
    let filled = Object.keys(byLang).filter(l => byLang[l].value.trim() !== '');
    let from = source && byLang[source.lang] === source && source.value.trim() !== '' ? source.lang
        : (filled.indexOf(labLang) !== -1 ? labLang : filled[0]);
    if (!from) { done(labT('assist.nothing_to_translate'), true); return Promise.resolve(); }
    let to = Object.keys(byLang).filter(l => l !== from && byLang[l].value.trim() === '');
    if (to.length === 0) { done(labT('assist.all_filled'), false); return Promise.resolve(); }

    let f = new FormData();
    f.append('to_do', 'assist');
    f.append('service', 'translate');
    f.append('text', byLang[from].value.trim());
    f.append('from', from);
    f.append('to', to.join(','));
    done(labT('assist.translating'), false);
    return new Promise((resolve) => {
        ajaxPost(labSwapUrl, f, (r) => {
            if (r.substr(0, 3) !== 'ok-') {
                // ko-assist_limit => assist.limit
                done(labT(r.indexOf('ko-assist_') === 0 ? 'assist.' + r.substr(10) : r.substr(3)), true);
                resolve();
                return;
            }
            let texts = {};
            try { texts = JSON.parse(r.substr(3)).texts || {}; } catch (err) { done(labT('assist.failed'), true); resolve(); return; }
            Object.keys(texts).forEach((l) => {
                // a field written by the user meanwhile is kept
                if (byLang[l] && byLang[l].value.trim() === '') {
                    byLang[l].value = texts[l];
                    byLang[l].dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
            done(labT('assist.translated').replace('{lang}', from.toUpperCase()), false);
            resolve();
        }, false, (key) => {
            done(labT(key), true);
            resolve();
        });
    });
}

// translate button of a group of language inputs; inputs() gives the inputs, status(message, isError) shows the result
function labAssistTranslateButton (className, inputs, status) {
    let button = document.createElement('span');
    button.className = className + ' lab_assist_translate';
    button.setAttribute('role', 'button');
    labSetText(button, 'assist.translate', 'data-i18n-title');
    let last = null;
    button.labRemember = (input) => { last = input; };
    button.addEventListener('mousedown', (e) => e.preventDefault()); // the focused input stays the source
    button.addEventListener('click', () => {
        if (button.classList.contains('busy')) { return; }
        button.classList.add('busy');
        let group = inputs();
        let source = last && group.indexOf(last) !== -1 ? last : (group.indexOf(document.activeElement) !== -1 ? document.activeElement : null);
        labAssistTranslate(group, source, status).then(() => button.classList.remove('busy'));
    });
    return button;
}

function labSetupOpeners (container) {
    if (!container) { return; }
    container.querySelectorAll('textarea.json_editor, input.lang_text').forEach((field) => {
        if (field.dataset.opener === 'true' || field.closest('.lab_opener_splash')) { return; }
        field.dataset.opener = 'true';
        field.classList.add('opener_hidden');

        let box = document.createElement('div');
        box.className = 'field_opener';
        let preview = document.createElement('span');
        preview.className = 'field_opener_preview';
        box.appendChild(preview);
        if (!field.disabled) {
            let edit = document.createElement('span');
            edit.className = 'field_opener_edit';
            edit.setAttribute('role', 'button');
            labSetText(edit, 'opener.edit', 'data-i18n-title');
            edit.addEventListener('click', () => labOpenField(field, preview));
            box.appendChild(edit);
        }
        field.after(box);
        labOpenerPreview(field, preview);
    });
}

// object of a lang_text value, or null for a plain text
function labLangTextObject (value) {
    if (typeof value !== 'string' || value.trim().charAt(0) !== '{') { return null; }
    try {
        let o = JSON.parse(value);
        return o !== null && typeof o === 'object' && !Array.isArray(o) ? o : null;
    } catch (err) {
        return null;
    }
}

// text of a lang_text value in the language of the page (then English, then the first one)
function labLangTextShown (value) {
    let o = labLangTextObject(value);
    if (o === null) { return value || ''; }
    return o[labLang] || o.en || Object.values(o).find(v => v) || '';
}

// keys of a closed json (data-keys written by the server), [] for a free json
function labOpenerKeys (field) {
    try {
        let keys = JSON.parse(field.dataset.keys || '[]');
        return Array.isArray(keys) ? keys.map(String) : [];
    } catch (err) {
        return [];
    }
}

// object of a closed json value: '' => {}, a JSON object as it is
// any other value (a plain text left by a change of type text => json, a number...) is converted: its text in every key
function labOpenerKeyedValue (value, keys) {
    if (typeof value !== 'string' || value.trim() === '') { return {}; }
    let text = value;
    try {
        let o = JSON.parse(value);
        if (o !== null && typeof o === 'object' && !Array.isArray(o)) { return o; }
        if (typeof o === 'string') { text = o; }
    } catch (err) {
        // plain text
    }
    let converted = {};
    keys.forEach((k) => { converted[k] = text; });
    return converted;
}

// value of a json field to save (js/script.js): compact JSON; closed json: a plain text converted in every key;
// a free json that is not valid is kept as it is (the row is saved, the field shows it in red)
function labJsonFieldValue (field) {
    let value = field.value || '';
    if (value.trim() === '') { return ''; }
    let keys = labOpenerKeys(field);
    if (keys.length > 0) { return JSON.stringify(labOpenerKeyedValue(value, keys)); }
    try {
        return JSON.stringify(JSON.parse(value));
    } catch (err) {
        return value;
    }
}

function labOpenerPreview (field, preview) {
    let value = field.value || '';
    preview.classList.remove('empty', 'invalid');
    if (field.classList.contains('lang_text')) {
        let o = labLangTextObject(value);
        preview.textContent = labLangTextShown(value);
        if (o !== null) {
            let langs = document.createElement('span');
            langs.className = 'field_opener_langs';
            langs.textContent = Object.keys(o).filter(k => o[k]).join(' ').toUpperCase();
            preview.appendChild(langs);
        }
    } else {
        try {
            preview.textContent = value.trim() === '' ? '' : JSON.stringify(JSON.parse(value));
        } catch (err) {
            preview.textContent = value;
            // closed json: a plain text is converted at the opening, not an error
            if (labOpenerKeys(field).length === 0) { preview.classList.add('invalid'); }
        }
    }
    if (preview.textContent === '') { preview.classList.add('empty'); }
}

function labOpenField (field, preview) {
    let original = field.value || '';
    let label = field.id ? document.querySelector('label[for="' + CSS.escape(field.id) + '"]') : null;

    let splash = document.createElement('div');
    splash.className = 'lab_opener_splash';
    splash.innerHTML = '<div class="lab_opener_bg"></div><div class="lab_opener_box" role="dialog" aria-modal="true">'
        + '<div class="lab_opener_head"><strong></strong><span class="lab_opener_tools">'
        + '<span class="lab_opener_reset" role="button"></span><span class="lab_opener_valid" role="button"></span>'
        + '<span class="lab_opener_close" role="button"></span></span></div>'
        + '<div class="lab_opener_body"></div><p class="lab_opener_status" role="alert"></p></div>';
    splash.querySelector('.lab_opener_head strong').textContent = label ? label.textContent : (field.getAttribute('column') || '');
    labSetText(splash.querySelector('.lab_opener_reset'), 'opener.reset', 'data-i18n-title');
    labSetText(splash.querySelector('.lab_opener_valid'), 'opener.valid', 'data-i18n-title');
    labSetText(splash.querySelector('.lab_opener_close'), 'opener.close', 'data-i18n-title');
    let body = splash.querySelector('.lab_opener_body');
    let status = splash.querySelector('.lab_opener_status');
    let read = null; // returns the new value, or null if it can't be valid

    // translate (assist service of a plugin): lang_text and closed json with languages, fills the empty languages
    let langInputs = () => [...body.querySelectorAll('.lab_opener_lang input[lang]:not([readonly])')];
    let translate = labAssistTranslateButton('lab_opener_translate', langInputs, (message, isError) => {
        status.textContent = message;
        status.classList.toggle('lab_opener_info', !isError);
    });
    translate.hidden = true;
    splash.querySelector('.lab_opener_tools').prepend(translate);
    body.addEventListener('focusin', (e) => { if (e.target.matches('.lab_opener_lang input[lang]')) { translate.labRemember(e.target); } });

    function build (value) {
        body.innerHTML = '';
        status.textContent = '';
        translate.hidden = true;
        if (field.classList.contains('lang_text')) {
            read = buildLangText(value);
            translate.hidden = !labAssistHas('translate') || langInputs().length < 2;
        } else if (labOpenerKeys(field).length > 0) {
            read = buildKeys(value, labOpenerKeys(field));
            translate.hidden = !labAssistHas('translate') || langInputs().length < 2;
        } else if (field.getAttribute('table') === 'generator' && field.getAttribute('column') === 'display' && typeof setupGeneratorDisplayEditors === 'function') {
            read = buildDisplay(value);
        } else {
            read = buildJson(value);
        }
    }

    function buildLangText (value) {
        let o = labLangTextObject(value);
        let inputs = {};
        labLangs.forEach((l) => {
            let line = document.createElement('label');
            line.className = 'lab_opener_lang';
            let code = document.createElement('span');
            code.textContent = l.toUpperCase();
            let input = document.createElement('input');
            input.type = 'text';
            input.lang = l;
            // plain text: the same in every language
            input.value = o === null ? value : (o[l] || '');
            line.append(code, input);
            body.appendChild(line);
            inputs[l] = input;
        });
        return () => {
            let values = {};
            labLangs.forEach((l) => { if (inputs[l].value.trim() !== '') { values[l] = inputs[l].value.trim(); } });
            let texts = Object.values(values);
            if (texts.length === 0) { return ''; }
            if (texts.length === labLangs.length && texts.every(t => t === texts[0])) { return texts[0]; }
            return JSON.stringify(values);
        };
    }

    // one text field per key; the keys of the value that are not in the list are kept as they are
    function buildKeys (value, keys) {
        let o = labOpenerKeyedValue(value, keys);
        let inputs = {};
        keys.forEach((k) => {
            let line = document.createElement('label');
            line.className = 'lab_opener_lang lab_opener_key';
            let code = document.createElement('span');
            code.textContent = k;
            let input = document.createElement('input');
            input.type = 'text';
            if (labLangs.indexOf(k) !== -1) { input.lang = k; }
            let v = o[k];
            if (v !== null && typeof v === 'object') {
                // a list or an object in the value: shown, not editable here
                input.value = JSON.stringify(v);
                input.readOnly = true;
            } else {
                input.value = v === undefined || v === null ? '' : String(v);
                inputs[k] = input;
            }
            line.append(code, input);
            body.appendChild(line);
        });
        return () => {
            let values = Object.assign({}, o);
            Object.keys(inputs).forEach((k) => { values[k] = inputs[k].value.trim(); });
            if (Object.values(values).every(v => v === '')) { return ''; }
            return JSON.stringify(values);
        };
    }

    function buildJson (value) {
        let area = document.createElement('textarea');
        area.className = 'lab_opener_json';
        area.spellcheck = false;
        try { area.value = value.trim() === '' ? '' : JSON.stringify(JSON.parse(value), null, 4); } catch (err) { area.value = value; }
        body.appendChild(area);
        function check () {
            try {
                if (area.value.trim() !== '') { JSON.parse(area.value); }
                status.textContent = '';
                return true;
            } catch (err) {
                status.textContent = labT('opener.invalid_json') + ' ' + err.message;
                return false;
            }
        }
        area.addEventListener('input', check);
        check();
        return () => (check() ? area.value : null);
    }

    function buildDisplay (value) {
        // the visual editor looks for the table_name select of its row: a copy of it, hidden, in the splash
        let form = document.createElement('form');
        form.addEventListener('submit', (e) => e.preventDefault());
        let row = field.closest('row');
        let tableSelect = row ? row.querySelector('select[column="table_name"]') : null;
        if (tableSelect) {
            let copy = tableSelect.cloneNode(true);
            copy.removeAttribute('id');
            copy.value = tableSelect.value;
            copy.hidden = true;
            form.appendChild(copy);
        }
        let area = document.createElement('textarea');
        area.className = 'json_editor';
        area.setAttribute('table', 'generator');
        area.setAttribute('column', 'display');
        area.value = value;
        form.appendChild(area);
        body.appendChild(form);
        setupGeneratorDisplayEditors(form);
        return () => {
            let invalid = form.querySelector('.generator-display-editor[data-invalid="true"]');
            if (invalid) {
                status.textContent = labT('opener.invalid_json');
                return null;
            }
            try {
                return area.value.trim() === '' ? '' : JSON.stringify(JSON.parse(area.value));
            } catch (err) {
                status.textContent = labT('opener.invalid_json') + ' ' + err.message;
                return null;
            }
        };
    }

    function close () {
        document.removeEventListener('keydown', keys, true);
        splash.remove();
    }

    function valid () {
        let value = read();
        if (value === null) { return; }
        if (value !== original) {
            field.value = value;
            labOpenerPreview(field, preview);
            // the row is marked to be saved (input listener of setEditor, js/script.js)
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }
        close();
    }

    function keys (e) {
        if (e.key === 'Escape') { e.preventDefault(); close(); }
        else if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); valid(); }
    }

    splash.querySelector('.lab_opener_close').addEventListener('click', close);
    splash.querySelector('.lab_opener_bg').addEventListener('click', close);
    splash.querySelector('.lab_opener_reset').addEventListener('click', () => build(original));
    splash.querySelector('.lab_opener_valid').addEventListener('click', valid);
    document.addEventListener('keydown', keys, true);

    build(original);
    document.body.appendChild(splash);
    let first = body.querySelector('input, textarea');
    if (first) { first.focus(); }
}
