// RSYNC move-in checklist (Phase B): the tenant pages' script (top bar, flash) plus the per-item photo inputs.
// Every form also works without this script; the server checks the number, type and size of the pictures again.
import './tenant-dashboard.js';
import { shrinkInputAll, submitAfterShrinking } from './image-shrink.js';

const form = document.querySelector('[data-checklist]');
if (form) {
    form.querySelectorAll('[data-ck-photos]').forEach(input => {
        const max = Number(input.dataset.max) || 3;
        input.addEventListener('change', () => {
            const files = [...(input.files || [])];
            let msg = '';
            if (files.length > max) msg = `You chose ${files.length} pictures. Please choose up to ${max}.`;
            else if (files.some(f => !/^image\/(jpeg|png|webp)$/.test(f.type))) msg = 'Pictures must be JPG, PNG or WEBP photos.';
            input.setCustomValidity(msg);
            if (msg) {
                input.setAttribute('aria-invalid', 'true');
                input.reportValidity();
            } else {
                input.removeAttribute('aria-invalid');
                shrinkInputAll(input);   // smaller files upload faster on phone data
            }
        });
    });
    submitAfterShrinking(form);
}
