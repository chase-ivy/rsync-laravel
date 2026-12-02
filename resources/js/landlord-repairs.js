// RSYNC landlord Repairs page: the phone switch between New / In progress / Done, and the Reply window.
// Start work and Mark as done are plain forms (they work without this script).
import './public-nav.js';   // the top bar: account menu, Notices, phone Menu

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];

// ── Phones: one column at a time ──
const seg = $('[data-seg]');
const board = $('.board');
if (seg && board) {
    seg.hidden = false;
    board.classList.add('is-tabbed');
    const buttons = $$('[data-col]', seg);
    const choose = (key, focus) => {
        buttons.forEach(b => b.setAttribute('aria-pressed', b.dataset.col === key ? 'true' : 'false'));
        $$('.col', board).forEach(c => { c.dataset.shown = c.id === 'col-' + key ? '1' : '0'; });
        if (focus) $('#col-' + key)?.querySelector('.rq, .col-empty')?.scrollIntoView({ block: 'nearest' });
    };
    buttons.forEach(b => b.addEventListener('click', () => choose(b.dataset.col, false)));
    // A link to one request (#repair-12, from a notice) shows its column.
    const target = location.hash.startsWith('#repair-') ? $(location.hash) : (location.hash === '#col-ok' ? $('#col-ok') : null);
    const col = target?.closest('.col');
    if (col) choose(col.id.replace('col-', ''), false);
}

// ── Reply window ──
const dlg = $('#replyDialog');
let opener = null;
$$('[data-reply]').forEach(btn => btn.addEventListener('click', () => {
    const d = btn.dataset;
    opener = btn;
    $('#reply_id').value = d.reply;
    $('#reply-title').textContent = `Reply to ${d.tenant}`;
    $('#reply_what').textContent = d.what;
    const note = $('#reply_note');
    note.value = d.note || '';
    dlg.showModal();
    note.focus();
    note.setSelectionRange(note.value.length, note.value.length);
}));
dlg?.addEventListener('close', () => { if (opener && document.contains(opener)) opener.focus(); });
$$('[data-close]', dlg || document).forEach(b => b.addEventListener('click', () => dlg.close()));
dlg?.querySelector('form')?.addEventListener('submit', e => {
    const go = e.currentTarget.querySelector('[type="submit"]');
    go.disabled = true;
    go.textContent = 'Saving…';
});

$('[data-flash-close]')?.addEventListener('click', e => e.currentTarget.closest('[data-flash]').remove());
