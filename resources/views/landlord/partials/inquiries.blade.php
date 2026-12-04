{{-- Questions from people who looked at a room (with or without an account). $inquiries = latest first. --}}
<section class="inq" id="inquiries" aria-labelledby="inq-h">
    <h2 id="inq-h" style="font-size:18px;margin:14px 0 6px">Questions about your rooms <span class="opt">({{ $inquiries->count() }})</span></h2>
    @forelse ($inquiries as $q)
        <article class="c-card" style="padding:12px 16px;margin-bottom:8px">
            <p><b>{{ $q->name }}</b> asked about <b>{{ $q->room?->room_name ?? 'a removed room' }}</b> · {{ $q->created_at?->format('M j, Y, g:i A') }}</p>
            <p style="white-space:pre-line;overflow-wrap:anywhere;margin:4px 0">{{ $q->message }}</p>
            <p class="hint">Answer them at: <b>{{ $q->contact }}</b>@if (! $q->user_id) · has no account yet @endif</p>
        </article>
    @empty
        <p class="hint">No questions yet. Visitors can ask you from a room's page without an account.</p>
    @endforelse
</section>
