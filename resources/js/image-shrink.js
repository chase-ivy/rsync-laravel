// RSYNC: shrinks photos in the browser before they are uploaded. A phone photo (3-5 MB, 4000 px) becomes
// a ~1600 px WEBP (or JPEG) of a few hundred kB, so uploads are quick and pages that show it load fast.
// Progressive enhancement: old browsers, GIFs (may be animated) and any error simply send the original file.
const MAX_SIDE = 1600;
const QUALITY = 0.8;
const KEEP_BELOW = 300 * 1024;   // small enough already: send as it is
const pending = new Set();

function loadImage(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Not a readable image')); };
        img.src = url;   // <img> applies the photo's EXIF rotation, so the canvas copy is upright too
    });
}

const toBlob = (canvas, type) => new Promise(resolve => canvas.toBlob(resolve, type, QUALITY));

async function shrinkFile(file) {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;
    const img = await loadImage(file);
    const scale = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
    if (scale === 1 && file.size <= KEEP_BELOW) return file;

    const canvas = document.createElement('canvas');
    canvas.width = Math.round(img.naturalWidth * scale);
    canvas.height = Math.round(img.naturalHeight * scale);
    const ctx = canvas.getContext('2d');
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

    let blob = await toBlob(canvas, 'image/webp');
    if (!blob || blob.type !== 'image/webp') {   // e.g. older Safari: JPEG on a white background instead
        ctx.globalCompositeOperation = 'destination-over';
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        blob = await toBlob(canvas, 'image/jpeg');
    }
    if (!blob || blob.size >= file.size) return file;

    const ext = blob.type === 'image/webp' ? 'webp' : 'jpg';
    return new File([blob], file.name.replace(/\.[^.]*$/, '') + '.' + ext, { type: blob.type, lastModified: Date.now() });
}

/** Call from a file input's "change" handler: replaces the chosen file with a smaller copy when that helps. */
export function shrinkInput(input) {
    const file = input.files && input.files[0];
    if (!file || typeof DataTransfer === 'undefined' || !HTMLCanvasElement.prototype.toBlob) return;
    const job = shrinkFile(file)
        .then(small => {
            if (small !== file && input.files[0] === file) {
                const dt = new DataTransfer();
                dt.items.add(small);
                input.files = dt.files;
            }
        })
        .catch(() => {})   // keep the original file
        .finally(() => pending.delete(job));
    pending.add(job);
}

/** Like shrinkInput, for an input with several files (multiple): every photo is replaced by a smaller copy when that helps. */
export function shrinkInputAll(input) {
    const files = input.files ? [...input.files] : [];
    if (!files.length || typeof DataTransfer === 'undefined' || !HTMLCanvasElement.prototype.toBlob) return;
    const job = Promise.all(files.map(f => shrinkFile(f).catch(() => f)))
        .then(small => {
            const same = input.files.length === files.length && files.every((f, i) => input.files[i] === f);
            if (same && small.some((f, i) => f !== files[i])) {
                const dt = new DataTransfer();
                small.forEach(f => dt.items.add(f));
                input.files = dt.files;
            }
        })
        .catch(() => {})   // keep the original files
        .finally(() => pending.delete(job));
    pending.add(job);
}

/** A form waits for photos that are still being shrunk, then submits normally (its own checks run again). */
export function submitAfterShrinking(form) {
    form?.addEventListener('submit', e => {
        if (!pending.size) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        Promise.all([...pending]).then(() => (form.requestSubmit ? form.requestSubmit() : form.submit()));
    }, true);
}
