@extends('admin.layout')

@section('title', 'Accounts · RSYNC')

{{--
    Accounts (ported from feature/lease-admin-update, Zhoul09). Suspend an account (logged out at once, cannot log in,
    a landlord's rooms are hidden) or restore it. The reason is only for admins. Every action is in the Activity log.
--}}
@section('page')
<div class="page-head">
    <div>
        <h1>Accounts</h1>
        <p class="adm-sub">Suspend someone who breaks the rules (scams, threats). They are logged out at once and cannot log in until you restore them. A suspended landlord's rooms are hidden. Their contracts and messages are kept.</p>
    </div>
</div>

<section class="adm-card" aria-labelledby="a-h">
    <div class="adm-card-h"><h2 id="a-h">Find an account</h2><small>{{ $accounts->total() }} found</small></div>
    <form class="adm-filter" method="GET" action="{{ route('admin.accounts') }}" role="search" aria-label="Find an account">
        <div class="field"><label for="acc_q">Name or email</label><input id="acc_q" type="search" name="q" value="{{ $q }}" maxlength="100"></div>
        <div class="field"><label for="acc_role">Role</label>
            <select id="acc_role" name="role">
                <option value="">All</option>
                @foreach (['tenant' => 'Tenants', 'landlord' => 'Landlords', 'sublessor' => 'Sublessors'] as $value => $label)
                    <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field"><label for="acc_show">Show</label>
            <select id="acc_show" name="show">
                <option value="">Everyone</option>
                <option value="suspended" @selected($show === 'suspended')>Suspended only ({{ $suspendedCount }})</option>
            </select>
        </div>
        <button class="btn btn-dark" type="submit">Find</button>
        @if ($q !== '' || $role || $show)<a class="btn btn-line" href="{{ route('admin.accounts') }}">Clear</a>@endif
    </form>
    @if ($accounts->isEmpty())
        <p class="adm-empty">No accounts match.</p>
    @else
    <div class="adm-table-wrap">
        <table class="adm-table">
            <caption class="sr">Accounts, suspended first</caption>
            <thead><tr><th scope="col">Person</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
            <tbody>
            @foreach ($accounts as $a)
                <tr>
                    <td data-label="Person">{{ $a->name }}<span class="t-sub">{{ $a->email }}</span></td>
                    <td data-label="Role">{{ ucfirst($a->role) }}</td>
                    <td data-label="Status">
                        @if ($a->account_suspended_at)
                            <span class="lbl bad">Suspended</span>
                            <span class="t-sub">Since {{ $a->account_suspended_at->copy()->setTimezone('Asia/Manila')->format('M j, Y') }}@if ($a->account_suspension_reason) · {{ $a->account_suspension_reason }}@endif</span>
                        @else
                            <span class="lbl ok">Active</span>
                        @endif
                    </td>
                    <td data-label="Action">
                        @if ($a->account_suspended_at)
                            <form method="POST" action="{{ route('admin.accounts.restore', $a->user_id) }}">@csrf<button type="submit" class="btn btn-line">Restore<span class="sr"> {{ $a->email }}</span></button></form>
                        @else
                            <details class="adm-open">
                                <summary>Suspend<span class="sr"> {{ $a->email }}</span></summary>
                                <form method="POST" action="{{ route('admin.accounts.suspend', $a->user_id) }}">
                                    @csrf
                                    <label for="why_{{ $a->user_id }}">Reason (only admins see it)</label>
                                    <input id="why_{{ $a->user_id }}" type="text" name="reason" maxlength="500">
                                    <button type="submit" class="btn btn-dark">Suspend now</button>
                                </form>
                            </details>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $accounts->links('partials.pagination') }}
    @endif
    <a class="adm-more" href="{{ route('admin.activity') }}">See the activity log</a>
</section>
@endsection
