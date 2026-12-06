{{--
    The Terms and conditions and the Privacy notice (Phase A, adviser option 4): a title, an "In short" box, an
    "On this page" list (left on laptops, at the top on phones) and the numbered sections. Styles: info.css.
    A page fills: title, heading, intro, toc (the <li> links), body.
--}}
@extends('layouts.public', ['css' => 'resources/css/info.css', 'js' => 'resources/js/public-nav.js'])

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
<main id="main" class="legal" tabindex="-1">
    <header class="info-head">
        <h1>@yield('heading')</h1>
        <p>@yield('intro')</p>
    </header>
    <div class="legal-grid">
        <nav class="legal-toc" aria-labelledby="toc-h">
            <h2 id="toc-h">On this page</h2>
            <ol>@yield('toc')</ol>
        </nav>
        <article class="legal-doc">
            @yield('body')
        </article>
    </div>
</main>
@include('partials.public-footer')
@endsection
