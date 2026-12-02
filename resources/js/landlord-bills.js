// RSYNC landlord Bills page. Everything works without this script; it only adds a "Remove this bill?" question
// and closes the message box.
import './public-nav.js';   // the top bar: account menu, Notices, phone Menu

document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => {
    if (!window.confirm(f.dataset.confirm)) e.preventDefault();
}));
document.querySelector('[data-flash-close]')?.addEventListener('click', e => e.currentTarget.closest('[data-flash]').remove());
