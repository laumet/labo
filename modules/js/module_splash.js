// MODULE IN A SPLASH (input type "module", modules/inc/constructor_swap_functions.php labo_module_splash_content)
// the button of a row (span.module_opener) opens another module, filtered on a value of the row, in a splash:
//   <modulesplash> > .module_splash_box > head (title, reduce, close) + body (<module index page key>)
// the module works like in the editor (fields, save, add, openers...): its <module> gives the scope and the page
// reduce: the splash is hidden and a tab goes to the dock at the bottom of the screen (#module_splash_dock),
//   with the texts of the first two fields of the module; click on the tab: the splash again, its cross: closed
// several splashes can be open or reduced; the same button again shows the splash already open
// events: delegated (js/labo_events.js)

function labModuleSplashes () {
    return [...document.querySelectorAll('modulesplash')];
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

    ajaxPost(labSwapUrl, f, function (r) {
        opener.classList.remove('busy');
        if (r == 'ko-not_logged') { window.location.href = ''; return; }
        if (r.substr(0, 2) != 'ok') { throwMessage(r.substr(3)); return; }
        labModuleSplashBuild(key, r.substr(3));
    }, false, function () { opener.classList.remove('busy'); });
}

function labModuleSplashBuild (key, html) {
    let s = document.createElement('modulesplash');
    s.labKey = key;
    s.innerHTML = '<div class="module_splash_bg"></div><div class="module_splash_box" role="dialog">'
        + '<div class="module_splash_head"><strong class="module_splash_title"></strong>'
        + '<span class="module_splash_tools"><span class="module_splash_reduce" role="button"></span><span class="module_splash_close" role="button"></span></span></div>'
        + '<div class="module_splash_body"></div></div>';
    labSetText(s.querySelector('.module_splash_reduce'), 'module_splash.reduce', 'data-i18n-title');
    labSetText(s.querySelector('.module_splash_close'), 'module_splash.close', 'data-i18n-title');
    let body = s.querySelector('.module_splash_body');
    body.innerHTML = html;

    // the title of the module goes to the head of the splash (with its translations)
    let h1 = body.querySelector('h1');
    let title = s.querySelector('.module_splash_title');
    if (h1 != null) {
        title.textContent = h1.textContent;
        if (h1.hasAttribute('data-lang-text')) { title.setAttribute('data-lang-text', h1.getAttribute('data-lang-text')); }
        h1.remove();
    }
    // see as: the one of the module of the button (sent with the request), no selector in the splash
    body.querySelectorAll('select[name="see_as"]').forEach(sel => sel.remove());

    document.body.appendChild(s);
    let m = body.querySelector('module') || body;
    // same setup as the content of the editor, for this module only
    setEditor(m);
    setHeaderTabs(m);
    setTotalisers(m);
    runGeneratorScripts(s);
}

// texts of the first two fields of the module (first row) that have one: text of the tab of a reduced splash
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
    tab.querySelector('.module_splash_tab_text').textContent = labModuleSplashSummary(s) || title;
    tab.title = title;
    labSetText(tab.querySelector('.module_splash_tab_close'), 'module_splash.close', 'data-i18n-title');
    tab.labSplash = s;
    s.labTab = tab;
    s.hidden = true;
    labModuleSplashDock().appendChild(tab);
}

function labModuleSplashRestore (s) {
    if (s.labTab) {
        s.labTab.remove();
        s.labTab = null;
    }
    s.hidden = false;
    document.body.appendChild(s); // above the other splashes
}

// rows modified and not saved: confirmation before closing
function labModuleSplashClose (s) {
    if (s.querySelector('save:not([not])') && !confirm(labT('module_splash.unsaved'))) { return; }
    if (s.labTab) { s.labTab.remove(); }
    s.remove();
}

labOn('click', '.module_opener', (el) => { labModuleSplashOpen(el); });
labOn('click', 'modulesplash .module_splash_reduce', (el) => { labModuleSplashReduce(el.closest('modulesplash')); });
labOn('click', 'modulesplash .module_splash_close', (el) => { labModuleSplashClose(el.closest('modulesplash')); });
labOn('click', '#module_splash_dock .module_splash_tab', (el, e) => {
    e.stopPropagation();
    if (e.target.closest('.module_splash_tab_close')) {
        labModuleSplashClose(el.labSplash);
    } else {
        labModuleSplashRestore(el.labSplash);
    }
});
