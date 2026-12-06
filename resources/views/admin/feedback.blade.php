@extends('admin.layout')

@section('title', 'Ratings and feedback · RSYNC')

{{-- Every rating (ported from the final-updates branch). Hide keeps the review but takes it off the site. --}}
@php
    $filters = [null => 'All', 'room' => 'Rooms', 'landlord' => 'Landlords', 'site' => 'Website'];
@endphp

@section('page')
<div class="page-head">
    <div>
        <h1>Ratings and feedback</h1>
        <p class="adm-sub">Website rating: {{ $site['avg'] === null ? 'none yet' : number_format($site['avg'], 1) . ' out of 5 (' . $site['count'] . ')' }}.</p>
    </div>
</div>

<section class="adm-card" aria-labelledby="f-h">
    <div class="adm-card-h"><h2 id="f-h">All reviews</h2><small>Newest first</small></div>
    <p class="adm-lead">Hide a review only when it breaks the rules (insults, spam, private details). We do not hide a review just because it is negative. Hidden reviews are kept and can be shown again.</p>
    <nav aria-label="Show reviews">
        <ul class="chips">
            @foreach ($filters as $key => $label)
                <li><a href="{{ route('admin.feedback', array_filter(['type' => $key])) }}" @if (! $hiddenOnly && $type === ($key ?: null)) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
            <li><a href="{{ route('admin.feedback', ['show' => 'hidden']) }}" @if ($hiddenOnly) aria-current="page" @endif>Hidden ({{ $hiddenCount }})</a></li>
        </ul>
    </nav>
    @if ($reviews->isEmpty())
        <p class="adm-empty">{{ $hiddenOnly ? 'No hidden reviews.' : 'No reviews yet.' }}</p>
    @else
    <div class="adm-table-wrap">
        <table class="adm-table">
            <caption class="sr">Reviews, newest first</caption>
            <thead><tr><th scope="col">About</th><th scope="col">Rating</th><th scope="col">Comment</th><th scope="col">By</th><th scope="col">Date</th><th scope="col">Action</th></tr></thead>
            <tbody>
            @foreach ($reviews as $r)
                @php $by = $r->user?->name ?? 'Former user'; @endphp
                <tr class="{{ $r->hidden_at ? 'row-hidden' : '' }}">
                    <td data-label="About">@if ($r->type === 'room'){{ $r->room?->room_name ?? 'Removed room' }}<span class="t-sub">Room</span>
                        @elseif ($r->type === 'landlord'){{ $r->landlord?->name ?? 'Former landlord' }}<span class="t-sub">Landlord</span>
                        @else The website @endif
                        @if ($r->hidden_at)<span class="lbl warn">Hidden</span>@endif</td>
                    <td data-label="Rating">{{ $r->rating }} out of 5</td>
                    <td data-label="Comment" class="cell-text">{{ $r->comment ?: 'No comment' }}</td>
                    <td data-label="By">{{ $by }}</td>
                    <td data-label="Date">{{ $r->created_at?->format('M j, Y') }}</td>
                    <td data-label="Action">
                        <form method="POST" action="{{ route('admin.feedback.hide', $r->id) }}">
                            @csrf
                            <input type="hidden" name="hidden" value="{{ $r->hidden_at ? 0 : 1 }}">
                            <button type="submit" class="btn btn-line">{{ $r->hidden_at ? 'Show again' : 'Hide' }}<span class="sr"> review by {{ $by }}</span></button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $reviews->links('partials.pagination') }}
    @endif
</section>
@endsection
