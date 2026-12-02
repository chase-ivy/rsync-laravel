// RSYNC Notices bell (partials/notice-bell, landlords and sublessors). public-nav.js opens and closes the panel
// and sends 'pn:open'; this file fills it: the first open loads the 10 newest notices (GET /notices),
// "Show older notices" loads 10 more, "Mark all as read" posts to /notices/read.
// Every text goes in with textContent. A notice is a link to /notices/{id}, which marks it read and opens its page.

export function initNoticeBell(bar) {
    const box = bar?.querySelector('[data-notices]');
    if (!box) return;
    const panel = box.querySelector('.nt-pop');
    const bell = box.querySelector('[data-nt-bell]');
    const list = box.querySelector('[data-nt-list]');
    const msg = box.querySelector('[data-nt-msg]');
    const foot = box.querySelector('[data-nt-foot]');
    const older = box.querySelector('[data-nt-older]');
    const mark = box.querySelector('[data-nt-mark]');
    const count = box.querySelector('[data-nt-count]');
    let loaded = 0;
    let busy = false;
    let started = false;

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    function setUnread(n) {
        n = Math.max(0, Number(n) || 0);
        bell.setAttribute('aria-label', n ? `Notices, ${n} new` : 'Notices');
        let badge = bell.querySelector('[data-nt-badge]');
        if (n && !badge) {
            badge = document.createElement('span');
            badge.className = 'pn-badge';
            badge.dataset.ntBadge = '';
            badge.setAttribute('aria-hidden', 'true');
            bell.append(badge);
        }
        if (badge) {
            if (n) badge.textContent = n > 99 ? '99+' : String(n);
            else badge.remove();
        }
        count.textContent = n ? `${n} new` : 'No new notices';
        mark.hidden = !n;
    }

    function item(n) {
        const li = document.createElement('li');
        const a = document.createElement('a');
        a.className = 'nt-item' + (n.unread ? ' is-new' : '');
        a.href = n.url;

        const ic = document.createElement('span');
        ic.className = 'nt-ic';
        ic.setAttribute('aria-hidden', 'true');
        const i = document.createElement('i');
        i.className = 'bx ' + (/^bx-[a-z-]+$/.test(n.icon) ? n.icon : 'bx-bell');
        ic.append(i);

        const body = document.createElement('span');
        body.className = 'nt-body';
        const title = document.createElement('span');
        title.className = 'nt-t';
        if (n.unread) {
            const sr = document.createElement('span');
            sr.className = 'nt-sr';
            sr.textContent = 'New: ';
            title.append(sr);
        }
        title.append(document.createTextNode(n.title));
        const text = document.createElement('span');
        text.className = 'nt-p';
        text.textContent = n.text;
        const time = document.createElement('time');
        time.className = 'nt-time';
        if (n.at) time.dateTime = n.at;
        time.textContent = n.time;
        body.append(title, text, time);

        a.append(ic, body);
        if (n.unread) {
            const dot = document.createElement('span');
            dot.className = 'nt-dot';
            dot.setAttribute('aria-hidden', 'true');
            a.append(dot);
        }
        li.append(a);
        return li;
    }

    async function load() {
        if (busy) return;
        busy = true;
        const fromOlder = document.activeElement === older;   // checked now: hiding the button below drops the focus
        older.disabled = true;
        if (!loaded) { msg.textContent = 'Loading notices…'; msg.hidden = false; }
        try {
            const r = await fetch(`${box.dataset.url}?skip=${loaded}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const data = r.ok ? await r.json() : null;
            if (!data || data.status !== 'success') throw new Error('bad answer');
            const first = loaded;
            data.items.forEach(n => list.append(item(n)));
            loaded += data.items.length;
            setUnread(data.unread);
            msg.hidden = loaded > 0;
            msg.textContent = loaded ? '' : 'No notices yet. You get one when someone applies for a room, sends you a message or asks for a repair.';
            foot.hidden = !data.more;
            older.textContent = 'Show older notices';
            // Keyboard: after "Show older notices", go on at the first new notice.
            if (first > 0 && fromOlder) list.children[first]?.querySelector('a')?.focus();
        } catch (e) {
            msg.textContent = 'Could not load the notices. Please check your connection.';
            msg.hidden = false;
            foot.hidden = false;
            older.textContent = 'Try again';
            started = loaded > 0;
        } finally {
            busy = false;
            older.disabled = false;
        }
    }

    panel.addEventListener('pn:open', () => {
        if (started) return;
        started = true;
        load();
    });
    older.addEventListener('click', load);

    mark.addEventListener('click', async () => {
        mark.disabled = true;
        try {
            const r = await fetch(box.dataset.readUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!r.ok) throw new Error('failed');
            list.querySelectorAll('.is-new').forEach(a => {
                a.classList.remove('is-new');
                a.querySelector('.nt-dot')?.remove();
                a.querySelector('.nt-sr')?.remove();
            });
            setUnread(0);
            msg.hidden = false;
            msg.textContent = loaded ? 'All notices are marked as read.' : msg.textContent;
            if (loaded) setTimeout(() => { if (msg.textContent === 'All notices are marked as read.') msg.hidden = true; }, 4000);
        } catch (e) {
            msg.hidden = false;
            msg.textContent = 'Could not mark the notices as read. Please try again.';
        } finally {
            mark.disabled = false;
            if (mark.hidden) panel.focus({ preventScroll: true });
        }
    });
}
