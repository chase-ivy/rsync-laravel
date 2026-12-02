{{--
    Google Fonts (+ the Boxicons icon font) without blocking the first paint: the browser shows the page with
    fallback fonts and swaps them in when they arrive, so a slow or blocked CDN never leaves a blank page.
    $family = the "family=" part of the Google Fonts address; $icons = false on pages without icons.
--}}
@php
    $fontsUrl = 'https://fonts.googleapis.com/css2?family=' . $family . '&display=swap';
    $iconsUrl = 'https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css';
@endphp
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="style" href="{{ $fontsUrl }}" onload="this.onload=null;this.rel='stylesheet'">
<noscript><link rel="stylesheet" href="{{ $fontsUrl }}"></noscript>
@if ($icons ?? true)
<link rel="preconnect" href="https://unpkg.com">
<link rel="preload" as="style" href="{{ $iconsUrl }}" onload="this.onload=null;this.rel='stylesheet'">
<noscript><link rel="stylesheet" href="{{ $iconsUrl }}"></noscript>
@endif
