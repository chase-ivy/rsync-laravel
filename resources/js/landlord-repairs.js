// RSYNC landlord Repairs page: the Reply window. Which list shows (New / In progress / Done) is chosen
// from the Repairs drop-down in the top bar (a plain link with ?status=). Start work and Mark as done are plain forms.
import './public-nav.js';   // the top bar: account menu, Notices, phone Menu

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];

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
