const generatorDisplayInputTypes = [
    'text', 'tel', 'number', 'date', 'text_empty', 'select', 'checkbox', 'radio',
    'textarea', 'text_editor', 'db_selector', 'db_checkboxes', 'json', 'lang_text', 'ai', 'module',
    'display', 'mailto', 'display_on_db', 'hidden', 'file', 'thumb', 'file_list'
];

let generatorDisplayDatalistCounter = 0;
let generatorDisplayRoutes = false;

// EVENTS: delegated (js/labo_events.js), registered once at the first editor
// the state of an editor stays in its closures, given to the routes by properties of the elements:
//   labClick (buttons), labInput / labChange (controls), labDrop (cards), labRawInput / labRawUpdate (raw textarea)
// registered here and not when the file loads: this file is loaded in the head, before js/labo_events.js
function setupGeneratorDisplayRoutes() {
    if (generatorDisplayRoutes) { return; }
    generatorDisplayRoutes = true;
    const editor = '.generator-display-editor ';
    labOn('click', editor + 'button', el => { if (el.labClick) { el.labClick(); } });
    labOn('input', editor + ':is(input, textarea)', el => { if (el.labInput) { el.labInput(); } });
    labOn('change', editor + ':is(select, textarea)', el => { if (el.labChange) { el.labChange(); } });
    // translate button of a language group: the last focused input is the source
    labOn('focusin', '.generator-display-langs > input[lang]', el => {
        const button = el.parentElement.querySelector('.lab_assist_translate');
        if (button) { button.labRemember(el); }
    });

    // reorder the fields by dragging the handle of a card
    const card = editor + '.generator-display-field';
    const insertAfter = (el, e) => {
        const bounds = el.getBoundingClientRect();
        return e.clientY > bounds.top + bounds.height / 2;
    };
    labOn('dragstart', card, (el, e) => {
        if (!e.target.closest('.generator-display-drag-handle')) {
            e.preventDefault();
            return;
        }
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', String(el.labIndex));
        el.classList.add('is-dragging');
    });
    labOn('dragover', card, (el, e) => {
        if (!e.dataTransfer.types.includes('text/plain')) { return; }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        const after = insertAfter(el, e);
        el.classList.toggle('drop-before', !after);
        el.classList.toggle('drop-after', after);
    });
    labOn('dragleave', card, (el, e) => {
        if (!el.contains(e.relatedTarget)) {
            el.classList.remove('drop-before', 'drop-after');
        }
    });
    labOn('drop', card, (el, e) => {
        e.preventDefault();
        const after = insertAfter(el, e);
        el.classList.remove('drop-before', 'drop-after');
        if (el.labDrop) { el.labDrop(Number(e.dataTransfer.getData('text/plain')), after); }
    });
    labOn('dragend', card, el => {
        el.closest('.generator-display-fields').querySelectorAll('.is-dragging, .drop-before, .drop-after').forEach(item => {
            item.classList.remove('is-dragging', 'drop-before', 'drop-after');
        });
    });

    // raw JSON (the textarea of the row, shown by the raw toggle)
    labOn('input', 'textarea.generator-display-raw', el => { if (el.labRawInput) { el.labRawInput(); } });
    labOn('change', 'textarea.generator-display-raw', el => { if (el.labRawUpdate) { el.labRawUpdate(); } });
    labOn('focusout', 'textarea.generator-display-raw', el => { if (el.labRawUpdate) { el.labRawUpdate(); } });
}

// tables of the database, from the table_name select (db_selector) of the same generator row
function getGeneratorTableNames(textarea) {
    const row = textarea.closest('row') || textarea.closest('form') || document;
    const tableSelect = row.querySelector('select[column="table_name"]');
    if (!tableSelect) { return []; }
    return [...tableSelect.options]
        .filter(option => option.value !== '' && !option.hasAttribute('data-unknown_value'))
        .map(option => option.value);
}

function setupGeneratorDisplayEditors(container) {
    if (!container) { return; }
    setupGeneratorDisplayRoutes();

    // fields with an opener (js/field_opener.js) are edited in its splash, never inline
    container.querySelectorAll('textarea.json_editor[table="generator"][column="display"]:not([data-opener="true"])').forEach(textarea => {
        if (textarea.dataset.generatorDisplayInitialized === 'true') { return; }
        textarea.dataset.generatorDisplayInitialized = 'true';

        const editorRoot = document.createElement('div');
        editorRoot.className = 'generator-display-editor';
        editorRoot.dataset.invalid = 'false';

        const toolbar = document.createElement('div');
        toolbar.className = 'generator-display-toolbar';

        const title = document.createElement('strong');
        title.textContent = 'Champs affichés';

        const rawToggle = document.createElement('button');
        rawToggle.type = 'button';
        rawToggle.textContent = 'Modifier le JSON brut';
        rawToggle.setAttribute('aria-expanded', 'false');

        toolbar.append(title, rawToggle);

        const status = document.createElement('p');
        status.className = 'generator-display-status';
        status.setAttribute('role', 'alert');
        status.setAttribute('aria-live', 'polite');

        const help = document.createElement('p');
        help.className = 'generator-display-help';
        help.textContent = 'Configurez les colonnes, libellés et types de champs. Les paramètres avancés restent disponibles dans le JSON brut.';

        const fields = document.createElement('div');
        fields.className = 'generator-display-fields';

        const addFieldButton = document.createElement('button');
        addFieldButton.type = 'button';
        addFieldButton.textContent = 'Ajouter un champ';

        // suggestions for the "Table source" settings (free values stay possible)
        const tablesDatalist = document.createElement('datalist');
        tablesDatalist.id = `generator-display-tables-${++generatorDisplayDatalistCounter}`;
        getGeneratorTableNames(textarea).forEach(tableName => {
            const option = document.createElement('option');
            option.value = tableName;
            tablesDatalist.appendChild(option);
        });

        editorRoot.append(toolbar, status, help, fields, addFieldButton, tablesDatalist);
        textarea.parentElement.insertBefore(editorRoot, textarea);

        const originalDisplay = textarea.style.display;
        textarea.classList.add('generator-display-raw');
        textarea.style.display = 'none';

        let entries = [];

        function decodeDisplay(value) {
            const parsed = JSON.parse(value);
            if (parsed === null || typeof parsed !== 'object') {
                throw new Error('La configuration doit être un objet ou une liste JSON.');
            }

            const values = Array.isArray(parsed) ? parsed : Object.values(parsed);
            if (!values.every(entry => entry && typeof entry === 'object' && !Array.isArray(entry))) {
                throw new Error('Chaque élément de la configuration doit être un objet JSON.');
            }
            values.forEach((entry, index) => {
                if (Object.prototype.hasOwnProperty.call(entry, 'column_name') && !String(entry.column_name || '').trim()) {
                    throw new Error(`Élément ${index + 1} : indiquez une colonne de la base de données.`);
                }
                if (Object.prototype.hasOwnProperty.call(entry, 'column_name') &&
                    (!entry.input || typeof entry.input !== 'object' || typeof entry.input.type !== 'string' || !entry.input.type)) {
                    throw new Error(`Élément ${index + 1} : sélectionnez un type de champ.`);
                }
            });
            return values;
        }

        function setStatus(message, invalid = false) {
            status.textContent = message;
            status.dataset.invalid = invalid ? 'true' : 'false';
            editorRoot.dataset.invalid = invalid ? 'true' : 'false';
        }

        function syncTextarea() {
            const display = {};
            entries.forEach((entry, index) => {
                display[String(index + 1)] = entry;
            });
            textarea.value = JSON.stringify(display);
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            try {
                decodeDisplay(textarea.value);
                setStatus('Configuration valide.', false);
            } catch (error) {
                setStatus(error.message, true);
            }
        }

        function makeButton(label, action, disabled = false) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.disabled = disabled;
            button.labClick = action;
            return button;
        }

        function makeLabeledControl(labelText, control) {
            const label = document.createElement('label');
            const text = document.createElement('span');
            text.textContent = labelText;
            label.append(text, control);
            return label;
        }

        // translated text (label, placeholder): one input per language (labLangs, js/labo_basis.js)
        // the same text everywhere => plain text, all empty => '', else {"fr": "...", "en": "..."} (labo_text on the server)
        function makeLangTextInput(value, onChange) {
            const langs = typeof labLangs !== 'undefined' ? labLangs : ['en'];
            const box = document.createElement('span');
            box.className = 'generator-display-langs';
            const object = value !== null && typeof value === 'object' && !Array.isArray(value) ? value : null;
            const inputs = {};
            langs.forEach(lang => {
                const input = document.createElement('input');
                input.type = 'text';
                input.lang = lang;
                input.placeholder = lang.toUpperCase();
                input.title = lang.toUpperCase();
                input.value = object ? (object[lang] == null ? '' : String(object[lang])) : (value == null ? '' : String(value));
                input.labInput = () => {
                    const values = {};
                    langs.forEach(l => { if (inputs[l].value.trim() !== '') { values[l] = inputs[l].value.trim(); } });
                    const texts = Object.values(values);
                    if (texts.length === 0) { onChange(''); return; }
                    if (texts.length === langs.length && texts.every(t => t === texts[0])) { onChange(texts[0]); return; }
                    onChange(values);
                };
                inputs[lang] = input;
                box.appendChild(input);
            });
            // translate the empty languages (assist service of a plugin, js/field_opener.js)
            if (langs.length > 1 && typeof labAssistHas === 'function' && labAssistHas('translate')) {
                const group = () => langs.map(l => inputs[l]);
                const button = labAssistTranslateButton('generator-display-translate', group, (message, isError) => {
                    // an error of the service doesn't make the display invalid
                    status.textContent = message;
                    status.dataset.invalid = isError ? 'true' : 'false';
                });
                // focusin of the inputs: delegated (setupGeneratorDisplayRoutes)
                box.appendChild(button);
            }
            return box;
        }

        // text of a translated value in the language of the page (heading of a field)
        function langTextShown(value) {
            if (value !== null && typeof value === 'object') {
                return typeof labPickLang === 'function' ? labPickLang(value) : Object.values(value).find(Boolean) || '';
            }
            return value || '';
        }

        function makeTextInput(value, onChange) {
            const input = document.createElement('input');
            input.type = 'text';
            input.value = value == null ? '' : String(value);
            input.labInput = () => onChange(input.value);
            return input;
        }

        function renderOptions(entry, type, target) {
            const inputConfig = entry.input;
            const isSelect = type === 'select';
            const collectionName = isSelect ? 'options' : 'content';
            const source = inputConfig[collectionName];
            const options = source && typeof source === 'object' ? source : {};
            const optionEntries = Array.isArray(options)
                ? options.map((option, index) => [String(index), option])
                : Object.entries(options);
            const optionRows = optionEntries.map(([, option]) => option);

            const heading = document.createElement('strong');
            heading.textContent = isSelect ? 'Choix proposés' : 'Valeurs et libellés';
            target.append(heading);

            const list = document.createElement('div');
            list.className = 'generator-display-options';

            function saveOptions() {
                const updated = {};
                list.querySelectorAll('.generator-display-option').forEach((row, index) => {
                    const keyControl = row.querySelector('[data-option-key]');
                    const previous = row.optionData || {};
                    if (isSelect) {
                        updated[String(index)] = {
                            ...previous,
                            value: keyControl.value,
                            text: row.optionText
                        };
                    } else {
                        updated[keyControl.value] = row.optionText;
                    }
                });
                inputConfig[collectionName] = updated;
                syncTextarea();
            }

            function appendOption(optionKey = '', optionValue = '', prior = {}) {
                const row = document.createElement('div');
                row.className = 'generator-display-option';
                row.optionData = prior;

                const keyInput = makeTextInput(optionKey, saveOptions);
                keyInput.dataset.optionKey = '';
                keyInput.setAttribute('aria-label', isSelect ? 'Valeur enregistrée' : 'Clé enregistrée');
                // text shown: one input per language (plain text when the same everywhere)
                row.optionText = optionValue;
                const valueInput = makeLangTextInput(optionValue, value => {
                    row.optionText = value;
                    saveOptions();
                });
                valueInput.dataset.optionValue = '';
                valueInput.setAttribute('aria-label', 'Libellé affiché');

                row.append(keyInput, valueInput, makeButton('Supprimer', () => {
                    row.remove();
                    saveOptions();
                }));
                list.append(row);
            }

            optionEntries.forEach(([key, option]) => {
                if (isSelect) {
                    appendOption(option.value ?? '', option.text ?? '', option);
                } else {
                    appendOption(key, option);
                }
            });

            target.append(list, makeButton('Ajouter un choix', () => {
                appendOption();
                saveOptions();
            }));
        }

        function renderAdvancedEntry(entry, index, card) {
            const details = document.createElement('details');
            details.className = 'generator-display-advanced';
            const summary = document.createElement('summary');
            summary.textContent = 'Modifier cet élément JSON';
            const jsonEditor = document.createElement('textarea');
            jsonEditor.value = JSON.stringify(entry, null, 2);
            jsonEditor.labChange = () => {
                try {
                    const updated = JSON.parse(jsonEditor.value);
                    if (!updated || typeof updated !== 'object' || Array.isArray(updated)) {
                        throw new Error('Cet élément doit rester un objet JSON.');
                    }
                    entries[index] = updated;
                    syncTextarea();
                    renderFields();
                } catch (error) {
                    setStatus(error.message, true);
                }
            };
            details.append(summary, jsonEditor);
            card.appendChild(details);
        }

        function renderInputSettings(entry, type, card) {
            const settings = document.createElement('div');
            settings.className = 'generator-display-grid';

            function addSetting(key, label, options = {}) {
                const currentValue = entry.input[key];
                let control;
                if (options.multiline) {
                    control = document.createElement('textarea');
                    control.value = currentValue == null ? '' :
                        typeof currentValue === 'object' ? JSON.stringify(currentValue, null, 2) : String(currentValue);
                    control.labInput = () => {
                        if (control.value === '') {
                            delete entry.input[key];
                        } else if (options.json) {
                            try {
                                entry.input[key] = JSON.parse(control.value);
                                setStatus('Configuration valide.', false);
                            } catch (error) {
                                setStatus(`Paramètre « ${label} » : JSON invalide.`, true);
                                return;
                            }
                        } else {
                            entry.input[key] = control.value;
                        }
                        syncTextarea();
                    };
                } else if (options.langs) {
                    control = makeLangTextInput(currentValue ?? '', value => {
                        if (value === '') {
                            delete entry.input[key];
                        } else {
                            entry.input[key] = value;
                        }
                        syncTextarea();
                    });
                } else {
                    control = makeTextInput(currentValue ?? '', value => {
                        if (value === '') {
                            delete entry.input[key];
                        } else if (options.list) {
                            entry.input[key] = value.split(',').map(item => item.trim()).filter(Boolean);
                        } else {
                            entry.input[key] = value;
                        }
                        syncTextarea();
                    });
                    if (options.tables && tablesDatalist.options.length > 0) {
                        control.setAttribute('list', tablesDatalist.id);
                    }
                }
                settings.appendChild(makeLabeledControl(label, control));
            }

            if (type === 'number') {
                addSetting('min', 'Valeur minimale');
                addSetting('max', 'Valeur maximale');
                addSetting('step', 'Incrément');
                addSetting('placeholder', 'Texte indicatif', { langs: true });
                addSetting('function', 'Fonction personnalisée');
            } else if (type === 'checkbox') {
                const formatParts = String(entry.input.format ?? 'checked#unchecked').split('#');
                let checked = formatParts[0];
                let unchecked = formatParts[1] ?? '';
                const checkedValue = makeTextInput(formatParts[0], value => {
                    checked = value;
                    entry.input.format = `${checked}#${unchecked}`;
                    syncTextarea();
                });
                const uncheckedValue = makeTextInput(formatParts[1] ?? '', value => {
                    unchecked = value;
                    entry.input.format = `${checked}#${unchecked}`;
                    syncTextarea();
                });
                settings.append(
                    makeLabeledControl('Valeur cochée', checkedValue),
                    makeLabeledControl('Valeur décochée', uncheckedValue)
                );
            } else if (type === 'db_selector') {
                addSetting('table', 'Table source', { tables: true });
                addSetting('select', 'Colonnes à charger');
                addSetting('value_on', 'Colonne de valeur');
                addSetting('option_text_on', 'Colonne(s) du libellé', { list: true });
                addSetting('where', 'Condition SQL');
                addSetting('order', 'Tri SQL');
                addSetting('limit', 'Limite');
                addSetting('placeholder', 'Texte du choix vide');
                addSetting('null_allowed', 'Libellé du choix vide');
                addSetting('request_values', 'Valeurs des paramètres SQL', { multiline: true, json: true });
            } else if (type === 'db_checkboxes') {
                addSetting('table', 'Table source', { tables: true });
                addSetting('select', 'Colonnes à charger');
                addSetting('values_on', 'Colonne de valeur');
                addSetting('text_on', 'Colonne du libellé');
                addSetting('title_on', 'Colonne de l’infobulle');
                addSetting('where', 'Condition SQL');
                addSetting('order', 'Tri SQL');
                addSetting('limit', 'Limite');
                addSetting('request_values', 'Valeurs des paramètres SQL', { multiline: true, json: true });

                if (!entry.input.save_method || typeof entry.input.save_method !== 'object') {
                    entry.input.save_method = { type: 'implode', attribute: ',' };
                }
                const method = document.createElement('select');
                ['implode', 'explode'].forEach(value => {
                    const option = document.createElement('option');
                    option.value = value;
                    option.textContent = value;
                    option.selected = entry.input.save_method.type === value;
                    method.appendChild(option);
                });
                method.labChange = () => {
                    entry.input.save_method.type = method.value;
                    syncTextarea();
                };
                settings.appendChild(makeLabeledControl('Enregistrement des valeurs', method));
                const separator = makeTextInput(entry.input.save_method.attribute ?? ',', value => {
                    entry.input.save_method.attribute = value;
                    syncTextarea();
                });
                settings.appendChild(makeLabeledControl('Séparateur des valeurs', separator));
            } else if (type === 'display_on_db') {
                addSetting('content_table', 'Table source', { tables: true });
                addSetting('content_on_field', 'Colonne de correspondance');
                addSetting('content_display', 'Colonnes affichées (séparées par des virgules)', { list: true });
            } else if (type === 'text' || type === 'tel' || type === 'text_empty' || type === 'textarea' || type === 'text_editor') {
                addSetting('placeholder', 'Texte indicatif', { langs: true });
                addSetting('function', 'Fonction personnalisée');
            } else if (type === 'ai') {
                // input ai (labo_ai_input_format): field shown as text / textarea / number + button "generate with AI"
                addSetting('as', 'Affiché comme (text, textarea, number)');
                addSetting('prompt', 'Consigne pour l\'IA ({colonne} = valeur de la ligne, vide = écrite par l\'utilisateur)', { multiline: true });
                addSetting('edit_prompt', 'Consigne modifiable avant de générer (true / false)');
            } else if (type === 'module') {
                // button opening another module in a splash, filtered on the value of this column (js/module_splash.js)
                addSetting('module', 'Module ouvert (id ou text_id de la ligne generator)');
                addSetting('on', 'Colonne du module ouvert égale à cette valeur (vide = id)');
                addSetting('text', 'Texte du bouton (vide = titre du module)', { langs: true });
            } else if (type === 'json') {
                // closed json: one field per key, @langs = languages of LABO (labo_json_keys, inc/basis_functions.php)
                addSetting('keys', 'Clés fixes (séparées par des virgules, @langs = langues)', { list: true });
            } else if (type === 'file_list') {
                addSetting('display', 'Types de fichiers affichés', { list: true });
            }

            if (settings.childElementCount > 0) {
                card.appendChild(settings);
            }
        }

        function renderFields() {
            fields.replaceChildren();

            entries.forEach((entry, index) => {
                const card = document.createElement('div');
                card.className = 'generator-display-field';

                const heading = document.createElement('div');
                heading.className = 'generator-display-field-heading';
                const name = document.createElement('strong');
                name.textContent = langTextShown(entry.label) || entry.column_name || `Élément ${index + 1}`;
                const actions = document.createElement('div');
                actions.className = 'generator-display-actions';
                const dragHandle = makeButton('↕', () => {});
                dragHandle.className = 'generator-display-drag-handle';
                dragHandle.draggable = true;
                dragHandle.setAttribute('aria-label', `Faire glisser pour déplacer ${name.textContent}`);
                dragHandle.title = 'Faire glisser pour changer l’ordre';
                const moveUp = makeButton('↑', () => moveEntry(index, -1), index === 0);
                moveUp.setAttribute('aria-label', 'Déplacer vers le haut');
                const moveDown = makeButton('↓', () => moveEntry(index, 1), index === entries.length - 1);
                moveDown.setAttribute('aria-label', 'Déplacer vers le bas');
                actions.append(
                    dragHandle,
                    moveUp,
                    moveDown,
                    makeButton('Supprimer', () => {
                        entries.splice(index, 1);
                        renderFields();
                        syncTextarea();
                    })
                );
                heading.append(name, actions);
                card.appendChild(heading);

                // drag events: delegated (setupGeneratorDisplayRoutes)
                card.labIndex = index;
                card.labDrop = (sourceIndex, insertAfter) => {
                    if (Number.isInteger(sourceIndex) && sourceIndex >= 0 && sourceIndex < entries.length) {
                        moveEntryTo(sourceIndex, index, insertAfter);
                    }
                };

                if (!Object.prototype.hasOwnProperty.call(entry, 'column_name')) {
                    const hint = document.createElement('p');
                    hint.className = 'generator-display-help';
                    hint.textContent = 'Élément de mise en page ou configuration avancée. Modifiez-le dans son JSON ou dans le mode JSON brut.';
                    card.appendChild(hint);
                    renderAdvancedEntry(entry, index, card);
                    fields.appendChild(card);
                    return;
                }

                if (!entry.input || typeof entry.input !== 'object') {
                    entry.input = { type: 'text' };
                }

                const grid = document.createElement('div');
                grid.className = 'generator-display-grid';

                const columnControl = makeTextInput(entry.column_name, value => {
                    entry.column_name = value;
                    name.textContent = langTextShown(entry.label) || value || `Élément ${index + 1}`;
                    syncTextarea();
                });
                grid.appendChild(makeLabeledControl('Colonne de la base de données', columnControl));

                const labelControl = makeLangTextInput(entry.label ?? '', value => {
                    entry.label = value;
                    name.textContent = langTextShown(value) || entry.column_name || `Élément ${index + 1}`;
                    syncTextarea();
                });
                grid.appendChild(makeLabeledControl('Libellé affiché', labelControl));

                const typeControl = document.createElement('select');
                const currentType = entry.input.type || 'text';
                const types = [...generatorDisplayInputTypes];
                if (!types.includes(currentType)) { types.push(currentType); }
                types.forEach(type => {
                    const option = document.createElement('option');
                    option.value = type;
                    option.textContent = type;
                    option.selected = type === currentType;
                    typeControl.appendChild(option);
                });
                typeControl.labChange = () => {
                    entry.input.type = typeControl.value;
                    renderFields();
                    syncTextarea();
                };
                grid.appendChild(makeLabeledControl('Type de champ', typeControl));
                // table mode on a phone: the columns shown in the list ("phone": true; none: the first two)
                const phoneControl = document.createElement('input');
                phoneControl.type = 'checkbox';
                phoneControl.checked = entry.phone === true;
                phoneControl.labInput = () => {
                    if (phoneControl.checked) { entry.phone = true; } else { delete entry.phone; }
                    syncTextarea();
                };
                grid.appendChild(makeLabeledControl('Colonne sur téléphone (mode table)', phoneControl));
                // width of the field: a CSS length (20vw, 15em, 200px, 50%) or auto; empty: the width of the browser
                const widthControl = makeTextInput(entry.input.width ?? '', value => {
                    value = value.trim();
                    if (value === '') { delete entry.input.width; } else { entry.input.width = value; }
                    widthControl.classList.toggle('invalid', value !== '' && !/^(auto|\d{1,4}(\.\d{1,3})?(px|em|rem|vw|vh|%|ch)?)$/.test(value));
                    syncTextarea();
                });
                widthControl.placeholder = '20vw, 15em, 200px, 50%';
                grid.appendChild(makeLabeledControl('Largeur du champ', widthControl));
                // columns per role: only the users with one of these roles see and write the column (sa: all);
                // empty: everybody (modules/inc/constructor_swap_functions.php labo_display_for_roles)
                const rolesControl = makeTextInput(Array.isArray(entry.roles) ? entry.roles.join(', ') : (entry.roles ?? ''), value => {
                    const roles = value.split(',').map(r => r.trim()).filter(r => r !== '');
                    if (roles.length === 0) { delete entry.roles; } else { entry.roles = [...new Set(roles)]; }
                    syncTextarea();
                });
                rolesControl.placeholder = 'di, en (vide = tous)';
                grid.appendChild(makeLabeledControl('Rôles qui voient la colonne', rolesControl));
                card.appendChild(grid);

                const type = currentType;
                if (type === 'select' || type === 'radio') {
                    const optionsPanel = document.createElement('div');
                    optionsPanel.className = 'generator-display-advanced';
                    optionsPanel.style.marginTop = '0.75rem';
                    renderOptions(entry, type, optionsPanel);
                    card.appendChild(optionsPanel);
                } else if (type === 'textarea') {
                    const rowsInput = document.createElement('input');
                    rowsInput.type = 'number';
                    rowsInput.min = '1';
                    rowsInput.value = entry.input.rows ?? '';
                    rowsInput.labInput = () => {
                        if (rowsInput.value === '') {
                            delete entry.input.rows;
                        } else {
                            entry.input.rows = Number(rowsInput.value);
                        }
                        syncTextarea();
                    };
                    const textareaSettings = document.createElement('div');
                    textareaSettings.className = 'generator-display-grid';
                    textareaSettings.appendChild(makeLabeledControl('Nombre de lignes', rowsInput));
                    card.appendChild(textareaSettings);
                } else {
                    const hasVisualSettings = [
                        'checkbox', 'db_selector', 'db_checkboxes', 'display_on_db', 'module',
                        'number', 'text', 'tel', 'text_empty', 'text_editor'
                    ].includes(type);
                    if (!hasVisualSettings) {
                        const hint = document.createElement('p');
                        hint.className = 'generator-display-help';
                        hint.textContent = 'Les paramètres propres à ce type de champ peuvent être ajustés dans le JSON brut.';
                        card.appendChild(hint);
                    }
                }

                renderInputSettings(entry, type, card);

                const advanced = document.createElement('details');
                advanced.className = 'generator-display-advanced';
                const advancedSummary = document.createElement('summary');
                advancedSummary.textContent = 'Paramètres avancés de ce champ (JSON)';
                const advancedInput = document.createElement('textarea');
                advancedInput.value = JSON.stringify(entry.input, null, 2);
                advancedInput.labChange = () => {
                    try {
                        const updated = JSON.parse(advancedInput.value);
                        if (!updated || typeof updated !== 'object' || Array.isArray(updated) ||
                            typeof updated.type !== 'string' || !updated.type) {
                            throw new Error('Les paramètres doivent rester un objet JSON avec un type de champ.');
                        }
                        entry.input = updated;
                        syncTextarea();
                        renderFields();
                    } catch (error) {
                        setStatus(error.message, true);
                    }
                };
                advanced.append(advancedSummary, advancedInput);
                card.appendChild(advanced);
                fields.appendChild(card);
            });
        }

        function moveEntry(index, offset) {
            const destination = index + offset;
            if (destination < 0 || destination >= entries.length) { return; }
            moveEntryTo(index, destination, offset > 0);
        }

        function moveEntryTo(sourceIndex, targetIndex, insertAfter) {
            if (sourceIndex === targetIndex) { return; }
            const insertionIndex = targetIndex + (insertAfter ? 1 : 0);
            const [entry] = entries.splice(sourceIndex, 1);
            const destination = sourceIndex < insertionIndex ? insertionIndex - 1 : insertionIndex;
            entries.splice(destination, 0, entry);
            renderFields();
            syncTextarea();
        }

        function updateFromRaw() {
            try {
                entries = decodeDisplay(textarea.value);
                renderFields();
                addFieldButton.disabled = false;
                setStatus('Configuration JSON valide.', false);
            } catch (error) {
                addFieldButton.disabled = true;
                setStatus(error.message, true);
            }
        }

        rawToggle.labClick = () => {
            const rawMode = rawToggle.getAttribute('aria-expanded') !== 'true';
            rawToggle.setAttribute('aria-expanded', String(rawMode));
            rawToggle.textContent = rawMode ? 'Revenir à l’éditeur visuel' : 'Modifier le JSON brut';
            fields.hidden = rawMode;
            help.hidden = rawMode;
            addFieldButton.hidden = rawMode;
            textarea.style.display = rawMode ? 'block' : originalDisplay;
            if (rawMode) {
                try {
                    textarea.value = JSON.stringify(JSON.parse(textarea.value), null, 2);
                    textarea.focus();
                    setStatus('Mode JSON brut : vérifiez la syntaxe avant l’enregistrement.', false);
                } catch (error) {
                    setStatus(error.message, true);
                }
            } else {
                updateFromRaw();
            }
        };

        textarea.labRawInput = () => {
            if (rawToggle.getAttribute('aria-expanded') !== 'true') { return; }
            try {
                decodeDisplay(textarea.value);
                setStatus('Configuration JSON valide.', false);
            } catch (error) {
                setStatus(error.message, true);
            }
        };
        textarea.labRawUpdate = updateFromRaw;

        addFieldButton.labClick = () => {
            entries.push({
                column_name: '',
                label: '',
                input: { type: 'text' }
            });
            renderFields();
            syncTextarea();
        };

        try {
            entries = decodeDisplay(textarea.value || '{}');
            renderFields();
            setStatus('', false);
        } catch (error) {
            entries = [];
            renderFields();
            addFieldButton.disabled = true;
            setStatus(error.message, true);
        }
    });
}
