// MOVABLE SPLASHES: the splash of a module (js/module_splash.js) and of a field (js/field_opener.js) are moved by their
// title bar (mouse, pen or finger). From the first move the background of the splash is removed: the page around it
// is seen and can be used again (scroll, other fields), the splash stays above it.
// Double-click on the title bar: back to the middle, with its background.
// events: delegated (labOn, js/labo_events.js)

const labSplashMove = {
    // title bar => box moved, splash (full screen layer)
    heads: '.module_splash_head, .lab_opener_head',
    boxes: '.module_splash_box, .lab_opener_box',
    splashes: 'modulesplash, .lab_opener_splash',
    // the buttons of the bar keep their click, and the module tabs of a page splash (js/module_splash.js)
    tools: '.module_splash_tools, .module_splash_tabs, .lab_opener_tools, [role="button"], button, input, select, textarea, a'
};

function labSplashPlace (box, x, y) {
    // the title bar stays on the screen (at least 3rem of it, and its top)
    let r = box.getBoundingClientRect();
    let baseX = r.left - (box.labX || 0);
    let baseY = r.top - (box.labY || 0);
    let minX = 48 - (baseX + r.width), maxX = window.innerWidth - 48 - baseX;
    let minY = -baseY, maxY = window.innerHeight - 40 - baseY;
    box.labX = Math.min(Math.max(x, minX), maxX);
    box.labY = Math.min(Math.max(y, minY), maxY);
    box.style.transform = 'translate(' + Math.round(box.labX) + 'px, ' + Math.round(box.labY) + 'px)';
}

function labSplashReset (box) {
    box.labX = 0;
    box.labY = 0;
    box.style.transform = '';
    let splash = box.closest(labSplashMove.splashes);
    if (splash) { splash.classList.remove('splash_moved'); }
}

labOn('pointerdown', labSplashMove.heads, (head, e) => {
    if (e.button !== 0 || e.target.closest(labSplashMove.tools)) { return; }
    let box = head.closest(labSplashMove.boxes);
    let splash = head.closest(labSplashMove.splashes);
    // a splash in full page (js/module_splash.js) stays in place
    if (!box || !splash || splash.classList.contains('splash_full')) { return; }
    e.preventDefault();
    let startX = e.clientX - (box.labX || 0);
    let startY = e.clientY - (box.labY || 0);
    let moved = false;
    head.setPointerCapture(e.pointerId);
    head.classList.add('splash_dragging');
    let move = (ev) => {
        if (!moved && Math.abs(ev.clientX - e.clientX) + Math.abs(ev.clientY - e.clientY) < 4) { return; }
        if (!moved) {
            moved = true;
            // the background goes away with the first move: what is under the splash can be seen
            splash.classList.add('splash_moved');
        }
        labSplashPlace(box, ev.clientX - startX, ev.clientY - startY);
    };
    let end = () => {
        head.classList.remove('splash_dragging');
        head.removeEventListener('pointermove', move);
        head.removeEventListener('pointerup', end);
        head.removeEventListener('pointercancel', end);
    };
    head.addEventListener('pointermove', move);
    head.addEventListener('pointerup', end);
    head.addEventListener('pointercancel', end);
});

labOn('dblclick', labSplashMove.heads, (head, e) => {
    if (e.target.closest(labSplashMove.tools)) { return; }
    let box = head.closest(labSplashMove.boxes);
    if (box) { labSplashReset(box); }
});

// window smaller: a moved splash comes back on the screen
window.addEventListener('resize', () => {
    document.querySelectorAll(labSplashMove.boxes).forEach(box => {
        if (box.labX || box.labY) { labSplashPlace(box, box.labX, box.labY); }
    });
});
