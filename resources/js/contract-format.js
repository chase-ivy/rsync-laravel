// RSYNC landlord contract format and Edit contract (Phase B, adviser form 2A): the legal checks of the server
// (App\Support\ContractLimits, RA 9653) shown under the field while the landlord chooses. Red = saving will be
// refused; amber = allowed, but risky. The server checks everything again, so nothing here can be skipped around.
import './public-nav.js';

const box = document.querySelector('[data-contract-format]');
if (box) {
    const form = box.closest('form');
    const cfg = {
        maxRent: Number(box.dataset.maxRent) || 10000,
        maxAdv: Number(box.dataset.maxAdvance) || 1,
        maxDep: Number(box.dataset.maxDeposit) || 2,
        lateCap: Number(box.dataset.lateCap) || 10,
    };
    let rents = [];
    try { rents = JSON.parse(box.dataset.rents || '[]').map(Number).filter(n => n > 0); } catch { rents = []; }
    const field = id => form.querySelector('#' + id);
    const peso = n => '₱' + Math.round(n * 100 / 100).toLocaleString('en-PH');
    const months = n => (n === 1 ? '1 month' : n + ' months');

    // On Edit contract the rent is a field of the form; on the format page it is each room's rent.
    const rentList = () => {
        const r = field('monthly_rent');
        if (r) return Number(r.value) > 0 ? [Number(r.value)] : [];
        return rents;
    };
    const covered = () => {
        const list = rentList();
        return list.length ? list.filter(r => r <= cfg.maxRent) : [cfg.maxRent];   // no rooms yet: the limits apply
    };

    const show = (key, kind, text) => {
        const p = form.querySelector(`[data-live-for="${key}"]`);
        const input = field(key);
        if (!p) return;
        if (!text) {
            p.hidden = true;
            p.textContent = '';
            p.className = 'c-live';
            input?.classList.remove('is-warn', 'is-bad-live');
            input?.removeAttribute('aria-describedby');
            return;
        }
        p.hidden = false;
        p.className = 'c-live ' + kind;
        p.textContent = text;   // text only, never HTML
        p.id = p.id || 'live-' + key;
        input?.setAttribute('aria-describedby', p.id);
        input?.classList.toggle('is-bad-live', kind === 'err');
        input?.classList.toggle('is-warn', kind === 'warn');
    };

    const law = `The law (RA 9653) allows at most ${months(cfg.maxAdv)} of advance and ${months(cfg.maxDep)} of deposit for rent of ${peso(cfg.maxRent)} a month or less.`;

    const check = () => {
        const cov = covered();
        const anyCovered = cov.length > 0;
        let bad = 0;

        const adv = field('advance_months')?.value;
        if (adv !== '' && adv !== undefined && anyCovered && Number(adv) > cfg.maxAdv) {
            show('advance_months', 'err', `Choose ${months(cfg.maxAdv)} or less. ${law}`); bad++;
        } else show('advance_months', '', '');

        const depM = field('deposit_months')?.value;
        if (depM !== '' && depM !== undefined && anyCovered && Number(depM) > cfg.maxDep) {
            show('deposit_months', 'err', `Choose ${months(cfg.maxDep)} or less. ${law}`); bad++;
        } else show('deposit_months', '', '');

        const dep = Number(field('deposit')?.value || 0);
        if ((depM === '' || depM === undefined) && dep > 0 && rentList().length) {
            const low = Math.min(...cov);
            if (anyCovered && dep > low * cfg.maxDep) {
                show('deposit', 'err', `For rent of ${peso(low)}, the deposit can be at most ${peso(low * cfg.maxDep)} (${months(cfg.maxDep)}). ${law}`); bad++;
            } else show('deposit', '', '');
        } else show('deposit', '', '');

        const ret = Number(field('deposit_return_days')?.value || 0);
        show('deposit_return_days', ret > 30 ? 'warn' : '', ret > 30 ? 'Allowed, but tenants are used to getting it back within 30 days. A longer wait often leads to complaints.' : '');

        const type = field('late_fee_type')?.value;
        const val = Number(field('late_fee_value')?.value || 0);
        if (type === 'percent' && val > cfg.lateCap) {
            show('late_fee_value', 'err', `Choose ${cfg.lateCap}% or less of the month's rent. A higher late charge is not allowed in RSYNC.`); bad++;
        } else if (type === 'fixed' && val > 0 && rentList().length) {
            const low = Math.min(...rentList());
            const cap = Math.round(low * cfg.lateCap) / 100;
            if (val > cap) {
                const over = rentList().filter(r => val > r * cfg.lateCap / 100).length;
                show('late_fee_value', 'err', `This is more than ${cfg.lateCap}% of the rent of ${over === 1 ? '1 room' : over + ' rooms'}. For rent of ${peso(low)}, the late charge can be at most ${peso(cap)}.`); bad++;
            } else if (val > cap * 0.8) {
                show('late_fee_value', 'warn', `Close to the limit of ${peso(cap)} for your cheapest room. Courts can cut charges that are too high.`);
            } else show('late_fee_value', '', '');
        } else if ((type === 'fixed' || type === 'percent') && val <= 0) {
            show('late_fee_value', 'warn', 'Enter the late charge, or choose no late charge.');
        } else show('late_fee_value', '', '');

        const status = form.querySelector('[data-live-count]');
        if (status) status.textContent = bad === 0 ? '' : (bad === 1 ? 'Fix 1 problem before saving.' : `Fix ${bad} problems before saving.`);
        return bad;
    };

    form.addEventListener('input', check);
    form.addEventListener('change', check);
    check();
}
