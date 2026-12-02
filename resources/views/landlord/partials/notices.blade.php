{{--
    Notices for the landlord (top of My rooms): new applications, viewing times, cancelled applications.
    Newest first, 3 at a time with Newer / Older (resources/js/notice-pager.js), like the tenant's Notifications box.
    $notifications = the 30 newest, $unreadCount = how many are new.
--}}
<section class="notices {{ $unreadCount ? 'has-new' : '' }}" id="notices" aria-labelledby="notices-title">
    <div class="notices-head">
        <h2 id="notices-title"><i class="bx bx-bell" aria-hidden="true"></i>Notices @if ($unreadCount)<span class="count" aria-label="{{ $unreadCount }} new">{{ $unreadCount }}</span>@endif</h2>
        @if ($unreadCount)
            <form method="POST" action="{{ route('landlord.notifications.read') }}">
                @csrf
                <button type="submit" class="btn btn-line btn-sm">Mark all as read</button>
            </form>
        @endif
    </div>
    @if ($notifications->isEmpty())
        <p class="hint">No notices yet. You get one when someone applies for a room or asks to see it.</p>
    @else
        <ul class="notice-list" id="landlord-notice-list" data-per-page="3">
            @foreach ($notifications as $n)
                <li class="{{ $n->read_at ? 'is-read' : 'is-new' }}">
                    <a href="{{ $n->data['url'] ?? route('landlord.applicants') }}">{{ $n->data['title'] ?? 'Notice' }}</a>@unless ($n->read_at)<span class="new-tag">New</span>@endunless
                    <p>{{ $n->data['message'] ?? '' }}</p>
                    <time datetime="{{ $n->created_at?->toIso8601String() }}">{{ $n->created_at?->format('M j, Y \a\t g:i A') }}</time>
                </li>
            @endforeach
        </ul>
        @if ($notifications->count() > 3)
            {{-- Paging: 3 notices at a time (set up by the page script; without it the list simply scrolls). --}}
            <div class="notice-pager" hidden>
                <button type="button" class="btn btn-line btn-sm" data-notice-prev aria-controls="landlord-notice-list"><i class="bx bx-chevron-left" aria-hidden="true"></i>Newer</button>
                <span class="notice-pos" aria-live="polite"></span>
                <button type="button" class="btn btn-line btn-sm" data-notice-next aria-controls="landlord-notice-list">Older<i class="bx bx-chevron-right" aria-hidden="true"></i></button>
            </div>
        @endif
    @endif
</section>
