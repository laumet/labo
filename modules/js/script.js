Quill.register("modules/resize", window.QuillResizeModule);

let tabList = [...document.getElementsByTagName('tab')];
let sectionList = [...document.getElementsByTagName('section')];
let blocList = [...document.getElementsByTagName('bloc')];
let page = document.getElementsByTagName('page')[0];
let editor = document.getElementsByTagName('editor')[0];
let wrapper;
let generator;

let tabs = document.getElementsByTagName('tabs')[0];
let spaces = document.getElementsByTagName('spaces')[0];
let plugins = {
    'setEditor' : [],
    'inputsChange' : [],
    'saveRow' : [],
    'editFileList' : []
};
let splash = document.querySelector('splashanchor');
let splashContainer = document.querySelector('splashcontainer');
let splashCloser = document.querySelector('splashcloser');

// page_with_modules: a page shows several modules (<module index="module id" page="page id">, modules/inc/get_content.php)
// row ids are unique only in one table: rows, inputs and buttons are looked for in the module of the element,
// never in the whole editor (single_generator_per_page: no <module>, the scope is the editor as before)
function labScope (el) {
    if (el && el.closest) {
        let s = el.closest('module') || el.closest('splashcontainer');
        if (s != null) { return s; }
    }
    return editor;
}

// page id sent with the row actions; the server checks that the module (index) is one of the modules of this page
// sent as labo_page, not page: saveRow() sends every input under its column name, and tables can have a column
// "page" (the generator table has one), which would replace the page id
function labAppendPage (f, el) {
    let m = el && el.closest ? el.closest('module') : null;
    let p = m != null ? m.getAttribute('page') : null;
    if (p == null && typeof generator == 'string' && generator.indexOf('page_') == 0) {
        // element out of a module (splash): page open in the editor
        p = generator.substr(5);
    }
    if (p != null && p !== '') { f.append('labo_page', p); }
}

// content of a menu entry: the module tabs and the see as selectors go to the top bar (modules/inc/top_bar.php)
let barModules = document.getElementById('bar_modules');
let barSeeAs = document.getElementById('bar_see_as');

function labSetContent (html) {
    barModules.innerHTML = '';
    barSeeAs.innerHTML = '';
    editor.innerHTML = html;
    let moduleTabs = editor.querySelector('headertabs.module_tabs');
    if (moduleTabs != null) { barModules.appendChild(moduleTabs); }
    editor.querySelectorAll('select[name="see_as"]').forEach(s => {
        // module of the selector (page_with_modules), empty in single_generator_per_page
        let m = s.closest('module');
        s.setAttribute('module', m != null ? m.getAttribute('key') : '');
        barSeeAs.appendChild(s);
        // change: delegated event (below setEditor)
    });
    // page in sections: one see as for the page (the first one), the whole page is loaded again for this user
    if (editor.querySelector('pagesections') != null) {
        barSeeAs.querySelectorAll('select').forEach((s, i) => { s.classList.toggle('hidden', i > 0); });
    }
    labHomeTiles();
}

// PHONE (main.css, max-width 700px) ////////////////////////////
// the menu is closed: its entries are tiles under the content of the homepage (hidden on a larger screen);
// a tile clicks its entry of the menu, so the rights, the order and the translations stay those of the menu
function labHomeTiles () {
    if (typeof generator !== 'string' || generator.indexOf('homepage_') !== 0) { return; }
    let section = document.querySelector('menu section[activerole]');
    if (section == null) { return; }
    let role = section.getAttribute('role');
    let box = document.createElement('div');
    box.id = 'labo_home_tiles';
    // single_generator_per_page with several roles: the roles first (tabs of the menu)
    let tabs = document.querySelector('menu tabs:not(.hidden)');
    if (tabs != null) {
        let roles = document.createElement('div');
        roles.className = 'home_roles';
        tabs.querySelectorAll('tab[role]:not(.hidden)').forEach(t => {
            let b = document.createElement('button');
            b.type = 'button';
            b.className = 'home_role';
            b.dataset.role = t.getAttribute('role');
            if (t.hasAttribute('activeRole')) { b.setAttribute('aria-pressed', 'true'); }
            b.textContent = t.textContent.trim();
            roles.appendChild(b);
        });
        box.appendChild(roles);
    }
    let tiles = document.createElement('div');
    tiles.className = 'home_tiles';
    // single_generator_per_page: one section per section number of the role
    let entries = [...document.querySelectorAll('menu spaces section[activerole] bloc[index]')].map(b => [b, false])
        .concat([...document.querySelectorAll('menu menubottom bloc[index]')].filter(b => b.getAttribute('role') === role).map(b => [b, true]));
    entries.forEach(([b, bottom]) => {
        if (b.getAttribute('index').indexOf('homepage_') === 0) { return; }
        let tile = document.createElement('button');
        tile.type = 'button';
        tile.className = 'home_tile' + (bottom ? ' home_tile_bottom' : '');
        tile.dataset.index = b.getAttribute('index');
        let icon = b.querySelector('blocicon');
        let title = b.querySelector('.bloc_title');
        if (icon != null) { tile.appendChild(icon.cloneNode(true)); }
        if (title != null) { tile.appendChild(title.cloneNode(true)); }
        tiles.appendChild(tile);
    });
    if (tiles.children.length > 0) { box.appendChild(tiles); }
    if (box.children.length > 0) { editor.appendChild(box); }
}

function labMenuEntry (index) {
    return document.querySelector('menu bloc[index="' + CSS.escape(index) + '"]');
}

labOn('click', '#labo_home_tiles .home_tile', (el, e) => {
    let b = labMenuEntry(el.dataset.index);
    // ctrl / cmd + click: in a new tab (labOpenInTab, below)
    if (e.ctrlKey || e.metaKey) { e.preventDefault(); e.stopPropagation(); labOpenInTab(b); return; }
    if (b != null) { b.click(); window.scrollTo(0, 0); }
});
labOn('click', '#labo_home_tiles .home_role', (el) => {
    let t = document.querySelector('menu tab[role="' + CSS.escape(el.dataset.role) + '"]');
    if (t != null) { t.click(); }
});
// the logo (favicon on a phone): back to the homepage
labOn('click', '#bar_left', () => {
    let home = document.querySelector('menu section[activerole] bloc[index^="homepage_"]');
    if (home != null) { home.click(); }
});
// the menu on a phone: closed, opened over the page by the hooker (#menu_resizer), closed by a choice or a click out of it
function labPhone () {
    return window.matchMedia('(max-width: 700px)').matches;
}
function labPhoneMenu (open) {
    document.body.classList.toggle('menu_open', open);
}
labOn('click', '#menu_resizer', () => { if (labPhone()) { labPhoneMenu(!document.body.classList.contains('menu_open')); } });
labOn('click', 'menu bloc[index]', () => { if (labPhone()) { labPhoneMenu(false); } });
labOn('click', 'body', (el, e) => {
    if (document.body.classList.contains('menu_open') && !e.target.closest('menu, #menu_resizer')) { labPhoneMenu(false); }
});
window.matchMedia('(max-width: 700px)').addEventListener('change', (e) => { if (!e.matches) { labPhoneMenu(false); } });

// table mode on a phone: a list of the phone columns (attribute phone of the header, modules/inc/constructor_swap_functions.php
// labo_phone_columns); a tap on a row opens it as a card (the row itself: save, delete... unchanged), labels from the header.
// The cells of a row are those of the header, in the same order (one per checkbox of db_checkboxes, none for hidden)
function labPhoneRow (row) {
    let container = row.closest('contentcontainer.table');
    let header = container != null ? container.querySelector('headerrow') : null;
    if (header == null) { return; }
    let heads = [...header.children].filter(h => h.tagName === 'DIV');
    let cells = [...row.children].filter(c => c.tagName === 'DIV');
    cells.forEach((cell, i) => {
        let h = heads[i];
        if (h == null) { return; }
        let span = h.querySelector(':scope > span');
        cell.dataset.label = (span != null ? span.textContent : h.textContent).trim();
        cell.toggleAttribute('phone', h.hasAttribute('phone'));
    });
    // a new row is written in its card
    if (labPhone() && row.id.indexOf('new_row') !== -1) { labPhoneCard(row, true); }
}

function labPhoneCard (row, open) {
    // one card at a time
    if (open) { document.querySelectorAll('row.phone_card').forEach(r => { if (r !== row) { labPhoneCard(r, false); } }); }
    row.classList.toggle('phone_card', open);
    // the close button exists only in an open card (fixed on the screen, it would stay over the list)
    if (!open) { row.querySelectorAll(':scope > .phone_card_close').forEach(b => b.remove()); }
    document.body.classList.toggle('phone_card_open', open || document.querySelector('row.phone_card') != null);
    if (open && row.querySelector(':scope > .phone_card_close') == null) {
        let close = document.createElement('button');
        close.type = 'button';
        close.className = 'phone_card_close';
        labSetText(close, 'phone.close_card', 'data-i18n-title');
        close.setAttribute('aria-label', close.title);
        row.prepend(close);
    }
    if (open) { row.scrollTop = 0; }
}

// the rows written now and later (module, new row, row refreshed after a save, splash)
new MutationObserver((mutations) => {
    mutations.forEach(m => m.addedNodes.forEach(n => {
        if (!(n instanceof Element)) { return; }
        if (n.tagName === 'ROW') { labPhoneRow(n); }
        n.querySelectorAll('contentcontainer.table row').forEach(labPhoneRow);
    }));
    if (document.body.classList.contains('phone_card_open') && document.querySelector('row.phone_card') == null) {
        document.body.classList.remove('phone_card_open');
    }
}).observe(document.body, { childList: true, subtree: true });

labOn('click', 'contentcontainer.table row:not(.phone_card)', (row, e) => {
    if (!labPhone() || e.target.closest('editingtools')) { return; }
    labPhoneCard(row, true);
});
labOn('click', 'row.phone_card > .phone_card_close', (el, e) => {
    e.stopPropagation(); // the row behind would open it again
    labPhoneCard(el.closest('row'), false);
});

// settings button of the bar (phone): see as, languages, log out
function labBarSettings (open) {
    let bar = document.getElementById('labo_bar');
    let button = document.getElementById('bar_settings');
    if (bar == null || button == null) { return; }
    bar.classList.toggle('settings_open', open);
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
}
labOn('click', '#bar_settings', () => labBarSettings(!document.getElementById('labo_bar').classList.contains('settings_open')));
labOn('click', 'body', (el, e) => {
    if (!e.target.closest('#bar_settings, #bar_settings_panel')) { labBarSettings(false); }
});
labOn('keydown', 'body', (el, e) => {
    if (e.key !== 'Escape') { return; }
    labBarSettings(false);
    labPhoneMenu(false);
    document.querySelectorAll('row.phone_card').forEach(r => labPhoneCard(r, false));
});

// see as selector of the module of an element (null if the module has none)
function labSeeAs (el) {
    let m = el && el.closest ? el.closest('module') : null;
    return [...barSeeAs.querySelectorAll('select')].find(s => s.getAttribute('module') == (m != null ? m.getAttribute('key') : '')) || null;
}

function labShowSeeAs (m) {
    barSeeAs.querySelectorAll('select').forEach(s => {
        s.classList.toggle('hidden', m == null || s.getAttribute('module') != m.getAttribute('key'));
    });
}

function setup() {
    // clicks on the tabs and blocs of the menu: delegated events (below setEditor)

    let sessid = document.getElementById('sessid');
    console.log('Sessid => ', sessid);
    let existingSession = false;

    if (sessid != null) {
        sessid = sessid.getAttribute('sessid');
        if (sessionStorage.getItem('role') != null) {
            // check if we are already in same server session
            // search sessid
            console.log('server sessid:', sessid);
            if (sessionStorage.getItem('sessid') == sessid) {
               existingSession = true
            }
        }
    }

    // menu entry opened in a new tab (labOpenInTab): its role and entry, then the address without it
    let asked = labTabAsked();
    if (asked != null) {
        history.replaceState(null, '', location.pathname + location.search);
        sessionStorage.setItem('sessid', sessid);
        sessionStorage.setItem('role', asked.role);
        sessionStorage.setItem('bloc', asked.index);
        activeRole(asked.role, false);
    } else if (!existingSession) {
        activeRole(tabList[0].getAttribute('role'));
        sessionStorage.setItem('sessid', sessid);
        sessionStorage.setItem('role', tabList[0].getAttribute('role'));
    } else {
        activeRole(sessionStorage.getItem('role'), false);
    }

    splashCloser.addEventListener('click', () => {
        splashContainer.innerHTML = '';
        sessionStorage.setItem('sessid', sessid);
        splash.classList.toggle('hidden', true);
    })
}

function getAllInputs(r, el = null) {
    let row = labScope(el).querySelector('row[id="row_' + r + '"]');
    if (row == null) {
        // check in splash
        row = document.querySelector('splashcontainer row[id="row_' + r + '"]')
        if (row == null) { console.log('no inputs found', r); return false;}
    }
    let inputs = [...row.querySelectorAll('input:not([type="checkbox"]), select, textarea, checkboxes, checkboxes_in_table, div.text_editor')]
        .filter(input => !input.closest('.generator-display-editor'));
    console.log('Get inputs => ', inputs.length);
    if (inputs.length > 0) { return inputs; }
    else {return false;}
}

function getStringFromCheckboxes(c) {
    //let allCBs = c.querySelectorAll('input[type="checkbox"]:checked');
    let allCBs;
    if (c.tagName == 'CHECKBOXES') {
        allCBs = c.querySelectorAll('input[type="checkbox"]:checked');
    } else {
        allCBs = labScope(c).querySelectorAll('#row_' + c.getAttribute('row') + ' [checkbox_in_table="' + c.id + '"]:checked');
    }
    if (allCBs.length == 0) {
        return '';
    }
    let sm = JSON.parse(c.getAttribute('save_method'));
    switch (sm['type']) {
        case 'implode' :
        case 'explode' :
            let s = '';
            allCBs.forEach((i) => {
                s += s.length > 0 ? sm['attribute'] : '';
                s += i.value; 
            })
            console.log('getStringFromCheckboxes : ', allCBs, s);
            return s;
            break;
        default :
            return 'save_method_not_build_yet';
            break;
    }
}

function updatePage () {
    window.location.href = window.location.href;
}
 
function getTabFormCheckboxes(c) {
    //let allCBs = c.querySelectorAll('input[type="checkbox"]');
    let allCBs;
    if (c.tagName == 'CHECKBOXES') {
        allCBs = c.querySelectorAll('input[type="checkbox"]');
    } else {
        allCBs = labScope(c).querySelectorAll('#row_' + c.getAttribute('row') + ' [checkbox_in_table="' + c.id + '"]');
    }
    if (allCBs.length == 0) {
        return [];
    }
    let tab = [];
    allCBs.forEach((b) => {
        tab[b.name] = b.checked ? 'checked' : 'unchecked';
    })
    console.log('tab from checkboxes', tab);
    return tab;
}

function addRow (toAddButton) {
    // page splash opened to add a row (js/module_splash.js res.add): the other modules need that row saved first; it is
    // saved, then the page of the new row adds a row in this module (res.add_in, set by the res.after_new function)
    let addSplash = typeof labSplashOf === 'function' ? labSplashOf(toAddButton) : null;
    let addModule = toAddButton.closest('module');
    if (addSplash != null && addSplash.labRes && addSplash.labRes.add && addModule != null && addModule.getAttribute('key') != 'module_' + addSplash.labRes.module) {
        let first = addSplash.querySelector('module[key="module_' + CSS.escape(String(addSplash.labRes.module)) + '"] row[id*="new_row"] save:not([not])');
        if (first == null) { throwMessage(labT('add_first.fill')); return; }
        addSplash.labThenAdd = addModule.getAttribute('key');
        first.click();
        return;
    }
    let t = toAddButton.getAttribute('index');
    let sp = toAddButton.getAttribute('splash');
    console.log('start add row', t, sp);
    if (t == null) { console.log('index not defined'); return; }
    let f = new FormData();
    f.append('to_do', 'get_empty_row');
    f.append('index', t);
    labAppendPage(f, toAddButton);
    // filters of the page (search) or of the page splash of the button (js/module_splash.js)
    let prefillFrom = typeof labSplashOf === 'function' && labSplashOf(toAddButton) != null ? (labSplashOf(toAddButton).labFilters || {}) : labSearchFilters;
    if (prefillFrom[t] != undefined) { f.append('prefill', JSON.stringify(prefillFrom[t])); }
    if ( sp != null) {
        f.append('splash', true)
    }
    ajaxPost(labSwapUrl, f, function (r) {
        if (r == 'ko-not_logged') {
            window.location.href = ''
        } else if (r.substr(0, 2) == 'ok' && sp == null) {
            // the new row goes after the last row of the module of the button (its visible table if it has headertabs)
            let scope = labScope(toAddButton);
            let rows = [...scope.querySelectorAll('row')];
            let visibleRows = rows.filter(row => row.closest('contentcontainer.hidden') == null);
            let lastRow = visibleRows.length > 0 ? visibleRows[visibleRows.length - 1] : (rows.length > 0 ? rows[rows.length - 1] : null);
            let html = r.substr(3);
            let d = document.createElement('div');
            if (lastRow != null) {
                lastRow.parentElement.insertBefore(d, lastRow.nextSibling)
            } else {
                toAddButton.parentElement.parentElement.insertBefore(d, toAddButton.parentElement);
            }
            d.outerHTML = html;
            let newRowId = html.match(/<row id="([^"]+)"/);
            let newRow = newRowId != null ? scope.querySelector('row[id="' + newRowId[1] + '"]') : null;
            if (newRow != null) {
                // only the new row: setEditor() would add the click events again to the buttons already set
                setEditor(newRow);
                newRow.scrollIntoView({'behavior': 'smooth', 'block': 'nearest'});
            }

            toAddButton.setAttribute('not', '');


            return;
        } else if (r.substr(0, 2) == 'ok') {
            if (toAddButton.getAttribute('splashfunction') && typeof(window[toAddButton.getAttribute('splashfunction')]) == 'function') {
                console.log('splash, returning:', r.substr(3));
                window[toAddButton.getAttribute('splashfunction')](r.substr(3))
            }
            return (r.substr(3));
        } else {
            throwMessage(r.substr(3));
        }
    })
}

function refreshRow (toRefreshButton) {
    let t = toRefreshButton.getAttribute('index');
    let ri = toRefreshButton.getAttribute('row');
    console.log('start refresh row', t, ri);
    if (t == null || ri == null) { console.log('table or row not defined'); return; }
    let f = new FormData();
    f.append('to_do', 'get_row');
    f.append('index', t);
    f.append('row', ri);
    labAppendPage(f, toRefreshButton);
    let scope = labScope(toRefreshButton);
    ajaxPost(labSwapUrl, f, function (r) {
        if (r == 'ko-not_logged') {
            window.location.href = ''
        } else if (r.substr(0, 2) == 'ok') {
            let row = scope.querySelector('row[id="row_' + ri + '"]');
            if (row == null) { console.log( 'row not found'); return;}
            row.outerHTML = r.substr(3);
            row = scope.querySelector('row[id="row_' + ri + '"]');
            setEditor(row);
        } else {
            throwMessage(r.substr(3));
        }
    })
}

let sortingBasis = [];
let sortingContainer = [];
let sorting = false;
let sortingScope = null;
// scope: the module of the sorter (rows of the other modules are not moved)
function sort(what, how = false, scope = editor) {
    if (sortingScope !== scope) {
        sortingBasis = [];
        sortingContainer = [];
        sorting = false;
        sortingScope = scope;
    }
    if (sortingBasis.length == 0) {
        // check if "in table" (=> one more div)
        let containers = scope.querySelector('contentcontainer.table') != null ? scope.querySelectorAll('contentcontainer > div') : scope.querySelectorAll('contentcontainer');
        if (containers.length > 0) {
            containers.forEach(sb => {
                sortingBasis.push(sb.querySelectorAll('row'));
                sortingContainer.push(sb);
            })
        }
    }
    if (what == 'clear') {
        for (let i = 0; i < sortingBasis.length; i++) {
            if (sortingBasis[i].length > 0 ) {
                sortingBasis[i].forEach(r => {
                    r.parentElement.appendChild(r)
                })
            }
        }
        sorting = false;
    } else if (what == 'reverse') {
        for (let i = 0; i < sorting.length; i++) {
            if (!how || how == 'desc') {
                for (let j = sorting[i].length - 1; j >= 0; j--) {
                   sortingContainer[i].appendChild(sortingBasis[i][sorting[i][j].pos]);
                }
            } else {
                for (let j = 0; j < sorting[i].length; j++) {
                   sortingContainer[i].appendChild(sortingBasis[i][sorting[i][j].pos]);
                }
            }
        }
    } else {
        sorting = [];
        for (let i = 0; i < sortingBasis.length; i++) {
            let pos = 0;
            if (sortingBasis[i].length > 0 ) {
                sorting.push([]);
                sortingBasis[i].forEach(row => {
                    // get cell and its content identified by column
                    let c = row.querySelector('[column="' + what + '"]');
                    // console.log(row, c, c.value);
                    if (c != null) {
                        let cContent = c.classList.contains('input_type_display') ? c.textContent : c.value;
                        sorting[i].push({'pos': pos, 'content' : cContent});
                    }
                    pos++;
                });
            }
        }
        let j = how == 'desc' ? -1 : 1;
        if (sorting.length == 0) { return; }
        for (let i = 0; i < sorting.length; i++) {
            if (sorting[i].length > 0 ) {
                sorting[i] = sorting[i].sort(function (a, b) {
                    if (isNaN(a.content) || isNaN(b.content)) {
                        if (a.content.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() < b.content.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()) {
                            return -j;
                        }
                        if (a.content.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() > b.content.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()) {
                            return j;
                        }
                    } else {
                        if (parseFloat(a.content) < parseFloat(b.content)) {
                            return -j;
                        } else if (parseFloat(a.content) > parseFloat(b.content)) {
                            return j;
                        }
                    }
                    return 0;
                })
            }
        }
        for (let i = 0; i < sorting.length ; i++) {
            for (let j = 0; j < sorting[i].length; j++) {
                sortingContainer[i].appendChild(sortingBasis[i][sorting[i][j].pos]);
            }
        }

    }
}

let filterRows = false; 
function filterRow (clear = false) {
    console.log('filter start', filterRows, filter);
    // filter is when setting editor ! (at this time : contain : input (filter.input) and select (filter.select))
    // 23.07.24 - adding checkboxes
    if (filter && typeof filter.input != 'undefined') {
        // rows of the module of the filter only (row ids are unique only in one module)
        let fScope = labScope(filter.input);
        if (!filterRows) {
            console.log('setting filterRows')
            let basis = fScope.querySelectorAll('row');
            console.log('basis :', basis);
            if (basis.length > 1) {
                filterRows = [];
                basis.forEach((r) => {
                    // /!\ .textarea is to get all divs 'textarea editable'
                    // console.log('r object : ', r)
                    let content = r.querySelectorAll(':not([class*="ql"]) > input:not([type="radio"], [type="checkbox"]), textarea, .text_editor, select:not([class*="ql"]), .input_type_display, .input_type_display_on_bd, checkboxes > input[type="checkbox"]');
                    if (content.length > 0) {
                        filterRows[r.id] = [];
                        content.forEach((c) => {
                            filterRows[r.id][c.getAttribute('column')] = c;
                        })
                    }
                });
            } else {
                return;
            }
        };
        console.log('rows to filter', Object.keys(filterRows).length, filterRows);

        if (clear === true && Object.keys(filterRows).length > 1) {
            for (var key in filterRows) {
                let row = fScope.querySelector('#' + key);
                if (row != null) { row.classList.toggle('hidden', false);
                }
            }
            return;
        }
        
        let boxFilter = false;
        let oneCheckbox = false;
        if (Object.keys(filterRows).length > 1) {
            // start filtering
            let value = filter.input.value;
            if (filter.input.classList.contains('hidden')) {
                // filter input has been hidden to show an other type of selector (checkboxes i.e.)
                let newFilter = labFilterWidget();
                let ai; // all inputs (in checkboxes, radiobox)
                console.log('newFilter => ', newFilter);
                if (newFilter == null) { return }

                // get values of new filter
                switch (newFilter.tagName) {
                    case 'FILTERCHECKBOXES':
                    case 'CHECKBOXES': // options of a select (#filterSelect)
                        boxFilter = new Array;
                        ai = newFilter.querySelectorAll('input');
                        console.log('checkboxes found: ', ai);
                        if (ai.length > 0) {
                            ai.forEach(i => {
                                if (i.checked) {
                                    boxFilter.push(i.value);
                                }
                            })
                        }
                        break;
                    case 'RADIOBOX':
                        boxFilter = new Array;
                        ai = newFilter.querySelectorAll('input');
                        if (ai.length > 0) {
                            ai.forEach(i => {
                                if (i.checked) {
                                    boxFilter.push(i.value);
                                }
                            })
                        }
                        break;
                    case 'ONE_CHECKBOX':
                        boxFilter = new Array;
                        boxFilter.push(filter.select.value);
                        oneCheckbox = newFilter.firstElementChild.checked;
                        
                        break; 
                }
            }

            let field = typeof(filter.select) != 'undefined' && filter.select.value != 'none' ? filter.select.value : false;
            console.log('ok let\'s start', filter, value, field, boxFilter);
           
            for (var key in filterRows) {
                toBeHidden = true;
                if (field) {
                    // console.log('filter check ->',filterRows[key][field], key, field, boxFilter);
                    if (boxFilter) {
                        // parse all values of boxfilter and search for checked cb
                        if (boxFilter.length > 0) {
                            boxFilter.forEach(cb => {
                                // console.log("cb checking: ", key, cb);

                                // get element with field name
                                let fieldInRow = fScope.querySelector('#' + key + ' [name="' + field + '"]');
                                if (fieldInRow == null) { return; }
                                // switch on fieldType...
                                switch (fieldInRow.tagName) {
                                    case 'RADIOBOX' :
                                    case 'CHECKBOXES' :
                                        if (fieldInRow.querySelector('input[value="' + cb + '"]:checked')) {
                                            toBeHidden = false;
                                        }
                                        break;
                                    case 'SELECT' :
                                         if (fieldInRow.querySelector('option[value="' + cb + '"]:checked')) {
                                            toBeHidden = false;
                                        }
                                        break;
                                    case 'CHECKBOXES_IN_TABLE' :
                                        if (fScope.querySelector('#' + key + ' input[value="' + cb + '"]:checked')) {
                                            toBeHidden = false;
                                        }
                                        break;
                                    case 'INPUT' :
                                        let input = fScope.querySelector('#' + key + ' input[name="' + cb + '"]');
                                        console.log('one_checkbox => ', cb, key, input, oneCheckbox);
                                        if (input != null) {
                                            if ((!input.checked && !oneCheckbox) || (input.checked && oneCheckbox)) {
                                                toBeHidden = false;
                                            }
                                        }
                                        break;
                                }
                            })
                        }
                    } else if (filterRows[key][field] == undefined) {
                        // this row has no such column: hidden
                    } else if (filterRows[key][field].tagName == 'DIV') { if (filterRows[key][field].textContent.toLowerCase().indexOf(value.toLowerCase()) != -1) {
                            toBeHidden = false;
                        }
                    } else if (filterRows[key][field].value.toLowerCase().indexOf(value.toLowerCase()) != -1) {
                        toBeHidden = false;
                    }
                } else {
                    // console.log("check all inputs", filterRows[key]);
                    for (var fieldKey in filterRows[key]) {
                        if (filterRows[key][fieldKey].classList.contains('text_editor')) {
                            if (filterRows[key][fieldKey].textContent.toLowerCase().indexOf(value.toLowerCase()) != -1) {
                                toBeHidden = false;
                            }
                        } else if (typeof(filterRows[key][fieldKey].value) != 'undefined' && filterRows[key][fieldKey].value.toLowerCase().indexOf(value.toLowerCase()) != -1) {
                            toBeHidden = false;
                        } else if ((filterRows[key][fieldKey].classList == 'input_type_display' || filterRows[key][fieldKey].classList == 'input_type_display on_db') && filterRows[key][fieldKey].textContent.toLowerCase().indexOf(value.toLowerCase()) != -1) {
                            toBeHidden = false;
                        }
                    }
                }
                let row = fScope.querySelector('#' + key);
                if (row != null) { row.classList.toggle('hidden', toBeHidden)};
            }
        }
    }
    // change totalisers values
    setTotalisers(filter && filter.input && filter.input.closest('modulesplash') ? labScope(filter.input) : editor);
}   

// selector made by filterAdapt for the column chosen (checkboxes, radio, options of a select, one checkbox), null if none
// looked for in the whole filter: some are put after the input, others at the end (after the sorter)
function labFilterWidget () {
    if (!filter || !filter.input) { return null; }
    return filter.input.parentElement.querySelector('one_checkbox, filtercheckboxes, #filterRadiobox, #filterSelect');
}

function filterAdapt () {
    console.log('filter adapt', filter.select.value, filter.input);
    if (filter == null || filter.select == null || filter.input == null) { return }
    // the selector of the column chosen before is removed, the text input is shown again
    let oldWidget = labFilterWidget();
    let hadWidget = oldWidget != null;
    if (oldWidget) { oldWidget.remove(); }
    filter.input.classList.toggle('hidden', false);
    if (filter.select.value == 'none') {

        // filter row and return...
        filterRow();
        return;
    }

    let filterAfterChange = true;
    let rowInput = labScope(filter.select).querySelector('row [name="' + filter.select.value + '"]');
    let newFilter, content;
    if (rowInput == null) { console.log('no input found'); return }
    console.log('input type:', rowInput.tagName);
    let switcher = rowInput.tagName;
    if (rowInput.type == 'checkbox') { switcher = 'CHECKBOX'; }

    switch (switcher) {
        case 'CHECKBOX':
            // I think this case is only when one checkbox is setted for one column... => trigger (should be named trigger ;)
            // hide filter input text
            filter.input.classList.toggle('hidden', true);
            // actually only case detected is in a table...
            // create a checkbox
            let cbCont = document.createElement('one_checkbox');
            cbCont.classList.add('oneCheckbox');
            let cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.classList.add('alone');
            cbCont.appendChild(cb);
            filter.input.after(cbCont);
            break;
        case 'CHECKBOXES' :
        case 'CHECKBOXES_IN_TABLE':
            // hide filter input text
            filter.input.classList.toggle('hidden', true);

            // get all checkboxes and labels
            let allI, allL;
            if (rowInput.tagName == 'CHECKBOXES') {
                allI = rowInput.querySelectorAll('input');
                allL = rowInput.querySelectorAll('label');
            } else {
                allI = labScope(rowInput).querySelectorAll('#row_' + rowInput.getAttribute('row') + ' [checkbox_in_table="' + rowInput.id + '"]');
                allL = labScope(rowInput).querySelectorAll('headerrow [name="' + rowInput.getAttribute('name') + '"]');
            }

            // create a checkboxes filter container ;)
            let cbfc = document.createElement('filterCheckBoxes');
            
            // both allI and allL must have the same count of entries !
            console.log('checkboxes:', allI, 'labels:', allL);
            // create the filter
            if (allI.length == 0 || allL.length != allI.length) {return; }
            for (let i = 0; i < allI.length; i++) {
                // create entity containert
                let item = document.createElement('div');
                let newCB = allI[i].cloneNode(true);
                newCB.checked = false;
                newCB.id = 'IN_' + i;
                item.appendChild(newCB);
                let newLabel
                if (allL[i].tagName == 'LABEL') {
                    newLabel = allL[i].cloneNode(true);
                } else {
                    newLabel = document.createElement('label');
                    newLabel.innerHTML = allL[i].innerHTML;
                }
                newLabel.htmlFor = 'IN_' + i;
                item.appendChild(newLabel);
                cbfc.appendChild(item);
            }
            filter.input.after(cbfc);
            break;
        case 'RADIOBOX' :
             // hide filter input text
            filter.input.classList.toggle('hidden', true);

            // get all radiobox content and copy them after select
            newFilter = rowInput.cloneNode(true);
            filter.input.parentElement.appendChild(newFilter);

            // remove all ids and get change event !
            newFilter.id = "filterRadiobox";
            content = newFilter.querySelectorAll('input, label');
            if (content.length > 0) {
                let counter = 0;
                content.forEach(c => {
                    if (c.tagName == 'INPUT') {
                        c.checked = false;
                        c.id = 'IN_' + counter;
                        c.type = 'checkbox';
                    } else if (c.tagName == 'LABEL') {
                        c.htmlFor = 'IN_' + counter;
                        counter++;
                    }

                })                    
            }
            break;
        case 'SELECT':
            // here we have to get all options of select and transform them into checkboxes !
            console.log('Select choosen => creating checkboxes');
            // get all options content and copy them after select
            selectOptions = rowInput.querySelectorAll('option');
            if (selectOptions.length == 0) {
                console.log('Select to filter: no options found');
                return;
            }

            newFilter = document.createElement('checkboxes');
            newFilter.id = 'filterSelect';
            selectOptions.forEach(o => {
                if (!o.disabled) {
                    let nod = document.createElement('div');
                    nod.classList = 'horizontal';
                    let nodI = document.createElement('input');
                    nodI.type = 'checkbox';
                    nodI.value = o.value;
                    nodI.id = o.id;
                    let nodL = document.createElement('label');
                    nodL.htmlFor = o.id;
                    nodL.textContent = o.textContent;
                    nod.appendChild(nodI);
                    nod.appendChild(nodL);
                    newFilter.appendChild(nod);
                }
            })

            // hide filter input text
            filter.input.classList.toggle('hidden', true);
            
            // add new filter
            filter.input.parentElement.appendChild(newFilter);
            break;
        default :
            // text input (shown again above): filter with its text
            if (hadWidget) {
                filterAfterChange = false;
            }
            break;
    }

    // filter row
    if (filterAfterChange) {
        filterRow(true);
    } else {
        filterRow();
    }

}


function restoreRow (toRestoreButton) {
    let ta = toRestoreButton.getAttribute('index');
    let ro = toRestoreButton.getAttribute('row');
    console.log('start restroe row', ta, ro, toRestoreButton);
    if (ta == null) { console.log('index not defined'); return; }
    let f = new FormData();
    f.append('to_do', 'restore_row');
    f.append('index', ta);
    f.append('row', ro);
    labAppendPage(f, toRestoreButton);
    let scope = labScope(toRestoreButton);
    ajaxPost(labSwapUrl, f, function (r) {
        if (r == 'ko-not_logged') {
            window.location.href = ''
        } else if (r.substr(0, 2) == 'ok') {
            // restore row
            let toRest = scope.querySelector('row[id="row_' + ro + '"]');
            if (toRest != null) {
                toRest.removeAttribute('logical_deleted');
                // remove restore button
                let restBut = toRest.querySelector('restore');
                if (restBut != null) {
                    restBut.parentElement.removeChild(restBut);
                }
            } else {
                console.log('Element not found : row_' + ro)
            }

            return;
        } else {
            throwMessage(r.substr(3));
            return;
        }
    })
}

// DUPLICATE WARNING (modules/inc/duplicates.php): the rows that look like the new one, the user confirms
function labDuplicatesConfirm (json) {
    let found = [];
    try { found = JSON.parse(json); } catch (e) { return false; }
    let lines = found.map(d => {
        let detail = typeof d.detail == 'object' && d.detail !== null ? labPickLang(d.detail) : d.detail;
        return '• ' + d.label + (detail ? ' (' + detail + ')' : '');
    });
    return confirm(labT('duplicates.found') + '\n\n' + lines.join('\n') + '\n\n' + labT('duplicates.save_anyway'));
}

// DELETE AS AN ENTRY ERROR (modules/inc/delete_cascade.php, super-admins: laboSuperAdmin, modules/labo_page.php): the
// delete button asks first: delete, or delete as an entry error (the row and everything linked to it, after a list)
function labDeleteChoice (toDeleteButton) {
    if (typeof laboSuperAdmin === 'undefined' || !laboSuperAdmin) { deleteRow(toDeleteButton); return; }
    let d = document.createElement('div');
    d.className = 'lab_delete_choice';
    d.innerHTML = '<div class="lab_delete_box" role="dialog"><p></p><div class="lab_delete_buttons">'
        + '<button type="button" data-choice="delete"></button><button type="button" data-choice="cascade"></button><button type="button" data-choice="cancel"></button></div></div>';
    labSetText(d.querySelector('p'), 'delete_choice.question');
    labSetText(d.querySelector('[data-choice="delete"]'), 'delete_choice.delete');
    labSetText(d.querySelector('[data-choice="cascade"]'), 'delete_choice.cascade');
    labSetText(d.querySelector('[data-choice="cancel"]'), 'delete_choice.cancel');
    d.addEventListener('click', (e) => {
        let b = e.target.closest('button');
        if (b == null && e.target !== d) { return; }
        d.remove();
        if (b == null || b.dataset.choice == 'cancel') { return; }
        if (b.dataset.choice == 'delete') { deleteRow(toDeleteButton); } else { labDeleteCascade(toDeleteButton); }
    });
    document.body.appendChild(d);
    d.querySelector('[data-choice="delete"]').focus();
}

function labDeleteCascade (toDeleteButton) {
    let f = new FormData();
    f.append('to_do', 'delete_row');
    f.append('index', toDeleteButton.getAttribute('index'));
    f.append('row', toDeleteButton.getAttribute('row'));
    f.append('cascade', 'preview');
    labAppendPage(f, toDeleteButton);
    ajaxPost(labSwapUrl, f, function (r) {
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 3) != 'ok-') { throwMessage(r.substr(3)); return; }
        let p = null;
        try { p = JSON.parse(r.substr(3)); } catch (e) { return; }
        if (p.error) { alert(labT('delete_choice.not_possible') + '\n' + p.error); return; }
        let text = labT('delete_choice.will_delete') + '\n' + p.delete.map(t => '• ' + t).join('\n');
        if (p.keep.length > 0) { text += '\n\n' + labT('delete_choice.kept') + '\n' + p.keep.map(t => '• ' + t).join('\n'); }
        if (!confirm(text + '\n\n' + labT('delete_choice.confirm'))) { return; }
        f.set('cascade', 'run');
        ajaxPost(labSwapUrl, f, function (r2) {
            if (r2 == 'ko-not_logged') { window.location.href = ''; return; }
            if (r2.substr(0, 2) != 'ok') { throwMessage(r2.substr(3)); return; }
            // the page again: rows of several modules are gone
            let splash = typeof labSplashOf === 'function' ? labSplashOf(toDeleteButton) : null;
            if (splash != null) { labModuleSplashReload(splash); } else { setTable(generator); }
        });
    });
}

function deleteRow (toDeleteButton) {
    let ta = toDeleteButton.getAttribute('index');
    let ro = toDeleteButton.getAttribute('row');
    console.log('start delete row', ta, ro, toDeleteButton);
    if (ta == null) { console.log('index not defined'); return; }
    let f = new FormData();
    f.append('to_do', 'delete_row');
    f.append('index', ta);
    f.append('row', ro);
    labAppendPage(f, toDeleteButton);
    let scope = labScope(toDeleteButton);
    ajaxPost(labSwapUrl, f, function (r) {
        if (r == 'ko-not_logged') {
            window.location.href = ''
        } else if (r.substr(0, 2) == 'ok') {
            if (r.substr(0,5) == 'ok-rs') {
                // throw function from string
                let f = r.substr(6);
                let v = false;
                if (f.indexOf('|') != -1) {
                    f = f.split('|');
                    v = f[1];
                    f = f[0];
                }
                console.log('throw function : ', f, v);
                if (typeof(window[f]) == 'function') {
                    if (v) {
                        window[f](v);
                    } else {
                        window[f]();
                    }
                }
            }
            let toDel = scope.querySelector('row[id="row_' + ro + '"]');
            if (toDel != null) {
                toDel.parentElement.removeChild(toDel);
            } else {
                console.log('Element not found : row_' + ro)
            }
            return;
        } else {
            throwMessage(r.substr(3));
            return;
        }
    })
}

function checkGlobalSaving () {
    // search global saving button
    console.log('check global save button');
    let sa = document.getElementById('save_all');
    if (sa == null || sa.getAttribute('not') != null) { return; }
    let sb = document.querySelectorAll('save:not([id="save_all"]):not([not])');
    if (sb.length == 0) { sa.setAttribute('not', ''); }
}

function saveRow (toSaveButton) {
    return new Promise((resolve) => {
        if (toSaveButton.getAttribute('not') != null) { return;}
        // alert if click is on save_all button
        let row = toSaveButton.getAttribute('row');
        if (row == null) {console.log('row not defined'); return; }
        let index = toSaveButton.getAttribute('index')
        if (index == null) {console.log('index not defined'); return; }
        console.log('start save row', row);
        const rowElement = toSaveButton.closest('row');
        const invalidDisplayEditor = rowElement && rowElement.querySelector('.generator-display-editor[data-invalid="true"]');
        if (invalidDisplayEditor) {
            invalidDisplayEditor.querySelector('[role="alert"]').textContent = 'Corrigez le JSON invalide avant l’enregistrement.';
            resolve(false);
            return;
        }

        // check required
        let required = labScope(toSaveButton).querySelectorAll('#row_' + row + ' [required]');
        if (required.length > 0) {
            let ok = true;
            console.log('required: ', required);
            required.forEach((r) => { 
                if (!r.reportValidity()) { ok = false };
            });
            if (!ok) { console.log('empty required found => return'); return; } else { console.log('no empty required going forward');}

        }

        if (row.indexOf('new_row') != -1 && labScope(toSaveButton).querySelectorAll('.save_row.clickable:not(.not)').length > 1) {
            if (!confirm('Attention ! En validant une ligne nouvellement créée, vous perdrez les modifications faites sur les autres lignes ! Voulez-vous continuer ?')) {
                return;
            }
        }
        let s = getAllInputs(row, toSaveButton);
        // a saved row sends only the fields changed since it was shown (or last saved): another view of the same row
        // (a splash, the page under it) changed and saved in between is not written back with old values
        // (labInputChanged); a new row sends everything
        if (s && row.indexOf('new_row') == -1 && rowElement) {
            s = s.filter(i => labInputChanged(i, rowElement));
            if (s.length == 0 && Object.keys(plugins.saveRow).length == 0) {
                toSaveButton.setAttribute('not', '');
                checkGlobalSaving();
                resolve(true);
                return;
            }
        }
        if (s) {
            let f = new FormData();
            f.append('to_do', 'save_row');
            f.append('row_id', row);
            f.append('index', index);
            labAppendPage(f, toSaveButton);
            s.forEach(i => {
                if (i.tagName == 'CHECKBOXES' || i.tagName == 'CHECKBOXES_IN_TABLE') {
                    if (i.getAttribute('save_method') !== null) {
                        f.append(i.getAttribute('name'), getStringFromCheckboxes(i))
                    } else {
                        t = getTabFormCheckboxes(i);
                        console.log('receveveid checkboxes tab: ', t, Object.keys(t), t.length);
                        if (Object.keys(t).length > 0){
                            Object.keys(t).forEach((k) => {
                                console.log(k, t[k]);
                                f.append(k, t[k]);
                            })
                        }
                    }
                } else if (i.tagName == 'SELECT' && i.getAttribute('multiple') !== null) {
                    let selectedOptions = i.querySelectorAll('option:checked');
                    if (selectedOptions.length == 0) {
                        f.append(i.name, '')
                    } else {
                        let values = '';
                        selectedOptions.forEach((o) => {
                            values += values.length > 0 ? ',' : '';
                            values += o.value;
                        })
                        f.append(i.name, values);
                    }
                } else if (i.classList.contains('text_editor')) {
                    // f.append(i.getAttribute('name'), window['quill_editor_' + i.id].getSemanticHTML());
                    f.append(i.getAttribute('name'), window['quill_editor_' + i.id].root.innerHTML);
                } else if (i.classList.contains('json_editor')) {
                    if (i.value != null && i.value != '') {
                        // closed json: a plain text is converted (js/field_opener.js), a free json not valid is sent as it is
                        f.append(i.name, typeof labJsonFieldValue === 'function' ? labJsonFieldValue(i) : JSON.stringify(JSON.parse(i.value)));
                    } else {
                        f.append(i.name, null);   
                    }
                } else if (i.type == 'file') {
                    console.log('uploading files:', i.files);
                    for (let j = 0; j < i.files.length; j++) {
                        f.append(i.name + '[]', i.files[j]);
                    }
                } else if (i.type != 'radio') {
                    f.append(i.name, i.value)
                } else if (i.checked) {
                    // column of the radio (its name is unique in the page: column_row_token)
                    f.append(i.getAttribute('column') || i.name.substr(0, i.name.lastIndexOf('_')), i.value);
                }
            })

            // add plugins action (saveRow)
            let formPlugin = [];
            if (Object.keys(plugins.saveRow).length > 0) {
                Object.values(plugins.saveRow).forEach(p => {
                    if (typeof(window[p]) == 'function') {
                        let toAppend = window[p](row);
                        console.log('received from plugin : ', toAppend)
                        if (toAppend) { formPlugin.push(toAppend); }
                    }
                })
            }
            if (formPlugin.length > 0) {
                formPlugin.forEach(fp => {
                    if (Array.isArray(fp)) {
                        Object.keys(fp).forEach(a => {
                            f.append(a, fp[a]);
                        })
                    }
                })
            }
            
            if (Array.from(f.keys()).length == 3) {
                // nothing to save
                console.log('nothing to save');
                toSaveButton.setAttribute('not', '');
                checkGlobalSaving();
                return;
            }

            // see_as management
            let seeAs = labSeeAs(toSaveButton);
            if (seeAs != null && seeAs.getAttribute('basis_user') != seeAs.value) {
                f.append('see_as', seeAs.value);
            }

            let saveAnswer;
            ajaxPost(labSwapUrl, f, saveAnswer = function (r, req) {
                console.log(r);
                if (r.substr(0, 2) == 'ok') {
                    // the values saved are the new reference of the row; the other views of it on the screen
                    if (row.indexOf('new_row') == -1 && rowElement) { labRowCommit(rowElement); }
                    labRefreshOtherViews(req ? req.getResponseHeader('X-Labo-Modules') : null, toSaveButton);
                    // saved, but not a row of the date of the content (e.g. a child who arrives next year): shown from its date
                    if (req && req.getResponseHeader('X-Labo-Other-Date')) { throwMessage(labT('view_date.other_date')); }
                }
                if (r.indexOf('ko-duplicates|') === 0) {
                    // a new row that looks like existing rows (modules/inc/duplicates.php): saved only if confirmed
                    if (labDuplicatesConfirm(r.substr(14))) {
                        f.set('labo_confirm_duplicates', '1');
                        ajaxPost(labSwapUrl, f, saveAnswer);
                    } else {
                        resolve(false);
                    }
                    return;
                }
                if (r == 'ko-not_logged') {
                    window.location.href = ''
                } else if (r.indexOf('updatePage') != -1) {
                    updatePage();
                } else if (r.substr(0, 2) == 'ok') {
                    if (r.substr(0, 5) == 'ok-rv') {
                        let returnValues = JSON.parse(r.substr(6));
                        console.log('modifying elements', returnValues);
                        if (Object.keys(returnValues).length > 0) {
                            for (var i = 0; i < Object.keys(returnValues).length; i++) {
                                let elt = document.querySelector('row[id="row_' + row + '"] [column="' + Object.keys(returnValues)[i] +'"]');
                                console.log('looking for [column="' + Object.keys(returnValues)[i] +'"]', elt);
                                if (elt != null) {
                                    switch (elt.tagName) {
                                        case 'DIV' :
                                            elt.innerHTML = returnValues[Object.keys(returnValues)[i]];
                                            break;
                                        case 'INPUT' :
                                            elt.value = returnValues[Object.keys(returnValues)[i]];
                                            break;
                                        case 'IMG' :
                                            elt.src = returnValues[Object.keys(returnValues)[i]];
                                    }
                                }
                            }
                        }
                        if (rowElement) { labRowCommit(rowElement); }
                        toSaveButton.setAttribute('not', '');
                        checkGlobalSaving();
                    } else if (r.substr(0,5) == 'ok-rs') {
                        // throw function from string
                        toSaveButton.setAttribute('not', '');
                        checkGlobalSaving();
                        let f = r.substr(6);
                        let v = false;
                        if (f.indexOf('|') != -1) {
                            f = f.split('|');
                            v = f[1];
                            f = f[0];
                        }
                        console.log('throw function : ', f, v);
                        if (typeof(window[f]) == 'function') {
                            if (v) {
                                window[f](v);
                            } else {
                                window[f]();
                            }
                            return;
                        }
                    } else if (row.indexOf('new_row') != -1) {
                        // reload the open view: the splash of the row (js/module_splash.js), the module, or the whole page
                        // in page_with_modules
                        let savedSplash = typeof labSplashOf === 'function' ? labSplashOf(toSaveButton) : null;
                        // a page splash opened to add a row (res.after_new, a function of a plugin): it shows the row saved
                        let afterNew = savedSplash && savedSplash.labRes ? window[savedSplash.labRes.after_new] : null;
                        let savedModule = toSaveButton.closest('module');
                        let newId = req ? req.getResponseHeader('X-Labo-Row') : null;
                        let otherDate = req ? req.getResponseHeader('X-Labo-Other-Date') : null;
                        if (otherDate && savedSplash != null && savedSplash.labRes && savedSplash.labRes.add) {
                            // page opened to add a row, the row is of another date: nothing more to show at this date
                            toSaveButton.setAttribute('not', '');
                            checkGlobalSaving();
                            labModuleSplashClose(savedSplash);
                        } else if (typeof afterNew == 'function' && newId && savedModule && savedModule.getAttribute('key') == 'module_' + savedSplash.labRes.module) {
                            toSaveButton.setAttribute('not', '');
                            checkGlobalSaving();
                            afterNew(savedSplash, newId);
                        } else if (savedSplash != null) { labModuleSplashReload(savedSplash); } else { setTable(generator); }
                     } else {
                        toSaveButton.setAttribute('not', '');
                        checkGlobalSaving();
                    }
                    return;
                } else {
                    throwMessage(r.substr(3));
                    return;
                }
            })
        }
    })
}

// SEVERAL VIEWS OF THE SAME ROW (a page splash leaves the page under it usable, js/module_splash.js)
// a field changed since the row was shown: its value against the value of the html (defaultValue, defaultSelected,
// defaultChecked, set again by labRowCommit after a save); a field whose change can't be seen (hidden input: its
// value is its default, rich text) is always sent
function labInputChanged (i, rowElement) {
    if (i.tagName == 'CHECKBOXES') {
        return [...i.querySelectorAll('input[type="checkbox"]')].some(c => c.checked !== c.defaultChecked);
    }
    if (i.tagName == 'CHECKBOXES_IN_TABLE') {
        return [...rowElement.querySelectorAll('[checkbox_in_table="' + CSS.escape(i.id) + '"]')].some(c => c.checked !== c.defaultChecked);
    }
    if (i.tagName == 'SELECT') { return [...i.options].some(o => o.selected !== o.defaultSelected); }
    if (i.tagName == 'TEXTAREA') { return i.value !== i.defaultValue; }
    if (i.tagName != 'INPUT') { return true; }
    if (i.type == 'hidden') { return true; }
    if (i.type == 'file') { return i.files.length > 0; }
    if (i.type == 'radio') {
        return [...rowElement.querySelectorAll('input[type="radio"][name="' + CSS.escape(i.name) + '"]')].some(c => c.checked !== c.defaultChecked);
    }
    return i.value !== i.defaultValue;
}

// the values of a row just saved become its reference (labInputChanged)
function labRowCommit (rowElement) {
    rowElement.querySelectorAll('input, textarea, select').forEach(i => {
        if (i.tagName == 'SELECT') {
            [...i.options].forEach(o => { o.defaultSelected = o.selected; });
        } else if (i.type == 'checkbox' || i.type == 'radio') {
            i.defaultChecked = i.checked;
        } else if (i.type != 'file' && i.type != 'hidden') {
            i.defaultValue = i.value;
        }
    });
}

// after a save: the modules showing the tables written (header X-Labo-Modules, modules/inc/save_related.php
// labo_modules_showing), open elsewhere on the screen (editor, splashes, reduced splashes too), are loaded again;
// a module with unsaved changes is not touched: a note on it tells the data changed and offers to load it again
function labRefreshOtherViews (header, source) {
    if (!header) { return; }
    let ids = header.split(',').filter(x => x !== '');
    if (ids.length == 0) { return; }
    let own = source.closest('module');
    document.querySelectorAll('module[index]').forEach(m => {
        if (m === own || m.hasAttribute('unloaded') || !ids.includes(m.getAttribute('index'))) { return; }
        if (m.querySelector('save:not([not]):not([all])')) { labStaleNote(m); return; }
        labReloadModule(m);
    });
}

function labReloadModule (m) {
    if (m.hasAttribute('page')) { labSectionLoad(m); return; }
    // module of a module splash (no page): the splash again
    let splash = typeof labSplashOf === 'function' ? labSplashOf(m) : null;
    if (splash != null) { labModuleSplashReload(splash); }
}

function labStaleNote (m) {
    if (m.querySelector(':scope > .lab_stale')) { return; }
    let n = document.createElement('div');
    n.className = 'lab_stale';
    n.setAttribute('role', 'status');
    n.innerHTML = '<span></span><button type="button"></button>';
    labSetText(n.querySelector('span'), 'stale.text');
    labSetText(n.querySelector('button'), 'stale.reload');
    n.querySelector('button').addEventListener('click', () => {
        if (m.querySelector('save:not([not]):not([all])') && !confirm(labT('stale.confirm'))) { return; }
        labReloadModule(m);
    });
    m.prepend(n);
}

async function saveAll() {
    let allSaveButtons = document.querySelectorAll('save:not([not]):not(#save_all');
    if (allSaveButtons.length > 0) {
        for await (const b of allSaveButtons) {
            saveRow(b);
        }
    }
}

// el: the changed input, its module is where the save button of the row is looked for
function defineToSave (r, el = null) {
    if (r == null) { return;}
    console.log('define to save function r -> ', r);
    let scope = el != null ? labScope(el) : document;
    let s;
    if (r.indexOf('new_row') == -1) {
        s = scope.querySelector('save[id$="_' + r + '"]:not([id*="new_row_"]');
    } else {
        s = scope.querySelector('save[id$="_' + r + '"]');
    }
    let change = true;
    if (s != null && s.getAttribute('not') !== null) {
        if (Object.keys(plugins.inputsChange).length > 0) {
            Object.keys(plugins.inputsChange).forEach(p => {
                if (typeof(window[plugins.inputsChange[p]]) == 'function') {
                    change = window[plugins.inputsChange[p]]()
                }
            })
        }
        if (change) {
            s.removeAttribute('not');
            let as = scope.querySelector('save[all]') || document.querySelector('save[all]');
            if (as != null && as.getAttribute('not') !== null){
                as.removeAttribute('not');
            }
        }
    }
    setTotalisers(el != null && el.closest && el.closest('modulesplash') ? labScope(el) : editor);
}

let filter = false;
function setEditor(row = false) {
    console.log('setting editor : row = ', row);
    filterRows = false;
    filter = false;
    sortingBasis = [];
    sortingContainer = [];
    sorting = false;
    sortingScope = null;
    let inputsToSet = false;
    if (row) {
        inputsToSet = row.querySelectorAll('input, select, textarea, div.text_editor, listfilegalery');
    } else {
        inputsToSet = editor.querySelectorAll('row input, row select, row textarea, row div.text_editor, row listfilegalery');
    }
    if (inputsToSet.length > 0) {
        inputsToSet.forEach(i => {
            if (i.id == 'filter_value' || i.id == 'filter_select') { return; }
            if (i.classList.contains('text_editor')) { 
                let t = false;
                if (i.getAttribute('content') != null) {
                    t = i.getAttribute('content');
                }
                ph = '';
                if (i.getAttribute('placeholder') != null) {
                    ph = i.getAttribute('placeholder');
                }
                let opt = {
                  // debug: 'info',
                  modules: {
                    toolbar: [
                      ['bold', 'italic', 'underline', 'strike'],        // toggled buttons
                      ['blockquote', 'code-block'],
                      ['link', 'image', 'video', 'formula'],

                      [{ 'header': 1 }, { 'header': 2 }],               // custom button values
                      [{ 'list': 'ordered'}, { 'list': 'bullet' }, { 'list': 'check' }],
                      [{ 'script': 'sub'}, { 'script': 'super' }],      // superscript/subscript
                      [{ 'indent': '-1'}, { 'indent': '+1' }],          // outdent/indent
                      [{ 'direction': 'rtl' }],                         // text direction

                      //[{ 'size': ['small', false, 'large', 'huge'] }],  // custom dropdown
                      [{ 'header': [1, 2, 3, 4, 5, 6, false] }],

                      [{ 'color': [] }, { 'background': [] }],          // dropdown with defaults from theme
                      [{ 'align': [] }],

                      ['clean']                                         // remove formatting button
                    ],
                    //imageDrop: true,
                    resize: { locale : {}}
                    },
                  placeholder: ph,
                  theme: 'snow'
                };
               
                // get element
                let elt = document.getElementById('te_' + i.id);
                window['quill_editor_' + i.id] = new Quill(elt, opt);
                if (t) {
                    window['quill_editor_' + i.id].container.firstElementChild.innerHTML = t;
                }
                window['quill_editor_' + i.id].on('text-change', (d,o) => {
                    console.log("quill event !", elt, d,o, o.ops[0].insert);
                    if ( o.ops[0].insert != "\n") {
                        defineToSave(elt.parentElement.getAttribute('row'), elt);
                    }
                });
            }

            if (i.classList.contains('json_editor') && i.value.length > 0) {
                try {
                    i.value = JSON.stringify(JSON.parse(i.value), undefined, 4);
                } catch (error) {
                    console.warn('Invalid JSON in editor field', i.name, error);
                }
            }
            // input / keyup / change of the fields: delegated events (labRowFieldChange, below setEditor)
        })
    }
    // json and lang_text fields shown closed, edited in a splash (js/field_opener.js)
    if (typeof labSetupOpeners === 'function') {
        labSetupOpeners(row || editor);
    }
    // input ai: button "generate with AI" (js/field_opener.js)
    if (typeof labSetupAiInputs === 'function') {
        labSetupAiInputs(row || editor);
    }
    if (typeof setupGeneratorDisplayEditors === 'function') {
        setupGeneratorDisplayEditors(row || editor);
    }
    // checkboxes (checkboxes, checkboxes_in_table): delegated events (below setEditor)
    // buttons of the rows (function="..."), expandables, sorter: delegated events (below setEditor)

    if (!row) {
        filterElements = editor.querySelectorAll('#filter_select, filter input');
        if (filterElements.length > 0) {
            filter = [];
            filterElements.forEach((f) => {
                // change / keyup: delegated events (below setEditor)
                if (f.tagName == 'SELECT') {
                    filter.select = f;
                } else {
                    filter.input = f;
                }
            })
        }

    }

    if (Object.keys(plugins.setEditor).length > 0) {
        Object.values(plugins.setEditor).forEach(p => {
            if (typeof(window[p]) == 'function') {
                window[p](row);
            }
        })
    }

    // header inputs "complete all" (id ..._complete_all_filtred / _unfiltred): emptied, events delegated (below setEditor)
    editor.querySelectorAll('*[id*="_complete_all_"]:not([type="checkbox"])').forEach(ca => { ca.value = null; });

    // set headertabs (tabs of the rows of a module, and tabs of the modules of a page)
    setModuleTabs();

    // add totalisers
    setTotalisers();

    // js_include of the generator lines, once the content is displayed
    runGeneratorScripts(editor);

    // security save: rows of this content with changes kept in the session (js/drafts.js)
    if (typeof labDraftOffer === 'function' && (!row || row.tagName == 'MODULE')) { labDraftOffer(row || editor); }
}

// DELEGATED EVENTS of the rows and filters (js/labo_events.js): one listener per type for the whole page,
// so the rows loaded later work without attaching anything

// fields of the rows: a change marks the row to be saved
// not the filters (they hold clones of row checkboxes) nor the visual display editor (it writes its own textarea)
const labRowFieldSelector = 'row input, row select, row textarea, row div.text_editor, row listfilegalery';
function labRowField (el) {
    return el.id != 'filter_value' && el.id != 'filter_select' && !el.closest('filter') && !el.closest('.generator-display-editor');
}
function labRowFieldChange (el) {
    if (!labRowField(el)) { return; }
    defineToSave(el.getAttribute('row'), el);
}
labOn('input', labRowFieldSelector, labRowFieldChange);
labOn('keyup', labRowFieldSelector, labRowFieldChange);
labOn('change', labRowFieldSelector, (el) => {
    if (!labRowField(el)) { return; }
    if (el.type == 'number') {
        // keep the value in min / max / step
        if (el.getAttribute('max') != undefined && el.value > el.getAttribute('max')) {
            el.value = el.getAttribute('max');
        }
        if (el.getAttribute('min') != undefined && el.value < el.getAttribute('min')) {
            el.value = el.getAttribute('min');
        }
        if (el.getAttribute('step') != undefined && el.value / el.getAttribute('step') != parseInt(el.value / el.getAttribute('step'))) {
            el.value = parseInt(el.value / el.getAttribute('step')) * el.getAttribute('step');
        }
    }
    defineToSave(el.getAttribute('row'), el);
});

// groups of checkboxes (db_checkboxes): the row is the one of the group
labOn('change', 'row checkboxes input[type="checkbox"]', (el) => {
    if (!labRowField(el)) { return; }
    let group = el.closest('checkboxes');
    defineToSave(group.getAttribute('row'), group);
});
labOn('change', 'row [checkbox_in_table]', (el) => {
    if (!labRowField(el)) { return; }
    let id = el.getAttribute('checkbox_in_table');
    let group = [...labScope(el).querySelectorAll('checkboxes_in_table')].find(g => g.id == id);
    if (group) { defineToSave(group.getAttribute('row'), group); }
});

// filters: the filter used is the one of the event (filter.select / filter.input read by filterRow and filterAdapt)
function labFilterContext (el) {
    let f = el.closest('filter');
    let select = f ? f.querySelector('#filter_select') : null;
    let input = f ? f.querySelector('#filter_value') : null;
    if (select == null || input == null) { return false; }
    if (!filter || filter.select !== select) {
        filter = [];
        filter.select = select;
        filter.input = input;
        filterRows = false;
    }
    return true;
}
labOn('change', 'filter #filter_select', (el) => { if (labFilterContext(el)) { filterAdapt(); } });
labOn('keyup', 'filter #filter_value', (el) => { if (labFilterContext(el)) { filterRow(); } });
// checkboxes / radios made by filterAdapt for a column (checkboxes, radio, select, one checkbox)
labOn('change', 'filter input', (el) => {
    if (el.id == 'filter_value') { return; }
    if (labFilterContext(el)) { filterRow(); }
});

// buttons of the editor and of the rows: the attribute function names the function called with the button
// (addRow, saveRow, editFileList, getPdf, tableExport...); only in the editor and the splash (the global
// splashcloser and the buttons of the top bar have their own listeners and no function attribute)
labOn('click', ':is(add, save, edit, editrow, refresh, remove, restore, splashcloser, exit, home, locked, unlocked, .other_buttons)[function]', (el, e) => {
    if (!el.closest('editor, splashanchor, splashcontainer, modulesplash')) { return; }
    if (el.parentElement.tagName != 'A') {
        e.stopPropagation();
        e.preventDefault();
    }
    if (el.getAttribute('not')) { return; }
    let f = el.getAttribute('function');
    console.log('click on', el, '=>', f);
    // delete of a saved row: super-admins choose delete or delete as an entry error (labDeleteChoice)
    if (f == 'deleteRow' && String(el.getAttribute('row')).indexOf('new_row') == -1) {
        labDeleteChoice(el);
        return;
    }
    if (typeof(window[f]) == 'function') {
        window[f](el);
    } else {
        console.log('function ' + f + ' not defined');
    }
});

// menu: tabs of the roles and blocs (pages / generator lines)
labOn('click', 'menu tab[role]', (el) => {
    if (el.getAttribute('activeRole') == null) { activeRole(el.getAttribute('role')); }
});
// a middle click, or ctrl / cmd + click, on a menu entry or a homepage tile: the page in a new tab, the address
// ending with #bloc=<role>/<index> (read by setup, labTabAsked)
function labOpenInTab (b) {
    if (b == null || !b.hasAttribute('index')) { return; }
    window.open(location.pathname + location.search + '#bloc=' + encodeURIComponent(b.getAttribute('role') || '') + '/' + encodeURIComponent(b.getAttribute('index')), '_blank', 'noopener');
}
function labTabAsked () {
    let m = location.hash.match(/^#bloc=([^\/]*)\/(.+)$/);
    if (m == null) { return null; }
    let role, index;
    try { role = decodeURIComponent(m[1]); index = decodeURIComponent(m[2]); } catch (e) { return null; }
    let b = document.querySelector('menu bloc[role="' + CSS.escape(role) + '"][index="' + CSS.escape(index) + '"]');
    return b != null && document.querySelector('menu tab[role="' + CSS.escape(role) + '"]') != null ? {'role': role, 'index': index} : null;
}
function labTabEntry (el) {
    return el.matches('bloc') ? el : labMenuEntry(el.dataset.index);
}
labOn('auxclick', 'menu bloc[index], #labo_home_tiles .home_tile', (el, e) => {
    if (e.button == 1) { e.preventDefault(); labOpenInTab(labTabEntry(el)); }
});
// no autoscroll of the middle button on the entries
labOn('mousedown', 'menu bloc[index], #labo_home_tiles .home_tile', (el, e) => { if (e.button == 1) { e.preventDefault(); } });
labOn('click', 'menu bloc[index]', (el, e) => {
    if (e.ctrlKey || e.metaKey) { e.preventDefault(); e.stopPropagation(); labOpenInTab(labTabEntry(el)); }
});
labOn('click', 'menu bloc[index]', (el) => {
    if (el.getAttribute('activeTable') == null) {
        activeBloc(el.getAttribute('index'));
        setTable(el.getAttribute('index'));
    }
});

// see as selector of a module (moved to the top bar by labSetContent)
labOn('change', '#bar_see_as select', (el) => { setTable(generator, el.value); });

// tabs of the modules of a page (top bar) and tabs inside a module
labOn('click', '#bar_modules headertabs.module_tabs headertab', (el) => {
    if (el.getAttribute('active') == null) { labShowModule(el.getAttribute('key')); }
});
labOn('click', 'headertabs:not(.module_tabs) headertab', labHeaderTabClick);

// header inputs "complete all": the value is copied to the column of all the rows (filtred: the rows shown only)
function labCompleteAll (ca, value) {
    let n = ca.getAttribute('column');
    let t = ca.id.substr(ca.id.lastIndexOf('_') + 1);
    let s;
    if (t == 'filtred') { s = ':not(.hidden)'; } else if (t == 'unfiltred') { s = ''; } else { return; }
    let txt = ca.getAttribute('confirm_name') != null ? ' ' + ca.getAttribute('confirm_name') : '';
    if (!confirm('En modifiant cette valeur, les colonnes' + txt + ' de toutes les lignes affichées vont être mise à la même valeur. Sans sauvegarder, un rafraîchissement de la page (F5) remettra la page dans son état initial. Voulez-vous poursuivre ?')) { return; }
    let toComplete = labScope(ca).querySelectorAll('row' + s + ' [name="' + n + '"]');
    console.log('input to complete', toComplete, s, n);
    toComplete.forEach(tc => {
        if (ca.type == 'checkbox') { tc.checked = value; } else { tc.value = value; }
        // bubbles: the delegated change of the row fields marks the rows to be saved
        tc.dispatchEvent(new Event('change', { bubbles: true }));
    });
}
labOn('change', 'input[type="checkbox"][id*="_complete_all_"]', (el) => {
    labCompleteAll(el, el.checked);
    el.checked = false;
});
labOn('keyup', '[id*="_complete_all_"]:not([type="checkbox"])', (el, e) => {
    if (e.key == 'Enter') { labCompleteAll(el, el.value); }
});

// blocks shown / reduced by a click (the first child stays visible)
labOn('click', '.expandable', (el) => { el.classList.toggle('reduced'); });

// sorter of the filter bar: sorts the rows of its module
labOn('change', 'filter #sorter_select', (el) => {
    let indicator = el.closest('filter').querySelector('sorterindicator');
    if (indicator == null) { return; }
    console.log('requesting sort :', el.value);
    indicator.classList.toggle('desc', false);
    if (el.value == 'none') {
        indicator.classList.toggle('hidden', true);
        sort('clear', false, labScope(el));
    } else {
        indicator.classList.toggle('hidden', false);
        sort(el.value, 'asc', labScope(el));
    }
});
labOn('click', 'filter sorterindicator', (el, e) => {
    e.preventDefault();
    let desc = !el.classList.contains('desc');
    el.classList.toggle('desc', desc);
    sort('reverse', desc ? 'desc' : 'asc', labScope(el));
});

// scripts added by the js_include column of the generator (constructor_swap_functions.php defineContent)
// scripts inserted by innerHTML are not run: run each one once, in the global scope
function runGeneratorScripts(container) {
    if (!container) { return; }
    container.querySelectorAll('script[type="text/labo-generator"]:not([data-done])').forEach(s => {
        s.setAttribute('data-done', '');
        let run = document.createElement('script');
        run.textContent = s.textContent;
        document.head.appendChild(run);
        run.remove();
    });
}

// headertabs of a module (form_complement headertabs): show the rows of the active tab
// scope: the editor (single_generator_per_page) or one <module> of a page (page_with_modules)
function setHeaderTabs (scope) {
    let headerTabs = scope.querySelectorAll('headertabs:not(.module_tabs) headertab');
    if (headerTabs.length > 0) {
        let titleHeight = 0;
        let headerTabHeight = headerTabs[0].parentElement.offsetHeight;
        console.log('setting headertabs', headerTabHeight);
        let tables = scope.querySelectorAll('contentcontainer');
        if (tables.length > 0) {
            // check if title is present and add height
            let title = scope.querySelector('#table_title_' + headerTabs[0].getAttribute('key'));
            if (title != null) {
                titleHeight = title.offsetHeight;
            }
            tables[0].style.top = (tables[0].offsetTop + headerTabHeight + titleHeight) + 'px';
            let maxHeight = window.getComputedStyle(tables[0]).getPropertyValue('max-height');
            tables[0].style.maxHeight = 'calc(' + maxHeight + ' - ' + (headerTabHeight + titleHeight) + 'px)';
        }
        // click on a tab: delegated event (labHeaderTabClick, below setEditor)
    }
}

// tab of a module (headertabs not in the bar): shows its table (contentcontainer) and its title, hides the others
// scope: the module of the tab (page_with_modules), else the editor
function labHeaderTabClick (h) {
    if (h.getAttribute('active') != null) { return; }
    let scope = h.closest('module') || editor;
    let headerTabs = [...h.parentElement.querySelectorAll('headertab')];
    let headerTabHeight = h.parentElement.offsetHeight;
    let tables = scope.querySelectorAll('contentcontainer');
    headerTabs.forEach(h2 => { h2.removeAttribute('active'); });
    h.setAttribute('active', '');
    tables.forEach(t => {
        let title = scope.querySelector('#table_title_' + t.getAttribute('key'));
        if (t.getAttribute('key') == h.getAttribute('key')) {
            t.classList.toggle('hidden', false);
            let titleHeight = 0;
            if (title != null) {
                title.classList.toggle('hidden', false);
                titleHeight = title.offsetHeight;
            }
            t.style.top = t.offsetTop + headerTabHeight + titleHeight + 'px';
            let maxHeight = window.getComputedStyle(t).getPropertyValue('max-height');
            t.style.maxHeight = 'calc(' + maxHeight + ' - ' + (headerTabHeight + titleHeight) + 'px)';
        } else {
            t.style.top = 'calc(12vh + var(--bar))';
            t.style.maxHeight = 'calc(85vh - var(--bar))';
            t.classList.toggle('hidden', true);
            if (title != null) { title.classList.toggle('hidden', true); }
        }
    });
}

// page_with_modules: one headertab per module of the page (modules/inc/get_content.php)
// the active module tab is remembered for the page, so it stays open after a reload (save of a new row)
function setModuleTabs () {
    let modules = [...editor.querySelectorAll('module')];
    if (modules.length == 0) {
        // single_generator_per_page: unchanged
        setHeaderTabs(editor);
        return;
    }
    let bar = document.querySelector('#bar_modules headertabs.module_tabs');
    if (editor.querySelector('pagesections') != null) {
        labSectionsSetup(editor);
        return;
    }
    if (bar == null) {
        // page with one module: no module tab
        modules.forEach(m => {
            if (!m.hasAttribute('tabs_set')) {
                m.setAttribute('tabs_set', '');
                setHeaderTabs(m);
            }
        });
        return;
    }
    // setEditor() is called again after some actions: tabs set only once per page load
    if (bar.hasAttribute('tabs_set')) { return; }
    bar.setAttribute('tabs_set', '');
    let tabs = [...bar.querySelectorAll('headertab')];
    // click on a module tab: delegated event (below setEditor)
    let remembered = null;
    try { remembered = sessionStorage.getItem('module_tab_' + generator); } catch (e) {}
    labShowModule(tabs.some(t => t.getAttribute('key') == remembered) ? remembered : tabs[0].getAttribute('key'));
}

// shows the module of the page with this key (tab of the bar), remembered for the page
function labShowModule (key) {
    // page in sections: the section of the module opened and shown
    let section = editor.querySelector('pagesection[key="' + CSS.escape(key) + '"]');
    if (section != null) {
        labSectionToggle(section, true);
        section.scrollIntoView({'block': 'start'});
        return;
    }
    let bar = document.querySelector('#bar_modules headertabs.module_tabs');
    let modules = [...editor.querySelectorAll('module')];
    if (bar == null) { return; }
    bar.querySelectorAll('headertab').forEach(t => {
        if (t.getAttribute('key') == key) { t.setAttribute('active', ''); t.scrollIntoView({'block': 'nearest', 'inline': 'nearest'}); } else { t.removeAttribute('active'); }
    });
    modules.forEach(m => { m.classList.toggle('hidden', m.getAttribute('key') != key); });
    let m = modules.find(m => m.getAttribute('key') == key);
    // see as of this module only
    labShowSeeAs(m);
    if (m != null && !m.hasAttribute('tabs_set')) {
        m.setAttribute('tabs_set', '');
        setHeaderTabs(m);
    }
    try { sessionStorage.setItem('module_tab_' + generator, key); } catch (e) {}
}

// PAGE IN SECTIONS (pages.display 2, modules/inc/page_modules.php, modules/inc/get_content.php)
//   <pagesections page> > <pagesection key [open]> > <pagesectionhead> + <module index page key [unloaded]>
// a click on the title line (or enter, space) opens or closes the section; a module not loaded yet (closed by the page)
// is loaded when its section is opened (get_content of the module with labo_page, filters of the page or of its
// splash); the sections open are remembered for the page (sessionStorage page_sections_page_<id>, sent as POST
// sections when the page is loaded again), in the editor and in a page splash (js/module_splash.js)
function labSectionsStored (index) {
    if (typeof index !== 'string' || index.indexOf('page_') !== 0) { return null; }
    try { return sessionStorage.getItem('page_sections_' + index); } catch (e) { return null; }
}

function labSectionsRemember (scope) {
    let p = scope.querySelector('pagesections');
    if (p == null) { return; }
    let ids = [...p.querySelectorAll(':scope > pagesection[open]')].map(sec => sec.getAttribute('key').replace('module_', ''));
    try { sessionStorage.setItem('page_sections_page_' + p.getAttribute('page'), ids.join(',')); } catch (e) {}
}

// tabs of the rows of the modules loaded and open (once)
function labSectionsSetup (scope) {
    scope.querySelectorAll('pagesection[open] > module:not([unloaded]):not([tabs_set])').forEach(m => {
        m.setAttribute('tabs_set', '');
        setHeaderTabs(m);
    });
}

// open (true), close (false) or switch (null) a section
function labSectionToggle (section, open = null) {
    open = open === null ? !section.hasAttribute('open') : open;
    section.toggleAttribute('open', open);
    let m = section.querySelector(':scope > module');
    if (open && m != null && m.hasAttribute('unloaded')) {
        labSectionLoad(m);
    } else if (open && m != null && !m.hasAttribute('tabs_set')) {
        m.setAttribute('tabs_set', '');
        setHeaderTabs(m);
    }
    let splash = typeof labSplashOf === 'function' ? labSplashOf(section) : null;
    labSectionsRemember(splash || editor);
}

function labSectionLoad (m) {
    m.removeAttribute('unloaded');
    m.classList.add('loading');
    let gid = m.getAttribute('index');
    let splash = typeof labSplashOf === 'function' ? labSplashOf(m) : null;
    let filters = splash != null ? (splash.labFilters || {}) : labSearchFilters;
    let f = new FormData();
    f.append('to_do', 'get_content');
    f.append('index', gid);
    f.append('labo_page', m.getAttribute('page'));
    if (filters[gid] != undefined) { f.append('filters', JSON.stringify({[gid]: filters[gid]})); }
    // see as of the page (editor only: a splash shows what the logged-in user sees)
    let seeAs = splash == null ? barSeeAs.querySelector('select:not(.hidden)') : null;
    if (seeAs != null) { f.append('see_as', seeAs.value); }
    ajaxPost(labSwapUrl, f, function (r) {
        m.classList.remove('loading');
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 2) != 'ok') { m.setAttribute('unloaded', ''); throwMessage(r.substr(3)); return; }
        m.innerHTML = r.substr(3);
        m.querySelectorAll('select[name="see_as"]').forEach(sel => sel.remove());
        setEditor(m);
        setTotalisers(m);
        m.setAttribute('tabs_set', '');
        setHeaderTabs(m);
        runGeneratorScripts(m);
        // page splash opened to add a row (js/module_splash.js labModuleSplashFill)
        if (splash != null && splash.labAddPending == gid) {
            splash.labAddPending = null;
            let add = m.querySelector('add[function="addRow"][index]');
            if (add != null) { addRow(add); }
        }
    }, false, function () { m.classList.remove('loading'); m.setAttribute('unloaded', ''); });
}

labOn('click', 'pagesectionhead', (el) => { labSectionToggle(el.parentElement); });
labOn('keydown', 'pagesectionhead', (el, e) => {
    if (e.key == 'Enter' || e.key == ' ') { e.preventDefault(); labSectionToggle(el.parentElement); }
});

// scope: the editor, or the module of a module splash (js/module_splash.js)
function setTotalisers (scope = editor) {
    let totalisers = scope.querySelectorAll('totaliser[totalfromcolumn]');
    if (totalisers.length > 0) {
        totalisers.forEach(t => {
            let c = t.getAttribute('column');
            if (c != null) {
                let w = t.getAttribute('where');
                let scope = labScope(t);
                let values = scope.querySelectorAll('row:not(.hidden) [name="' + c + '"]' );
                let total = 0;
                if (w != null && w != '') { w = w.split('|') };
                if (values.length > 0) {
                    values.forEach(v => {
                        if (w == null || w == '') {
                            total += v.value != '' && v.value != null ? parseInt(v.value) : 0;
                        } else {
                            // check where value
                            let cond = scope.querySelector('#row_' + v.getAttribute('row') + ' [name="' + w[0] + '"]');
                            if (cond != null) {
                                switch (w[1]) {
                                    case 'checked' :
                                        if (cond.checked) {
                                            let val = v.value != '' && v.value != null ? v.value: 0;
                                            total += parseInt(parseFloat(val) * 10) / 10;
                                        }
                                        break;
                                }

                            }

                        }
                    })
                }
                t.textContent = total;
            }
        })
    }
    let counters = scope.querySelectorAll('totaliser[totalrows]');
    if (counters.length > 0) {
        counters.forEach(c => {
            c.textContent = labScope(c).querySelectorAll('row:not(.hidden)').length;
        })
    }
}

// SEARCH OF THE TOP BAR (js/search.js): the page of a result is loaded with its modules filtered on the row found
// labSearchPending: result waiting for its page (index of the menu entry, filters, module of the row, label)
let labSearchPending = null;
// filters of the page shown (generator id => [column, value]): a new row of a filtered module gets the value (addRow)
let labSearchFilters = {};

// labSearchCurrent: result the page shown is filtered on; labSearchFresh: just chosen (else the same page loaded again)
let labSearchCurrent = null;
let labSearchFresh = false;

function labSearchTake (b) {
    let s = labSearchPending;
    labSearchPending = null;
    labSearchFresh = s != null && s.index == b;
    if (labSearchFresh) { labSearchCurrent = s; return s; }
    // the same page loaded again (e.g. after a new row is saved): it stays filtered
    if (labSearchCurrent != null && labSearchCurrent.index == b && b == generator) { return labSearchCurrent; }
    labSearchCurrent = null;
    return null;
}

// the page shows the result: tab of the module of the row, a bar "shown only: name, detail" with a button to show all the rows
function labSearchShown (s) {
    // the tab of the module of the row when the result is chosen; the tab of the user when the page is loaded again
    if (labSearchFresh) { labShowModule('module_' + s.module); }
    let bar = document.createElement('div');
    bar.className = 'search_filtered';
    let text = document.createElement('span');
    labSetText(text, 'search.filtered');
    let name = document.createElement('strong');
    name.textContent = s.label;
    let detail = typeof s.detail == 'object' && s.detail !== null ? labPickLang(s.detail) : s.detail;
    let more = document.createElement('span');
    more.className = 'search_filtered_detail';
    more.textContent = detail ? detail : '';
    let all = document.createElement('button');
    all.type = 'button';
    labSetText(all, 'search.show_all');
    all.addEventListener('click', () => { labSearchCurrent = null; setTable(generator); });
    bar.append(text, ' ', name, more, all);
    editor.prepend(bar);
}

function setTable(b, seeAs = null) {
    console.log('get_table', b)
    let search = labSearchTake(b);
    let f = new FormData();
    f.append('to_do', 'get_content');
    f.append('index', b);
    if (seeAs !== null) { f.append('see_as', seeAs); }
    if (search !== null) { f.append('filters', JSON.stringify(search.filters)); }
    labSearchFilters = search !== null && search.filters ? search.filters : {};
    // page in sections: the sections open for the session (else those of the page)
    let sections = labSectionsStored(b);
    if (sections !== null) { f.append('sections', sections); }
    ajaxPost(labSwapUrl, f, function (r) {
        if (r == 'ko-not_logged') {
            window.location.href = '';
        } else if (r.substr(0, 5) == 'ok-sp') {
            // set splash 
        } else if (r.substr(0, 2) == 'ok') {
            generator = b;
            labSetContent(r.substr(3));
            wrapper = editor.querySelector('wrapper');
            setEditor();
            if (search !== null) { labSearchShown(search); }
        } else {
            console.log(r);
            throwMessage(r.substr(3));
        }
    })
}

function setSplash(splashContent) {
    splash.classList.toggle('hidden', false);
    splashContainer.innerHTML = splashContent;
}

function activeBloc(bloc) {
    for (let b of blocList) {
        b.removeAttribute("activeTable")
        if (b.getAttribute("index") === bloc) { b.setAttribute("activeTable", ""); }
        sessionStorage.setItem('bloc', bloc);
    }
}

function activeRole(r, click = true) {
    for (let t of tabList) {
        t.removeAttribute("activeRole")
        if (t.getAttribute("role") === r) {t.setAttribute("activeRole", "")}
    }
    for (let s of sectionList) {
        s.removeAttribute("activeRole")
        if (s.getAttribute("role") === r) {s.setAttribute("activeRole", "");
        }
    }
    sessionStorage.setItem('role', r);
    
    // get first element of tabList and select it
    let bloc;
    if (click || sessionStorage.getItem('bloc') == null) {
        bloc = document.querySelector('section[activerole] bloc');
    } else {
        bloc = document.querySelector('section[activerole] [index="' + sessionStorage.getItem('bloc') + '"]')
    }
    
    console.log('bloc: ', bloc);
    if (bloc != null) {
        activeBloc(bloc.getAttribute('index'));
        setTable(bloc.getAttribute('index'));
    } else {
        setTable('homepage_' + r);
    }
}

// FILE GALERY ////////////////////////////////////////////////
function setFileContent (i) {
    // get all selected files in splash and insert them in hidden input (i) of file list element
    console.log ('setting file content', i);
    let fileList = i.parentElement.querySelector('listfilegalery');
    let sel = splashContainer.querySelectorAll('fileelement[selected]');
    // clean fileList
    if (fileList != null) {
        fileList.innerHTML = '';
        // throw change event
        fileList.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (sel.length > 0) {
        let ids = [];
        sel.forEach((s) => {
            ids.push(s.dataset.id);
            if (fileList != null) { fileList.appendChild(s.cloneNode(true)); }
        });

        i.value = ids.join(',');
        // 
    } else {
        i.value = '';
    }

}

function editFileList (b) {
    console.log('start editing file list', b);
    // get actual content of file list
    if (b.dataset.file_list_id == null) { return; }
    let fl = labScope(b).querySelector('#' + b.dataset.file_list_id);
    if (fl == null) { return; }

    // prepare splash
    let f = new FormData();
    f.append('index', 'file_galery');
    f.append('splash', true);
    f.append('to_do', 'get_file_galery_splash');
    f.append('with', fl.value);

    // throw plugins functions to addContent to formData
    let formPlugin = [];
    if (Object.keys(plugins.editFileList).length > 0) {
        let row = b.getAttribute('row');
        Object.values(plugins.editFileList).forEach(p => {
            if (typeof(window[p]) == 'function') {
                let toAppend = window[p](row)
                if (toAppend) { formPlugin.push(toAppend); }
            }
        })
    }
    console.log('adds from plugins: ', formPlugin);
    if (formPlugin.length > 0) {
        formPlugin.forEach(fp => {
            console.log(fp);
            if (typeof(fp) != '') {
                Object.keys(fp).forEach(a => {
                    console.log(a, fp[a])
                    f.append(a, fp[a]);
                })
            }
        })
    }

    // call splash
    ajaxPost(labSwapUrl, f, function (r) {
        if (r == 'ko-not_logged') {
            window.location.href = '';
        } else if (r.substr(0, 5) == 'ok-sp') {
            setSplash(r.substr(6));
            // click on the file elements: delegated (below), they fill this file list
            splashContainer.labFileList = fl;
            setFileContent(fl);
        }
    })
}

// a file of the gallery splash: selected / unselected, the hidden input of the file list follows
labOn('click', 'splashcontainer fileelement', (el) => {
    if (splashContainer.labFileList == null) { return; }
    el.toggleAttribute('selected');
    setFileContent(splashContainer.labFileList);
});

// END OF FILE GALERY /////////////////////////////////////////

// MENU WIDTH /////////////////////////////////////////////////
// drag the right border of the menu (#menu_resizer) to change --menu-w, saved for the user on the server
// (users.settings, LABO_USER_SETTINGS in inc/basis_functions.php, written back in the head at the next load)
// three magnets while dragging to the left:
//   narrower than the titles need => only the icons (--menu-icons-w of main.css, saved as 0)
//   narrower than the icons       => menu hidden, the resizer becomes a hooker in the middle of the height
//                                    (class hooker, saved as -1); the bar keeps the icons width (--bar-left-w)
// hooker: drag it to the right, or click it (back to the icons); double-click on the border: default width

function labMenuResizer () {
    let handle = document.getElementById('menu_resizer');
    if (handle == null) { return; }
    const min = 10, max = 50; // vw, same limits as the server
    const minTextPx = 144;     // narrower: only the icons
    const body = document.body.style;

    // px width of the icons (--menu-icons-w can be in rem)
    function iconsPx () {
        let probe = document.createElement('div');
        probe.style.cssText = 'position: absolute; visibility: hidden; width: var(--menu-icons-w)';
        document.body.appendChild(probe);
        let w = probe.getBoundingClientRect().width;
        probe.remove();
        return w;
    }

    // value: vw (10 to 50), 0 (icons), -1 (hidden)
    function apply (value) {
        handle.classList.toggle('hooker', value == -1);
        if (value == -1) {
            body.setProperty('--menu-w', '0px');
            body.setProperty('--bar-left-w', 'var(--menu-icons-w)');
            return;
        }
        // set explicitly: the head may carry the saved state
        body.setProperty('--bar-left-w', 'var(--menu-w)');
        body.setProperty('--menu-w', value == 0 ? 'var(--menu-icons-w)' : value + 'vw');
    }

    function save (value) {
        let f = new FormData();
        f.append('to_do', 'save_settings');
        f.append('settings', JSON.stringify({ menu_width: value }));
        ajaxPost(labSwapUrl, f, function (r) {
            if (r == 'ko-not_logged') {
                window.location.href = '';
            } else if (r.substr(0, 2) != 'ok') {
                console.error('menu width not saved: ' + r);
            }
        });
    }

    handle.addEventListener('pointerdown', (e) => {
        if (e.button != 0 || labPhone()) { return; }
        e.preventDefault();
        handle.setPointerCapture(e.pointerId);
        document.body.classList.add('menu_resizing');
        let width = null;
        let icons = iconsPx();
        let startX = e.clientX;

        function move (ev) {
            if (width == null && Math.abs(ev.clientX - startX) < 4) { return; } // still a click
            // the titles need more place when the menu is zoomed
            let menuZoom = parseFloat(getComputedStyle(document.body).getPropertyValue('--menu-zoom')) || 1;
            let textMin = Math.max(min, minTextPx * menuZoom / window.innerWidth * 100);
            let wanted = ev.clientX / window.innerWidth * 100;
            if (ev.clientX < icons) {
                width = -1;
            } else if (wanted < textMin) {
                width = 0;
            } else {
                width = Math.round(Math.min(max, wanted) * 100) / 100;
            }
            apply(width);
        }
        function end () {
            handle.removeEventListener('pointermove', move);
            handle.removeEventListener('pointerup', end);
            handle.removeEventListener('pointercancel', end);
            document.body.classList.remove('menu_resizing');
            if (width == null && handle.classList.contains('hooker')) {
                // click on the hooker: the menu comes back with its icons
                width = 0;
                apply(width);
            }
            if (width != null) { save(width); }
        }
        handle.addEventListener('pointermove', move);
        handle.addEventListener('pointerup', end);
        handle.addEventListener('pointercancel', end);
    });

    handle.addEventListener('dblclick', () => {
        if (handle.classList.contains('hooker') || labPhone()) { return; }
        apply(20); // default of main.css
        save(null);
    });
}

labMenuResizer();

// ZOOM /////////////////////////////////////////////////////////
// Ctrl (Cmd on Mac) + mouse wheel, or + - 0, zoom only the zone under the mouse, never the whole page:
//   over the bar or the menu: the bar and the menu (--menu-zoom of main.css, setting menu_zoom)
//   over the editor: the module under the mouse, else the module shown (--module-zoom on <module index>, or on the
//   wrapper of the editor in single_generator_per_page; setting module_zoom: one value per generator id)
// saved for the user as the menu width; Ctrl 0 on a zone already at 100 % is left to the browser

function labZoom () {
    const levels = [0.5, 0.67, 0.8, 0.9, 1, 1.1, 1.2, 1.33, 1.5, 1.7, 2];
    let style = document.getElementById('module_zoom_style');
    let moduleZooms = {};
    try { moduleZooms = JSON.parse(style.getAttribute('data-zooms')) || {}; } catch (err) { moduleZooms = {}; }
    let pending = {};
    let saveTimer = null;
    let badge = null;
    let badgeTimer = null;
    let lastTarget = null;

    document.addEventListener('mousemove', (e) => { lastTarget = e.target; }, { passive: true });

    // zone of an element: {type: 'menu'} or {type: 'module', id} or null
    function zoneOf (el) {
        if (el && el.closest && el.closest('#labo_bar, menu, #menu_resizer')) {
            return { type: 'menu' };
        }
        let m = el && el.closest ? (el.closest('module') || el.closest('editor > wrapper')) : null;
        if (m == null || !editor.contains(m)) {
            m = editor.querySelector('module:not(.hidden)') || editor.querySelector(':scope > wrapper');
        }
        if (m == null) { return null; }
        let id = m.tagName == 'MODULE' ? m.getAttribute('index') : m.getAttribute('content');
        return /^[0-9]+$/.test(id || '') ? { type: 'module', id: id } : null;
    }

    function current (zone) {
        if (zone.type == 'menu') {
            return parseFloat(getComputedStyle(document.body).getPropertyValue('--menu-zoom')) || 1;
        }
        return moduleZooms[zone.id] || 1;
    }

    function show (zoom) {
        if (badge == null) {
            badge = document.createElement('div');
            badge.id = 'zoom_badge';
            document.body.appendChild(badge);
        }
        badge.textContent = Math.round(zoom * 100) + ' %';
        badge.classList.add('visible');
        clearTimeout(badgeTimer);
        badgeTimer = setTimeout(() => badge.classList.remove('visible'), 1200);
    }

    function save () {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            let f = new FormData();
            f.append('to_do', 'save_settings');
            f.append('settings', JSON.stringify(pending));
            pending = {};
            ajaxPost(labSwapUrl, f, function (r) {
                if (r == 'ko-not_logged') {
                    window.location.href = '';
                } else if (r.substr(0, 2) != 'ok') {
                    console.error('zoom not saved: ' + r);
                }
            });
        }, 600);
    }

    // css of the module zooms (same rules as labo_module_zoom_rules in inc/basis_functions.php)
    function writeModuleRules () {
        style.textContent = Object.keys(moduleZooms).map(id =>
            'module[index="' + id + '"], editor > wrapper[content="' + id + '"] {--module-zoom: ' + moduleZooms[id] + ';}').join('');
    }

    // step: 1 bigger, -1 smaller, 0 back to 100 %
    function change (zone, step) {
        let zoom = current(zone);
        if (step == 0) {
            zoom = 1;
        } else {
            let i = levels.findIndex(l => l >= zoom - 0.001);
            if (i == -1) { i = levels.length - 1; }
            if (step > 0) { i = levels[i] > zoom + 0.001 ? i : i + 1; } else { i = i - 1; }
            zoom = levels[Math.max(0, Math.min(levels.length - 1, i))];
        }
        if (zone.type == 'menu') {
            document.body.style.setProperty('--menu-zoom', zoom);
            pending.menu_zoom = zoom == 1 ? null : zoom;
        } else {
            if (zoom == 1) { delete moduleZooms[zone.id]; } else { moduleZooms[zone.id] = zoom; }
            writeModuleRules();
            pending.module_zoom = Object.assign(pending.module_zoom || {}, { [zone.id]: zoom == 1 ? null : zoom });
        }
        show(zoom);
        save();
    }

    window.addEventListener('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey) || e.altKey) { return; }
        let step = null;
        if (e.key == '+' || e.key == '=' || e.code == 'NumpadAdd') { step = 1; }
        else if (e.key == '-' || e.key == '_' || e.code == 'NumpadSubtract') { step = -1; }
        else if (e.key == '0' || e.code == 'Numpad0') { step = 0; }
        if (step === null) { return; }
        let zone = zoneOf(lastTarget);
        // nothing to zoom, or Ctrl 0 on a zone already at 100 %: left to the browser (resets a zoom of the whole page)
        if (zone == null || (step == 0 && current(zone) == 1)) { return; }
        e.preventDefault();
        change(zone, step);
    });

    // Ctrl + mouse wheel (and the pinch of a touchpad, sent as a wheel with ctrlKey)
    // the small deltas of a touchpad are added up, one step every 50 px
    let wheelSum = 0;
    window.addEventListener('wheel', (e) => {
        if (!e.ctrlKey && !e.metaKey) { return; }
        e.preventDefault();
        let zone = zoneOf(e.target);
        if (zone == null) { return; }
        let delta = e.deltaMode == 1 ? e.deltaY * 16 : e.deltaY;
        wheelSum += delta;
        if (Math.abs(wheelSum) >= 50 || Math.abs(delta) >= 50) {
            change(zone, wheelSum < 0 ? 1 : -1);
            wheelSum = 0;
        }
    }, { passive: false });
}

labZoom();

// MODULE TABS OF THE BAR ////////////////////////////////////////
// no scrollbar: a fade and an arrow show the hidden tabs (classes more_left / more_right on #bar_modules_box),
// the mouse wheel (without Ctrl: Ctrl + wheel zooms the bar) and the arrows move the tabs

function labBarModulesScroll () {
    let box = document.getElementById('bar_modules_box');
    if (box == null || barModules == null) { return; }

    function update () {
        let max = barModules.scrollWidth - barModules.clientWidth;
        // a few px (margins of the tabs) are not hidden tabs
        box.classList.toggle('more_left', barModules.scrollLeft > 8);
        box.classList.toggle('more_right', barModules.scrollLeft < max - 8);
    }

    barModules.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    // new tabs (labSetContent), zoom of the bar: sizes change
    new MutationObserver(update).observe(barModules, { childList: true, subtree: true, attributes: true });
    if (typeof ResizeObserver == 'function') { new ResizeObserver(update).observe(barModules); }

    box.addEventListener('wheel', (e) => {
        if (e.ctrlKey || e.metaKey) { return; }
        if (barModules.scrollWidth <= barModules.clientWidth) { return; }
        e.preventDefault();
        let delta = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY;
        if (e.deltaMode == 1) { delta *= 16; }
        barModules.scrollLeft += delta;
    }, { passive: false });

    box.querySelectorAll('.bar_scroll').forEach((arrow) => {
        arrow.addEventListener('click', () => {
            let way = arrow.classList.contains('bar_scroll_left') ? -1 : 1;
            barModules.scrollBy({ left: way * barModules.clientWidth * 0.6, behavior: 'smooth' });
        });
    });
    update();
}

labBarModulesScroll();

setup();
// TABLE HEADER: the mouse wheel over the header of a table (headerrow) scrolls the table horizontally (its
// contentcontainer); Ctrl + wheel still zooms (labZoom), a table without hidden columns scrolls the page as usual
document.addEventListener('wheel', (e) => {
    if (e.ctrlKey || e.metaKey || !(e.target instanceof Element)) { return; }
    let header = e.target.closest('headerrow');
    let box = header != null ? header.closest('contentcontainer') : null;
    if (box == null || box.scrollWidth <= box.clientWidth) { return; }
    e.preventDefault();
    let delta = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY;
    if (e.deltaMode == 1) { delta *= 16; }
    box.scrollLeft += delta;
}, { passive: false });
