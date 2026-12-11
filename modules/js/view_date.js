// DATE OF THE CONTENT (top bar, modules/inc/top_bar.php #bar_view_date): the date the content is shown at, kept in the
// server session (to_do = view_date, inc/basis_functions.php labo_view_date); every request after a change reads the
// content of that date. Today: only the calendar; another day: the date in the button, a past day is read only
// (red, "read only"), a future day can be edited. A change loads again the page and the splashes open. Last / next
// semester: the first day of the semester before / after the one of the date shown (semesters of the school year:
// from 1 August and from 1 February).
(function () {
    const box = document.getElementById('bar_view_date');
    if (box == null) { return; }
    const button = box.querySelector('.view_date_button');
    const panel = box.querySelector('.view_date_panel');
    const input = box.querySelector('.view_date_input');
    const label = box.querySelector('.view_date_label');

    function format (date) {
        const d = new Date(date + 'T12:00:00');
        if (isNaN(d)) { return date; }
        // Swiss formats (dd.mm.yyyy), English as in Britain (dd/mm/yyyy)
        const locale = {en: 'en-GB', fr: 'fr-CH', de: 'de-CH'}[document.documentElement.lang] || document.documentElement.lang || undefined;
        try { return d.toLocaleDateString(locale, {day: '2-digit', month: '2-digit', year: 'numeric'}); } catch (e) { return date; }
    }

    function show (date, today, readOnly) {
        box.dataset.date = date;
        box.dataset.today = today;
        input.value = date;
        const other = date !== today;
        box.classList.toggle('view_date_past', readOnly);
        box.classList.toggle('view_date_future', other && !readOnly);
        label.textContent = other ? format(date) + (readOnly ? ' · ' + labT('view_date.read_only') : '') : '';
        document.body.classList.toggle('view_date_read_only', readOnly);
        stepTitles();
    }

    // first day of the semester of a date (Y-m-d), moved by step semesters
    const SEMESTER_MONTHS = [2, 8];
    function semester (date, step) {
        let [y, m] = date.split('-').map(Number);
        let start = m >= SEMESTER_MONTHS[1] ? SEMESTER_MONTHS[1] : (m >= SEMESTER_MONTHS[0] ? SEMESTER_MONTHS[0] : SEMESTER_MONTHS[1]);
        if (m < SEMESTER_MONTHS[0]) { y--; }
        let months = y * 12 + (start - 1) + step * 6;
        return Math.floor(months / 12) + '-' + String(months % 12 + 1).padStart(2, '0') + '-01';
    }
    function stepTitles () {
        box.querySelectorAll('.view_date_step').forEach(b => { b.title = format(semester(box.dataset.date, Number(b.dataset.step))); });
    }

    function open (yes) {
        panel.hidden = !yes;
        button.setAttribute('aria-expanded', yes ? 'true' : 'false');
        if (yes) { input.focus(); }
    }

    function set (date) {
        if (date === box.dataset.date || (date === '' && box.dataset.date === box.dataset.today)) { open(false); return; }
        if (document.querySelector('save:not([not]):not([all])') && !confirm(labT('view_date.unsaved'))) { input.value = box.dataset.date; return; }
        const f = new FormData();
        f.append('to_do', 'view_date');
        f.append('date', date);
        ajaxPost(labSwapUrl, f, function (r) {
            if (r == 'ko-not_logged') { window.location.href = ''; return; }
            if (r.substr(0, 3) != 'ok-') { throwMessage(r.substr(3)); input.value = box.dataset.date; return; }
            let state;
            try { state = JSON.parse(r.substr(3)); } catch (e) { return; }
            show(state.date, state.today, state.read_only);
            open(false);
            // the content of the new date: the page and the splashes open
            if (typeof generator !== 'undefined' && generator) { setTable(generator); }
            if (typeof labModuleSplashes === 'function') { labModuleSplashes().forEach(s => labModuleSplashReload(s)); }
        });
    }

    show(box.dataset.date, box.dataset.today, box.dataset.date < box.dataset.today);
    button.addEventListener('click', () => open(panel.hidden));
    // typed by parts (the year digit by digit): the date is taken after a pause, a full year only
    let timer = null;
    const take = () => { clearTimeout(timer); if (/^\d{4}-\d{2}-\d{2}$/.test(input.value) && input.value >= '1900-01-01' && input.value <= '2199-12-31') { set(input.value); } };
    input.addEventListener('change', () => { clearTimeout(timer); timer = setTimeout(take, 900); });
    input.addEventListener('keydown', (e) => {
        if (e.key == 'Escape') { clearTimeout(timer); input.value = box.dataset.date; open(false); button.focus(); }
        if (e.key == 'Enter') { e.preventDefault(); take(); }
    });
    box.querySelector('.view_date_today').addEventListener('click', () => set(''));
    box.querySelectorAll('.view_date_step').forEach(b => b.addEventListener('click', () => set(semester(box.dataset.date, Number(b.dataset.step)))));
    document.addEventListener('click', (e) => { if (!panel.hidden && !box.contains(e.target)) { open(false); } });
})();
