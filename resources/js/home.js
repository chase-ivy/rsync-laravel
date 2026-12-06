// RSYNC home page (was the <script> at the bottom of index.php): the landlord plans.
import './public-nav.js';   // the top bar: account menu and phone Menu
import './browse.js';   // filters, room cards and the map (shared with /rooms)

const page = document.body.dataset;

// ---- Landlord plans: the Monthly / Yearly switch (no inline onclick; the plan buttons are plain links) ----
// Old pages may still call these, so they stay on window.
window.selectPlan = function (plan) {
    window.location.href = page.registerUrl + '?role=landlord&plan=' + encodeURIComponent(plan);
};
window.setBilling = function (mode) {
    document.querySelectorAll('[data-billing]').forEach(b => {
        const on = b.dataset.billing === mode;
        b.classList.toggle('active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    document.querySelectorAll('.plan-amt[data-monthly]').forEach(el => {
        el.textContent = Number(mode === 'annual' ? el.dataset.annual : el.dataset.monthly).toLocaleString();
    });
};
document.querySelectorAll('[data-billing]').forEach(b => b.addEventListener('click', () => window.setBilling(b.dataset.billing)));
