{{--
    Rating form (stars + optional comment). $type = room | landlord | site; $roomId (not for site); $mine = the
    person's earlier review (or null); $label = what is rated, in words; $id = unique prefix for the ids.
--}}
@php $current = (int) old('rating', $mine?->rating ?? 0); @endphp
<form class="rate-form" method="POST" action="{{ route('reviews.store') }}">
    @csrf
    <input type="hidden" name="type" value="{{ $type }}">
    @if (! empty($roomId))<input type="hidden" name="room_id" value="{{ $roomId }}">@endif
    <fieldset class="rate-input">
        <legend>{{ $mine ? 'Change your rating of' : 'Your rating of' }} {{ $label }}</legend>
        @foreach ([5, 4, 3, 2, 1] as $n)
            <input type="radio" name="rating" id="{{ $id }}_r{{ $n }}" value="{{ $n }}" @checked($current === $n) required>
            <label for="{{ $id }}_r{{ $n }}" title="{{ $n }} {{ $n === 1 ? 'star' : 'stars' }}"><i class="bx bxs-star" aria-hidden="true"></i><span class="sr">{{ $n }} {{ $n === 1 ? 'star' : 'stars' }}</span></label>
        @endforeach
    </fieldset>
    <label class="rate-label" for="{{ $id }}_c">Comment <span class="opt">(optional)</span></label>
    <textarea id="{{ $id }}_c" name="comment" rows="3" maxlength="1000" placeholder="What was it like? Other people read this.">{{ old('comment', $mine?->comment) }}</textarea>
    <button type="submit" class="cta-btn">{{ $mine ? 'Update rating' : 'Send rating' }}</button>
</form>
