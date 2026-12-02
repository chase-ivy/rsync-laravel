// RSYNC Account page: the tabs (Profile, Personal details, Documents or Valid ID, Password) and the file buttons.
// Without this script every tab is a plain link (?tab=details) and every form still works.
import './public-nav.js';   // the top bar (landlords and tenants): account menu, Notices, phone Menu

const box = document.querySelector('[data-tabs]');

if (box) {
    const tabs = [...box.querySelectorAll('[role="tab"]')];
    const panelOf = tab => document.getElementById(tab.getAttribute('aria-controls'));

    // Shows one tab. keepUrl: do not touch the address bar; focus: move the focus to the tab.
    const select = (tab, { focus = false, keepUrl = false } = {}) => {
        tabs.forEach(t => {
            const on = t === tab;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            panelOf(t).hidden = !on;
        });
        if (focus) tab.focus();
        if (!keepUrl) {
            // ?tab= in the address, so a reload or a sent form comes back to the same tab.
            const url = new URL(location.href);
            url.searchParams.set('tab', tab.dataset.tab);
            url.hash = '';
            history.replaceState(null, '', url);
        }
    };
    const byName = name => tabs.find(t => t.dataset.tab === name);

    tabs.forEach((tab, i) => {
        tab.addEventListener('click', e => {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return;   // open in a new tab as usual
            e.preventDefault();
            select(tab);
        });
        tab.addEventListener('keydown', e => {
            const go = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
            if (go === undefined) return;
            e.preventDefault();
            select(tabs[(go + tabs.length) % tabs.length], { focus: true });
        });
    });

    // Links inside the page that name a tab ("Open Personal details").
    document.querySelectorAll('[data-tab-link]').forEach(a => a.addEventListener('click', e => {
        const tab = byName(a.dataset.tabLink);
        if (!tab) return;
        e.preventDefault();
        select(tab, { focus: true });
    }));

    // #details, #documents, #valid-id, #password (also #panel-details) open that tab, unless the server
    // opened another one because a form on it has errors or was just sent.
    const fromHash = () => {
        const name = location.hash.slice(1).replace(/^(panel|tab)-/, '');
        const tab = byName(name);
        if (tab) select(tab, { focus: true });
    };
    // Only a field error or the one-time message after a sent form ([data-flash]) counts, not the standing
    // "Please complete your details" reminder (.flash.warn), which shows on every visit until the details are filled.
    const serverPicked = new URL(location.href).searchParams.has('tab') || document.querySelector('.f-err, [data-flash]');
    if (location.hash && !serverPicked) fromHash();
    window.addEventListener('hashchange', fromHash);

    // After a form with errors: put the cursor in the first field with an error.
    const bad = document.querySelector('[role="tabpanel"]:not([hidden]) [aria-invalid="true"]');
    if (bad) bad.focus({ preventScroll: false });
}

// File buttons: the picker opens from the button; then the file name shows and Save is enabled.
document.querySelectorAll('[data-file-form]').forEach(form => {
    const input = form.querySelector('input[type="file"]');
    const name = form.querySelector('[data-file-name]');
    const save = form.querySelector('[data-file-save]');
    if (!input || !save) return;
    const sync = () => {
        const file = input.files && input.files[0];
        save.hidden = !file;
        if (name) name.textContent = file ? file.name : '';
    };
    sync();
    input.addEventListener('change', () => {
        sync();
        if (input.files && input.files[0]) save.focus();
    });
    form.addEventListener('submit', () => { save.disabled = true; });
});

// The one-time message: the x hides it.
document.querySelectorAll('[data-flash-close]').forEach(b => b.addEventListener('click', () => {
    b.closest('[data-flash]')?.remove();
    document.getElementById('main')?.focus({ preventScroll: true });
}));
