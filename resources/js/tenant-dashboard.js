// RSYNC tenant pages (My room, Payments, Repairs, Applications): the shared top bar, messages with the landlord,
// and on Applications the viewing-time and cancel windows. Every form also works without this script.
import './public-nav.js';   // the top bar: account menu, Notices, phone Menu
import { initChat } from './chat.js';
import { shrinkInputAll, submitAfterShrinking } from './image-shrink.js';

// Old links to the one-page dashboard (#payments, #maintenance, #applications; notices saved before the split):
// go to the page they mean, keeping ?chat=. The My room page also does this in <head>, before it is drawn.
const OLD = {
    payments: 'payments',
    maintenance: 'repairs',
    repairs: 'repairs',
    applications: 'applications',
};
function followOldHash() {
    const key = location.hash.slice(1);
    const want = Object.hasOwn(OLD, key) ? OLD[key] : null;   // not #__proto__, #toString …
    if (!want || !/\/tenant\/dashboard\/?$/.test(location.pathname)) return false;
    location.replace(location.pathname.replace(/dashboard\/?$/, want) + location.search);
    return true;
}
window.addEventListener('hashchange', followOldHash);

if (!followOldHash()) {
    // The one-time message: the x hides it.
    document.querySelectorAll('[data-flash-close]').forEach(b => b.addEventListener('click', () => {
        b.closest('[data-flash]')?.remove();
        document.getElementById('main')?.focus({ preventScroll: true });
    }));

    // "Ask for a repair" (My room) lands on the form: put the cursor in the text box.
    // The browser moves the focus to the #repair-form target itself after the page loads, so wait for that.
    if (location.hash === '#repair-form') {
        const toDesc = () => document.getElementById('m-desc')?.focus();
        if (document.readyState === 'complete') setTimeout(toDesc); else window.addEventListener('load', () => setTimeout(toDesc), { once: true });
    }

    initWindows();
    initRepairPhotos();

    // Messages with the landlord (resources/js/chat.js). A notice link ?chat=12 or ?chat=t12 opens it.
    initChat();
}

// ── Applications: ask for a viewing time, and cancel an application ──
// Native <dialog> windows: focus stays inside, Esc closes, focus goes back to the button that opened them.
function initWindows() {
    const openers = new WeakMap();
    const openDialog = (dlg, focusEl) => {
        if (!dlg.open) {
            openers.set(dlg, document.activeElement);
            dlg.showModal();
        }
        (focusEl || dlg.querySelector('[autofocus]') || dlg.querySelector('[data-tdlg-close]'))?.focus();
    };
    document.querySelectorAll('#tViewingDialog, #tCancelDialog').forEach(dlg => {
        dlg.addEventListener('close', () => {
            const back = openers.get(dlg);
            if (back && document.contains(back)) back.focus();
        });
        dlg.querySelectorAll('[data-tdlg-close]').forEach(b => b.addEventListener('click', () => dlg.close()));
        dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
    });

    const tvDlg = document.getElementById('tViewingDialog');
    const tvForm = document.getElementById('tViewingForm');
    if (tvDlg && tvForm) {
        const date = document.getElementById('tv_date');
        const time = document.getElementById('tv_time');
        const err = document.getElementById('tv_err');
        const setErr = m => {
            err.textContent = m || '';
            err.hidden = !m;
            [date, time].forEach(el => (m ? el.setAttribute('aria-describedby', 'tv_err') : el.removeAttribute('aria-describedby')));
        };

        const openPick = (d, message = '') => {
            tvForm.action = tvForm.dataset.urlTemplate.replace('/0/', `/${encodeURIComponent(d.tPick)}/`);
            const has = Boolean(d.current);
            document.getElementById('tv-title').textContent = has ? 'Pick another time' : 'Pick a time to see the room';
            document.getElementById('tv-who').textContent = has
                ? `${d.roomName}: the current time is ${d.current}. Choose a new day and time.`
                : `${d.roomName}: choose a day and time that suits you.`;
            const ahead = d.date && d.time && new Date(`${d.date}T${d.time}`) > new Date();
            date.value = ahead ? d.date : '';
            time.value = ahead ? d.time : '';
            setErr(message);
            openDialog(tvDlg, date);
        };

        document.querySelectorAll('[data-t-pick]').forEach(btn => btn.addEventListener('click', () => openPick(btn.dataset)));

        tvForm.addEventListener('submit', e => {
            let msg = '';
            if (!date.value || !time.value) msg = 'Please choose a day and a time.';
            else if (date.value < date.min || date.value > date.max) msg = 'Please choose a day within the next 30 days.';
            else if (new Date(`${date.value}T${time.value}`) <= new Date()) msg = 'That time has already passed. Please choose a later time.';
            if (msg) {
                e.preventDefault();
                setErr(msg);
                (date.value ? time : date).focus();
                return;
            }
            tvForm.querySelector('[type=submit]').disabled = true;
        });

        // The server refused the time: open the window again for that application, with the message.
        const again = tvDlg.dataset.reopen && document.querySelector(`[data-t-pick="${CSS.escape(tvDlg.dataset.reopen)}"]`);
        if (again) {
            const flash = document.querySelector('.flash.err p');
            openPick(again.dataset, flash ? flash.textContent.trim() : '');
        }
    }

    const tcDlg = document.getElementById('tCancelDialog');
    let cancelForm = null;
    document.querySelectorAll('[data-cancel-form]').forEach(f => f.addEventListener('submit', e => {
        if (!tcDlg) return;   // no window: the form is sent as it is
        e.preventDefault();
        cancelForm = f;
        document.getElementById('tc-title').textContent = `Cancel your application for ${f.dataset.roomName}?`;
        document.getElementById('tc-body').textContent = 'The landlord gets a notice, and can no longer see your contact details, answers or valid ID for this room. You can apply again later.';
        openDialog(tcDlg);
    }));
    document.getElementById('tc_go')?.addEventListener('click', e => {
        if (!cancelForm) return;
        e.currentTarget.disabled = true;
        e.currentTarget.textContent = 'Cancelling…';
        cancelForm.submit();
    });
}

// ── Repairs: pictures for a new request (optional) ──
// Shows small previews of the chosen pictures, checks how many, and makes big phone photos smaller before sending.
function initRepairPhotos() {
    const input = document.querySelector('[data-photo-input]');
    if (!input) return;
    const max = Number(input.dataset.max) || 5;
    const list = document.querySelector('[data-photo-picks]');
    const err = document.querySelector('[data-photo-err]');
    let urls = [];

    const setErr = msg => {
        err.textContent = msg;
        err.hidden = !msg;
        input.setCustomValidity(msg);
        if (msg) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
    };

    input.addEventListener('change', () => {
        urls.forEach(u => URL.revokeObjectURL(u));
        urls = [];
        list.replaceChildren();
        const files = [...(input.files || [])];
        const bad = files.find(f => !/^image\/(jpeg|png|webp)$/.test(f.type));
        if (files.length > max) setErr(`You chose ${files.length} pictures. Please choose up to ${max}.`);
        else if (bad) setErr('Pictures must be JPG, PNG or WEBP photos.');
        else setErr('');

        files.slice(0, max).forEach(f => {
            if (!/^image\//.test(f.type)) return;
            const url = URL.createObjectURL(f);
            urls.push(url);
            const li = document.createElement('li');
            const img = document.createElement('img');
            img.src = url;
            img.alt = f.name;   // textContent-safe: alt is an attribute, never HTML
            li.append(img);
            list.append(li);
        });
        list.hidden = !list.children.length;
        if (!err.textContent) shrinkInputAll(input);
    });
    submitAfterShrinking(input.form);
}
