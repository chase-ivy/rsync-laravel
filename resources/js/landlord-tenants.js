// RSYNC landlord Tenants page: the More menu of each tenant, the small window (Payments, Contact details),
// Move out (confirm window, then POST /landlord/tenants/remove), and Message (resources/js/chat.js).
import './public-nav.js';   // the top bar: account menu, Notices, phone Menu
import { initChat } from './chat.js';

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const page = document.body.dataset;

// ── More menus: one open at a time. Esc / a click outside closes; arrow keys move between the items. ──
let openMenu = null;   // the [data-more] box that is open

function closeMenu(refocus) {
    if (!openMenu) return;
    const btn = $('[data-more-btn]', openMenu);
    btn.setAttribute('aria-expanded', 'false');
    $('.menu', openMenu).hidden = true;
    if (refocus) btn.focus();
    openMenu = null;
}

const items = box => $$('.menu a, .menu button', box);

$$('[data-more]').forEach(box => {
    const btn = $('[data-more-btn]', box);
    btn.addEventListener('click', e => {
        e.stopPropagation();
        const was = openMenu === box;
        closeMenu(false);
        if (was) return;
        btn.setAttribute('aria-expanded', 'true');
        $('.menu', box).hidden = false;
        openMenu = box;
        // Keyboard and screen readers: start at the first item (a mouse click keeps the focus on the button).
        if (e.detail === 0) items(box)[0]?.focus();
    });
    box.addEventListener('keydown', e => {
        if (openMenu !== box) return;
        const list = items(box);
        const i = list.indexOf(document.activeElement);
        if (e.key === 'Escape') { e.preventDefault(); closeMenu(true); }
        else if (e.key === 'ArrowDown') { e.preventDefault(); list[(i + 1) % list.length].focus(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); list[(i - 1 + list.length) % list.length].focus(); }
        else if (e.key === 'Home') { e.preventDefault(); list[0].focus(); }
        else if (e.key === 'End') { e.preventDefault(); list[list.length - 1].focus(); }
    });
    box.addEventListener('focusout', e => { if (openMenu === box && !box.contains(e.relatedTarget) && e.relatedTarget) closeMenu(false); });
    $$('.menu a', box).forEach(a => a.addEventListener('click', () => closeMenu(false)));
});
document.addEventListener('click', e => { if (openMenu && !openMenu.contains(e.target)) closeMenu(false); });

// ── Windows (<dialog>): focus goes back to the button that opened them ──
const openers = new WeakMap();
function openDialog(dlg, focusEl) {
    if (!dlg.open) {
        openers.set(dlg, document.activeElement);
        dlg.showModal();
    }
    (focusEl || $('[autofocus]', dlg) || $('[data-close]', dlg))?.focus();
}
$$('dialog.dlg').forEach(dlg => {
    dlg.addEventListener('close', () => {
        const back = openers.get(dlg);
        if (back && document.contains(back)) back.focus();
    });
    $$('[data-close]', dlg).forEach(b => b.addEventListener('click', () => dlg.close()));
    dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
});

// More → Payments / Contact details: the row's <template> in the small window.
const info = $('#infoDialog');
$$('[data-info]').forEach(btn => btn.addEventListener('click', () => {
    const box = btn.closest('[data-more]');
    const tpl = document.getElementById('tpl-' + btn.dataset.info);
    if (!tpl) return;
    $('#info-title').textContent = btn.dataset.infoTitle;
    $('#info_body').replaceChildren(tpl.content.cloneNode(true));
    closeMenu(false);
    openers.set(info, $('[data-more-btn]', box));   // closing goes back to More
    info.showModal();
    $('[data-close]', info).focus();
}));

// ── Move out: confirm, then the same request as on My rooms ──
const confirmDlg = $('#confirmDialog');
const confirmGo = $('#confirm_go');
let job = null;

function post(url, body) {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').content },
        body: new URLSearchParams(body),
    }).then(async r => {
        let data = null;
        try { data = await r.json(); } catch (e) { data = null; }
        if (r.status === 419) return { status: 'error', message: 'This page has expired. Please reload the page and try again.' };
        if (!data) return { status: 'error', message: r.redirected ? 'Please verify your email address first.' : 'Something went wrong. Please try again.' };
        return r.ok ? data : { status: 'error', message: data.message || 'Something went wrong. Please try again.' };
    }).catch(() => ({ status: 'error', message: 'No connection. Please check your internet and try again.' }));
}

$$('[data-move-out]').forEach(btn => btn.addEventListener('click', () => {
    const d = btn.dataset;
    const box = btn.closest('[data-more]');
    closeMenu(false);
    job = { id: d.moveOut };
    $('#confirm-title').textContent = `Move out ${d.who}?`;
    $('#confirm-body').textContent = `${d.who}'s contract for ${d.roomName} ends today and their space opens up for someone new. Their account stays, and you can still read your messages.`;
    confirmGo.textContent = 'Move out';
    confirmGo.disabled = false;
    const err = $('#confirm_err');
    err.hidden = true;
    err.textContent = '';
    openers.set(confirmDlg, $('[data-more-btn]', box));
    confirmDlg.showModal();
    $('[data-close]', confirmDlg).focus();
}));

confirmGo?.addEventListener('click', async () => {
    if (!job) return;
    confirmGo.disabled = true;
    confirmGo.textContent = 'Working…';
    const res = await post(page.urlRemove, { tenant_id: job.id });
    if (res.status === 'removed' || res.status === 'success') {
        location.reload();
        return;
    }
    const err = $('#confirm_err');
    err.textContent = res.message || 'That did not work. Please try again.';
    err.hidden = false;
    confirmGo.disabled = false;
    confirmGo.textContent = 'Move out';
});

$('[data-flash-close]')?.addEventListener('click', e => e.currentTarget.closest('[data-flash]').remove());

// ── Messages with one tenant. A notice link ?chat=t12 opens that conversation. ──
initChat();
