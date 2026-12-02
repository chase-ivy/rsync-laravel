// "Apply" for a room: room lists (cards and map pop-ups) and the room page.
// Opens the Apply window (partials/apply-dialog): the tenant's answers, an optional day and time to see the room,
// and exactly which of their details the landlord will see. The server answers {status, message, errors?}.
// `page` holds data-apply-url and data-dashboard-url: the room list keeps them on its own section
// (partials/room-browse), the room page on <body>.

const dlg = document.querySelector('[data-apply-dialog]');
const form = dlg?.querySelector('[data-ad-form]');
let opener = null;
let current = { page: document.body.dataset };

const $ = (sel, root = dlg) => root.querySelector(sel);
const $$ = (sel, root = dlg) => [...root.querySelectorAll(sel)];

// Field name from the server → the element that shows its message, and the control to focus.
const FIELDS = {
    move_in_date: ['#ad_move_err', '#ad_move'],
    stay_length: ['#ad_stay_err', '#ad_stay'],
    people_count: ['#ad_people_err', '#ad_people'],
    contact_pref: ['#ad_pref_err', 'input[name=contact_pref]'],
    viewing: ['#ad_view_err', '#ad_vdate'],
    note: ['#ad_note_err', '#ad_note'],
};

function setError(field, message) {
    const [errSel, ctrlSel] = FIELDS[field];
    const err = $(errSel);
    err.textContent = message || '';
    err.hidden = !message;
    const ctrl = $(ctrlSel);
    const target = field === 'contact_pref' ? ctrl.closest('fieldset') : field === 'viewing' ? ctrl.closest('fieldset') : ctrl;
    if (message) target.setAttribute('aria-invalid', 'true'); else target.removeAttribute('aria-invalid');
    if (field === 'viewing') {
        ['#ad_vdate', '#ad_vtime'].forEach(s => { if (message) $(s).setAttribute('aria-invalid', 'true'); else $(s).removeAttribute('aria-invalid'); });
    }
}

function clearErrors() {
    Object.keys(FIELDS).forEach(f => setError(f, ''));
    const top = $('[data-ad-err]');
    top.hidden = true;
    top.textContent = '';
}

function focusField(field) {
    const ctrl = $(FIELDS[field][1]);
    ctrl?.focus();
}

/** The same checks as the server, so most mistakes are shown before sending. Returns {field: message}. */
function check() {
    const errors = {};
    const today = $('#ad_move').min;
    const move = $('#ad_move').value;
    if (!move) errors.move_in_date = 'Please choose your move-in date.';
    else if (move < today) errors.move_in_date = 'The move-in date can\'t be in the past.';
    else if (move > $('#ad_move').max) errors.move_in_date = 'Please choose a move-in date within the next year.';

    if (!$('#ad_stay').value) errors.stay_length = 'Please choose how long you will stay.';

    const people = Number($('#ad_people').value);
    const max = Number($('#ad_people').max) || 10;
    if (!Number.isInteger(people) || people < 1) errors.people_count = 'Please enter how many people will live in the room, including you.';
    else if (people > max) errors.people_count = max === 1 ? 'This room is for 1 person only.' : `This room is for up to ${max} people.`;

    if (!$('input[name=contact_pref]:checked')) errors.contact_pref = 'Please choose the best way to reach you.';

    const day = $('#ad_vdate').value;
    const time = $('#ad_vtime').value;
    if (day && !time) errors.viewing = 'Please choose a time too, or leave the day empty.';
    else if (time && !day) errors.viewing = 'Please choose the day too, or leave the time empty.';
    else if (day && (day < $('#ad_vdate').min || day > $('#ad_vdate').max)) errors.viewing = 'Please choose a day within the next 30 days.';
    else if (day && time && new Date(`${day}T${time}`) <= new Date()) errors.viewing = 'That time has already passed. Please choose a later time.';

    if ($('#ad_note').value.length > Number($('#ad_note').maxLength)) errors.note = 'Please keep your note to 500 characters or fewer.';
    return errors;
}

function showErrors(errors) {
    const fields = Object.keys(FIELDS).filter(f => errors[f]);
    fields.forEach(f => setError(f, errors[f]));
    if (fields.length) focusField(fields[0]);
    return fields.length > 0;
}

function showTopError(message) {
    const top = $('[data-ad-err]');
    top.textContent = message;
    top.hidden = false;
    $('[data-ad-body]').scrollTop = 0;
    top.setAttribute('tabindex', '-1');
    top.focus();
}

function resetForm(roomId, roomName, max) {
    form.reset();
    $('[data-ad-room]').value = roomId;
    $('#ad_people').value = 1;
    $('#ad_people').max = String(Math.max(1, Math.min(10, Number(max) || 10)));
    $('[data-ad-count]').textContent = `0 / ${$('#ad_note').maxLength}`;
    clearErrors();
    $('[data-ad-body]').hidden = false;
    $('[data-ad-foot]').hidden = false;
    $('[data-ad-done]').hidden = true;
    $('[data-ad-done-foot]').hidden = true;
    const send = $('[data-ad-send]');
    send.disabled = false;
    send.textContent = 'Send application';
    $('[data-ad-body]').scrollTop = 0;
}

function closeDialog() {
    if (dlg?.open) dlg.close();
}

if (dlg) {
    dlg.addEventListener('close', () => {
        if (opener && document.contains(opener)) opener.focus();
    });
    $$('[data-ad-close]').forEach(b => b.addEventListener('click', closeDialog));
    dlg.addEventListener('click', e => { if (e.target === dlg && dlg.dataset.ready !== '1') closeDialog(); });   // the form never closes by a stray click
}

if (form) {
    // People: − / +
    $$('[data-ad-step]').forEach(btn => btn.addEventListener('click', () => {
        const input = $('#ad_people');
        const max = Number(input.max) || 10;
        const now = parseInt(input.value, 10);
        input.value = Math.min(max, Math.max(1, (Number.isNaN(now) ? 1 : now) + Number(btn.dataset.adStep)));
        if (input.getAttribute('aria-invalid')) setError('people_count', '');
    }));

    // Characters left in the note.
    $('#ad_note').addEventListener('input', () => {
        $('[data-ad-count]').textContent = `${$('#ad_note').value.length} / ${$('#ad_note').maxLength}`;
    });

    // A fixed field loses its message right away.
    form.addEventListener('input', e => {
        const name = e.target.name;
        const field = name === 'viewing_date' || name === 'viewing_time' ? 'viewing' : name;
        if (FIELDS[field] && !check()[field]) setError(field, '');
    });
    form.addEventListener('change', e => {
        if (e.target.name === 'contact_pref') setError('contact_pref', '');
    });

    form.addEventListener('submit', e => {
        e.preventDefault();
        clearErrors();
        if (showErrors(check())) return;

        const send = $('[data-ad-send]');
        send.disabled = true;
        send.textContent = 'Sending…';

        fetch(current.page.applyUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'Accept': 'application/json',
                // Laravel refuses form posts without this token (protects against forged requests).
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: new URLSearchParams(new FormData(form)),
        })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    success();
                    return;
                }
                send.disabled = false;
                send.textContent = 'Send application';
                if (!(data.errors && showErrors(data.errors))) showTopError(data.message || 'Something went wrong. Please try again.');
            })
            .catch(() => {
                send.disabled = false;
                send.textContent = 'Send application';
                showTopError('No connection. Please check your internet and try again.');
            });
    });
}

function success() {
    $('[data-ad-body]').hidden = true;
    $('[data-ad-foot]').hidden = true;
    const done = $('[data-ad-done]');
    done.hidden = false;
    $('[data-ad-done-foot]').hidden = false;
    $('[data-ad-done-text]').textContent = `${current.name} now shows in your applications. The landlord can see your details and will contact you. We will email you when they answer.`;
    const go = $('[data-ad-go]');
    if (current.page.dashboardUrl) go.href = current.page.dashboardUrl + '#applications';
    done.focus();
    // Then the dashboard, after a moment to read (people who prefer less motion get a button only).
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    $('[data-ad-going]').hidden = calm;
    if (!calm) setTimeout(() => { window.location.href = go.href; }, 2500);
}

/**
 * Opens the Apply window for a room. Kept under its old name (the room list and the room page call it).
 * Without the window (not a tenant, or an old page) it falls back to a plain message.
 */
export function submitApplication(roomId, roomName, page = document.body.dataset, max = null) {
    if (!dlg) {
        window.alert('Please log in as a tenant to apply for a room.');
        return;
    }
    opener = document.activeElement;
    current = { page, name: roomName || 'This room' };
    $('[data-ad-title]').textContent = 'Apply for ' + (roomName || 'this room');
    if (form) resetForm(roomId, roomName, max);
    dlg.showModal();
    (form ? $('#ad_move') : $('[data-ad-close]'))?.focus();
}
