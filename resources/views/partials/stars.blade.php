{{-- Stars for an average or one rating: $value = number (or null = no ratings yet). --}}
@php $v = $value === null ? 0.0 : (float) $value; $filled = (int) round($v); @endphp
<span class="stars" role="img" aria-label="{{ $value === null ? 'No ratings yet' : number_format($v, 1) . ' out of 5 stars' }}">@for ($i = 1; $i <= 5; $i++)<i class="bx {{ $i <= $filled ? 'bxs-star' : 'bx-star' }}" aria-hidden="true"></i>@endfor</span>
