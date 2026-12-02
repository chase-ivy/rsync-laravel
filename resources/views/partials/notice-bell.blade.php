{{--
    The Notices bell (in partials/public-nav, landlords and sublessors). Only the unread count is read here
    (one small query); the list is loaded the first time the bell opens (GET /notices, resources/js/notice-bell.js).
    Laptops: a panel under the bell. Phones: the whole screen with Close. Opening and closing: public-nav.js.
--}}
@php $unread = $user->unreadNotifications()->count(); @endphp
<div class="pn-nt" data-notices data-url="{{ route('notices.index') }}" data-read-url="{{ route('notices.read') }}">
    <button type="button" class="pn-bell" data-pn-toggle data-nt-bell aria-expanded="false" aria-controls="pn-notices"
            aria-label="{{ $unread ? 'Notices, ' . $unread . ' new' : 'Notices' }}">
        <i class="bx bx-bell" aria-hidden="true"></i>
        @if ($unread)<span class="pn-badge" data-nt-badge aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
    </button>
    <div class="nt-pop" id="pn-notices" role="dialog" aria-labelledby="pn-notices-title" data-pn-adaptive tabindex="-1" hidden>
        <div class="nt-head">
            <h2 id="pn-notices-title">Notices</h2>
            <span class="nt-count" data-nt-count>{{ $unread ? $unread . ' new' : 'No new notices' }}</span>
            <button type="button" class="nt-mark" data-nt-mark @unless ($unread) hidden @endunless>Mark all as read</button>
            <button type="button" class="nt-close" data-pn-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
        </div>
        <ul class="nt-list" data-nt-list aria-label="Notices, newest first"></ul>
        <p class="nt-msg" data-nt-msg role="status">Loading notices…</p>
        <div class="nt-foot" data-nt-foot hidden>
            <button type="button" class="nt-older" data-nt-older>Show older notices</button>
        </div>
    </div>
</div>
