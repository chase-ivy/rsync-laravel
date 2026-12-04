@extends('layouts.public', ['css' => 'resources/css/admin.css'])

@section('title', 'Platform Admin · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500'])
@endsection

@section('content')
@include('partials.admin-nav')
<div class="wrap">
    <div class="top-bar">
        <div><h1>Platform administration</h1><p class="card-sub">System health, landlord verification, account safety and reported content.</p></div>
        <a href="{{ route('logout') }}" class="btn btn-dark">Sign out</a>
    </div>

    @if ($msg)<div class="toast {{ $isErr ? 'err' : '' }}" role="status">{{ $msg }}</div>@endif

    <section class="card" aria-labelledby="health-title">
        <div class="card-header"><div><h2 id="health-title">System status</h2><span class="card-sub">Configuration checks only; email delivery and external services are not actively tested here.</span></div></div>
        <div class="financial-grid">
            @foreach ($health as $item)
                <article class="total-card">
                    <h3>{{ $item['name'] }}</h3>
                    <p class="badge badge-{{ $item['state'] === 'ok' ? 'verified' : ($item['state'] === 'warning' ? 'pending' : 'rejected') }}">{{ ucfirst($item['state']) }}</p>
                    <p>{{ $item['detail'] }}</p>
                </article>
            @endforeach
        </div>
    </section>

    <section class="card" id="landlord-review">
        <div class="card-header"><div><h2>Landlord verification</h2><span class="card-sub">Only email-verified landlords and sublessors with a business permit are listed. Tenants verify their email using the link sent to them.</span></div><span class="badge badge-pending">{{ $pendingUsers->total() }} pending</span></div>
        <form class="admin-filter" method="GET" action="{{ route('admin.dashboard') }}#landlord-review">
            <div class="field"><label for="user_q">Search landlord accounts</label><input id="user_q" type="search" name="user_q" value="{{ $userSearch }}" placeholder="Name or email"></div>
            <button class="btn btn-dark" type="submit">Search</button>
            @if ($userSearch)<a class="btn btn-ghost" href="{{ route('admin.dashboard') }}#landlord-review">Clear</a>@endif
        </form>
        <div class="tbl-wrap"><table>
            <thead><tr><th>Landlord</th><th>Email</th><th>Documents</th><th>Submitted</th><th>Review</th></tr></thead>
            <tbody>
            @forelse ($pendingUsers as $owner)
                <tr>
                    <td>{{ $owner->name }}<br><small>{{ ucfirst($owner->role) }}</small></td>
                    <td>{{ $owner->email }}<br><small>Email verified</small></td>
                    <td><ul class="doc-links">
                        @foreach (\App\Models\User::OWNER_DOCUMENTS as $key => $doc)
                            @if ($owner->{$key})<li><a href="{{ $key === 'business_permit' ? route('account.permit.show', $owner->user_id) : route('account.documents.show', [$owner->user_id, $key]) }}" target="_blank" rel="noopener">View {{ $doc['label'] }}</a></li>@endif
                        @endforeach
                    </ul>
                    @if ($owner->missingRequiredDocuments())<small>Missing required: {{ implode(', ', $owner->missingRequiredDocuments()) }}</small>@else<small>Required documents uploaded</small>@endif
                    </td>
                    <td>{{ $owner->business_permit_uploaded_at?->format('M j, Y') ?? $owner->created_at?->format('M j, Y') }}</td>
                    <td><div class="action-buttons">
                        <form method="POST" action="{{ route('admin.users.approve', $owner->user_id) }}">@csrf<button class="btn approve" type="submit">Approve</button></form>
                        <form method="POST" action="{{ route('admin.users.reject', $owner->user_id) }}">@csrf<button class="btn delete" type="submit">Reject</button></form>
                    </div></td>
                </tr>
            @empty<tr><td colspan="5" class="muted">No landlord verifications are waiting.</td></tr>@endforelse
            </tbody>
        </table></div>
        {{ $pendingUsers->links('partials.pagination') }}
    </section>

    <section class="card" id="accounts">
        <div class="card-header"><div><h2>Account controls</h2><span class="card-sub">Suspend or restore access for non-admin accounts. Actions are recorded in the audit log. Tenants verify their email themselves using the link we send; they are not manually approved here.</span></div></div>
        <form class="admin-filter" method="GET" action="{{ route('admin.dashboard') }}#accounts">
            <div class="field"><label for="account_q">Find an account</label><input id="account_q" type="search" name="account_q" value="{{ $accountSearch }}" placeholder="Name or email"></div>
            <button class="btn btn-dark" type="submit">Search</button>
            @if ($accountSearch)<a class="btn btn-ghost" href="{{ route('admin.dashboard') }}#accounts">Clear</a>@endif
        </form>
        <div class="tbl-wrap"><table>
            <thead><tr><th>Account</th><th>Role</th><th>Email link</th><th>Access</th><th>Action</th></tr></thead>
            <tbody>
            @forelse ($accounts as $account)
                <tr>
                    <td>{{ $account->name }}<br><small>{{ $account->email }}</small></td>
                    <td>{{ ucfirst($account->role) }}</td>
                    <td>{{ $account->hasVerifiedEmail() ? 'Verified' : 'Email link pending' }}</td>
                    <td>@if ($account->account_suspended_at)<span class="badge badge-rejected">Suspended</span><br><small>{{ $account->account_suspension_reason ?: 'No reason recorded' }}</small>@else<span class="badge badge-verified">Active</span>@endif</td>
                    <td>
                        @if ($account->account_suspended_at)
                            <form method="POST" action="{{ route('admin.users.resume', $account->user_id) }}">@csrf<button class="btn approve" type="submit">Restore access</button></form>
                        @else
                            <form method="POST" action="{{ route('admin.users.suspend', $account->user_id) }}">@csrf
                                <label class="sr-only" for="reason-{{ $account->user_id }}">Reason for suspending {{ $account->name }}</label>
                                <input id="reason-{{ $account->user_id }}" name="reason" maxlength="500" placeholder="Reason (optional)">
                                <button class="btn delete" type="submit">Suspend</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty<tr><td colspan="5" class="muted">No matching accounts.</td></tr>@endforelse
            </tbody>
        </table></div>
        {{ $accounts->links('partials.pagination') }}
    </section>

    <section class="card" id="moderation">
        <div class="card-header"><div><h2>Reported content</h2><span class="card-sub">Review user-reported messages; dismissing a report keeps the original conversation message.</span></div><a class="btn btn-ghost" href="{{ route('admin.messages') }}">Open moderation queue · {{ $moderationCount }}</a></div>
    </section>

    <section class="card" id="audit-log">
        <div class="card-header"><div><h2>Recent admin activity</h2><span class="card-sub">Latest 12 account and moderation actions.</span></div></div>
        <div class="tbl-wrap"><table><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th></tr></thead><tbody>
            @forelse ($auditLogs as $log)
                <tr><td>{{ $log->created_at?->format('M j, Y g:i A') }}</td><td>{{ $log->admin?->name ?? 'Former admin' }}</td><td>{{ str($log->action)->replace('.', ' ')->title() }}</td><td>{{ $log->summary }}</td></tr>
            @empty<tr><td colspan="4" class="muted">No admin actions recorded yet.</td></tr>@endforelse
        </tbody></table></div>
    </section>
</div>
@endsection
