{{-- A list of reviews: $reviews (with user), $emptyText. Plain text only (escaped). --}}
@forelse ($reviews as $r)
    <li class="rv">
        <div class="rv-top">@include('partials.stars', ['value' => $r->rating])<b>{{ $r->reviewerName() }}</b><span class="rv-date">{{ $r->created_at?->format('M j, Y') }}</span></div>
        @if ($r->comment)<p>{!! nl2br(e($r->comment)) !!}</p>@endif
    </li>
@empty
    <li class="rv-empty">{{ $emptyText }}</li>
@endforelse
