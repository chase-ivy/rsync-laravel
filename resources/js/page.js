// RSYNC: small behaviours every page shares, without inline handlers (onclick=, onerror=, onload=), so the
// Content-Security-Policy can refuse inline scripts (Phase B). Loaded by every layout.
//
//   <link rel="preload" as="style" data-async-style href="…">  becomes a stylesheet when it has loaded
//   <img data-hide-broken>                         a picture that fails to load is hidden; with
//   <img data-broken-text="No photo">              … it is replaced by a grey box with that text
//   <button data-print>                            prints the page (the browser's "Save as PDF" too)
//   <a|button data-confirm="Question?">             asks first; Cancel stops the link or the form

// Fonts and icon styles load without blocking the first paint.
function swapStyle(link) {
    if (link.rel !== 'stylesheet') link.rel = 'stylesheet';
}
// This module runs after the page is parsed (type=module), so the first paint never waited for them.
document.querySelectorAll('link[data-async-style]').forEach(swapStyle);

// Broken pictures.
function broken(img) {
    if (img.dataset.brokenDone) return;
    img.dataset.brokenDone = '1';
    const text = img.dataset.brokenText;
    if (text) {
        const box = document.createElement('span');
        box.className = img.dataset.brokenClass || 'no-img';
        box.textContent = text;
        img.replaceWith(box);
    } else {
        img.hidden = true;
        img.style.display = 'none';
    }
}
document.addEventListener('error', e => {
    const t = e.target;
    if (t instanceof HTMLImageElement && (t.hasAttribute('data-hide-broken') || t.hasAttribute('data-broken-text'))) broken(t);
}, true);
document.querySelectorAll('img[data-hide-broken], img[data-broken-text]').forEach(img => {
    if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) broken(img);
});

// Print buttons.
document.addEventListener('click', e => {
    const p = e.target.closest?.('[data-print]');
    if (p) { e.preventDefault(); window.print(); return; }
    const c = e.target.closest?.('[data-confirm]');
    if (c && !window.confirm(c.dataset.confirm)) {
        e.preventDefault();
        e.stopImmediatePropagation();
    }
});
