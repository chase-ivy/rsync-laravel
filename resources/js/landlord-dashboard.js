// RSYNC landlord dashboard ("My rooms"): room cards, the 3-step Add room window, Edit room, Add tenant,
// a room's applicants (with viewing times), and a confirm window for Delete room / Move out / Remove photo.
// Every action posts to its own address (data-url-* on <body>) with Laravel's CSRF token, exactly as before;
// the windows are native <dialog> elements (focus stays inside, Esc closes, focus returns to the button).

import './public-nav.js';   // the top bar: account menu and phone Menu
import { createPicker } from './maps.js';
import { shrinkInput, submitAfterShrinking } from './image-shrink.js';
import { initViewingActions } from './applicant-actions.js';
import { initChat } from './chat.js';

const page = document.body.dataset;
const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

// ── Requests (answer with JSON) ──
function post(url, body) {
    return fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').content,
        },
        body: new URLSearchParams(body),
    }).then(r => r.json().then(data => (r.ok ? data : { status: 'error', message: data.message || 'Something went wrong. Please try again.' })))
        .catch(() => ({ status: 'error', message: 'No connection. Please check your internet and try again.' }));
}

function esc(s) {
    return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function showError(el, message) {
    if (!el) return;
    el.textContent = message || '';
    el.hidden = !message;
}

// ── Windows (<dialog>) ──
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
    // A click on the dimmed backdrop closes the small windows (not Add / Edit room, so typing is never lost by a stray click).
    if (!dlg.classList.contains('sheet')) {
        dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
    }
});

// ── Notices: 3 at a time ──

// ── Flash message ──
$('[data-flash-close]')?.addEventListener('click', e => {
    e.currentTarget.closest('[data-flash]').remove();
    $('#main').focus();
});

// ── − / + for "How many tenants can live here" ──
$$('[data-stepper]').forEach(box => {
    const input = $('input', box);
    $$('[data-step-by]', box).forEach(btn => btn.addEventListener('click', () => {
        const min = Number(input.min) || 1;
        const max = Number(input.max) || 100;
        const now = parseInt(input.value, 10);
        input.value = Math.min(max, Math.max(min, (Number.isNaN(now) ? min : now) + Number(btn.dataset.stepBy)));
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }));
});

// ── Field checks with plain messages (the server checks the same things again) ──
function fieldMessage(input) {
    const v = input.value.trim();
    if (input.required && v === '') return input.dataset.msgMissing || 'Please fill this in.';
    if (v === '') return '';
    if (input.minLength > 0 && v.length < input.minLength) return input.dataset.msgShort || `Please enter at least ${input.minLength} characters.`;
    if (input.type === 'number') {
        const n = Number(v);
        const min = input.min === '' ? -Infinity : Number(input.min);
        const max = input.max === '' ? Infinity : Number(input.max);
        if (!Number.isInteger(n) || n < min || n > max) return input.dataset.msgBad || 'Please enter a valid number.';
    }
    return '';
}

function checkField(input) {
    const msg = fieldMessage(input);
    showError(document.getElementById(input.id + '_err'), msg);
    if (msg) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
    return !msg;
}

// Clear a field's message as soon as it is fixed.
$$('#addForm .input, #addForm [data-stepper] input, #editForm .input, #editForm [data-stepper] input').forEach(input => {
    input.addEventListener('input', () => { if (input.getAttribute('aria-invalid')) checkField(input); });
});

/** Checks the inputs; focuses the first one with a problem. Returns true when all are fine. */
function checkFields(inputs) {
    let first = null;
    inputs.forEach(input => { if (!checkField(input) && !first) first = input; });
    first?.focus();
    return !first;
}

// ── "About this room": a live character count and a starter text to fill in ──
const STARTER = ['The room: (size, bed, window, furniture)', 'Who it suits: (students, workers, couples)', 'House rules: (curfew, visitors, pets, quiet hours)', 'What is nearby: (school, jeepney route, market)'].join('\n');
$$('[data-desc-box]').forEach(box => {
    const area = $('textarea', box);
    const count = $('[data-desc-count]', box);
    const min = Number(area.dataset.min || 0);
    const update = () => {
        const n = area.value.trim().length;
        count.textContent = n >= min ? `${n} characters. Good: tenants will know what to expect.` : `${n} of ${min} characters. Tell tenants a little more.`;
    };
    area.addEventListener('input', update);
    $('[data-desc-starter]', box)?.addEventListener('click', () => {
        area.value = area.value.trim() === '' ? STARTER : area.value.replace(/\s+$/, '') + '\n\n' + STARTER;
        update();
        area.focus();
    });
    update();
});

// ── Photo slots (Add room: 8; Edit room: what is left of 8) ──
function makeSlot(gridId, i, isCover, number) {
    const id = gridId + '_s' + i;
    const slot = document.createElement('div');
    slot.className = 'slot' + (isCover ? ' cover' : '');
    const name = isCover ? 'Cover photo' : 'Photo ' + number;

    const input = document.createElement('input');
    Object.assign(input, { type: 'file', name: 'images[]', id, accept: 'image/*', className: 'slot-in' });

    const label = document.createElement('label');
    label.htmlFor = id;
    label.className = 'slot-lbl';
    const empty = () => { label.innerHTML = `<i class="bx bx-plus" aria-hidden="true"></i><span>${name}</span><span class="sr"> (choose a picture)</span>`; };
    empty();

    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'slot-x';
    remove.hidden = true;
    remove.setAttribute('aria-label', 'Remove ' + name.toLowerCase());
    remove.innerHTML = '<i class="bx bx-x" aria-hidden="true"></i>';

    let url = null;
    input.addEventListener('change', () => {
        const file = input.files[0];
        if (url) URL.revokeObjectURL(url);
        if (!file) { slot.classList.remove('filled'); remove.hidden = true; empty(); return; }
        shrinkInput(input);
        url = URL.createObjectURL(file);
        slot.classList.add('filled');
        label.innerHTML = `<img src="${url}" alt=""><span class="sr">${esc(name)}: ${esc(file.name)}. Choose another picture</span>`
            + (isCover ? '<span class="tag" aria-hidden="true">Cover</span>' : '');
        remove.hidden = false;
        showError($('#add_photos_err'), '');
    });
    remove.addEventListener('click', () => {
        input.value = '';
        input.dispatchEvent(new Event('change'));
        input.focus();
    });

    slot.append(input, label, remove);
    return slot;
}

function buildSlots(grid, count, firstIsCover, startNumber) {
    grid.innerHTML = '';
    for (let i = 0; i < count; i++) grid.appendChild(makeSlot(grid.id, i, firstIsCover && i === 0, startNumber + i));
}

// ══ ADD ROOM: 3 steps ══
const addDlg = $('#addDialog');
const addForm = $('#addForm');
const addPicker = createPicker($('[data-picker]', addForm));
const STEP_NAMES = { 1: 'Details', 2: 'Photos', 3: 'About the room' };
let step = 1;

buildSlots($('#add_grid'), 8, true, 1);
submitAfterShrinking(addForm);

function showStep(n, focus = true) {
    step = n;
    $$('[data-step]', addForm).forEach(s => { s.hidden = Number(s.dataset.step) !== n; });
    $$('[data-step-label]', addForm).forEach(li => {
        const k = Number(li.dataset.stepLabel);
        li.className = k < n ? 'done' : k === n ? 'now' : '';
        if (k === n) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
    });
    $('[data-step-status]', addForm).textContent = `Step ${n} of 3: ${STEP_NAMES[n]}`;
    $('[data-back]', addForm).textContent = n === 1 ? 'Cancel' : 'Back';
    const next = $('[data-next]', addForm);
    next.hidden = n === 3;
    next.textContent = n === 1 ? 'Next: Photos' : 'Next: About the room';
    $('[data-save]', addForm).hidden = n !== 3;
    $('.dlg-b', addForm).scrollTop = 0;

    if (n === 3 && addPicker) {
        // The map can only measure itself once it is visible; keep a pin that is already set.
        addPicker.show($('.pick-lat', addForm).value, $('.pick-lng', addForm).value);
    }
    if (focus) {
        const section = $(`[data-step="${n}"]`, addForm);
        ($('.f-err:not([hidden])', section)?.closest('.field')?.querySelector('input, textarea')
            || $('input:not([type=hidden]), textarea, select', section))?.focus();
    }
}

function photosChosen() {
    return $$('#add_grid input[type=file]').some(i => i.files.length > 0);
}

function checkStep(n) {
    if (n === 1) {
        return checkFields(['#add_name', '#add_address', '#add_price', '#add_max'].map(s => $(s)));
    }
    if (n === 2) {
        if (photosChosen()) return true;
        showError($('#add_photos_err'), 'Please add at least one photo of the room. The first one is the cover.');
        $('#add_grid input[type=file]').focus();
        return false;
    }
    // Step 3: the description is required (at least a few sentences); everything else there is optional.
    return checkFields([$('#add_desc')]);
}

window.openAdd = function (n = 1) {
    openDialog(addDlg);
    showStep(n);
};
$$('[data-open-add]').forEach(b => b.addEventListener('click', () => window.openAdd(1)));

$('[data-next]', addForm).addEventListener('click', () => { if (checkStep(step)) showStep(step + 1); });
$('[data-back]', addForm).addEventListener('click', () => { if (step === 1) addDlg.close(); else showStep(step - 1); });

// Enter in a text box goes to the next step instead of sending the form early.
addForm.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || e.target.matches('textarea, button, .pick-q') || step === 3) return;
    if (e.target.matches('input')) {
        e.preventDefault();
        $('[data-next]', addForm).click();
    }
});

addForm.addEventListener('submit', e => {
    for (const n of [1, 2, 3]) {
        if (!checkStep(n)) {
            e.preventDefault();
            showStep(n, false);
            checkStep(n);   // focus the field with the problem
            return;
        }
    }
    $('[data-save]', addForm).disabled = true;
    $('[data-save]', addForm).textContent = 'Saving…';
});

// ══ EDIT ROOM ══
const editDlg = $('#editDialog');
const editForm = $('#editForm');
const editPicker = createPicker($('[data-picker]', editForm));
submitAfterShrinking(editForm);

function fillEdit(r) {
    $('#edit_id').value = r.id;
    $('#edit-title').textContent = 'Edit ' + (r.name || 'room');
    $('#edit_name').value = r.name ?? '';
    $('#edit_price').value = r.price ?? '';
    $('#edit_desc').value = r.desc ?? '';
    $('#edit_max').value = r.max ?? 1;
    const priceType = r.priceType === 'whole_room' ? 'whole_room' : 'per_person';
    $$('input[name="price_type"]', editForm).forEach(radio => { radio.checked = radio.value === priceType; });

    // Rooms added before addresses existed get a reminder; once a room has an address it stays required.
    const addr = $('#edit_address');
    addr.value = r.address || '';
    addr.required = r.hadAddress;
    $('#edit_address_note').hidden = r.hadAddress;

    $$('input[name="amenities[]"]', editForm).forEach(box => { box.checked = r.amenities.includes(box.value); });
    $$('input[name="utilities[]"]', editForm).forEach(box => { box.checked = r.utilities.includes(box.value); });
    $('#edit_desc').dispatchEvent(new Event('input', { bubbles: true }));   // refresh the character count
    $$('.f-err', editForm).forEach(el => showError(el, ''));
    $$('[aria-invalid]', editForm).forEach(el => el.removeAttribute('aria-invalid'));
    showError($('#edit_form_err'), '');
}

function parseList(json) {
    try { const list = JSON.parse(json || '[]'); return Array.isArray(list) ? list : []; } catch (e) { return []; }
}

/** btn = the card's Edit room button (room details in data-*); old = values the server sent back. */
window.openEdit = function (btn, { focusAddress = false, old = null } = {}) {
    const d = btn.dataset;
    const r = {
        id: d.id, name: d.name, price: d.price, desc: d.desc, max: d.max, priceType: d.priceType,
        address: d.address, hadAddress: (d.address || '') !== '', amenities: parseList(d.amenities), utilities: parseList(d.utilities), lat: d.lat, lng: d.lng,
    };
    if (old) {
        Object.assign(r, {
            name: old.room_name ?? r.name, price: old.price ?? r.price, desc: old.description ?? '', max: old.max_occupants ?? r.max,
            priceType: old.price_type || r.priceType, address: old.address ?? '', amenities: old.amenities || [], utilities: old.utilities || [],
            lat: old.latitude ?? '', lng: old.longitude ?? '',
        });
    }
    fillEdit(r);
    $('#existing_grid').innerHTML = '<span class="hint">Loading photos…</span>';
    $('#edit_grid').innerHTML = '';
    openDialog(editDlg, focusAddress ? $('#edit_address') : $('#edit_name'));
    $('.dlg-b', editForm).scrollTop = 0;
    editPicker?.show(r.lat, r.lng);
    if (focusAddress) $('#edit_address').focus();
    loadExistingImages(r.id);
};

$$('[data-edit]').forEach(btn => btn.addEventListener('click', () => window.openEdit(btn)));
// "No address yet. Add address" opens Edit room with the cursor in Address.
$$('[data-add-address]').forEach(link => link.addEventListener('click', () => {
    const btn = $(`[data-edit][data-id="${link.dataset.addAddress}"]`);
    if (btn) window.openEdit(btn, { focusAddress: true });
}));

editForm.addEventListener('submit', e => {
    if (!checkFields(['#edit_name', '#edit_address', '#edit_price', '#edit_max'].map(s => $(s)))) {
        e.preventDefault();
        return;
    }
    const save = $('button[type=submit]', editForm);
    save.disabled = true;
    save.textContent = 'Saving…';
});

function loadExistingImages(roomId) {
    post(page.urlRoomImages, { room_id: roomId }).then(imgs => renderExistingImages(Array.isArray(imgs) ? imgs : [], roomId));
}

function renderExistingImages(imgs, roomId) {
    const grid = $('#existing_grid');
    grid.innerHTML = '';
    if (!imgs.length) grid.innerHTML = '<span class="hint">No photos yet.</span>';

    imgs.forEach((img, i) => {
        const item = document.createElement('div');
        item.className = 'existing-item' + (i === 0 ? ' is-cover' : '');
        const label = i === 0 ? 'cover photo' : 'photo ' + (i + 1);

        const im = document.createElement('img');
        im.decoding = 'async';
        im.alt = '';
        im.src = page.imagesUrl + '/' + img.filename;
        im.onerror = () => { im.replaceWith(Object.assign(document.createElement('span'), { className: 'rb-nophoto', textContent: 'Photo' })); };

        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'slot-x';
        del.setAttribute('aria-label', 'Remove ' + label);
        del.innerHTML = '<i class="bx bx-x" aria-hidden="true"></i>';
        del.addEventListener('click', () => confirmAction({
            title: 'Remove this photo?',
            body: imgs.length > 1
                ? 'The ' + label + ' is deleted right away, even if you close Edit room without saving.' + (i === 0 ? ' The next photo becomes the cover.' : '')
                : 'A room needs at least one photo. Add a new photo and save first, then remove this one.',
            action: 'Remove photo',
            run: () => post(page.urlDeleteImage, { image_id: img.image_id, room_id: roomId }),
            done: () => { loadExistingImages(roomId); },
        }));

        item.append(im, del);
        if (i === 0) item.insertAdjacentHTML('beforeend', '<span class="tag">Cover</span>');
        grid.appendChild(item);
    });

    const slots = Math.max(0, 8 - imgs.length);
    $('#slots_left_label').textContent = slots > 0 ? `(${slots} of 8 left)` : '(8 of 8 used)';
    buildSlots($('#edit_grid'), slots, imgs.length === 0, imgs.length + 1);
}

// ══ CONFIRM (Cancel is focused; the red button does the action) ══
const confirmDlg = $('#confirmDialog');
const confirmGo = $('#confirm_go');
let confirmJob = null;

/** title, body, action (button word), run() → Promise of the JSON answer, done(answer) after success (default: reload). */
function confirmAction(job) {
    confirmJob = job;
    $('#confirm-title').textContent = job.title;
    $('#confirm-body').textContent = job.body;
    confirmGo.textContent = job.action;
    confirmGo.disabled = false;
    showError($('#confirm_err'), '');
    openDialog(confirmDlg, $('[data-close]', confirmDlg));
}

confirmGo.addEventListener('click', () => {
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
        confirmDlg.close();
        (job.done || (() => location.reload()))(res);
    });
});

// Delete room
$$('[data-delete-room]').forEach(btn => btn.addEventListener('click', () => {
    const d = btn.dataset;
    const tenants = Number(d.tenants) || 0;
    confirmAction({
        title: `Delete ${d.roomName}?`,
        body: (tenants > 0 ? `${tenants === 1 ? '1 tenant lives' : tenants + ' tenants live'} here. ` : '')
            + 'Its photos and listing will be removed, together with its applications, tenant records and repair requests. This can\'t be undone.',
        action: 'Delete room',
        run: () => post(page.urlDeleteRoom, { room_id: d.deleteRoom }),
    });
}));

// Move out (the old "Remove tenant": same request, the contract ends today)
$$('[data-move-out]').forEach(btn => btn.addEventListener('click', () => {
    const d = btn.dataset;
    confirmAction({
        title: `Move out ${d.who}?`,
        body: `${d.who}'s contract for ${d.roomName} ends today and their space opens up for someone new. Their account stays.`,
        action: 'Move out',
        run: () => post(page.urlRemove, { tenant_id: d.moveOut }),
    });
}));

// ══ ADD TENANT ══
const assignDlg = $('#assignDialog');
const iso = d => d.toISOString().split('T')[0];

/** userId (optional) preselects a tenant, e.g. from "Assign to room" in the Applicants window. */
window.openAssign = function (roomId, roomName, userId, userName) {
    $('#ar_id').value = roomId;
    $('#assign-title').textContent = 'Add tenant to ' + (roomName || 'this room');
    // Only verified applicants of this room are offered.
    const who = $('#ar_user');
    let people = [];
    try { people = JSON.parse(who.dataset.people || '[]'); } catch (e) { people = []; }
    who.replaceChildren(...people.filter(p => String(p.room) === String(roomId)).map(p => new Option(p.name, p.id)));
    if (userId && ![...who.options].some(o => o.value === String(userId))) who.add(new Option(userName || 'Selected applicant', userId));   // verified just now, after the page loaded
    if (userId) who.value = String(userId);
    const none = who.options.length === 0;
    $('#ar_none').hidden = !none;
    who.hidden = none;
    const today = new Date();
    const end = new Date(today);
    end.setMonth(end.getMonth() + 1);
    $('#ar_start').value = iso(today);
    $('#ar_end').value = iso(end);
    showError($('#ar_err'), '');
    $('#ar_go').disabled = none;
    openDialog(assignDlg, none ? assignDlg.querySelector('[data-close]') : who);
};

$$('[data-assign]').forEach(btn => btn.addEventListener('click', () => window.openAssign(btn.dataset.assign, btn.dataset.roomName)));

$('#assignForm').addEventListener('submit', e => {
    e.preventDefault();
    const start = $('#ar_start').value;
    const end = $('#ar_end').value;
    if (!$('#ar_user').value) return showError($('#ar_err'), 'Please choose a tenant.');
    if (!start || !end) return showError($('#ar_err'), 'Please choose the contract start and end dates.');
    if (end <= start) return showError($('#ar_err'), 'The contract end must be after the start.');
    const go = $('#ar_go');
    go.disabled = true;
    post(page.urlAssign, { room_id: $('#ar_id').value, user_id: $('#ar_user').value, start_date: start, end_date: end }).then(d => {
        if (d.status === 'error') {
            go.disabled = false;
            showError($('#ar_err'), d.message);
        } else {
            location.reload();
        }
    });
});

// ══ APPLICANTS OF ONE ROOM ══
const appsDlg = $('#applicantsDialog');
let appsRoom = { id: null, name: '' };

function loadApplicants() {
    post(page.urlApplicants, { room_id: appsRoom.id }).then(apps => {
        if (apps && apps.status === 'error') { showError($('#apps_err'), apps.message); return; }
        renderApplicants(Array.isArray(apps) ? apps : []);
    });
}

window.openApplicants = function (roomId, roomName) {
    appsRoom = { id: roomId, name: roomName || 'this room' };
    $('#apps-title').textContent = 'Applicants for ' + appsRoom.name;
    $('#applicants_list').innerHTML = '<p class="hint">Loading applicants…</p>';
    showError($('#apps_err'), '');
    openDialog(appsDlg);
    loadApplicants();
};

$$('[data-applicants]').forEach(btn => btn.addEventListener('click', () => window.openApplicants(btn.dataset.applicants, btn.dataset.roomName)));

// Each card comes from the server already built (landlord/partials/applicant-card, the same as the Applicants page),
// so contact details are only there while the application is Waiting or Verified.
function renderApplicants(apps) {
    const list = $('#applicants_list');
    if (!apps.length) {
        list.innerHTML = '<p class="hint">No applicants yet. When someone presses Apply on this room, they appear here.</p>';
        return;
    }
    list.innerHTML = '<ul class="apps">' + apps.map(app => `<li>${app.card || ''}</li>`).join('') + '</ul>';
}

// Confirm a viewing time, or pick another one (resources/js/applicant-actions.js).
initViewingActions({
    root: $('#applicants_list'),
    post,
    urls: { confirm: page.urlViewingConfirm, propose: page.urlViewingPropose },
    openDialog,
    onChange: loadApplicants,
    showError: message => showError($('#apps_err'), message),
});

// ══ MESSAGES with one applicant (resources/js/chat.js): "Message" on a card opens the conversation ══
initChat();

$('#applicants_list').addEventListener('click', e => {
    // Opening a conversation marks its messages as seen: take them off the room card's "new" count too.
    const chatBtn = e.target.closest('[data-chat]');
    const seen = Number(chatBtn?.querySelector('[data-chat-badge]')?.textContent.match(/\d+/)?.[0] || 0);
    const roomBadge = seen && $(`[data-room-badge="${CSS.escape(String(appsRoom.id))}"]`);
    if (roomBadge) {
        const left = Math.max(0, Number(roomBadge.dataset.count) - seen);
        roomBadge.dataset.count = String(left);
        if (left === 0) roomBadge.remove();
        else roomBadge.firstChild.textContent = `${left} new`;
        if (left > 0) roomBadge.querySelector('.chat-sr').textContent = left === 1 ? ' message' : ' messages';
    }

    const verify = e.target.closest('[data-verify]');
    const reject = e.target.closest('[data-reject]');
    const assign = e.target.closest('[data-assign-user]');
    if (verify) {
        verify.disabled = true;
        post(page.urlVerify, { application_id: verify.dataset.verify, user_id: verify.dataset.user, room_id: appsRoom.id }).then(res => {
            if (res.status === 'success') { loadApplicants(); return; }
            verify.disabled = false;
            showError($('#apps_err'), res.message || 'Could not verify this applicant.');
        });
    } else if (reject) {
        confirmAction({
            title: `Reject ${reject.dataset.who}?`,
            body: `Their application for ${appsRoom.name} will show as Rejected, and their contact details are hidden from you. They get a notice.`,
            action: 'Reject',
            run: () => post(page.urlReject, { application_id: reject.dataset.reject, room_id: appsRoom.id }),
            done: loadApplicants,
        });
    } else if (assign) {
        const room = appsRoom;
        appsDlg.close();
        window.openAssign(room.id, room.name, assign.dataset.assignUser, assign.dataset.assignName);
    }
});

// ══ The server sent a form back: reopen it with the typed values, on the step with the problem ══
if (addDlg.dataset.reopen) {
    const pin = $('[data-old-lat]', addForm);
    if (pin?.dataset.oldLat && pin.dataset.oldLng) {   // the map pin, shown when step 3 opens
        $('.pick-lat', addForm).value = pin.dataset.oldLat;
        $('.pick-lng', addForm).value = pin.dataset.oldLng;
    }
    window.openAdd(Number(addDlg.dataset.reopen) || 1);
} else if (editDlg.dataset.reopen) {
    const btn = $(`[data-edit][data-id="${editDlg.dataset.reopen}"]`);
    if (btn) {
        let old = null;
        try { old = JSON.parse(editDlg.dataset.old || 'null'); } catch (e) { old = null; }
        window.openEdit(btn, { old });
        const field = (editDlg.dataset.errField || '').split('.')[0];
        const map = { room_name: 'edit_name', address: 'edit_address', price: 'edit_price', max_occupants: 'edit_max', images: 'edit_images' };
        const target = map[field] ? document.getElementById(map[field] + '_err') : null;
        if (target) {
            showError(target, editDlg.dataset.err);
            document.getElementById(map[field])?.setAttribute('aria-invalid', 'true');
            document.getElementById(map[field])?.focus();
        } else {
            showError($('#edit_form_err'), editDlg.dataset.err);
        }
    }
}

// Room card "More" menus (UI review 5): close after a choice, on Escape, or a click elsewhere.
document.querySelectorAll('details.rb-menu').forEach(menu => {
    menu.addEventListener('click', e => { if (e.target.closest('.rb-menu-pop button')) menu.open = false; });
    menu.addEventListener('keydown', e => {
        if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary')?.focus(); }
    });
});
document.addEventListener('click', e => {
    document.querySelectorAll('details.rb-menu[open]').forEach(m => { if (!m.contains(e.target)) m.open = false; });
});
