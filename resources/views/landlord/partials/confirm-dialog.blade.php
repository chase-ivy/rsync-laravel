{{-- Confirm window (delete room, move out, remove photo, reject, verify): Cancel has the focus. --}}
<dialog class="dlg small confirm" id="confirmDialog" role="alertdialog" aria-labelledby="confirm-title" aria-describedby="confirm-body">
    <div class="dlg-b">
        <h2 id="confirm-title"></h2>
        <p id="confirm-body"></p>
        <p class="form-err" role="alert" id="confirm_err" hidden></p>
    </div>
    <div class="dlg-f">
        <button type="button" class="btn btn-line" data-close autofocus>Cancel</button>
        <button type="button" class="btn btn-danger" id="confirm_go"></button>
    </div>
</dialog>
