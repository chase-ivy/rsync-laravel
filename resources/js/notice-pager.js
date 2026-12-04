// Notices / Notifications box: show 3 at a time, with Newer / Older buttons (tenant dashboard, landlord My rooms).
// list = the <ul data-per-page="3">, pager = the box with [data-notice-prev], [data-notice-next] and .notice-pos.
export function initNoticePager(list, pager) {
    if (!list || !pager) return;
    const items = [...list.children];
    const per = Number(list.dataset.perPage) || 3;
    const pages = Math.ceil(items.length / per);
    const prev = pager.querySelector('[data-notice-prev]');
    const next = pager.querySelector('[data-notice-next]');
    const pos = pager.querySelector('.notice-pos');
    let page = 0;
    const render = () => {
        items.forEach((li, i) => { li.hidden = Math.floor(i / per) !== page; });
        const from = page * per + 1, to = Math.min(items.length, from + per - 1);
        pos.textContent = from === to ? `${from} of ${items.length}` : `${from}–${to} of ${items.length}`;
        prev.disabled = page === 0;
        next.disabled = page === pages - 1;
    };
    prev.addEventListener('click', () => { if (page > 0) { page--; render(); } });
    next.addEventListener('click', () => { if (page < pages - 1) { page++; render(); } });
    pager.hidden = false;
    render();
}
