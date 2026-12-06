// RSYNC landlord Bills page. Everything works without this script; it only asks "Remove this bill?",
// closes the message, folds "Send a bill" on phones (unless the form came back with an error)
// and marks the Note as needed when the bill is for Other.
import './public-nav.js';   // the top bar: account menu, Notices, phone Menu

document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => {
    if (!window.confirm(f.dataset.confirm)) e.preventDefault();
}));

document.querySelectorAll('[data-flash-close]').forEach(b => b.addEventListener('click', () => {
    b.closest('[data-flash]')?.remove();
    document.getElementById('main')?.focus({ preventScroll: true });
}));

const send = document.querySelector('[data-send]');
const hasError = document.querySelector('.flash.err');
if (send && !hasError && location.hash !== '#send' && window.matchMedia('(max-width: 900px)').matches && document.querySelector('.bl')) {
    send.open = false;
}

const type = document.querySelector('[data-bill-type]');
const label = document.getElementById('b-label');
const opt = document.querySelector('[data-label-opt]');
if (type && label && opt) {
    const sync = () => {
        const other = type.value === 'other';
        label.required = other;
        opt.textContent = other ? '(needed)' : '(optional)';
    };
    type.addEventListener('change', sync);
    sync();
}
