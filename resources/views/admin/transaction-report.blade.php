<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Transaction Monitoring Report</title>
    <style>
        @page { margin: 26px 30px; }
        body { color:#17202a; font: 11px DejaVu Sans, sans-serif; }
        h1 { margin:0 0 5px; font-size:20px; }
        .meta { color:#56616b; margin-bottom:18px; }
        table { width:100%; border-collapse:collapse; }
        th { background:#17202a; color:#fff; text-align:left; }
        th,td { border:1px solid #cbd3da; padding:7px 8px; }
        tbody tr:nth-child(even) { background:#f3f5f6; }
        .right { text-align:right; }
        .total { margin-top:14px; text-align:right; font-size:13px; font-weight:bold; }
        .empty { padding:20px; text-align:center; color:#687580; }
    </style>
</head>
<body>
    <h1>RSYNC · Transaction Monitoring</h1>
    <p class="meta">Generated {{ $generatedAt->format('M j, Y g:i A') }} · {{ $transactions->count() }} transaction{{ $transactions->count() === 1 ? '' : 's' }}</p>
    <table>
        <thead><tr><th>Transaction ID</th><th>Type</th><th>Date</th><th class="right">Amount (PHP)</th><th>Status</th><th>User ID</th></tr></thead>
        <tbody>
        @forelse ($transactions as $transaction)
            <tr>
                <td>{{ $transaction->transaction_id }}</td>
                <td>{{ $transaction->type }}</td>
                <td>{{ $transaction->date?->format('Y-m-d') ?? '—' }}</td>
                <td class="right">PHP {{ number_format((float) $transaction->amount, 2) }}</td>
                <td>{{ $transaction->status }}</td>
                <td>{{ $transaction->user_id ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">No transactions recorded.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="total">Total transaction amount: PHP {{ number_format($total, 2) }}</p>
</body>
</html>
