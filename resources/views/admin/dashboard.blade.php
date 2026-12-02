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

    <!-- VERIFY USERS -->
    <div class="card" id="users">
        <div class="card-header">
            <h2>Verify Users</h2>
            <span class="card-sub">Search by name or email, or narrow by role.</span>
        </div>
        <form class="admin-filter" method="GET" action="{{ route('admin.dashboard') }}#users">
            <div class="field">
                <label for="user_q">Search users</label>
                <input id="user_q" type="search" name="user_q" value="{{ $userSearch }}" placeholder="Name or email">
            </div>
            <div class="field">
                <label for="user_role">Role</label>
                <select id="user_role" name="user_role">
                    <option value="">All roles</option>
                    <option value="tenant" @selected($userRole === 'tenant')>Tenant</option>
                    <option value="landlord" @selected($userRole === 'landlord')>Landlord</option>
                    <option value="sublessor" @selected($userRole === 'sublessor')>Sublessor</option>
                </select>
            </div>
            <input type="hidden" name="payment_q" value="{{ $paymentSearch }}">
            <input type="hidden" name="payment_status" value="{{ $paymentStatus }}">
            @foreach ($transactionFilters as $filterName => $filterValue)
                <input type="hidden" name="{{ $filterName }}" value="{{ $filterValue }}">
            @endforeach
            <button class="btn btn-dark" type="submit">Apply filters</button>
            @if ($userSearch || $userRole)<a class="btn btn-ghost" href="{{ route('admin.dashboard') }}#users">Clear</a>@endif
        </form>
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
                                <form method="POST" action="{{ route('admin.users.approve', $u->user_id) }}">
                                    @csrf
                                    <button type="submit" class="btn approve">Approve</button>
                                </form>
                                <form method="POST" action="{{ route('admin.users.reject', $u->user_id) }}">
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
            <div>
                <h2>Verify Payments</h2>
                <span class="card-sub">{{ $payments->total() }} matching payment{{ $payments->total() === 1 ? '' : 's' }}</span>
            </div>
        </div>
        <form class="admin-filter" method="GET" action="{{ route('admin.dashboard') }}#payments">
            <div class="field">
                <label for="payment_q">Search tenant</label>
                <input id="payment_q" type="search" name="payment_q" value="{{ $paymentSearch }}" placeholder="Name or email">
            </div>
            <div class="field">
                <label for="payment_status">Status</label>
                <select id="payment_status" name="payment_status">
                    <option value="">All statuses</option>
                    <option value="Pending" @selected($paymentStatus === 'Pending')>Pending</option>
                    <option value="Verified" @selected($paymentStatus === 'Verified')>Verified</option>
                </select>
            </div>
            <input type="hidden" name="user_q" value="{{ $userSearch }}">
            <input type="hidden" name="user_role" value="{{ $userRole }}">
            @foreach ($transactionFilters as $filterName => $filterValue)
                <input type="hidden" name="{{ $filterName }}" value="{{ $filterValue }}">
            @endforeach
            <button class="btn btn-dark" type="submit">Apply filters</button>
            @if ($paymentSearch || $paymentStatus)
                <a class="btn btn-ghost" href="{{ route('admin.dashboard', request()->except(['payment_q', 'payment_status', 'payments_page', 'users_page', 'transactions_page'])) }}#payments">Clear</a>
            @endif
        </form>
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
                                <form method="POST" action="{{ route('admin.payments.verify', $p->payment_id) }}">
                                    @csrf
                                    <button type="submit" class="btn approve">Verify</button>
                                </form>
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
        {{ $payments->links('partials.pagination') }}
    </div>

    <!-- TRANSACTIONS -->
    <div class="card" id="transactions">
        <div class="card-header">
            <div>
                <h2>Transaction Monitoring</h2>
                <span class="card-sub">{{ $transactions->total() }} matching transaction{{ $transactions->total() === 1 ? '' : 's' }} in full history</span>
            </div>
            <div class="export-actions">
                <a class="btn btn-ghost" href="{{ route('admin.transactions.print', $transactionFilters) }}" target="_blank" rel="noopener">Print filtered report</a>
                <a class="btn btn-ghost" href="{{ route('admin.transactions.export.pdf', $transactionFilters) }}">Download PDF</a>
                <a class="btn btn-dark" href="{{ route('admin.transactions.export.csv', $transactionFilters) }}">Download CSV</a>
            </div>
        </div>
        <form class="admin-filter" method="GET" action="{{ route('admin.dashboard') }}#transactions">
            <div class="field">
                <label for="transaction_q">Search transactions</label>
                <input id="transaction_q" type="search" name="transaction_q" value="{{ $transactionFilters['transaction_q'] }}" placeholder="ID or type">
            </div>
            <div class="field">
                <label for="transaction_status">Status</label>
                <select id="transaction_status" name="transaction_status">
                    <option value="">All statuses</option>
                    <option value="Pending" @selected($transactionFilters['transaction_status'] === 'Pending')>Pending</option>
                    <option value="Completed" @selected($transactionFilters['transaction_status'] === 'Completed')>Completed</option>
                </select>
            </div>
            <div class="field">
                <label for="transaction_from">From date</label>
                <input id="transaction_from" type="date" name="transaction_from" value="{{ $transactionFilters['transaction_from'] }}">
            </div>
            <div class="field">
                <label for="transaction_to">To date</label>
                <input id="transaction_to" type="date" name="transaction_to" value="{{ $transactionFilters['transaction_to'] }}">
            </div>
            <input type="hidden" name="user_q" value="{{ $userSearch }}">
            <input type="hidden" name="user_role" value="{{ $userRole }}">
            <input type="hidden" name="payment_q" value="{{ $paymentSearch }}">
            <input type="hidden" name="payment_status" value="{{ $paymentStatus }}">
            <button class="btn btn-dark" type="submit">Apply filters</button>
            @if ($transactionFilters['transaction_q'] || $transactionFilters['transaction_status'] || $transactionFilters['transaction_from'] || $transactionFilters['transaction_to'])
                <a class="btn btn-ghost" href="{{ route('admin.dashboard', request()->except(['transaction_q', 'transaction_status', 'transaction_from', 'transaction_to', 'transactions_page', 'users_page', 'payments_page'])) }}#transactions">Clear</a>
            @endif
        </form>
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
        {{ $transactions->links('partials.pagination') }}
    </div>
</div>
@endsection
