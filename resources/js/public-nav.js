// RSYNC public top bar (partials/public-nav): the account menu and the phone Menu.
// Buttons with data-pn-toggle open the element named in aria-controls. Esc, a click outside, or the same
// button closes it. The Menu sheet is a modal: focus moves to Close, stays inside, and returns afterwards.
// A panel with data-pn-adaptive (the Notices bell) is a dropdown on laptops and a modal sheet on phones.
import { initNoticeBell } from './notice-bell.js';

const bar = document.querySelector('[data-public-nav]');

if (bar) {
    const toggles = [...bar.querySelectorAll('[data-pn-toggle]')];
    const panelOf = btn => document.getElementById(btn.getAttribute('aria-controls'));
    let openBtn = null;

    const close = (refocus) => {
        if (!openBtn) return;
        const btn = openBtn;
        openBtn = null;
        btn.setAttribute('aria-expanded', 'false');
        panelOf(btn).hidden = true;
        document.documentElement.style.overflow = '';
        if (refocus) btn.focus();
    };

    const phone = matchMedia('(max-width: 900px)');

    const open = (btn) => {
        const panel = panelOf(btn);
        if (panel.hasAttribute('data-pn-adaptive')) panel.setAttribute('aria-modal', phone.matches ? 'true' : 'false');
        btn.setAttribute('aria-expanded', 'true');
        panel.hidden = false;
        openBtn = btn;
        if (panel.getAttribute('aria-modal') === 'true') {
            document.documentElement.style.overflow = 'hidden';   // the page behind does not scroll
            panel.querySelector('[data-pn-close]')?.focus();
        } else if (panel.hasAttribute('data-pn-adaptive')) {
            panel.focus({ preventScroll: true });   // the dropdown: Tab goes on into the list
        }
        panel.dispatchEvent(new CustomEvent('pn:open'));
    };

    toggles.forEach(btn => btn.addEventListener('click', e => {
        e.stopPropagation();
        const wasOpen = openBtn === btn;
        close(false);
        if (!wasOpen) open(btn);
    }));

    bar.querySelectorAll('[data-pn-close]').forEach(b => b.addEventListener('click', () => close(true)));

    document.addEventListener('keydown', e => {
        if (!openBtn) return;
        if (e.key === 'Escape') {
            close(true);
            return;
        }
        const panel = panelOf(openBtn);
        if (e.key === 'Tab' && panel.getAttribute('aria-modal') === 'true') {
            const items = [...panel.querySelectorAll('a[href],button')].filter(el => el.offsetParent !== null);
            const first = items[0];
            const last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    });

    document.addEventListener('click', e => {
        if (openBtn && !panelOf(openBtn).contains(e.target) && !openBtn.contains(e.target)) close(false);
    });

    // A link to a #section of the page we are on (e.g. "For landlords" on the home page) closes the Menu.
    bar.querySelectorAll('.pn-sheet a, .pn-pop a').forEach(a => a.addEventListener('click', () => close(false)));

    // A dropdown (not modal: the Repairs menu, the account menu, the bell on laptops) closes when the focus moves
    // on past it, so Tab never leaves an open menu behind (QA D8). The phone Menu sheet keeps the focus inside instead.
    document.addEventListener('focusin', e => {
        if (!openBtn) return;
        const panel = panelOf(openBtn);
        if (panel.getAttribute('aria-modal') === 'true') return;
        if (!panel.contains(e.target) && !openBtn.contains(e.target)) close(false);
    });

    // Crossing the phone size while a panel is open: put it away (the Menu and the Notices change shape).
    phone.addEventListener('change', () => close(false));

    // Log out asks first. Cancel puts the person back on their own dashboard (admin, landlord or tenant);
    // "Log out" sends the same POST form as before. If JavaScript is off, the forms still log out directly.
    const logoutBox = bar.querySelector('[data-pn-logout-dialog]');
    if (logoutBox && typeof logoutBox.showModal === 'function') {
        let logoutForm = null;
        bar.querySelectorAll('form.pn-logout, form.pn-logout-sheet').forEach(form => form.addEventListener('submit', e => {
            e.preventDefault();
            logoutForm = form;
            close(false);
            logoutBox.showModal();
            logoutBox.querySelector('[data-pn-logout-cancel]').focus();
        }));
        logoutBox.querySelector('[data-pn-logout-yes]').addEventListener('click', () => {
            logoutBox.close();
            logoutForm?.submit();   // form.submit() does not fire the submit event again
        });
        const cancel = () => {
            logoutBox.close();
            const home = new URL(logoutBox.dataset.home, location.href);
            if (home.pathname !== location.pathname) location.assign(home.href);   // already on the dashboard: just close
        };
        logoutBox.querySelector('[data-pn-logout-cancel]').addEventListener('click', cancel);
        logoutBox.addEventListener('cancel', e => { e.preventDefault(); cancel(); });   // Esc counts as Cancel
        logoutBox.addEventListener('click', e => { if (e.target === logoutBox) cancel(); });   // a click on the dark backdrop too
    }

    initNoticeBell(bar);
}
