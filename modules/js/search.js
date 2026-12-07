// SEARCH OF THE TOP BAR (modules/inc/top_bar.php #bar_search, modules/inc/search_functions.php)
// typing (2 characters or more, after a pause): to_do = search, the results of the plugins the user can open;
// a result opens its page (menu entry) with its modules filtered on the row found (js/script.js labSearchTake); a page
// that is not in the menu opens in a splash that can be reduced to the dock (js/module_splash.js labPageSplashOpen)
// keys: down / up to choose, enter to open, escape to close; phone: the magnifier opens the field under the bar
(function () {
    const box = document.getElementById('bar_search');
    if (box == null) { return; }
    const bar = document.getElementById('labo_bar');
    const opener = document.getElementById('bar_search_open');
    const input = document.getElementById('bar_search_input');
    const list = document.getElementById('bar_search_results');
    let timer = null;
    let asked = 0;
    let results = [];
    let active = -1;

    function show (open) {
        list.hidden = !open;
        input.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (!open) { active = -1; }
    }

    function mark (i) {
        let items = list.querySelectorAll('.bar_search_item');
        if (items.length == 0) { return; }
        active = (i + items.length) % items.length;
        items.forEach((it, n) => { it.setAttribute('aria-selected', n == active ? 'true' : 'false'); });
        items[active].scrollIntoView({'block': 'nearest'});
    }

    function render () {
        list.innerHTML = '';
        active = -1;
        if (results.length == 0) {
            let none = document.createElement('div');
            none.className = 'bar_search_none';
            labSetText(none, 'search.none');
            list.appendChild(none);
        }
        results.forEach((res, i) => {
            let it = document.createElement('div');
            it.className = 'bar_search_item';
            it.setAttribute('role', 'option');
            it.dataset.i = i;
            let label = document.createElement('strong');
            label.textContent = res.label;
            it.appendChild(label);
            let detail = typeof res.detail == 'object' && res.detail !== null ? labPickLang(res.detail) : res.detail;
            if (detail) {
                let d = document.createElement('span');
                d.textContent = detail;
                it.appendChild(d);
            }
            list.appendChild(it);
        });
        show(true);
    }

    function run () {
        let q = input.value.trim();
        if (q.length < 2) { asked++; results = []; list.innerHTML = ''; show(false); return; }
        let n = ++asked;
        let f = new FormData();
        f.append('to_do', 'search');
        f.append('q', q);
        ajaxPost(labSwapUrl, f, function (r) {
            // an answer to an older search: forgotten
            if (n != asked) { return; }
            if (r == 'ko-not_logged') { window.location.href = ''; return; }
            if (r.substr(0, 3) != 'ok-') { console.log(r); return; }
            try { results = JSON.parse(r.substr(3)); } catch (e) { results = []; }
            render();
        });
    }

    function open (res) {
        if (res == null) { return; }
        show(false);
        input.blur();
        bar.classList.remove('search_open');
        opener.setAttribute('aria-expanded', 'false');
        let entry = labMenuEntry(res.index);
        // a page not in the menu (pages.tab_order < 0, e.g. the pages of a person): in a splash (js/module_splash.js)
        if (entry == null) { labPageSplashOpen(res); return; }
        labSearchPending = res;
        activeBloc(res.index);
        setTable(res.index);
        window.scrollTo(0, 0);
    }

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(run, 250);
    });
    input.addEventListener('focus', () => { if (list.children.length > 0 && input.value.trim().length >= 2) { show(true); } });
    input.addEventListener('keydown', (e) => {
        if (e.key == 'ArrowDown') { e.preventDefault(); if (list.hidden) { show(true); } mark(active + 1); }
        else if (e.key == 'ArrowUp') { e.preventDefault(); mark(active - 1); }
        else if (e.key == 'Enter') { e.preventDefault(); clearTimeout(timer); open(results[active >= 0 ? active : 0]); }
        else if (e.key == 'Escape') { show(false); bar.classList.remove('search_open'); opener.setAttribute('aria-expanded', 'false'); }
    });
    // mousedown: before the blur of the field
    list.addEventListener('mousedown', (e) => {
        let it = e.target.closest('.bar_search_item');
        if (it != null) { e.preventDefault(); open(results[parseInt(it.dataset.i, 10)]); }
    });
    document.addEventListener('click', (e) => { if (!box.contains(e.target)) { show(false); } });
    // phone: the magnifier opens and closes the field
    opener.addEventListener('click', () => {
        let o = bar.classList.toggle('search_open');
        opener.setAttribute('aria-expanded', o ? 'true' : 'false');
        if (o) { input.focus(); } else { show(false); }
    });
})();
