// RSYNC room lists (home page and /rooms): filters, Apply buttons, the map next to the cards
// and the List / Map switch on phones. The page works without this script; it only makes it nicer.
import { submitApplication } from './apply.js';
import { initBrowseMap } from './maps.js';

// ---- Filters: a plain GET form ----
document.querySelectorAll('[data-filters]').forEach(form => {
    // Picking a location or room type searches right away (no need to find the button).
    form.querySelectorAll('[data-autosubmit]').forEach(sel => sel.addEventListener('change', () => form.requestSubmit()));
    // Leave empty boxes out of the address, so links stay short: /rooms?area=Lourdes instead of ?name=&area=Lourdes&min=...
    form.addEventListener('submit', () => {
        form.querySelectorAll('input, select').forEach(f => { if (f.name && f.value.trim() === '') f.disabled = true; });
        setTimeout(() => form.querySelectorAll(':disabled').forEach(f => { f.disabled = false; }), 0);   // back button
    });

    // "Use my location": ask in plain words first, then the browser asks for permission.
    const loc = form.querySelector('[data-locate]');
    if (loc) {
        const box = loc.querySelector('[data-locate-box]'), msg = loc.querySelector('[data-locate-msg]');
        const ask = loc.querySelector('[data-locate-ask]');
        const [latMin, latMax, lngMin, lngMax] = loc.dataset.bounds.split(',').map(Number);
        const setNear = (name, lat, lng) => {
            form.querySelector('input[name="near"]').value = name;
            form.querySelector('input[name="near_lat"]').value = lat;
            form.querySelector('input[name="near_lng"]').value = lng;
        };
        const showBox = on => { box.hidden = !on; if (ask) ask.setAttribute('aria-expanded', on ? 'true' : 'false'); };
        ask?.addEventListener('click', () => { msg.textContent = ''; showBox(box.hidden); if (!box.hidden) loc.querySelector('[data-locate-yes]').focus(); });
        loc.querySelector('[data-locate-no]').addEventListener('click', () => { showBox(false); ask?.focus(); });
        loc.querySelector('[data-locate-off]')?.addEventListener('click', () => { setNear('', '', ''); form.requestSubmit(); });
        loc.querySelector('[data-locate-yes]').addEventListener('click', () => {
            showBox(false);
            if (!navigator.geolocation) { msg.textContent = 'Your browser cannot share its location. Type a street or barangay in the Keyword box instead.'; return; }
            msg.textContent = 'Finding your location…';
            navigator.geolocation.getCurrentPosition(pos => {
                const lat = pos.coords.latitude, lng = pos.coords.longitude;
                if (lat < latMin || lat > latMax || lng < lngMin || lng > lngMax) {
                    msg.textContent = 'You seem to be outside Baguio City. Type a street or barangay in the Keyword box instead.';
                    return;
                }
                setNear('your location', lat.toFixed(3), lng.toFixed(3));   // about 100 m, enough to find nearby rooms
                const area = form.querySelector('select[name="area"]');
                if (area) area.value = '';
                msg.textContent = 'Showing rooms near you…';
                form.requestSubmit();
            }, err => {
                msg.textContent = err && err.code === 1
                    ? 'Location is turned off for this site. You can allow it in your browser settings, or type a street or barangay instead.'
                    : 'Could not get your location. Try again, or type a street or barangay instead.';
            }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 });
        });
    }
});

const browse = document.querySelector('[data-browse]');
if (browse) {
    const page = browse.dataset;

    // ---- Apply (cards and map popups) ----
    browse.addEventListener('click', ev => {
        const btn = ev.target.closest('[data-apply]');
        if (!btn) return;
        if (page.loggedIn !== '1') {
            if (confirm('You need to log in to apply for a room.\n\nWould you like to log in or register?')) {
                window.location.href = page.loginUrl;
            }
            return;
        }
        if (page.tenant !== '1') {
            alert('Only tenants can apply for rooms.');
            return;
        }
        submitApplication(btn.dataset.apply, btn.dataset.name, page, btn.dataset.max);
    });

    // ---- Map ----
    const mapEl = document.getElementById('rooms-map');
    const map = mapEl ? initBrowseMap(mapEl, JSON.parse(mapEl.dataset.rooms || '[]'), {
        roomUrl: page.roomUrl,
        canApply: page.canApply === '1',
        cover: document.querySelector('[data-map-cover]'),   // home page search card
        near: JSON.parse(mapEl.dataset.near || 'null'),      // a place picked in the live search
    }) : null;

    if (map) {
        browse.classList.add('map-ready');   // the List / Map switch is only shown when the map works

        // Hovering or tabbing to a card lights up its pin.
        browse.querySelectorAll('.card').forEach(card => {
            const id = card.dataset.roomId;
            card.addEventListener('mouseenter', () => map.highlight(id, true));
            card.addEventListener('mouseleave', () => map.highlight(id, false));
            card.addEventListener('focusin', () => map.highlight(id, true));
            card.addEventListener('focusout', () => map.highlight(id, false));
        });

        const setView = view => {
            browse.dataset.view = view;
            browse.querySelectorAll('[data-view-btn]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.viewBtn === view)));
            map.refresh(view === 'map');   // the map may have changed size: show all pins again
        };
        browse.querySelectorAll('[data-view-btn]').forEach(b => b.addEventListener('click', () => {
            setView(b.dataset.viewBtn);
            browse.querySelector('.browse-head').scrollIntoView({ block: 'start' });
        }));

        // "Show on map" on a card.
        browse.addEventListener('click', ev => {
            const link = ev.target.closest('[data-show-on-map]');
            if (!link) return;
            ev.preventDefault();
            const toggle = browse.querySelector('.view-toggle');
            const stacked = toggle && getComputedStyle(toggle).display !== 'none';   // phone / tablet: one view at a time
            if (stacked) setView('map');
            if (stacked) browse.querySelector('.browse-head').scrollIntoView({ block: 'start' });
            else mapEl.scrollIntoView({ block: 'nearest' });
            map.show(link.dataset.showOnMap);
        });

        // The map column changes size with the window.
        let t;
        window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(() => map.refresh(), 150); });
    }
}

// Streets and barangays of Baguio from OpenStreetMap, via the free Photon geocoder (made for search-as-you-type).
// Only places inside Baguio are asked for. Fails quietly (offline, blocked): our own suggestions still show.
const BAGUIO_BOX = '120.54,16.36,120.66,16.45';
const PLACE_KINDS = ['suburb', 'neighbourhood', 'quarter', 'village', 'hamlet', 'locality', 'residential', 'road', 'street', 'district', 'city_block'];
async function placesInBaguio(q, signal) {
    if (q.length < 1) return [];
    try {
        const res = await fetch(`https://photon.komoot.io/api/?q=${encodeURIComponent(q)}&bbox=${BAGUIO_BOX}&limit=8&lang=en`, { signal });
        if (!res.ok) return [];
        const data = await res.json();
        const out = [], seen = new Set();
        for (const f of data.features || []) {
            const p = f.properties || {}, c = f.geometry?.coordinates;
            const name = (p.name || p.street || '').trim();
            if (!name || !c || !PLACE_KINDS.includes(p.osm_value) || seen.has(name.toLowerCase())) continue;
            seen.add(name.toLowerCase());
            const sub = [p.district || p.locality, p.city].filter(Boolean).filter(x => x.toLowerCase() !== name.toLowerCase()).join(', ');
            out.push({ type: 'place', label: name, sub: sub || 'Baguio', lat: c[1].toFixed(5), lng: c[0].toFixed(5), url: null });
        }
        return out;
    } catch (e) { return []; }
}

// ---- Live search: suggestions under the keyword box while typing ("l" → Lourdes, Lower Magsaysay Ave, ...) ----
document.querySelectorAll('[data-suggest]').forEach(input => {
    const form = input.form;
    const list = document.getElementById(input.getAttribute('aria-controls'));
    if (!form || !list) return;
    const ICON = { room: 'bx-home-alt', area: 'bx-map', street: 'bx-map-pin', place: 'bx-current-location' };
    const KIND = { room: 'Room', area: 'Location', street: 'Street', place: 'Place' };
    let items = [], active = -1, timer = null, last = '', ctrl = null;

    const esc = s => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // Bold the typed part: "lo" in "Lourdes" → <mark>Lo</mark>urdes
    const mark = (label, q) => {
        const i = label.toLowerCase().indexOf(q.toLowerCase());
        return i < 0 ? esc(label) : esc(label.slice(0, i)) + '<mark>' + esc(label.slice(i, i + q.length)) + '</mark>' + esc(label.slice(i + q.length));
    };
    const open = yes => { list.hidden = !yes; input.setAttribute('aria-expanded', yes ? 'true' : 'false'); if (!yes) setActive(-1); };
    const setActive = i => {
        active = i;
        [...list.children].forEach((li, n) => li.setAttribute('aria-selected', n === i ? 'true' : 'false'));
        if (i >= 0 && list.children[i]) { input.setAttribute('aria-activedescendant', list.children[i].id); list.children[i].scrollIntoView({ block: 'nearest' }); }
        else input.removeAttribute('aria-activedescendant');
    };
    const render = q => {
        if (!items.length) {
            list.innerHTML = `<li class="s-none" role="option" aria-disabled="true">No rooms, streets or places match “${esc(q)}”</li>`;
        } else {
            list.innerHTML = items.map((s, n) => `<li role="option" id="${list.id}-${n}" data-n="${n}"><i class="bx ${ICON[s.type]}" aria-hidden="true"></i>`
                + `<span class="s-text">${mark(s.label, q)}${s.sub && s.type !== 'area' ? `<span class="s-sub">${esc(s.sub)}</span>` : ''}</span>`
                + `<span class="s-kind">${KIND[s.type]}</span></li>`).join('');
        }
        open(true);
    };
    const near = { name: form.querySelector('input[name="near"]'), lat: form.querySelector('input[name="near_lat"]'), lng: form.querySelector('input[name="near_lng"]') };
    const setNear = (name = '', lat = '', lng = '') => { if (near.name) { near.name.value = name; near.lat.value = lat; near.lng.value = lng; } };

    // Picking a suggestion: a room opens its page; a location picks it in the Location box; a street searches for it;
    // a place from the map (any street or barangay in Baguio) shows the rooms near it and moves the map there.
    const choose = n => {
        const s = items[n];
        if (!s) return;
        open(false);
        if (s.type === 'room' && s.url) { window.location.href = s.url; return; }
        if (s.type === 'place') {
            setNear(s.label, s.lat, s.lng);
            input.value = '';
            const area = form.querySelector('select[name="area"]');
            if (area) area.value = '';
            form.requestSubmit();
            return;
        }
        setNear();
        const area = form.querySelector('select[name="area"]');
        if (s.type === 'area' && area && [...area.options].some(o => o.value === s.label)) {
            area.value = s.label;
            input.value = '';
        } else {
            input.value = s.label;
        }
        form.requestSubmit();
    };
    const fetchNow = async () => {
        const q = input.value.trim();
        if (q === last) return;
        last = q;
        if (!q) { items = []; open(false); return; }
        ctrl?.abort();
        ctrl = new AbortController();
        const signal = ctrl.signal;
        // Our own rooms, streets and barangays first (fast), then places in Baguio from OpenStreetMap.
        let ours = [];
        try {
            const res = await fetch(`${input.dataset.suggest}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, signal });
            if (res.ok) ours = await res.json();
        } catch (e) { if (signal.aborted) return; }
        const show = list => { items = list.slice(0, 9); if (input.value.trim() === q && document.activeElement === input) render(q); };
        if (ours.length) show(ours);
        const places = await placesInBaguio(q, signal);
        if (signal.aborted) return;
        const seen = new Set(ours.map(s => s.label.toLowerCase()));
        const extra = places.filter(p => !seen.has(p.label.toLowerCase())).slice(0, 4);
        show([...ours.slice(0, extra.length ? 8 - Math.min(extra.length, 3) : 8), ...extra]);   // room for a few map places
    };

    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(fetchNow, 150); });
    input.addEventListener('focus', () => { if (input.value.trim() && items.length) render(input.value.trim()); });
    input.addEventListener('keydown', e => {
        if (list.hidden || !items.length) { if (e.key === 'Escape') open(false); return; }
        if (e.key === 'ArrowDown') { e.preventDefault(); setActive((active + 1) % items.length); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active <= 0 ? items.length - 1 : active - 1); }
        else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); choose(active); }
        else if (e.key === 'Escape') { e.preventDefault(); open(false); }
    });
    // mousedown (not click) so the box doesn't lose focus and close first
    list.addEventListener('mousedown', e => { const li = e.target.closest('li[data-n]'); if (li) { e.preventDefault(); choose(Number(li.dataset.n)); } });
    input.addEventListener('blur', () => setTimeout(() => open(false), 120));
    form.addEventListener('submit', () => open(false));
});
