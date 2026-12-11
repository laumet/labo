// MODULE OR PAGE IN A SPLASH
// module (input type "module", modules/inc/constructor_swap_functions.php labo_module_splash_content): the button of a
//   row (span.module_opener) opens another module, filtered on a value of the row
// page (labPageSplashOpen): a page of the menu or a page not in the menu (pages.tab_order < 0), its modules filtered on
//   a row (result of the search, square of the directory of the persons, plugin school): the module tabs go to the head
//   of the splash, the title is the label of the result (e.g. the name of the person)
//   <modulesplash> > .module_splash_box > head (title, [module tabs], reduce, close) + body (<module index page key>...)
// the modules work like in the editor (fields, save, add, openers...): each <module> gives the scope and the page; a new
// row saved loads the splash again (labModuleSplashReload), a new row of a filtered module gets the value of the filter
// reduce: the splash is hidden and a tab goes to the dock at the bottom of the screen (#module_splash_dock), with the
//   label of the page, or the texts of the first two fields of the module; click on the tab: the splash again, its
//   cross: closed
// full page: the splash takes the place of the editor (menu, top bar and dock stay visible), again: back to its size;
//   double click on the head does the same
// several splashes can be open or reduced; the same button or person again shows the splash already open
// events: delegated (js/labo_events.js)

function labModuleSplashes () {
    return [...document.querySelectorAll('modulesplash')];
}

// splash of an element (null: the element is in the editor)
function labSplashOf (el) {
    return el && el.closest ? el.closest('modulesplash') : null;
}

function labModuleSplashOpen (opener) {
    let key = [opener.dataset.module, opener.dataset.on, opener.dataset.value].join('|');
    let open = labModuleSplashes().find(s => s.labKey === key);
    if (open) { labModuleSplashRestore(open); return; }
    if (opener.classList.contains('busy')) { return; }
    opener.classList.add('busy');

    let f = new FormData();
    f.append('to_do', 'get_content');
    f.append('index', opener.dataset.module);
    f.append('module_splash', '1');
    f.append('filter_on', opener.dataset.on);
    f.append('filter_value', opener.dataset.value);
    // see as of the module of the button: the splash shows what this user sees
    let seeAs = typeof labSeeAs === 'function' ? labSeeAs(opener) : null;
    if (seeAs != null) { f.append('see_as', seeAs.value); }

    labModuleSplashLoad(null, key, f, null, () => { opener.classList.remove('busy'); });
}

// res: {index: "page_<id>" or module id, filters: {generator id: [column, value]}, module: generator id of the row,
// label, detail}
function labPageSplashOpen (res) {
    if (res == null || res.index == null) { return; }
    // one splash per row found: a guardian opens the page of the child, but not the splash of the child
    let key = 'page|' + res.index + '|' + res.module + '|' + (res.label || '') + '|' + JSON.stringify(res.filters || {});
    let open = labModuleSplashes().find(s => s.labKey === key);
    if (open) { labModuleSplashRestore(open); return; }
    let f = new FormData();
    f.append('to_do', 'get_content');
    f.append('index', res.index);
    f.append('filters', JSON.stringify(res.filters || {}));
    labModuleSplashSections(f, res.index);
    labModuleSplashLoad(null, key, f, res, null);
}

// request of the content; s: the splash to fill again (reload), null: a new splash
function labModuleSplashLoad (s, key, f, res, done) {
    ajaxPost(labSwapUrl, f, function (r) {
        if (done) { done(); }
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 2) != 'ok') { throwMessage(r.substr(3)); return; }
        if (s == null) {
            s = labModuleSplashBuild(key, res);
            s.labRequest = f;
        }
        labModuleSplashFill(s, r.substr(3));
    }, false, function () { if (done) { done(); } });
}

// page in sections (js/script.js labSections*): the sections open for the session
function labModuleSplashSections (f, index) {
    let sections = typeof labSectionsStored === 'function' ? labSectionsStored(index) : null;
    if (sections !== null) { f.set('sections', sections); } else { f.delete('sections'); }
}

// the same content again (a new row saved), on the same module tab or with the same sections open
function labModuleSplashReload (s) {
    if (s == null || s.labRequest == null) { return; }
    if (s.labRes) { labModuleSplashSections(s.labRequest, s.labRes.index); }
    labModuleSplashLoad(s, s.labKey, s.labRequest, s.labRes, null);
}

function labModuleSplashBuild (key, res) {
    let s = document.createElement('modulesplash');
    s.labKey = key;
    s.labRes = res;
    // filters of the page: a new row of a filtered module gets the value (addRow)
    s.labFilters = res && res.filters ? res.filters : {};
    s.innerHTML = '<div class="module_splash_bg"></div><div class="module_splash_box" role="dialog">'
        + '<div class="module_splash_head"><span class="module_splash_titles"><strong class="module_splash_title"></strong><span class="module_splash_detail"></span></span>'
        + '<span class="module_splash_tabs"></span>'
        + '<span class="module_splash_tools"><span class="module_splash_reduce" role="button"></span><span class="module_splash_full" role="button"></span><span class="module_splash_close" role="button"></span></span></div>'
        + '<div class="module_splash_body"></div></div>';
    labSetText(s.querySelector('.module_splash_reduce'), 'module_splash.reduce', 'data-i18n-title');
    labSetText(s.querySelector('.module_splash_full'), 'module_splash.full', 'data-i18n-title');
    labSetText(s.querySelector('.module_splash_close'), 'module_splash.close', 'data-i18n-title');
    if (res) {
        s.classList.add('page_splash');
        s.querySelector('.module_splash_title').textContent = res.label || '';
        let detail = typeof res.detail == 'object' && res.detail !== null ? labPickLang(res.detail) : res.detail;
        s.querySelector('.module_splash_detail').textContent = detail || '';
    }
    document.body.appendChild(s);
    return s;
}

function labModuleSplashFill (s, html) {
    let body = s.querySelector('.module_splash_body');
    let tabsBox = s.querySelector('.module_splash_tabs');
    let active = tabsBox.querySelector('headertab[active]');
    let activeKey = active ? active.getAttribute('key') : (s.labRes && s.labRes.module ? 'module_' + s.labRes.module : null);
    tabsBox.innerHTML = '';
    body.innerHTML = html;

    let h1 = body.querySelector('h1');
    if (s.labRes == null && h1 != null) {
        // module: its title goes to the head of the splash (with its translations)
        let title = s.querySelector('.module_splash_title');
        title.textContent = h1.textContent;
        if (h1.hasAttribute('data-lang-text')) { title.setAttribute('data-lang-text', h1.getAttribute('data-lang-text')); }
        h1.remove();
    }
    // see as: the one of the module of the button (sent with the request), no selector in the splash
    body.querySelectorAll('select[name="see_as"]').forEach(sel => sel.remove());

    let modules = [...body.querySelectorAll('module')];
    if (modules.length == 0) { modules = [body]; }
    // same setup as the content of the editor, for each module
    modules.forEach(m => { setEditor(m); setTotalisers(m); });
    // page: the module tabs in the head, the tab of the module of the row first
    let moduleTabs = body.querySelector('headertabs.module_tabs');
    if (body.querySelector('pagesections') != null) {
        // page in sections: the section of the module of the row open, when the splash is opened
        labSectionsSetup(s);
        let section = activeKey && !s.labFilled ? body.querySelector('pagesection[key="' + CSS.escape(activeKey) + '"]') : null;
        if (section != null) { labSectionToggle(section, true); }
    } else if (moduleTabs != null) {
        tabsBox.appendChild(moduleTabs);
        let keys = [...moduleTabs.querySelectorAll('headertab')].map(t => t.getAttribute('key'));
        labModuleSplashShow(s, keys.includes(activeKey) ? activeKey : keys[0]);
    } else {
        modules.forEach(m => setHeaderTabs(m));
    }
    runGeneratorScripts(s);
    // page opened to add a row (res.add: in the module of res) or to add a row in another module (res.add_in: its key,
    // asked from a page opened to add, plugins/school/scripts.php): a new row there, once
    let addKey = s.labRes && s.labRes.add ? 'module_' + s.labRes.module : (s.labRes && s.labRes.add_in ? String(s.labRes.add_in) : null);
    if (addKey != null && !s.labFilled) {
        let section = body.querySelector('pagesection[key="' + CSS.escape(addKey) + '"]');
        if (section != null && !section.hasAttribute('open')) { labSectionToggle(section, true); }
        if (moduleTabs != null) { labModuleSplashShow(s, addKey); }
        let m = body.querySelector('module[key="' + CSS.escape(addKey) + '"]');
        let add = m != null ? m.querySelector('add[function="addRow"][index]') : null;
        // page in sections: the section is still loading, the row is added once it is there (js/script.js labSectionLoad)
        if (add != null) { addRow(add); } else if (m != null) { s.labAddPending = m.getAttribute('index'); }
    }
    s.labFilled = true;
}

// module of a page splash shown by its tab
function labModuleSplashShow (s, key) {
    s.querySelectorAll('.module_splash_tabs headertab').forEach(t => {
        if (t.getAttribute('key') == key) { t.setAttribute('active', ''); } else { t.removeAttribute('active'); }
    });
    s.querySelectorAll('.module_splash_body > module').forEach(m => {
        let shown = m.getAttribute('key') == key;
        m.classList.toggle('hidden', !shown);
        if (shown && !m.hasAttribute('tabs_set')) {
            m.setAttribute('tabs_set', '');
            setHeaderTabs(m);
        }
    });
}

// texts of the first two fields of the module (first row) that have one: text of the tab of a reduced module splash
function labModuleSplashSummary (s) {
    let row = s.querySelector('module row') || s.querySelector('row');
    if (row == null) { return ''; }
    let texts = [];
    let columns = [];
    for (let el of row.querySelectorAll('[column]')) {
        if (texts.length >= 2) { break; }
        let c = el.getAttribute('column');
        if (columns.includes(c) || el.closest('.generator-display-editor')) { continue; }
        columns.push(c);
        if (el.type === 'hidden' && !el.classList.contains('lang_text')) { continue; }
        let t = typeof labAiFieldText === 'function' ? labAiFieldText(el) : (el.value !== undefined ? el.value : el.textContent);
        t = String(t || '').replace(/\s+/g, ' ').trim();
        if (t !== '') { texts.push(t.length > 40 ? t.slice(0, 39) + '…' : t); }
    }
    return texts.join(' · ');
}

function labModuleSplashDock () {
    let dock = document.getElementById('module_splash_dock');
    if (dock == null) {
        dock = document.createElement('div');
        dock.id = 'module_splash_dock';
        document.body.appendChild(dock);
    }
    return dock;
}

function labModuleSplashReduce (s) {
    if (s.labTab) { return; }
    let title = s.querySelector('.module_splash_title').textContent;
    let tab = document.createElement('span');
    tab.className = 'module_splash_tab';
    tab.setAttribute('role', 'button');
    tab.innerHTML = '<span class="module_splash_tab_text"></span><span class="module_splash_tab_close" role="button"></span>';
    tab.querySelector('.module_splash_tab_text').textContent = s.labRes ? title : (labModuleSplashSummary(s) || title);
    tab.title = title;
    labSetText(tab.querySelector('.module_splash_tab_close'), 'module_splash.close', 'data-i18n-title');
    tab.labSplash = s;
    s.labTab = tab;
    s.hidden = true;
    labModuleSplashDock().appendChild(tab);
    labModuleSplashDockHeight();
}

// height of the dock: a splash in full page stops above it (main.css --dock-h)
function labModuleSplashDockHeight () {
    let dock = document.getElementById('module_splash_dock');
    document.body.style.setProperty('--dock-h', (dock ? dock.offsetHeight : 0) + 'px');
}

// full page: the place of the editor; again: the usual size (a moved splash goes back to the center)
function labModuleSplashFull (s) {
    let full = !s.classList.contains('splash_full');
    let box = s.querySelector('.module_splash_box');
    if (box && typeof labSplashReset === 'function') { labSplashReset(box); }
    s.classList.toggle('splash_full', full);
    labSetText(s.querySelector('.module_splash_full'), full ? 'module_splash.full_exit' : 'module_splash.full', 'data-i18n-title');
}

function labModuleSplashRestore (s) {
    if (s.labTab) {
        s.labTab.remove();
        s.labTab = null;
    }
    s.hidden = false;
    document.body.appendChild(s); // above the other splashes
    labModuleSplashDockHeight();
}

// rows modified and not saved: confirmation before closing
function labModuleSplashClose (s) {
    if (s.querySelector('save:not([not])') && !confirm(labT('module_splash.unsaved'))) { return; }
    if (s.labTab) { s.labTab.remove(); }
    s.remove();
    labModuleSplashDockHeight();
}

labOn('click', '.module_opener', (el) => { labModuleSplashOpen(el); });
labOn('click', 'modulesplash .module_splash_reduce', (el) => { labModuleSplashReduce(el.closest('modulesplash')); });
labOn('click', 'modulesplash .module_splash_full', (el) => { labModuleSplashFull(el.closest('modulesplash')); });
labOn('dblclick', 'modulesplash .module_splash_head', (el, e) => {
    if (e.target.closest('.module_splash_tools, .module_splash_tabs')) { return; }
    labModuleSplashFull(el.closest('modulesplash'));
});
labOn('click', 'modulesplash .module_splash_close', (el) => { labModuleSplashClose(el.closest('modulesplash')); });
labOn('click', 'modulesplash .module_splash_tabs headertab', (el) => {
    if (el.getAttribute('active') == null) { labModuleSplashShow(el.closest('modulesplash'), el.getAttribute('key')); }
});
labOn('click', '#module_splash_dock .module_splash_tab', (el, e) => {
    e.stopPropagation();
    if (e.target.closest('.module_splash_tab_close')) {
        labModuleSplashClose(el.labSplash);
    } else {
        labModuleSplashRestore(el.labSplash);
    }
});
