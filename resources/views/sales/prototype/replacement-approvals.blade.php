@extends('layouts.app')

@section('title', 'Replacement Approvals')

@push('styles')
<style>
    .ra-wrap { padding: 18px 22px 40px; }
    .ra-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 6px; }
    .ra-head h1 { font-size: 1.35rem; font-weight: 700; margin: 0; color: #0f172a; }
    .ra-sub { color: #64748b; font-size: .85rem; margin: 2px 0 16px; }

    .ra-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
    .ra-tab { background: #fff; border: 1px solid #e2e8f0; border-radius: 9px; padding: 8px 14px; font-size: .82rem; font-weight: 600; color: #475569; text-decoration: none; display: flex; align-items: center; gap: 7px; }
    .ra-tab:hover { background: #f8fafc; color: #0f172a; }
    .ra-tab.on { background: #4f46e5; border-color: #4f46e5; color: #fff; }
    .ra-tab .ct { font-size: .72rem; background: rgba(0,0,0,.08); border-radius: 999px; padding: 1px 8px; font-weight: 700; }
    .ra-tab.on .ct { background: rgba(255,255,255,.24); }

    .ra-search { display: flex; gap: 8px; margin-bottom: 16px; }
    .ra-search input { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: .85rem; min-width: 280px; }
    .ra-search button { background: #0f172a; color: #fff; border: none; border-radius: 8px; padding: 8px 16px; font-size: .82rem; font-weight: 600; cursor: pointer; }

    .ra-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 3px rgba(15,23,42,.05); }
    table.ra-tbl { width: 100%; border-collapse: collapse; font-size: .84rem; }
    table.ra-tbl th { background: #f8fafc; color: #475569; text-align: left; padding: 9px 12px; font-weight: 700; font-size: .7rem; text-transform: uppercase; letter-spacing: .03em; border-bottom: 1px solid #e2e8f0; white-space: nowrap; }
    table.ra-tbl td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; color: #1e293b; vertical-align: top; }
    table.ra-tbl tbody tr:hover td { background: #f8fafc; }
    table.ra-tbl a.sale-num { color: #4f46e5; font-weight: 600; text-decoration: none; }
    table.ra-tbl a.sale-num:hover { text-decoration: underline; }
    .ra-cust { font-weight: 600; color: #0f172a; }
    .ra-muted { color: #94a3b8; font-size: .78rem; }
    .ra-ref { font-size: .76rem; color: #64748b; }

    .ra-badge { display: inline-block; font-size: .7rem; font-weight: 700; padding: 3px 9px; border-radius: 999px; letter-spacing: .03em; }
    .ra-pending  { background: #fef3c7; color: #92400e; }
    .ra-approved { background: #dcfce7; color: #166534; }
    .ra-rejected { background: #fee2e2; color: #991b1b; }

    .ra-age { font-size: .74rem; font-weight: 700; }
    .ra-age.warn { color: #dc2626; }
    .ra-age.ok { color: #16a34a; }
    .ra-empty { padding: 40px; text-align: center; color: #94a3b8; }
</style>
@endpush

@section('content')
<div class="ra-wrap">
    <div class="ra-head">
        <h1><i class="fas fa-recycle me-2" style="color:#4f46e5;"></i>Replacement Approvals</h1>
    </div>
    <div class="ra-sub">
        Listahan ng lahat ng replacement request. Makikita kung <b>sino ang nag-submit</b>, kailan, at ang status.
        Read-only ito — ang Approve / Reject ay nasa sale page (buksan ang Sales#).
    </div>

    <div class="ra-tabs">
        <a class="ra-tab {{ $filter === 'pending' ? 'on' : '' }}" href="{{ route('sales.prototype.replacement-approvals') }}?filter=pending">
            <i class="fas fa-hourglass-half"></i> Pending <span class="ct">{{ $counts['pending'] }}</span>
        </a>
        <a class="ra-tab {{ $filter === 'approved' ? 'on' : '' }}" href="{{ route('sales.prototype.replacement-approvals') }}?filter=approved">
            <i class="fas fa-check-circle"></i> Approved <span class="ct">{{ $counts['approved'] }}</span>
        </a>
        <a class="ra-tab {{ $filter === 'rejected' ? 'on' : '' }}" href="{{ route('sales.prototype.replacement-approvals') }}?filter=rejected">
            <i class="fas fa-times-circle"></i> Rejected <span class="ct">{{ $counts['rejected'] }}</span>
        </a>
        <a class="ra-tab {{ $filter === 'all' ? 'on' : '' }}" href="{{ route('sales.prototype.replacement-approvals') }}?filter=all">
            <i class="fas fa-list"></i> Lahat <span class="ct">{{ $counts['all'] }}</span>
        </a>
    </div>

    <form class="ra-search" method="GET" action="{{ route('sales.prototype.replacement-approvals') }}">
        <input type="hidden" name="filter" value="{{ $filter }}">
        <input type="text" name="q" value="{{ $q }}" placeholder="Hanapin: Sales# / Customer / Damage Report / Ref Sale#">
        <button type="submit"><i class="fas fa-search me-1"></i> Hanapin</button>
        @if($q !== '')
            <a class="ra-tab" href="{{ route('sales.prototype.replacement-approvals') }}?filter={{ $filter }}">Clear</a>
        @endif
    </form>

    <div class="ra-card">
        @if(empty($rows))
            <div class="ra-empty"><i class="fas fa-inbox fa-2x mb-2 d-block"></i>Walang replacement request sa filter na ito.</div>
        @else
        <table class="ra-tbl">
            <thead>
                <tr>
                    <th>Status</th>
                    <th>SALES#</th>
                    <th>Customer</th>
                    <th>Shop</th>
                    <th>Stage</th>
                    <th>Nag-submit</th>
                    <th>Kailan</th>
                    <th>Ref Sale#</th>
                    <th>Damage Report</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $r)
                <tr>
                    <td>
                        <span class="ra-badge ra-{{ $r['status'] }}">{{ strtoupper($r['status']) }}</span>
                        @if($r['status'] === 'pending' && $r['pending_days'] !== null)
                            <div class="ra-age {{ $r['pending_days'] >= 7 ? 'warn' : 'ok' }}">{{ $r['pending_days'] }} araw</div>
                        @endif
                    </td>
                    <td>
                        <a class="sale-num" href="{{ route('sales.prototype.show', $r['id']) }}" target="_blank">{{ $r['number'] }}</a>
                    </td>
                    <td>
                        <div class="ra-cust">{{ $r['customer'] }}</div>
                        @if($r['project'])<div class="ra-muted">{{ \Illuminate\Support\Str::limit($r['project'], 46) }}</div>@endif
                        <div class="ra-muted">Agent: {{ $r['agent'] }}</div>
                    </td>
                    <td>{{ $r['shop'] }}</td>
                    <td>{{ $r['stage'] }}</td>
                    <td>
                        <div style="font-weight:600;">{{ $r['req_by'] }}</div>
                    </td>
                    <td>
                        <div>{{ $r['req_at'] ? \Carbon\Carbon::parse($r['req_at'])->format('M d, Y') : '—' }}</div>
                        <div class="ra-muted">{{ $r['req_at'] ? \Carbon\Carbon::parse($r['req_at'])->format('g:i A') : '' }}</div>
                        @if($r['status'] === 'approved' && $r['ok_by'])
                            <div class="ra-muted mt-1">OK ni: {{ $r['ok_by'] }}</div>
                        @endif
                        @if($r['status'] === 'rejected')
                            <div class="ra-muted mt-1">Rej: {{ $r['rej_reason'] ? \Illuminate\Support\Str::limit($r['rej_reason'], 40) : '—' }}</div>
                        @endif
                    </td>
                    <td class="ra-ref">{{ $r['ref_sale'] ?: '—' }}</td>
                    <td class="ra-ref">{{ $r['ref_dmg'] ?: '—' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
@endsection
