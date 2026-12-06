{{-- "Are you sure?" window before an important action (Error Prevention + User Control).
     Put data-confirm="Question?" on a <form>. Cancel has the focus, so Enter or Esc never does the action by accident.
     No browser pop-up: this is a normal <dialog>, styled the same on every page. --}}
<dialog id="askDialog" role="alertdialog" aria-labelledby="ask-title" aria-describedby="ask-body" style="border:0;border-radius:14px;padding:0;max-width:min(420px,92vw);box-shadow:0 20px 60px rgba(0,0,0,.28);font-family:inherit">
    <form method="dialog" style="padding:22px 22px 18px">
        <h2 id="ask-title" style="margin:0 0 8px;font-size:18px">Are you sure?</h2>
        <p id="ask-body" style="margin:0 0 18px;line-height:1.5;color:#444"></p>
        <div style="display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap">
            <button type="submit" value="cancel" autofocus style="padding:10px 16px;border-radius:10px;border:1px solid #bbb;background:#fff;cursor:pointer;font:inherit">Cancel</button>
            <button type="submit" value="yes" style="padding:10px 16px;border-radius:10px;border:0;background:#1a1a1f;color:#fff;cursor:pointer;font:inherit">Yes, continue</button>
        </div>
    </form>
</dialog>
<script>
(function () {
    var dlg = document.getElementById('askDialog');
    if (!dlg || typeof dlg.showModal !== 'function') return;
    var pending = null;
    function ask(target, question) {
        pending = target;
        document.getElementById('ask-body').textContent = question;
        dlg.returnValue = '';
        dlg.showModal();
    }
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var q = form.getAttribute && form.getAttribute('data-confirm');
        if (!q || form.dataset.confirmed === '1') return;
        e.preventDefault();
        ask(form, q);
    });
    // A link with data-confirm asks before it opens.
    document.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('a[data-confirm]') : null;
        if (!a) return;
        e.preventDefault();
        ask(a, a.getAttribute('data-confirm'));
    });
    dlg.addEventListener('close', function () {
        if (dlg.returnValue === 'yes' && pending) {
            if (pending.tagName === 'A') { window.location.href = pending.href; }
            else { pending.dataset.confirmed = '1'; pending.submit(); }
        }
        pending = null;
    });
})();
</script>
