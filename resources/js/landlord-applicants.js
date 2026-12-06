// RSYNC landlord Applicants page: Verify / Reject / Assign to room and room viewings for every room at once.
// Uses the same addresses (data-url-* on <body>) and the same answers as the Applicants window on the dashboard.
// Windows are native <dialog> elements: focus stays inside, Esc closes, focus returns to the button.
import './public-nav.js';   // the top bar: account menu and phone Menu
import { initViewingActions } from './applicant-actions.js';
import { initChat } from './chat.js';

const page = document.body.dataset;
const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

function post(url, body) {
    return fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').content,
        },
        body: new URLSearchParams(body),
    }).then(r => r.json().then(data => (r.ok ? data : { status: 'error', message: data.message || 'Request failed.' })))
        .catch(() => ({ status: 'error', message: 'No connection. Please try again.' }));
}

function showError(el, message) {
    if (!el) return;
    el.textContent = message || '';
    el.hidden = !message;
}

const pageError = message => {
    showError($('#ap_err'), message);
    $('#ap_err').scrollIntoView({ block: 'nearest' });
};

// ── Windows ──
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

// ── Confirm window (Cancel has the focus) ──
const confirmDlg = $('#confirmDialog');
const confirmGo = $('#confirm_go');
let confirmJob = null;

function confirmAction(job) {
    confirmJob = job;
    $('#confirm-title').textContent = job.title;
    $('#confirm-body').textContent = job.body;
    confirmGo.textContent = job.action;
    confirmGo.className = 'btn ' + (job.danger === false ? 'btn-dark' : 'btn-danger');
    confirmGo.disabled = false;
    showError($('#confirm_err'), '');
    openDialog(confirmDlg, $('[data-close]', confirmDlg));
}

confirmGo?.addEventListener('click', () => {
    const job = confirmJob;
    if (!job) return;
    confirmGo.disabled = true;
    confirmGo.textContent = 'Working…';
    job.run().then(res => {
        if (res && res.status === 'error') {
            showError($('#confirm_err'), res.message || 'That did not work. Please try again.');
            confirmGo.disabled = false;
            confirmGo.textContent = job.action;
            return;
        }
        location.reload();
    });
});

// ── Verify / Reject / Assign (table rows and phone cards) ──
const assignDlg = $('#assignModal');
let current = null;

$$('[data-ap-root]').forEach(root => {
    root.addEventListener('click', e => {
        const verify = e.target.closest('[data-verify]');
        const reject = e.target.closest('[data-reject]');
        const assign = e.target.closest('[data-assign], [data-assign-user]');
        if (verify) {
            const d = verify.dataset;
            confirmAction({
                title: `Verify ${d.who}?`,
                body: `${d.who} gets a notice that you accepted their application. You can then assign them to the room.`,
                action: 'Verify',
                danger: false,
                run: () => post(page.urlVerify, { application_id: d.app, user_id: d.user, room_id: d.room }),
            });
        } else if (reject) {
            const d = reject.dataset;
            confirmAction({
                title: `Reject ${d.who}?`,
                body: `Their application will show as Rejected, and their contact details are hidden from you. They get a notice.`,
                action: 'Reject',
                run: () => post(page.urlReject, { application_id: d.app, room_id: d.room }),
            });
        } else if (assign) {
            const d = assign.dataset;
            current = { room: d.room, user: d.user || d.assignUser, who: d.who || d.assignName, roomName: d.roomName };
            const today = new Date();
            const end = new Date(today);
            end.setMonth(end.getMonth() + 1);
            $('#as_start').value = today.toISOString().split('T')[0];
            $('#as_end').value = end.toISOString().split('T')[0];
            $('#assign-who').textContent = `${current.who || 'This applicant'} in ${current.roomName || 'this room'}`;
            showError($('#as_err'), '');
            openDialog(assignDlg, $('#as_start'));
        }
    });

    initViewingActions({
        root,
        post,
        urls: { confirm: page.urlViewingConfirm, propose: page.urlViewingPropose },
        openDialog,
        onChange: () => location.reload(),
        showError: pageError,
    });
});

$('#assignForm')?.addEventListener('submit', e => {
    e.preventDefault();
    const start = $('#as_start').value;
    const end = $('#as_end').value;
    if (!start || !end) return showError($('#as_err'), 'Please choose the contract start and end dates.');
    if (end <= start) return showError($('#as_err'), 'The contract end must be after the start.');
    const go = $('#as_go');
    go.disabled = true;
    post(page.urlAssign, { room_id: current.room, user_id: current.user, start_date: start, end_date: end }).then(res => {
        go.disabled = false;
        if (res.status === 'error') showError($('#as_err'), res.message || 'Something went wrong.');
        else location.reload();
    });
});

// ── A notice links to #app-12: on phones that row is a card (#card-12) ──
const m = location.hash.match(/^#app-(\d+)$/);
if (m) {
    const row = document.getElementById('app-' + m[1]);
    const target = row && row.offsetParent !== null ? row : document.getElementById('card-' + m[1]);
    if (target) {
        target.classList.add('is-target');
        target.setAttribute('tabindex', '-1');
        target.scrollIntoView({ block: 'center' });
        target.focus({ preventScroll: true });
    }
}

// ── Messages with one applicant (resources/js/chat.js). A notice link ?chat=12 opens that conversation. ──
initChat();

// The notice "New question about ..." links to #inquiries: open the folded list there.
const openInquiries = () => {
    const box = document.getElementById('inquiries');
    if (box && location.hash === '#inquiries') box.open = true;
};
openInquiries();
window.addEventListener('hashchange', openInquiries);
