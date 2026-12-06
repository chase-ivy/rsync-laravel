<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Rental Agreement {{ $code }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; line-height: 1.5; }
    h1 { font-size: 18px; margin: 0 0 4px; text-align: center; }
    h2 { font-size: 13px; margin: 16px 0 6px; border-bottom: 1px solid #999; padding-bottom: 2px; }
    .brand { text-align: center; letter-spacing: 3px; font-weight: bold; }
    .meta { text-align: center; color: #444; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; width: 32%; vertical-align: top; padding: 3px 6px 3px 0; color: #333; }
    td { padding: 3px 0; vertical-align: top; }
    ol { margin: 4px 0 0 18px; padding: 0; }
    .sign td { width: 50%; padding-top: 38px; }
    .line { border-top: 1px solid #000; width: 85%; padding-top: 3px; }
    .muted { color: #666; }
</style>
</head>
<body>
@php
    $dash = '—';
    $rent = (float) $terms['monthly_rent'];
@endphp
<div class="brand">RSYNC · BAGUIO CITY</div>
<h1>Boarding House Rental Agreement</h1>
<div class="meta">Contract No. {{ $code }} · Status: {{ $state[0] }} · Printed {{ now('Asia/Manila')->format('F j, Y') }}</div>

<p>This agreement is made between the <strong>Landlord</strong> and the <strong>Tenant</strong> named below for the rental of a room in a boarding house in Baguio City, Philippines.</p>

<h2>Parties</h2>
<table>
    <tr><th>Landlord</th><td>{{ $landlord?->name ?? $dash }} · {{ $landlord?->contact_number ?: $dash }} · {{ $landlord?->email ?? $dash }}</td></tr>
    <tr><th>Tenant</th><td>{{ $tenant?->name ?? $dash }} · {{ $tenant?->contact_number ?: $dash }} · {{ $tenant?->email ?? $dash }}</td></tr>
</table>

<h2>1. The room</h2>
<table>
    <tr><th>Room</th><td>{{ $room?->room_name ?? $dash }}</td></tr>
    <tr><th>Address</th><td>{{ $room?->address ?: $dash }}, Baguio City</td></tr>
    <tr><th>Maximum occupants</th><td>{{ (int) ($room?->max_occupants ?? 1) }}</td></tr>
</table>

<h2>2. Term and rent</h2>
<table>
    <tr><th>Start date</th><td>{{ $contract->start_date?->format('F j, Y') ?? $dash }}</td></tr>
    <tr><th>End date</th><td>{{ $contract->end_date?->format('F j, Y') ?? $dash }}</td></tr>
    <tr><th>Monthly rent</th><td>₱{{ number_format($rent, 2) }} per month</td></tr>
    @if ($terms['deposit'] !== null)<tr><th>Security deposit</th><td>₱{{ number_format((float) $terms['deposit'], 2) }}</td></tr>@endif
    @if ($terms['advance_months'] !== null)<tr><th>Advance payment</th><td>{{ $terms['advance_months'] }} month(s) of rent in advance</td></tr>@endif
    @if (filled($terms['utilities_note']))<tr><th>Utilities</th><td>{{ $terms['utilities_note'] }}</td></tr>@endif
</table>

<h2>3. Repairs and damages</h2>
<p>{{ \App\Support\ContractDefaults::repairsSentence($terms['repairs_policy']) }}</p>

<h2>4. Terms and conditions</h2>
@if ($terms['terms'])<ol>@foreach ($terms['terms'] as $line)<li>{{ $line }}</li>@endforeach</ol>@else<p class="muted">No additional terms.</p>@endif

<h2>5. House rules</h2>
@if ($terms['house_rules'])<ol>@foreach ($terms['house_rules'] as $line)<li>{{ $line }}</li>@endforeach</ol>@else<p class="muted">No house rules listed.</p>@endif

<p style="margin-top:14px">By signing below, both parties confirm that they have read, understood and agreed to this agreement.</p>
<table class="sign">
    <tr>
        <td><div class="line">{{ $landlord?->name ?? 'Landlord' }}<br><span class="muted">Landlord · Signature over printed name</span></div></td>
        <td><div class="line">{{ $tenant?->name ?? 'Tenant' }}<br><span class="muted">Tenant · Signature over printed name</span></div></td>
    </tr>
</table>
@if ($contract->isAccepted())
<p style="margin-top:14px">Accepted online by <strong>{{ $tenant?->name ?? 'the tenant' }}</strong> on {{ $contract->acceptedAtText() }}.</p>
@endif
</body>
</html>
