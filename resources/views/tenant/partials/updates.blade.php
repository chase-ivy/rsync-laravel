{{--
    "Updates" card on My room: the latest repair, payment and application, each linking to its page.
    Uses $latestRequest, $lastPayment, $latestApp, $badge and $peso from the page that includes it.
--}}
<div class="card glance">
    <h3 class="card-title">Updates</h3>
    <div class="glance-rows">
        <a class="glance-row" href="{{ route('tenant.repairs') }}">
            <i class="bx bx-wrench" aria-hidden="true"></i>
            <span class="glance-text">
                <strong>Repairs</strong>
                <span>{{ $latestRequest ? \Illuminate\Support\Str::limit($latestRequest->description, 42) : 'No requests sent' }}</span>
            </span>
            @if ($latestRequest)<span class="badge {{ $badge[$latestRequest->status] ?? '' }}">{{ $latestRequest->status }}</span>@endif
        </a>
        <a class="glance-row" href="{{ route('tenant.payment-history') }}">
            <i class="bx bx-wallet" aria-hidden="true"></i>
            <span class="glance-text">
                <strong>Payments</strong>
                <span>{{ $lastPayment ? 'Last: ' . $peso($lastPayment->amount) . ' on ' . $lastPayment->date?->format('M j') : 'No payments recorded' }}</span>
            </span>
            @if ($lastPayment)<span class="badge {{ $badge[$lastPayment->status] ?? '' }}">{{ $lastPayment->status }}</span>@endif
        </a>
        <a class="glance-row" href="{{ route('tenant.applications') }}">
            <i class="bx bx-file" aria-hidden="true"></i>
            <span class="glance-text">
                <strong>Applications</strong>
                <span>{{ $latestApp ? $latestApp->room_name . ($latestApp->isActive() && $latestApp->viewing_status === 'confirmed' && ! $latestApp->viewingIsPast() ? ' · viewing ' . $latestApp->viewing_at->format('M j, g:i A') : '') : 'None sent' }}</span>
            </span>
            @if ($latestApp)<span class="badge {{ $badge[$latestApp->status] ?? '' }}">{{ \App\Models\RoomApplication::statusWord($latestApp->status) }}</span>@endif
        </a>
        @if ($latestApp && $latestApp->viewing_status === 'changed' && $latestApp->viewing_proposed_by === 'landlord')
            <a class="glance-row" href="{{ route('tenant.applications') }}#application-{{ $latestApp->application_id }}">
                <i class="bx bx-calendar-check" aria-hidden="true"></i>
                <span class="glance-text"><strong>Viewing update</strong><span>The landlord suggests a viewing time</span></span>
                <span class="badge badge-pend">Review</span>
            </a>
        @endif
    </div>
</div>
