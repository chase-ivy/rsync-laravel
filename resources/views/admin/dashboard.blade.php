@extends('layouts.public', ['css' => 'resources/css/admin.css', 'js' => 'resources/js/admin-dashboard.js'])

@section('title', 'Admin Dashboard · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500'])
@endsection

@section('content')
@include('partials.admin-nav')

<div class="wrap">
    <div class="top-bar">
        <h1>Admin Dashboard</h1>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <a href="{{ route('logout') }}" class="btn btn-dark">Sign out</a>
        </div>
    </div>

    @if ($msg)<div class="toast {{ $isErr ? 'err' : '' }}">{{ $msg }}</div>@endif

    <!-- REGISTERED USERS -->
    <div class="card" aria-labelledby="counts-title">
        <div class="card-header"><h2 id="counts-title">Registered users</h2></div>
        <div class="financial-grid">
            <div class="total-card"><h3>Total users</h3><p>{{ $counts['total'] }}</p></div>
            <div class="total-card"><h3>Tenants</h3><p>{{ $counts['tenants'] }}</p></div>
            <div class="total-card"><h3>Landlords &amp; sublessors</h3><p>{{ $counts['landlords'] }}</p></div>
            <div class="total-card"><h3>Suspended</h3><p>{{ $counts['suspended'] }}</p></div>
        </div>
    </div>

    <!-- FINANCIAL SUMMARY -->
    <div class="card">
        <div class="card-header">
            <h2>Financial Summary</h2>
        </div>
        <div class="financial-grid">
            <div class="total-card">
                <h3>Total Payments</h3>
                <p>₱{{ number_format($totalPayments) }}</p>
            </div>
            <div class="total-card">
                <h3>Monthly Earnings</h3>
                <p class="green">₱{{ number_format($monthlyEarnings) }}</p>
            </div>
        </div>
        <div class="chart-box">
            <h3>Monthly Earnings Breakdown</h3>
            @if ($monthly->isEmpty())
                <p class="muted">No verified payments this year yet.</p>
            @else
                <div class="chart-holder">
                    <canvas id="monthlyEarningsChart" width="80" height="40" data-chart='@json($monthly)'></canvas>
                </div>
            @endif
        </div>
    </div>

    <!-- ACCOUNTS: suspend / restore -->
    <div class="card" id="accounts">
        <div class="card-header"><h2>Accounts</h2></div>
        <div class="tbl-wrap">
            <table>
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                @forelse ($accounts as $a)
                    <tr>
                        <td>{{ $a->name }}</td>
                        <td>{{ $a->email }}</td>
                        <td>{{ ucfirst($a->role) }}</td>
                        <td>@if ($a->account_suspended_at)<span class="badge badge-pending">Suspended</span>@if ($a->account_suspension_reason)<br><small>{{ $a->account_suspension_reason }}</small>@endif @else<span class="badge badge-verified">Active</span>@endif</td>
                        <td>
                            @if ($a->account_suspended_at)
                                <form method="POST" action="{{ route('admin.users.resume', $a->user_id) }}" data-confirm="Give {{ $a->name }} access again?">
                                    @csrf
                                    <button type="submit" class="btn approve">Restore</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.users.suspend', $a->user_id) }}" data-confirm="Suspend {{ $a->name }}? They will be logged out and cannot log in until you restore them.">
                                    @csrf
                                    <input type="text" name="reason" maxlength="200" placeholder="Reason (optional)" aria-label="Reason for suspending {{ $a->name }}" style="max-width:150px">
                                    <button type="submit" class="btn delete">Suspend</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No accounts yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $accounts->links('partials.pagination') }}
    </div>

    <!-- VERIFY USERS -->
    <div class="card" id="users">
        <div class="card-header">
            <h2>Verify Users</h2>
        </div>
        <div class="tbl-wrap">
            <table>
                <thead>
                    <tr><th>Name</th><th>Email</th><th>Role</th><th>Documents</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                @forelse ($pendingUsers as $u)
                    <tr>
                        <td>{{ $u->name }}</td>
                        <td>{{ $u->email }}</td>
                        <td>{{ ucfirst($u->role) }}</td>
                        <td>
                            @if ($u->isOwner())
                                {{-- One link per uploaded verification document, then the required ones still missing. --}}
                                <ul class="doc-links">
                                    @foreach (\App\Models\User::OWNER_DOCUMENTS as $key => $doc)
                                        @if ($u->{$key})
                                            <li><a href="{{ $key === 'business_permit' ? route('account.permit.show', $u->user_id) : route('account.documents.show', [$u->user_id, $key]) }}" target="_blank" rel="noopener">View {{ $doc['label'] }}</a></li>
                                        @endif
                                    @endforeach
                                </ul>
                                @php $missing = $u->missingRequiredDocuments(); @endphp
                                @if ($missing)
                                    <div class="doc-missing">Missing: {{ implode(', ', $missing) }}</div>
                                @else
                                    <div class="doc-complete">All required documents uploaded</div>
                                @endif
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td><span class="badge badge-pending">Pending</span></td>
                        <td>
                            <div class="action-buttons">
                                <form method="POST" action="{{ route('admin.users.approve', $u->user_id) }}" data-confirm="Approve {{ $u->name }} as a verified {{ $u->role }}?">
                                    @csrf
                                    <button type="submit" class="btn approve">Approve</button>
                                </form>
                                <form method="POST" action="{{ route('admin.users.reject', $u->user_id) }}" data-confirm="Reject {{ $u->name }}'s verification? The account is kept, but not verified.">
                                    @csrf
                                    <button type="submit" class="btn delete">Reject</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">No users waiting for verification.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $pendingUsers->links('partials.pagination') }}
    </div>

    <!-- VERIFY PAYMENTS -->
    <div class="card" id="payments">
        <div class="card-header">
            <h2>Verify Payments</h2>
        </div>
        <div class="tbl-wrap">
            <table>
                <thead>
                    <tr><th>Tenant</th><th>Date</th><th>Amount</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                @forelse ($payments as $p)
                    <tr>
                        <td>{{ $p->user?->name ?? 'Deleted user' }}</td>
                        <td>{{ $p->date?->format('M d, Y') }}</td>
                        <td>₱{{ number_format((float) $p->amount, 2) }}</td>
                        <td><span class="badge {{ $p->status === 'Verified' ? 'badge-verified' : 'badge-pending' }}">{{ $p->status }}</span></td>
                        <td>
                            @if ($p->status === 'Pending')
                                <div class="action-buttons">
                                <form method="POST" action="{{ route('admin.payments.verify', $p->payment_id) }}" data-confirm="Verify this payment of ₱{{ number_format((float) $p->amount, 2) }} from {{ $p->user?->name ?? 'the tenant' }}? It will count in the totals.">
                                    @csrf
                                    <button type="submit" class="btn approve">Verify</button>
                                </form>
                                <form method="POST" action="{{ route('admin.payments.reject', $p->payment_id) }}" data-confirm="Reject this payment? The tenant will see it was not accepted and can send it again.">
                                    @csrf
                                    <input type="text" name="reason" maxlength="200" placeholder="Reason (optional)" aria-label="Reason for rejecting this payment" style="max-width:150px">
                                    <button type="submit" class="btn delete">Reject</button>
                                </form>
                                </div>
                            @else
                                <span>Completed</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No payments yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TRANSACTIONS -->
    <div class="card" id="transactions">
        <div class="card-header">
            <h2>Transaction Monitoring</h2>
        </div>
        <div class="tbl-wrap">
            <table>
                <thead>
                    <tr><th>ID</th><th>Type</th><th>Date</th><th>Amount</th><th>Status</th></tr>
                </thead>
                <tbody>
                @forelse ($transactions as $t)
                    <tr>
                        <td>{{ $t->transaction_id }}</td>
                        <td>{{ $t->type }}</td>
                        <td>{{ $t->date?->format('Y-m-d') }}</td>
                        <td>₱{{ number_format((float) $t->amount) }}</td>
                        <td><span class="badge {{ strtolower($t->status) === 'completed' ? 'badge-verified' : 'badge-pending' }}">{{ $t->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No transactions yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
