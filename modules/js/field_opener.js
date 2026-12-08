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
    // mousedown / click: delegated events (below)
    button.labTranslate = () => {
        if (button.classList.contains('busy')) { return; }
        button.classList.add('busy');
        let group = inputs();
        let source = last && group.indexOf(last) !== -1 ? last : (group.indexOf(document.activeElement) !== -1 ? document.activeElement : null);
        labAssistTranslate(group, source, status).then(() => button.classList.remove('busy'));
    };
    return button;
}
labOn('mousedown', '.lab_assist_translate', (button, e) => e.preventDefault()); // the focused input stays the source
labOn('click', '.lab_assist_translate', (button) => { if (button.labTranslate) { button.labTranslate(); } });
// chips of the prompt splash of an input ai (labAiPromptSplash): insert {column} at the cursor of the prompt
labOn('mousedown', '.lab_ai_chip', (chip, e) => e.preventDefault()); // the prompt keeps the focus and the cursor
labOn('click', '.lab_ai_chip', (chip) => {
    let area = chip.closest('.lab_opener_splash').querySelector('.lab_ai_prompt');
    area.setRangeText('{' + chip.dataset.column + '}', area.selectionStart, area.selectionEnd, 'end');
    area.focus();
});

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
            // click: delegated event (below)
            box.appendChild(edit);
        }
        // width of the display ("width" of the input, a style of the hidden field)
        if (field.style.width) { box.style.width = field.style.width; }
        field.after(box);
        labOpenerPreview(field, preview);
    });
}

// object of a lang_text value, or null for a plain text
// edit icon of an opener: the field is just before its box (delegated click, js/labo_events.js)
labOn('click', '.field_opener_edit', (el) => {
    let box = el.closest('.field_opener');
    let field = box ? box.previousElementSibling : null;
    if (field && field.dataset.opener === 'true') { labOpenField(field, box.querySelector('.field_opener_preview')); }
});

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
    // field of an encrypted column: no translation (the text would be sent to the AI provider)
    let encrypted = labEncColumn(field.getAttribute('column') || field.getAttribute('name') || '');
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
            translate.hidden = encrypted || !labAssistHas('translate') || langInputs().length < 2;
        } else if (labOpenerKeys(field).length > 0) {
            read = buildKeys(value, labOpenerKeys(field));
            translate.hidden = encrypted || !labAssistHas('translate') || langInputs().length < 2;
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
        // the page under the splash stays usable: its module may have been loaded again, the field is gone; the
        // work is kept in the splash (copy it, close, open the field again)
        if (!field.isConnected) {
            let st = splash.querySelector('.lab_opener_status');
            if (st) { st.textContent = labT('opener.field_gone'); st.classList.add('error'); }
            return;
        }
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

// INPUT AI ////////////////////////////////////////////////////////
// fields with data-ai (input ai, labo_ai_input_format in modules/inc/constructor_swap_functions.php): a button
// "generate with AI" (assist service generate of a plugin); the answer replaces the value, the row has to be saved
// prompt: of the display (plain or per language) and/or written by the user in a splash; {column} = value of the row

function labSetupAiInputs (container) {
    if (!container || !labAssistHas('generate')) { return; }
    container.querySelectorAll('[data-ai]').forEach((field) => {
        if (field.dataset.aiReady === 'true' || field.disabled) { return; }
        let config = null;
        try { config = JSON.parse(field.dataset.ai); } catch (err) { return; }
        field.dataset.aiReady = 'true';
        let box = document.createElement('span');
        box.className = 'ai_field ai_field_' + config.format;
        field.before(box);
        box.appendChild(field);
        let button = document.createElement('span');
        button.className = 'ai_generate';
        button.setAttribute('role', 'button');
        labSetText(button, config.edit ? 'ai.generate_edit' : 'ai.generate', 'data-i18n-title');
        // click: delegated event (below)
        box.appendChild(button);
    });
}

// button "generate with AI": the field is in the same box (delegated click, js/labo_events.js)
labOn('click', '.ai_field > .ai_generate', (button) => {
    let field = button.parentElement.querySelector('[data-ai]');
    if (!field || field.disabled || button.classList.contains('busy')) { return; }
    let config = null;
    try { config = JSON.parse(field.dataset.ai); } catch (err) { return; }
    if (config.edit) {
        labAiPromptSplash(field, config, button);
    } else {
        if (field.value.trim() !== '' && !confirm(labT('ai.replace'))) { return; }
        labAiGenerate(field, config, labAiTemplate(config), button, (message) => { alert(message); });
    }
});

// prompt of the display in the language of the page
function labAiTemplate (config) {
    if (config.prompt !== null && typeof config.prompt === 'object') { return labPickLang(config.prompt) || ''; }
    return config.prompt || '';
}

// fields of the row that can be used in a prompt: column => element
// encrypted column (name ending with _enc, inc/crypto_functions.php): its text is never sent to the AI provider
function labEncColumn (column) {
    return typeof column === 'string' && /_enc$/i.test(column.split('.').pop());
}

function labAiRowFields (field) {
    let row = field.closest('row') || field.closest('form') || document;
    let fields = {};
    row.querySelectorAll('[column]').forEach((el) => {
        let c = el.getAttribute('column');
        if (c && el !== field && !(c in fields) && !labEncColumn(c) && !el.closest('.lab_opener_splash')) { fields[c] = el; }
    });
    return fields;
}

// text of a field for a prompt: the text of the option chosen (not its id), the text of a translated value...
function labAiFieldText (el) {
    if (el.tagName === 'SELECT') {
        return [...el.selectedOptions].map(o => o.textContent.trim()).filter(Boolean).join(', ');
    }
    if (el.type === 'checkbox') { return el.checked ? 'yes' : 'no'; }
    if (el.type === 'radio') {
        // text of the radio checked in its group (same name)
        let checked = document.querySelector('input[type="radio"][name="' + CSS.escape(el.name) + '"]:checked');
        if (!checked) { return ''; }
        let label = checked.id ? document.querySelector('label[for="' + CSS.escape(checked.id) + '"]') : null;
        return label ? label.textContent.trim() : checked.value;
    }
    if (el.classList.contains('text_editor')) { return el.textContent.trim(); }
    let value = el.value !== undefined ? String(el.value) : el.textContent;
    if (el.classList.contains('lang_text') || el.dataset.keys) {
        let shown = labLangTextShown(value);
        let o = labLangTextObject(value);
        if (o !== null && !(labLang in o)) { shown = o.en || Object.values(o).find(Boolean) || ''; }
        return typeof shown === 'string' ? shown : value;
    }
    return value.trim();
}

// {column} => text of the column in the row ({{ and }} stay as braces)
function labAiFillPrompt (template, field) {
    let fields = labAiRowFields(field);
    return template.replace(/\{([A-Za-z0-9_]+)\}/g, (all, c) => (c in fields ? labAiFieldText(fields[c]) : all));
}

// one call of the service generate, the answer goes in the field; status(message, isError)
function labAiGenerate (field, config, template, button, status) {
    let prompt = labAiFillPrompt(template, field).trim();
    if (prompt === '') { status(labT('ai.empty_prompt'), true); return Promise.resolve(false); }
    let f = new FormData();
    f.append('to_do', 'assist');
    f.append('service', 'generate');
    f.append('prompt', prompt);
    f.append('format', config.format);
    if (button) { button.classList.add('busy'); }
    return new Promise((resolve) => {
        let end = (message, ok) => {
            if (button) { button.classList.remove('busy'); }
            if (message) { status(message, !ok); }
            resolve(ok);
        };
        ajaxPost(labSwapUrl, f, (r) => {
            if (r.substr(0, 3) !== 'ok-') {
                end(labT(r.indexOf('ko-assist_') === 0 ? 'assist.' + r.substr(10) : r.substr(3)), false);
                return;
            }
            let value = null;
            try { value = JSON.parse(r.substr(3)).value; } catch (err) { value = null; }
            if (typeof value !== 'string') { end(labT('assist.failed'), false); return; }
            field.value = value;
            // the row is marked to be saved (input listener of setEditor, js/script.js)
            field.dispatchEvent(new Event('input', { bubbles: true }));
            end('', true);
        }, false, (key) => end(labT(key), false));
    });
}

// splash to write / change the prompt: the fields of the row can be inserted ({column}), then generate
function labAiPromptSplash (field, config, button) {
    let label = field.id ? document.querySelector('label[for="' + CSS.escape(field.id) + '"]') : null;
    let splash = document.createElement('div');
    splash.className = 'lab_opener_splash lab_ai_splash';
    splash.innerHTML = '<div class="lab_opener_bg"></div><div class="lab_opener_box" role="dialog" aria-modal="true">'
        + '<div class="lab_opener_head"><strong></strong><span class="lab_opener_tools">'
        + '<span class="lab_opener_valid lab_ai_run" role="button"></span><span class="lab_opener_close" role="button"></span></span></div>'
        + '<div class="lab_opener_body"><textarea class="lab_ai_prompt" rows="5"></textarea><p class="lab_ai_help"></p><div class="lab_ai_fields"></div></div>'
        + '<p class="lab_opener_status" role="alert"></p></div>';
    splash.querySelector('.lab_opener_head strong').textContent = labT('ai.prompt_title') + (label ? ' : ' + label.textContent : '');
    labSetText(splash.querySelector('.lab_ai_run'), 'ai.run', 'data-i18n-title');
    labSetText(splash.querySelector('.lab_opener_close'), 'opener.close', 'data-i18n-title');
    labSetText(splash.querySelector('.lab_ai_help'), 'ai.prompt_help');
    let area = splash.querySelector('.lab_ai_prompt');
    let status = splash.querySelector('.lab_opener_status');
    let run = splash.querySelector('.lab_ai_run');
    area.value = labAiTemplate(config);

    // one chip per field of the row: inserts {column} at the cursor
    let chips = splash.querySelector('.lab_ai_fields');
    let fields = labAiRowFields(field);
    Object.keys(fields).forEach((c) => {
        if (fields[c].type === 'hidden' && !fields[c].classList.contains('lang_text')) { return; }
        let chip = document.createElement('span');
        chip.className = 'lab_ai_chip';
        chip.setAttribute('role', 'button');
        let fieldLabel = fields[c].id ? document.querySelector('label[for="' + CSS.escape(fields[c].id) + '"]') : null;
        chip.textContent = fieldLabel && fieldLabel.textContent.trim() !== '' ? fieldLabel.textContent.trim() : c;
        chip.title = '{' + c + '} = ' + labAiFieldText(fields[c]).slice(0, 80);
        chip.dataset.column = c; // mousedown / click: delegated (below)
        chips.appendChild(chip);
    });

    function close () {
        document.removeEventListener('keydown', keys, true);
        splash.remove();
    }
    function generate () {
        if (run.classList.contains('busy')) { return; }
        status.classList.add('lab_opener_info');
        status.textContent = labT('ai.generating');
        labAiGenerate(field, config, area.value, run, (message, isError) => {
            status.textContent = message;
            status.classList.toggle('lab_opener_info', !isError);
        }).then((ok) => { if (ok) { close(); } });
    }
    function keys (e) {
        if (e.key === 'Escape') { e.preventDefault(); close(); }
        else if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); generate(); }
    }
    splash.querySelector('.lab_opener_close').addEventListener('click', close);
    splash.querySelector('.lab_opener_bg').addEventListener('click', close);
    run.addEventListener('click', generate);
    document.addEventListener('keydown', keys, true);
    document.body.appendChild(splash);
    area.focus();
}
