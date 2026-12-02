const sidebar = document.querySelector('#landlord-sidebar');
const scrim = document.querySelector('.ld-scrim');
const openButton = document.querySelector('[data-landlord-menu-open]');
const closeButtons = document.querySelectorAll('[data-landlord-menu-close]');

function closeMenu(returnFocus = false) {
    if (!sidebar) return;
    sidebar.classList.remove('is-open');
    scrim?.classList.remove('is-open');
    openButton?.setAttribute('aria-expanded', 'false');
    document.documentElement.style.overflow = '';
    if (returnFocus) openButton?.focus();
}

openButton?.addEventListener('click', () => {
    sidebar?.classList.add('is-open');
    scrim?.classList.add('is-open');
    openButton.setAttribute('aria-expanded', 'true');
    document.documentElement.style.overflow = 'hidden';
    sidebar?.querySelector('a[aria-current="page"]')?.focus();
});
closeButtons.forEach((button) => button.addEventListener('click', () => closeMenu(true)));
scrim?.addEventListener('click', () => closeMenu());
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeMenu(true);
});
sidebar?.querySelectorAll('.ld-links a').forEach((link) => link.addEventListener('click', () => closeMenu()));
matchMedia('(min-width: 901px)').addEventListener('change', () => closeMenu());
