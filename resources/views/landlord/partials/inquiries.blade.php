{{--
    Questions from people who looked at a room ("Ask the landlord", with or without an account). $inquiries = latest first.
    Ported from the final-updates branch (R3im0n). Folded by default so the applicants stay on top; the notice link
    (#inquiries) opens it (landlord-applicants.js). Everything the visitor typed is escaped.
--}}
@php $nq = $inquiries->count(); $newest = $inquiries->first()?->created_at; @endphp
<details class="inq" id="inquiries" @if ($nq && $newest && $newest->gt(now()->subDays(3))) open @endif>
    <summary>
        <span class="inq-t"><i class="bx bx-help-circle" aria-hidden="true"></i>Questions from visitors</span>
        <span class="inq-n">{{ $nq }}</span>
    </summary>
    @forelse ($inquiries as $q)
        <article class="inq-card" aria-label="Question from {{ $q->name }}">
            <p class="inq-meta"><b>{{ $q->name }}</b> asked about <b>{{ $q->room?->room_name ?? 'a removed room' }}</b> · {{ $q->created_at?->copy()->setTimezone('Asia/Manila')->format('M j, g:i A') }}@if (! $q->user_id) · no account yet @endif</p>
            <p class="inq-msg">{{ $q->message }}</p>
            <p class="inq-reply">Answer them at <b>{{ $q->contact }}</b></p>
        </article>
    @empty
        <p class="inq-empty">No questions yet. Visitors can ask you from a room's page without an account. They never see your email or phone number.</p>
    @endforelse
</details>
