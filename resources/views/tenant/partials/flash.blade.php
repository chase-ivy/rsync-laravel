{{-- The one-time message after a form ($msg, $isErr: red). The x hides it (tenant-dashboard.js). --}}
@if ($msg)
    <div class="flash {{ $isErr ? 'err' : '' }}" role="{{ $isErr ? 'alert' : 'status' }}" data-flash>
        <i class="bx {{ $isErr ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i>
        <p>{{ $msg }}</p>
        <button type="button" class="flash-x" data-flash-close aria-label="Dismiss message"><i class="bx bx-x" aria-hidden="true"></i></button>
    </div>
@endif
