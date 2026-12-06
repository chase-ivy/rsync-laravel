@extends('admin.layout')

@section('title', 'Activity log · RSYNC')

@section('page')
<div class="page-head">
    <div>
        <h1>Activity log</h1>
        <p class="adm-sub">Everything admins did, newest first. Every admin form writes one line here. Lines cannot be changed or removed.</p>
    </div>
</div>
<section class="adm-card" aria-labelledby="l-h">
    <div class="adm-card-h"><h2 id="l-h">Admin actions</h2><small>{{ $log->total() }} in all</small></div>
    @if ($log->isEmpty())
        <p class="adm-empty">Nothing yet.</p>
    @else
        <ul class="audit">
            @foreach ($log as $line)
                <li>
                    <span class="audit-when">{{ $line->created_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y g:i A') }}</span>
                    <span><b>{{ $line->admin?->name ?? 'An admin' }}</b> {{ $line->summary }} <code>{{ $line->action }}</code></span>
                </li>
            @endforeach
        </ul>
        {{ $log->links('partials.pagination') }}
    @endif
</section>
@endsection
