// Room viewings on the landlord pages (Applicants window on My rooms, and the Applicants page):
// "Confirm" the time an applicant asked for, or "Pick another time" in a small window (#viewingDialog,
// landlord/partials/viewing-dialog). Both send JSON requests; the page decides how to refresh afterwards.

/**
 * root       element that holds the applicant cards / rows (clicks are handled there, so new cards work too)
 * post       (url, body) → Promise of the JSON answer {status, message}
 * urls       { confirm, propose }
 * openDialog (dialog, focusElement) → opens a <dialog> and remembers where focus came from
 * onChange   called after a successful change (reload the list)
 * showError  (message) → shows a problem near the list
 */
export function initViewingActions({ root, post, urls, openDialog, onChange, showError }) {
    const dlg = document.getElementById('viewingDialog');
    const form = document.getElementById('viewingForm');
    if (!dlg || !form || !root) return;

    const date = document.getElementById('vw_date');
    const time = document.getElementById('vw_time');
    const err = document.getElementById('vw_err');
    const go = document.getElementById('vw_go');
    const setErr = message => { err.textContent = message || ''; err.hidden = !message; };

    root.addEventListener('click', e => {
        const confirmBtn = e.target.closest('[data-v-confirm]');
        const pickBtn = e.target.closest('[data-v-pick]');
        if (confirmBtn) {
            confirmBtn.disabled = true;
            const label = confirmBtn.firstChild.textContent;
            confirmBtn.firstChild.textContent = 'Confirming…';
            post(urls.confirm, { application_id: confirmBtn.dataset.vConfirm }).then(res => {
                if (res && res.status === 'success') { onChange(); return; }
                confirmBtn.disabled = false;
                confirmBtn.firstChild.textContent = label;
                showError(res?.message || 'Could not confirm this time. Please try again.');
            });
        } else if (pickBtn) {
            open(pickBtn.dataset);
        }
    });

    function open(d) {
        const hasTime = Boolean(d.current);
        document.getElementById('vw_app').value = d.vPick;
        document.getElementById('viewing-title').textContent = hasTime ? 'Pick another time' : 'Suggest a time';
        document.getElementById('viewing-who').textContent = hasTime
            ? `Current time for ${d.who}: ${d.current}. Choose a new day and time.`
            : `Choose a day and time for ${d.who} to see the room.`;
        // Start from the current time when it is still ahead; otherwise empty.
        const ahead = d.date && d.time && new Date(`${d.date}T${d.time}`) > new Date();
        date.value = ahead ? d.date : '';
        time.value = ahead && [...time.options].some(o => o.value === d.time) ? d.time : '';
        setErr('');
        go.disabled = false;
        go.textContent = 'Send new time';
        openDialog(dlg, date);
    }

    form.addEventListener('submit', e => {
        e.preventDefault();
        if (!date.value || !time.value) { setErr('Please choose a day and a time.'); (date.value ? time : date).focus(); return; }
        if (date.value < date.min || date.value > date.max) { setErr('Please choose a day within the next 30 days.'); date.focus(); return; }
        if (new Date(`${date.value}T${time.value}`) <= new Date()) { setErr('That time has already passed. Please choose a later time.'); time.focus(); return; }
        go.disabled = true;
        go.textContent = 'Sending…';
        post(urls.propose, { application_id: document.getElementById('vw_app').value, viewing_date: date.value, viewing_time: time.value }).then(res => {
            if (res && res.status === 'success') { dlg.close(); onChange(); return; }
            go.disabled = false;
            go.textContent = 'Send new time';
            setErr(res?.message || 'That did not work. Please try again.');
        });
    });
}
