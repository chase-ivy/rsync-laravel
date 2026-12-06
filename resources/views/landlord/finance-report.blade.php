{{--
    Landlord Money report: the payments or transactions that match the page's filters, to print or save as a PDF
    from the browser (the buttons are hidden on paper). Only records of the landlord's own rooms.
    Ported from feature/lease-admin-update (Zhoul09) without the PDF package; same look as the admin report.
--}}
@php
    $isPay = $tab === 'payments';
    $active = array_filter($filters, fn ($v) => $v !== '');
    $words = collect([
        $filters['q'] !== '' ? 'Search "' . $filters['q'] . '"' : null,
        $filters['type'] !== '' ? $filters['type'] : null,
        $filters['status'] !== '' ? ($filters['status'] === 'Verified' ? 'Confirmed' : $filters['status']) : null,
        $filters['from'] !== '' ? 'from ' . $filters['from'] : null,
        $filters['to'] !== '' ? 'to ' . $filters['to'] : null,
    ])->filter()->implode(' · ');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @vite('resources/js/page.js')
    <title>{{ $isPay ? 'Payment' : 'Transaction' }} report · RSYNC</title>
    <style>
        @page { size: A4 landscape; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #17181f; font: 14px/1.45 'DejaVu Sans', system-ui, -apple-system, 'Segoe UI', sans-serif; background: #fff; }
        .page { width: min(1100px, 100% - 32px); margin: 24px auto 40px; }
        .tools { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
        .tools a, .tools button { display: inline-flex; align-items: center; min-height: 44px; padding: 0 16px; border-radius: 10px; border: 1.5px solid #c9c9d1; background: #fff; color: #17181f; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .tools button { background: #0a0a0f; border-color: #0a0a0f; color: #fff; }
        .tools :focus-visible { outline: 3px solid #1d4ed8; outline-offset: 2px; }
        h1 { margin: 0 0 4px; font-size: 22px; }
        .meta { margin: 0 0 4px; color: #4a4a57; }
        .note { margin: 0 0 14px; color: #92400e; font-weight: 600; }
        .scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th { background: #f0efea; text-align: left; font-weight: 700; }
        th, td { border: 1px solid #cfcfd6; padding: 7px 9px; vertical-align: top; }
        tbody tr:nth-child(even) td { background: #fafaf8; }
        .right { text-align: right; white-space: nowrap; }
        .empty { padding: 20px; text-align: center; color: #4a4a57; }
        .total { margin-top: 12px; text-align: right; font-size: 15px; font-weight: 700; }
        @media print {
            .tools { display: none; }
            .page { width: auto; margin: 0; }
            body { font-size: 11px; }
            .scroll { overflow: visible; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
<main class="page">
    <div class="tools">
        <button type="button" data-print>Print or save as PDF</button>
        <a href="{{ route($isPay ? 'landlord.finance' : 'landlord.transactions', $active) }}">Back to Money</a>
    </div>

    <h1>RSYNC {{ $isPay ? 'tenant payment' : 'transaction' }} report</h1>
    <p class="meta">{{ $landlord->name }} · made {{ $generatedAt->format('M j, Y, g:i A') }} · {{ $rows->count() }} {{ $rows->count() === 1 ? 'record' : 'records' }} · {{ $words !== '' ? $words : 'Everything' }}</p>
    @if ($isPay)<p class="meta">"Confirmed" means you confirmed the payment in RSYNC. RSYNC does not check transfers.</p>@endif
    @if ($cut)
        <p class="note">Only the newest {{ number_format($rows->count()) }} are listed. Narrow the dates to see the rest.</p>
    @endif

    <div class="scroll">
        <table>
            <thead>
                <tr><th scope="col">{{ $isPay ? 'No.' : 'Transaction ID' }}</th>@unless ($isPay)<th scope="col">Type</th>@endunless<th scope="col">Tenant</th><th scope="col">Room</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col" class="right">Amount</th></tr>
            </thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $isPay ? $r->payment_id : $r->transaction_id }}</td>
                    @unless ($isPay)<td>{{ $r->type }}</td>@endunless
                    <td>{{ $r->user?->name ?? 'Former tenant' }}</td>
                    <td>{{ $r->tenancy?->room?->room_name ?? '' }}</td>
                    <td>{{ $r->date?->format('Y-m-d') ?? '' }}</td>
                    <td>{{ $r->status === 'Verified' ? 'Confirmed' : $r->status }}</td>
                    <td class="right">PHP {{ number_format((float) $r->amount, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $isPay ? 6 : 7 }}" class="empty">Nothing matches these filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="total">Total: PHP {{ number_format($total, 2) }}</p>
</main>
</body>
</html>
