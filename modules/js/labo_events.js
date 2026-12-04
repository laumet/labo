// EVENT DELEGATION ////////////////////////////////////////////////
// one listener per type of event on document, the event is routed to the handlers whose CSS selector matches
// the element where it happened or one of its parents (from the nearest to document, like the bubbling)
//   labOn('input', 'row input', (el, e) => { ... });   el: the element matching the selector, e: the event
// works for the content loaded later (rows, splashes...): nothing to attach when the content changes
// a handler calling e.stopPropagation() stops the routing (the next parents are not checked)
// the event must bubble: focus / blur => focusin / focusout, synthetic events => new Event('change', { bubbles: true })
// loaded before the other scripts of the modules (modules/inc/labo_scripts.php)

const labRoutes = {};

function labOn (type, selector, handler) {
    if (!labRoutes[type]) {
        labRoutes[type] = [];
        document.addEventListener(type, labDispatch);
    }
    labRoutes[type].push({ selector: selector, handler: handler });
}

function labDispatch (e) {
    const routes = labRoutes[e.type];
    let el = e.target instanceof Element ? e.target : (e.target && e.target.parentElement) || null;
    for (; el && el !== document.documentElement; el = el.parentElement) {
        for (const route of routes) {
            if (el.matches(route.selector)) {
                route.handler(el, e);
                if (e.cancelBubble) { return; }
            }
        }
    }
}

// number of routes per type (console: labRoutesCount())
function labRoutesCount () {
    let count = {};
    Object.keys(labRoutes).forEach(t => { count[t] = labRoutes[t].length; });
    return count;
}
