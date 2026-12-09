@extends('layouts.app')

@section('page-title', 'My Sales — Sales Team')

@push('styles')
<style>
.agent-dashboard { padding: 2rem; max-width: 1200px; margin: 0 auto; }

/* Filter bar */
.filter-bar { background: white; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.25rem; margin-bottom: 1.5rem; }
.filter-bar form { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 0.85rem; align-items: end; }
.filter-group { display: flex; flex-direction: column; gap: 0.25rem; }
.filter-group label { font-size: 0.75rem; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em; }
.filter-group input,
.filter-group select { padding: 0.45rem 0.7rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.85rem; color: #1e293b; background: white; width: 100%; min-width: 0; }
.filter-group input:focus,
.filter-group select:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 2px rgba(59,130,246,0.15); }
.filter-group.search-field { grid-column: span 2; }
.filter-actions { display: flex; gap: 0.5rem; align-items: center; padding-bottom: 1px; justify-content: flex-end; grid-column: 1 / -1; }
.filter-actions .action-btn { padding: 0.45rem 1rem; }
.stage-count-row { display: flex; flex-wrap: wrap; gap: 0.4rem; align-items: center; margin-top: 1rem; padding-top: 0.9rem; border-top: 1px dashed #e2e8f0; }
.stage-count-title { font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em; margin-right: 0.15rem; }
.stage-chip { display: inline-flex; align-items: center; padding: 0.3rem 0.7rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600; border: 1.5px solid; background: white; text-decoration: none; transition: all 0.15s; }
.stage-chip:hover { transform: translateY(-1px); box-shadow: 0 2px 6px rgba(0,0,0,0.12); }
.active-filter-count { display: inline-flex; align-items: center; gap: 0.3rem; background: #eef2ff; color: #4f46e5; padding: 0.25rem 0.65rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600; }

/* Pipeline Legend */
.pipeline-legend { background: white; border: 1px solid #e2e8f0; border-radius: 12px; padding: 0.85rem 1.5rem; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 1.25rem; flex-wrap: wrap; }
.legend-title { font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em; white-space: nowrap; }
.legend-steps { display: flex; align-items: center; gap: 0; flex-wrap: wrap; }
.legend-item { display: flex; align-items: center; gap: 0.35rem; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.75rem; font-weight: 500; color: #475569; }
.legend-dot { width: 12px; height: 12px; border-radius: 50%; flex-shrink: 0; border: 1.5px solid #d1d5db; background: white; }
.legend-dot.completed { background: #22c55e; border-color: #22c55e; }
.legend-dot.active { background: #3b82f6; border-color: #3b82f6; }
.legend-dot.completed-active { background: #22c55e; border-color: #22c55e; box-shadow: 0 0 0 2px rgba(34,197,94,0.2); }
.legend-sep { width: 12px; height: 1.5px; background: #d1d5db; flex-shrink: 0; }

/* Header */
.page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem; }
.page-header h1 { font-size: 1.5rem; font-weight: 700; color: #1e293b; margin: 0; display: flex; align-items: center; gap: 0.5rem; }
.page-header h1 i { color: #3b82f6; }
.page-subtitle { color: #64748b; font-size: 0.875rem; margin: 0.25rem 0 0 0; }
.header-actions { display: flex; gap: 0.75rem; }

/* Stats row */
.stats-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1rem; margin-bottom: 2rem; }
.stat-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; padding: 1.25rem; text-align: center; min-width: 0; }
.stat-card .stat-value { font-size: 1.2rem; font-weight: 700; color: #1e293b; line-height: 1.3; white-space: nowrap; }
.stat-card .stat-label { font-size: 0.8rem; color: #64748b; margin-top: 0.25rem; }
.stat-card.total .stat-value { color: #3b82f6; }
.stat-card.pending .stat-value { color: #f59e0b; }
.stat-card.production .stat-value { color: #8b5cf6; }
.stat-card.completed .stat-value { color: #22c55e; }
.stat-card.deposit .stat-value { color: #10b981; }

/* Sale Card */
.sale-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 1.25rem; overflow: hidden; transition: box-shadow 0.2s; }
.sale-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
@keyframes pulse-warn {
    0%, 100% { box-shadow: 0 0 0 0 rgba(59,130,246,0.45); }
    50% { box-shadow: 0 0 0 6px rgba(59,130,246,0); }
}

.sale-card-header { display: flex; justify-content: space-between; align-items: center; padding: 1rem 1.5rem; border-bottom: 1px solid #f1f5f9; flex-wrap: wrap; gap: 0.5rem; }
.sale-main-info { display: flex; align-items: center; gap: 0.85rem; min-width: 0; }
.sale-mockup-thumb { position: relative; width: 64px; height: 56px; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; cursor: pointer; flex-shrink: 0; background: #f8fafc; }
.sale-mockup-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform 0.2s; }
.sale-mockup-thumb:hover img { transform: scale(1.08); }
.sale-mockup-zoom { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; background: rgba(15,23,42,0.45); color: #fff; font-size: 0.85rem; opacity: 0; transition: opacity 0.2s; }
.sale-mockup-thumb:hover .sale-mockup-zoom { opacity: 1; }
.sale-number { font-weight: 700; color: #3b82f6; font-size: 0.9rem; }
.sale-title { font-weight: 700; color: #1e293b; font-size: 0.95rem; line-height: 1.3; }
.sale-customer { font-weight: 600; color: #1e293b; }
.sale-date { color: #94a3b8; font-size: 0.8rem; }
.sale-id-badge { background: #eef2ff; color: #4f46e5; padding: 0.25rem 0.5rem; border-radius: 4px; font-size: 0.75rem; font-weight: 600; }

.sale-card-body { padding: 1rem 1.5rem; }

/* Pipeline progress */
.pipeline { display: flex; align-items: center; gap: 0; margin: 0.75rem 0; }
.pipeline-step { display: flex; align-items: center; }
.pipeline-dot { width: 20px; height: 20px; border-radius: 50%; border: 2px solid #d1d5db; background: #fff; flex-shrink: 0; position: relative; transition: all 0.2s; }
.pipeline-dot.completed { background: #22c55e; border-color: #22c55e; }
.pipeline-dot.active { background: #3b82f6; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.2); }
.pipeline-dot.completed.active { background: #22c55e; border-color: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,0.2); }
.pipeline-line { width: 28px; height: 2px; background: #d1d5db; flex-shrink: 0; }
.pipeline-line.completed { background: #22c55e; }

/* Production check mini-counts (GA/QA1/QA2) sa ilalim ng status progress meter */
.prod-check-mini { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-top: 0.35rem; font-size: 0.7rem; }
.prod-check-mini span { padding: 0.1rem 0.45rem; border-radius: 6px; background: #f1f5f9; color: #475569; font-weight: 600; white-space: nowrap; }
.prod-check-mini .pc-ga  { background: #e2e8f0; color: #334155; }
.prod-check-mini .pc-qa1 { background: #cff4fc; color: #055160; }
.prod-check-mini .pc-qa2 { background: #d1e7dd; color: #0a3622; }

.pipeline-labels { display: flex; gap: 0; margin-top: 0.25rem; }
.pipeline-label { font-size: 0.65rem; color: #94a3b8; text-align: center; width: 48px; }
.pipeline-label.done { color: #22c55e; font-weight: 600; }
.pipeline-label.now { color: #3b82f6; font-weight: 700; }

/* Details row */
.sale-details { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 0.75rem; margin-top: 1rem; }
.detail-item {}
.detail-label { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.04em; color: #94a3b8; margin-bottom: 0.15rem; }
.detail-value { font-size: 0.875rem; font-weight: 600; color: #1e293b; }
.detail-value.text-success { color: #22c55e; }
.detail-value.text-warning { color: #f59e0b; }
.detail-value.text-danger { color: #ef4444; }

/* Payment verification badge */
.payment-badge { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.25rem 0.75rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600; }
.payment-badge.verified { background: #dcfce7; color: #16a34a; }
.payment-badge.pending { background: #fef3c7; color: #d97706; }
.payment-badge.po { background: #e0f2fe; color: #0369a1; }
.payment-badge.unpaid { background: #fee2e2; color: #dc2626; }

/* Sale card footer / actions */
.sale-card-footer { display: flex; gap: 0.5rem; padding: 0.75rem 1.5rem; background: #f8fafc; border-top: 1px solid #f1f5f9; flex-wrap: wrap; }
.progress-btn { border-color:#0ea5e9 !important; color:#0369a1 !important; font-weight:700; }
.progress-btn:hover { background:#e0f2fe; }
#progressPanel .pg-head { display:flex; gap:.9rem; align-items:flex-start; }
#progressPanel .pg-thumb { width:72px; height:72px; border-radius:10px; background:#f1f5f9; overflow:hidden; flex:0 0 72px; display:flex; align-items:center; justify-content:center; }
#progressPanel .pg-thumb img { width:100%; height:100%; object-fit:contain; }
#progressPanel .pg-sect { border-top:1px solid #e2e8f0; padding-top:.85rem; margin-top:.85rem; }
#progressPanel .pg-lbl { font-size:.68rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:#94a3b8; margin-bottom:.35rem; }
#progressPanel .pg-stage { display:inline-block; background:#4f46e5; color:#fff; font-weight:800; font-size:.78rem; padding:.3rem .7rem; border-radius:999px; }
#progressPanel .pg-bar { height:8px; background:#e2e8f0; border-radius:999px; overflow:hidden; }
#progressPanel .pg-bar > span { display:block; height:100%; background:#10b981; }
#progressPanel .pg-kv { display:flex; justify-content:space-between; gap:.6rem; font-size:.83rem; padding:.2rem 0; }
#progressPanel .pg-kv b { color:#0f172a; }
#progressPanel .pg-sub { font-size:.78rem; font-weight:600; margin-top:.3rem; line-height:1.35; }
#progressPanel .pg-sub.ok { color:#15803d; }
#progressPanel .pg-sub.warn { color:#b45309; }
#progressPanel .pg-hist { margin-top:.35rem; padding-top:.3rem; border-top:1px dashed rgba(0,0,0,.15); font-size:.74rem; line-height:1.45; }
#progressPanel .pg-note { margin-top:.5rem; background:#eff6ff; border-left:3px solid #3b82f6; color:#1e40af; font-size:.82rem; font-weight:600; padding:.5rem .7rem; border-radius:6px; line-height:1.35; }
#progressPanel .pg-bj { font-size:.8rem; padding:.45rem .6rem; border-radius:8px; margin-bottom:.35rem; }
#progressPanel .pg-bj.pending { background:#fef3c7; color:#92400e; }
#progressPanel .pg-bj.waiting_qa { background:#dbeafe; color:#1e40af; }
#progressPanel .pg-bj.verified { background:#dcfce7; color:#166534; }

.action-btn { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.4rem 0.85rem; border-radius: 6px; font-size: 0.8rem; font-weight: 600; cursor: pointer; transition: all 0.15s; border: 1px solid #e2e8f0; background: white; color: #475569; text-decoration: none; }
.action-btn:hover { background: #f1f5f9; border-color: #cbd5e1; }
.action-btn.primary { background: #3b82f6; border-color: #3b82f6; color: white; }
.action-btn.primary:hover { background: #2563eb; }

/* Empty state */
.empty-state { text-align: center; padding: 4rem 2rem; background: white; border-radius: 12px; border: 1px solid #e2e8f0; }
.empty-state i { font-size: 3rem; color: #94a3b8; margin-bottom: 1rem; }
.empty-state h3 { font-size: 1.25rem; color: #475569; margin: 0 0 0.5rem 0; }
.empty-state p { color: #94a3b8; margin: 0 0 1.5rem 0; }

@media (max-width: 640px) {
    .agent-dashboard { padding: 1rem; }
    .page-header { flex-direction: column; align-items: flex-start; }
    .sale-details { grid-template-columns: 1fr 1fr; }
}
</style>
@endpush

@section('content')
<div class="agent-dashboard">

    <!-- Header -->
    <div class="page-header">
        <div>
            <h1><i class="fas fa-store"></i> My Sales</h1>
            <p class="page-subtitle">Sales team dashboard — track your orders and payments</p>
        </div>
        <div class="header-actions">
            @if(isset($notifications))
            <div class="notif-wrap" style="position:relative;">
                <button class="action-btn" onclick="toggleNotifPanel()" style="position:relative;" title="Notifications">
                    <i class="fas fa-bell"></i>
                    @if(($unreadCount ?? 0) > 0)
                    <span class="notif-badge" style="position:absolute;top:-6px;right:-6px;background:#ef4444;color:#fff;border-radius:50%;font-size:11px;min-width:18px;height:18px;display:flex;align-items:center;justify-content:center;padding:0 4px;">{{ $unreadCount }}</span>
                    @endif
                </button>
                <div id="notifPanel" style="display:none;position:absolute;right:0;top:calc(100% + 8px);width:340px;max-height:420px;overflow-y:auto;background:#fff;border-radius:12px;box-shadow:0 10px 40px rgba(0,0,0,0.18);z-index:1000;border:1px solid #e2e8f0;">
                    <div style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-weight:700;color:#1e293b;display:flex;justify-content:space-between;align-items:center;">
                        <span>🔔 Notifications</span>
                        @if(($unreadCount ?? 0) > 0)
                        <button onclick="markAllRead()" style="border:none;background:#3b82f6;color:#fff;border-radius:6px;padding:4px 10px;font-size:12px;cursor:pointer;">Mark all read</button>
                        @endif
                    </div>
                    @forelse($notifications as $notif)
                    <a href="{{ route('sales.prototype.show', $notif->sale_id) }}" onclick="{{ ($notif->is_urgent && ($notif->reminder_count ?? 1) >= 2 && !$notif->response) ? 'return openUrgentById(' . $notif->id . ')' : 'markNotifRead(' . $notif->id . ')' }}" style="display:block;padding:12px 16px;border-bottom:1px solid #f1f5f9;text-decoration:none;background:{{ $notif->is_urgent ? '#fef2f2' : ($notif->is_read ? '#fff' : '#eff6ff') }};border-left:{{ $notif->is_urgent ? '3px solid #dc2626' : '3px solid transparent' }};" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='{{ $notif->is_urgent ? '#fef2f2' : ($notif->is_read ? '#fff' : '#eff6ff') }}'">
                        <div style="font-size:13px;font-weight:600;color:{{ $notif->is_urgent ? '#dc2626' : '#1e293b' }};">{{ $notif->title }}</div>
                        <div style="font-size:12px;color:#64748b;margin-top:2px;">{{ $notif->message }}</div>
                        <div style="font-size:11px;color:#94a3b8;margin-top:4px;">from {{ $notif->fromUser?->display_label ?? 'Manager' }} • {{ $notif->created_at->diffForHumans() }}{{ $notif->reminder_count > 1 ? ' • Reminder #' . $notif->reminder_count : '' }}</div>
                    </a>
                    @empty
                    <div style="padding:24px;text-align:center;color:#94a3b8;font-size:13px;">No notifications yet 🎉</div>
                    @endforelse
                </div>
            </div>
            @endif
            <a href="{{ route('sales.prototype.dashboard') }}" class="action-btn" title="Sales Dashboard">
                <i class="fas fa-chart-line"></i> Sales Dashboard
            </a>
            <a href="{{ route('sales.team.delays') }}" class="action-btn" title="My Delays — lahat ng delay na na-report mo at ang review ng manager" style="border-color:#dc3545;color:#dc3545;">
                <i class="fas fa-exclamation-triangle"></i> My Delays
            </a>
            <a href="{{ route('sales.team.archived') }}" class="action-btn" title="My Archived — mga order mo na ni-archive ng CEO/COO (read-only)" style="border-color:#6c757d;color:#495057;">
                <i class="fas fa-box-archive"></i> My Archived
            </a>
            {{-- (2026-11-26, Andrew) Text-list ng mga order na FOR FORMAT / PRINTING /
                 PRESSING / CUTTING / SEWING / QA pa lang. Read-only view. --}}
            <a href="{{ route('sales.team.active-jobs') }}" class="action-btn" title="My Active Jobs — text list ng mga order na hindi pa DISPATCH (FOR FORMAT, PRINTING, PRESSING, CUTTING, SEWING, QA)" style="border-color:#0ea5e9;color:#0284c7;">
                <i class="fas fa-list-ol"></i> Active Jobs
            </a>
            {{-- (2026-11-27, Andrew) Sariling Pending Payment — read-only, sariling account lang. --}}
            <a href="{{ route('sales.team.pending-payment') }}" class="action-btn" title="My Pending Payment — mga sale mo na DISPATCH/UNPAID pa at may balanse pa ang customer" style="border-color:#16a34a;color:#15803d;">
                <i class="fas fa-file-invoice-dollar"></i> My Pending Payment
            </a>
            <a href="{{ route('sales.prototype.production-feedback.list', ['scope' => 'mine']) }}" class="action-btn" title="Production Feedback" style="border-color:#d97706;color:#d97706;">
                <i class="fas fa-clipboard-check"></i> Production Feedback
            </a>
            <a href="{{ route('sales.prototype.create') }}" class="action-btn primary">
                <i class="fas fa-plus"></i> Add New Sale
            </a>
        </div>
    </div>

{{-- TEAM BOARD SPOTLIGHT — Andrew 2026-11-13 (v2: floating toast + effects)
     Lumulutang sa screen (fixed, kanang taas) pag nag-open/reload ng /sales/team.
     May effect: slide-in, shine sweep, medal pop, confetti para sa Top 1.
     Read-only — galing sa Team Board ranking. --}}
@if(!empty($teamSpotlight) || !empty($pendingBalance))
<div id="tbFloatStack" class="tb-stack">
@endif

@if(!empty($teamSpotlight))
@php
    $__tsTop3   = $teamSpotlight['top3'] ?? [];
    $__tsChamp  = $teamSpotlight['champion'] ?? null;
    $__tsShowAmt = !empty($teamSpotlight['show_amounts']);
    $__tsMedal  = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
    $__tsRankCls = [1 => 'rk1', 2 => 'rk2', 3 => 'rk3'];
@endphp
<div id="tbSpotlight" class="tb-float" role="status" aria-live="polite">
    <button type="button" class="tb-float-x" onclick="closeTbSpot()" aria-label="Close">&times;</button>

    <div class="tb-float-glow"></div>

    <div class="tb-float-head">
        <span class="tb-float-rocket">🚀</span>
        <div style="min-width:0;">
            <div class="tb-float-title">Team Board — Top Performers</div>
            <div class="tb-float-sub">{{ $teamSpotlight['period_label'] }} • {{ $teamSpotlight['days_left'] }} days left</div>
        </div>
    </div>

    @if($__tsChamp)
    <div class="tb-float-champ">
        <div class="tb-float-av">
            @if(!empty($__tsChamp['avatar_path']))
                <img src="{{ asset('storage/' . ltrim($__tsChamp['avatar_path'], '/')) }}" alt="{{ $__tsChamp['name'] }}"
                     data-init="{{ $__tsChamp['initials'] }}"
                     onerror="this.style.display='none';this.parentNode.textContent=this.getAttribute('data-init');">
            @else
                {{ $__tsChamp['initials'] }}
            @endif
            <span class="tb-float-crown">👑</span>
        </div>
        <div style="min-width:0;flex:1;">
            <div class="tb-float-lbl">#1 THIS MONTH</div>
            <div class="tb-float-name">{{ $__tsChamp['name'] }}</div>
            <div class="tb-float-stat">
                @if($__tsShowAmt)₱{{ number_format($__tsChamp['revenue'], 2) }} • @endif {{ $__tsChamp['orders'] }} {{ \Illuminate\Support\Str::plural('order', $__tsChamp['orders']) }}
            </div>
        </div>
    </div>
    @endif

    @if(count($__tsTop3) > 1)
    <div class="tb-float-list">
        @foreach($__tsTop3 as $__t)
        <div class="tb-float-row {{ $__tsRankCls[$__t['rank']] ?? '' }}">
            <span class="tb-float-medal">{{ $__tsMedal[$__t['rank']] ?? ('#' . $__t['rank']) }}</span>
            <span class="tb-float-rname">{{ $__t['name'] }}</span>
            <span class="tb-float-ramt">
                @if($__tsShowAmt)₱{{ number_format($__t['revenue'], 2) }}@else {{ $__t['orders'] }} orders @endif
            </span>
        </div>
        @endforeach
    </div>
    @endif

    @if(!empty($teamSpotlight['week_leader']) || !empty($teamSpotlight['top_mover']))
    <div class="tb-float-badges">
        @if(!empty($teamSpotlight['week_leader']))
        @php $__wl = $teamSpotlight['week_leader']; @endphp
        <div class="tb-float-badge wl">
            <div class="tb-badge-ico">🔥</div>
            <div style="min-width:0;flex:1;">
                <div class="tb-badge-lbl">Week Leader</div>
                <div class="tb-badge-name">{{ $__wl['name'] }}</div>
                <div class="tb-badge-sub">{{ $__wl['range'] }}@if($teamSpotlight['show_amounts']) • ₱{{ number_format($__wl['amount'], 2) }} @endif</div>
            </div>
        </div>
        @endif

        @if(!empty($teamSpotlight['top_mover']))
        @php $__tm = $teamSpotlight['top_mover']; @endphp
        <div class="tb-float-badge tm">
            <div class="tb-badge-ico">📈</div>
            <div style="min-width:0;flex:1;">
                <div class="tb-badge-lbl">Top Mover</div>
                <div class="tb-badge-name">{{ $__tm['name'] }}</div>
                <div class="tb-badge-sub">@if($teamSpotlight['show_amounts'])+₱{{ number_format($__tm['delta'], 2) }} vs last week @else Tumaas ang benta vs last week @endif</div>
            </div>
        </div>
        @endif
    </div>
    @endif

    <div class="tb-float-foot">
        <a href="{{ route('sales.team.board') }}" class="tb-float-link">View Team Board →</a>
        <span class="tb-float-hint">Kaya mo rin 'yan! 💪</span>
    </div>
</div>

{{-- PENDING BALANCE — Andrew 2026-11-13
     Reminder ng natitirang bayad kada department (iPrint / Consol / Class).
     Nasa ilalim ng Team Board card; read-only at sariling sales lang. --}}
@if(!empty($pendingBalance))
<div id="tbBalance" class="tb-bal" role="status" aria-live="polite">
    <button type="button" class="tb-bal-x" onclick="closeTbBal()" aria-label="Close">&times;</button>

    <div class="tb-bal-head">
        <span class="tb-bal-ico">💳</span>
        <div style="min-width:0;flex:1;">
            <div class="tb-bal-title">Pending Balance</div>
            <div class="tb-bal-sub">{{ $pendingBalance['orders'] }} {{ \Illuminate\Support\Str::plural('order', $pendingBalance['orders']) }} may natitirang bayad</div>
        </div>
        <div class="tb-bal-total">₱{{ number_format($pendingBalance['total'], 2) }}</div>
    </div>

    <div class="tb-bal-list">
        @foreach($pendingBalance['rows'] as $__b)
        <div class="tb-bal-row">
            <span class="tb-bal-dot" style="background:{{ $__b['color'] }};"></span>
            <span class="tb-bal-dept">
                <i class="fas {{ $__b['icon'] }}" style="color:{{ $__b['color'] }};font-size:10px;"></i>
                {{ $__b['label'] }}
                <span class="tb-bal-cnt">{{ $__b['orders'] }}</span>
            </span>
            <span class="tb-bal-amt">₱{{ number_format($__b['amount'], 2) }}</span>
        </div>
        @endforeach
    </div>

    <div class="tb-bal-foot">
        <span class="tb-bal-hint">⚠️ Bayaran na para iwas aberya!</span>
    </div>
</div>
@endif

@if(!empty($teamSpotlight) || !empty($pendingBalance))
</div>{{-- /tb-stack --}}
@endif

<!-- confetti canvas (Top 1 celebration) -->
<canvas id="tbConfetti" class="tb-confetti"></canvas>

<style>
/* ===== FLOATING STACK (spotlight + balance) ===== */
.tb-stack{
    position:fixed; top:18px; right:18px; width:340px; max-width:calc(100vw - 24px);
    z-index:2147483000; display:flex; flex-direction:column; gap:10px;
    max-height:calc(100vh - 36px); overflow-y:auto; overflow-x:hidden;
    scrollbar-width:thin; pointer-events:none;
}
.tb-stack > *{ pointer-events:auto; }

/* ===== FLOATING TOAST ===== */
.tb-float{
    position:relative; width:100%;
    border-radius:16px; padding:15px 16px 13px; color:#fff;
    background:linear-gradient(140deg,#4c1d95 0%,#6d28d9 48%,#2563eb 100%);
    box-shadow:0 18px 50px rgba(37,20,80,.42), 0 0 0 1px rgba(255,255,255,.14) inset;
    overflow:hidden; font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
    animation:tbSlideIn .6s cubic-bezier(.16,1,.3,1) both;
    transform-origin:top right;
}
@keyframes tbSlideIn{0%{opacity:0;transform:translate(120%,-16px) scale(.86);}70%{opacity:1;}100%{opacity:1;transform:none;}}
.tb-float.out{animation:tbSlideOut .38s cubic-bezier(.4,0,1,1) forwards;}
@keyframes tbSlideOut{to{opacity:0;transform:translate(120%,-10px) scale(.88);}}

/* shine sweep */
.tb-float::before{
    content:''; position:absolute; top:0; left:-60%; width:45%; height:100%;
    background:linear-gradient(100deg,transparent,rgba(255,255,255,.30),transparent);
    transform:skewX(-18deg); animation:tbShine 3.4s ease-in-out .9s infinite; pointer-events:none;
}
@keyframes tbShine{0%{left:-60%;}45%,100%{left:130%;}}

.tb-float-glow{
    position:absolute; top:-70px; right:-60px; width:210px; height:210px; pointer-events:none;
    background:radial-gradient(circle,rgba(253,230,138,.34) 0%,transparent 66%);
    animation:tbPulse 3.6s ease-in-out infinite;
}
@keyframes tbPulse{0%,100%{opacity:.5;transform:scale(1);}50%{opacity:.95;transform:scale(1.14);}}

.tb-float-x{
    position:absolute; top:9px; right:10px; width:24px; height:24px; border-radius:50%;
    background:rgba(255,255,255,.16); border:none; color:#fff; font-size:15px; line-height:1;
    cursor:pointer; z-index:3; transition:background .18s, transform .18s;
}
.tb-float-x:hover{background:rgba(255,255,255,.34);transform:rotate(90deg);}

.tb-float-head{display:flex;align-items:center;gap:9px;margin-bottom:11px;position:relative;z-index:2;}
.tb-float-rocket{font-size:20px;animation:tbBob 2.4s ease-in-out infinite;}
@keyframes tbBob{0%,100%{transform:translateY(0) rotate(-4deg);}50%{transform:translateY(-4px) rotate(4deg);}}
.tb-float-title{font-weight:800;font-size:13px;letter-spacing:.25px;}
.tb-float-sub{font-size:11px;color:rgba(255,255,255,.78);}

.tb-float-champ{
    display:flex;align-items:center;gap:11px;padding:10px 12px;border-radius:12px;margin-bottom:9px;
    background:rgba(255,255,255,.14);border:1px solid rgba(253,230,138,.45);position:relative;z-index:2;
    animation:tbChampPop .7s cubic-bezier(.34,1.56,.64,1) .28s both;
}
@keyframes tbChampPop{0%{opacity:0;transform:scale(.9) translateY(8px);}100%{opacity:1;transform:none;}}
.tb-float-av{
    position:relative;width:46px;height:46px;border-radius:50%;flex-shrink:0;overflow:visible;
    background:rgba(255,255,255,.24);border:2px solid #fde68a;
    display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;
    box-shadow:0 0 0 0 rgba(253,230,138,.65); animation:tbRing 2.6s ease-out infinite;
}
.tb-float-av img{width:100%;height:100%;object-fit:cover;border-radius:50%;}
@keyframes tbRing{0%{box-shadow:0 0 0 0 rgba(253,230,138,.6);}70%{box-shadow:0 0 0 12px rgba(253,230,138,0);}100%{box-shadow:0 0 0 0 rgba(253,230,138,0);}}
.tb-float-crown{
    position:absolute;top:-11px;left:50%;transform:translateX(-50%);font-size:15px;
    animation:tbCrown 2.2s ease-in-out infinite;
}
@keyframes tbCrown{0%,100%{transform:translateX(-50%) translateY(0) rotate(-6deg);}50%{transform:translateX(-50%) translateY(-3px) rotate(6deg);}}
.tb-float-lbl{font-size:9.5px;font-weight:800;letter-spacing:1px;color:#fde68a;text-transform:uppercase;}
.tb-float-name{font-size:15px;font-weight:800;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.tb-float-stat{font-size:11.5px;color:rgba(255,255,255,.86);}

.tb-float-list{display:flex;flex-direction:column;gap:4px;position:relative;z-index:2;}
.tb-float-row{
    display:flex;align-items:center;gap:8px;padding:6px 10px;border-radius:9px;font-size:12px;
    background:rgba(255,255,255,.08);animation:tbRowIn .5s ease-out both;
}
.tb-float-row.rk1{background:rgba(253,230,138,.17);animation-delay:.42s;}
.tb-float-row.rk2{animation-delay:.54s;}
.tb-float-row.rk3{animation-delay:.66s;}
@keyframes tbRowIn{0%{opacity:0;transform:translateX(-14px);}100%{opacity:1;transform:none;}}
.tb-float-medal{width:19px;text-align:center;font-size:13px;flex-shrink:0;}
.tb-float-rname{flex:1;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.tb-float-ramt{font-weight:700;font-variant-numeric:tabular-nums;color:#fde68a;white-space:nowrap;}

.tb-float-badges{display:flex;flex-direction:column;gap:5px;margin-top:4px;position:relative;z-index:2;animation:tbRowIn .5s ease-out .8s both;}
.tb-float-badge{
    display:flex;align-items:center;gap:9px;padding:7px 10px;border-radius:10px;
    font-size:12px;border:1px solid rgba(255,255,255,.2);
}
.tb-float-badge.wl{background:linear-gradient(100deg,rgba(251,146,60,.28),rgba(251,146,60,.10));}
.tb-float-badge.tm{background:linear-gradient(100deg,rgba(52,211,153,.26),rgba(52,211,153,.09));}
.tb-badge-ico{font-size:16px;flex-shrink:0;animation:tbBadgePop 2.4s ease-in-out infinite;}
@keyframes tbBadgePop{0%,100%{transform:scale(1) rotate(0);}50%{transform:scale(1.16) rotate(-6deg);}}
.tb-badge-lbl{font-size:9px;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:rgba(255,255,255,.8);}
.tb-badge-name{font-size:12.5px;font-weight:800;line-height:1.2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.tb-badge-sub{font-size:10.5px;color:rgba(255,255,255,.82);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.tb-float-foot{
    display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:10px;
    position:relative;z-index:2;flex-wrap:wrap;
}
.tb-float-link{
    color:#fff;font-weight:700;font-size:11.5px;text-decoration:none;
    background:rgba(255,255,255,.2);padding:5px 11px;border-radius:8px;transition:background .18s,transform .18s;
}
.tb-float-link:hover{background:rgba(255,255,255,.34);color:#fff;transform:translateY(-1px);}
.tb-float-hint{font-size:11px;color:rgba(255,255,255,.82);}

/* ===== PENDING BALANCE CARD ===== */
.tb-bal{
    position:relative; width:100%; border-radius:16px; padding:13px 15px 11px;
    background:linear-gradient(150deg,#ffffff 0%,#f8fafc 100%);
    border:1px solid #e2e8f0; border-left:4px solid #f59e0b;
    box-shadow:0 14px 38px rgba(15,23,42,.18);
    font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
    animation:tbBalIn .55s cubic-bezier(.16,1,.3,1) .22s both;
    overflow:hidden;
}
@keyframes tbBalIn{0%{opacity:0;transform:translateX(60px);}100%{opacity:1;transform:none;}}
.tb-bal::before{
    content:''; position:absolute; left:0; top:0; bottom:0; width:4px;
    background:linear-gradient(180deg,#fbbf24,#f59e0b); animation:tbBalBar 2.8s ease-in-out infinite;
}
@keyframes tbBalBar{0%,100%{opacity:.65;}50%{opacity:1;}}
.tb-bal.out{animation:tbBalOut .32s ease-in forwards;}
@keyframes tbBalOut{to{opacity:0;transform:translateX(60px);}}
.tb-bal-x{
    position:absolute; top:8px; right:9px; width:22px; height:22px; border-radius:50%;
    background:#f1f5f9; border:none; color:#94a3b8; font-size:14px; line-height:1;
    cursor:pointer; transition:background .18s, color .18s, transform .18s;
}
.tb-bal-x:hover{background:#fee2e2;color:#dc2626;transform:rotate(90deg);}
.tb-bal-head{display:flex;align-items:center;gap:9px;margin-bottom:9px;}
.tb-bal-ico{font-size:17px;animation:tbBalCoin 2.6s ease-in-out infinite;}
@keyframes tbBalCoin{0%,100%{transform:rotate(0);}25%{transform:rotate(-9deg);}75%{transform:rotate(9deg);}}
.tb-bal-title{font-size:12px;font-weight:800;color:#0f172a;letter-spacing:.25px;}
.tb-bal-sub{font-size:10.5px;color:#64748b;}
.tb-bal-total{
    font-size:15px;font-weight:800;color:#b45309;font-variant-numeric:tabular-nums;
    white-space:nowrap;margin-left:auto;padding-right:16px;
}
.tb-bal-list{display:flex;flex-direction:column;gap:3px;}
.tb-bal-row{
    display:flex;align-items:center;gap:7px;padding:5px 9px;border-radius:8px;
    background:#f8fafc;font-size:11.5px;transition:background .16s;
}
.tb-bal-row:hover{background:#f1f5f9;}
.tb-bal-dot{width:7px;height:7px;border-radius:50%;flex-shrink:0;}
.tb-bal-dept{flex:1;font-weight:600;color:#334155;display:flex;align-items:center;gap:5px;min-width:0;}
.tb-bal-cnt{
    font-size:9.5px;font-weight:700;color:#64748b;background:#e2e8f0;
    border-radius:9px;padding:1px 6px;flex-shrink:0;
}
.tb-bal-amt{font-weight:800;color:#0f172a;font-variant-numeric:tabular-nums;white-space:nowrap;}
.tb-bal-foot{
    display:flex;justify-content:center;align-items:center;gap:8px;
    margin-top:9px;padding-top:8px;border-top:1px dashed #e2e8f0;flex-wrap:wrap;
}
.tb-bal-hint{
    font-size:11px;font-weight:800;color:#b45309;
    background:#fffbeb;border:1px solid #fcd34d;border-radius:7px;
    padding:4px 9px;display:inline-flex;align-items:center;gap:4px;
    animation:tbHintPulse 2.2s ease-in-out infinite;
}
@keyframes tbHintPulse{
    0%,100%{box-shadow:0 0 0 0 rgba(251,191,36,.55);transform:scale(1);}
    50%{box-shadow:0 0 0 5px rgba(251,191,36,0);transform:scale(1.035);}
}

.tb-confetti{position:fixed;inset:0;pointer-events:none;z-index:2147482999;display:none;}

@media (max-width:575.98px){
    .tb-stack{top:auto;bottom:12px;right:10px;left:10px;width:auto;max-height:70vh;gap:8px;}
    @keyframes tbSlideIn{0%{opacity:0;transform:translateY(120%);}100%{opacity:1;transform:none;}}
}
@media (prefers-reduced-motion:reduce){
    .tb-float,.tb-float::before,.tb-float-rocket,.tb-float-glow,.tb-float-av,.tb-float-crown,.tb-float-row{animation:none!important;}
}
</style>

<script>
(function(){
    var el = document.getElementById('tbSpotlight');
    if (!el) return;

    // Top 1 — celebration confetti (isang beses lang bawat session/day)
    var KEY = 'tbSpotShown_' + (new Date()).toDateString();
    var seen = false;
    try { seen = sessionStorage.getItem(KEY) === '1'; } catch(e){}

    function confetti(){
        var cv = document.getElementById('tbConfetti');
        if (!cv) return;
        var ctx = cv.getContext('2d');
        var W = cv.width = window.innerWidth, H = cv.height = window.innerHeight;
        cv.style.display = 'block';
        var colors = ['#fde68a','#f472b6','#a78bfa','#34d399','#60a5fa','#fb923c'];
        var parts = [];
        for (var i = 0; i < 90; i++){
            parts.push({
                x: W - 170 + (Math.random() - .5) * 180,
                y: 40 + Math.random() * 60,
                vx: (Math.random() - .5) * 7,
                vy: Math.random() * -7 - 2,
                r: 2 + Math.random() * 4,
                c: colors[(Math.random() * colors.length) | 0],
                rot: Math.random() * 6.28,
                vr: (Math.random() - .5) * .3,
                life: 0
            });
        }
        var raf, done = 0;
        function tick(){
            ctx.clearRect(0, 0, W, H);
            done++;
            var alive = 0;
            for (var i = 0; i < parts.length; i++){
                var p = parts[i];
                p.vy += 0.16; p.x += p.vx; p.y += p.vy; p.vx *= 0.995; p.rot += p.vr; p.life++;
                if (p.y < H + 30 && p.life < 240){
                    alive++;
                    ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.rot);
                    ctx.fillStyle = p.c; ctx.globalAlpha = Math.max(0, 1 - p.life / 240);
                    ctx.fillRect(-p.r, -p.r * .6, p.r * 2, p.r * 1.2);
                    ctx.restore();
                }
            }
            if (alive > 0 && done < 260) { raf = requestAnimationFrame(tick); }
            else { ctx.clearRect(0, 0, W, H); cv.style.display = 'none'; cancelAnimationFrame(raf); }
        }
        tick();
    }

    if (!seen) {
        setTimeout(confetti, 620);
        try { sessionStorage.setItem(KEY, '1'); } catch(e){}
    }

    // Auto-dismiss para hindi sagabal — pero puwede i-close agad sa ×
    window.__tbAutoClose = setTimeout(function(){ closeTbSpot(true); }, 22000);

    window.closeTbBal = function(auto){
        var b = document.getElementById('tbBalance');
        if (!b || b.classList.contains('out')) return;
        clearTimeout(window.__tbBalAutoClose);
        b.classList.add('out');
        setTimeout(function(){ b.style.display = 'none'; }, 340);
    };
    // Pareho sa Top 1-3 card: kusang nawawala pagkalipas ng ilang segundo,
    // pero puwede ring i-close agad sa × (Andrew 2026-11-13).
    window.__tbBalAutoClose = setTimeout(function(){ closeTbBal(true); }, 22000);

    window.closeTbSpot = function(auto){
        var box = document.getElementById('tbSpotlight');
        if (!box || box.classList.contains('out')) return;
        clearTimeout(window.__tbAutoClose);
        box.classList.add('out');
        setTimeout(function(){ box.style.display = 'none'; }, 400);
    };
})();
</script>
@endif

    <div class="pipeline-legend">
        <span class="legend-title">Progress Guide:</span>
        <div class="legend-steps">
            @foreach($statuses as $i => $status)
            @php
                $dotCls = $i === 0 ? 'completed' : ($i === 1 ? 'active' : '');
            @endphp
            <div class="legend-item">
                <span class="legend-dot {{ $dotCls }}"></span>
                {{ $statusLabels[$status] }}
            </div>
            @if(!$loop->last)
            <span class="legend-sep"></span>
            @endif
            @endforeach
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-bar">
        <form method="GET" action="{{ route('sales.team.dashboard') }}">
            <div class="filter-group search-field">
                <label for="search">Search</label>
                <input type="text" id="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Customer / Sales # / Phone">
            </div>
            <div class="filter-group">
                <label for="date_from">Date From</label>
                <input type="date" id="date_from" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="filter-group">
                <label for="date_to">Date To</label>
                <input type="date" id="date_to" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="filter-group">
                <label for="payment_status">Payment Status</label>
                <select id="payment_status" name="payment_status">
                    <option value="">All</option>
                    <option value="pending" {{ ($filters['payment_status'] ?? '') === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="po" {{ ($filters['payment_status'] ?? '') === 'po' ? 'selected' : '' }}>P.O. (No Downpayment)</option>
                    <option value="verified" {{ ($filters['payment_status'] ?? '') === 'verified' ? 'selected' : '' }}>Verified</option>
                    <option value="down_payment_verified" {{ ($filters['payment_status'] ?? '') === 'down_payment_verified' ? 'selected' : '' }}>Down Payment Verified</option>
                    <option value="additional_payment_verified" {{ ($filters['payment_status'] ?? '') === 'additional_payment_verified' ? 'selected' : '' }}>Additional Verified</option>
                    <option value="full_payment_verified" {{ ($filters['payment_status'] ?? '') === 'full_payment_verified' ? 'selected' : '' }}>Full Payment Verified</option>
                    <option value="rejected" {{ ($filters['payment_status'] ?? '') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                    <option value="reject_pending" {{ ($filters['payment_status'] ?? '') === 'reject_pending' ? 'selected' : '' }}>Rejection Pending</option>
                    <option value="edit_pending" {{ ($filters['payment_status'] ?? '') === 'edit_pending' ? 'selected' : '' }}>Edit Pending</option>
                    <option value="unpaid" {{ ($filters['payment_status'] ?? '') === 'unpaid' ? 'selected' : '' }}>Unpaid</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="kanban_status">Order Status</label>
                <select id="kanban_status" name="kanban_status">
                    <option value="">All</option>
                    @foreach($statusLabels as $key => $label)
                    <option value="{{ $key }}" {{ ($filters['kanban_status'] ?? '') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label for="production_stage">Production Status</label>
                <select id="production_stage" name="production_stage">
                    <option value="">All</option>
                    @foreach($prodStageOptions as $stageKey => $stageLabel)
                    <option value="{{ $stageKey }}" {{ ($filters['production_stage'] ?? '') === $stageKey ? 'selected' : '' }}>{{ $stageLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label for="department">Shop/Department</label>
                <select id="department" name="department">
                    <option value="">All</option>
                    @foreach($departments as $dept)
                    <option value="{{ $dept }}" {{ ($filters['department'] ?? '') === $dept ? 'selected' : '' }}>{{ $dept }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label for="services">Services</label>
                <select id="services" name="services">
                    <option value="">All</option>
                    @foreach($services as $svc)
                    <option value="{{ $svc }}" {{ ($filters['services'] ?? '') === $svc ? 'selected' : '' }}>{{ $svc }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-actions">
                @php
                    // Preserve current filters while toggling days-left sort
                    $sortBase = collect($filters)->except(['sort', 'dir'])->filter(function ($v) { return $v !== '' && $v !== null; })->all();
                    $curSort = $filters['sort'] ?? '';
                    $curDir  = $filters['dir'] ?? 'asc';
                    $nextDir = ($curSort === 'days_left' && $curDir === 'asc') ? 'desc' : 'asc';
                    $sortUrl = route('sales.team.dashboard', array_merge($sortBase, ['sort' => 'days_left', 'dir' => $nextDir]));
                    // Date & Time sort — toggle needed_by asc/desc (default asc)
                    $nextTimeDir = ($curSort === 'needed_by' && $curDir === 'asc') ? 'desc' : 'asc';
                    $timeSortUrl = route('sales.team.dashboard', array_merge($sortBase, ['sort' => 'needed_by', 'dir' => $nextTimeDir]));
                @endphp
                <a href="{{ $sortUrl }}" class="action-btn {{ $curSort === 'days_left' ? 'primary' : '' }}" title="Sort by days left (due date)">
                    <i class="fas fa-sort-amount-{{ $curSort === 'days_left' && $curDir === 'desc' ? 'down' : 'up' }}"></i> Days Left {{ $curSort === 'days_left' ? ($curDir === 'asc' ? '↑' : '↓') : '' }}
                </a>
                <a href="{{ $timeSortUrl }}" class="action-btn {{ $curSort === 'needed_by' ? 'primary' : '' }}" title="Sort by Date & Time (needed by)">
                    <i class="fas fa-sort-amount-{{ $curSort === 'needed_by' && $curDir === 'desc' ? 'down' : 'up' }}"></i> Date &amp; Time {{ $curSort === 'needed_by' ? ($curDir === 'asc' ? '↑' : '↓') : '' }}
                </a>
                <button type="submit" class="action-btn primary">
                    <i class="fas fa-filter"></i> Apply
                </button>
                <a href="{{ route('sales.team.dashboard') }}" class="action-btn">
                    <i class="fas fa-times"></i> Reset
                </a>
            </div>
        </form>
        @if(!empty($prodStageCounts) || $sales->count() > 0)
        @php
            // Preserve current filters (except production_stage) when clicking a stage chip
            $stageBase = collect($filters)->except(['production_stage'])->filter(function ($v) { return $v !== '' && $v !== null; })->all();
            $curStage = $filters['production_stage'] ?? '';
            $stageChipColors = [
                'HOLD' => '#dc2626',
                'FOR SAMPLE' => '#f59e0b',
                'FOR APPROVAL' => '#f59e0b',
                'FOR FORMAT' => '#8b5cf6',
                'PRINTING' => '#3b82f6',
                'PRESSING' => '#0ea5e9',
                'CUTTING' => '#14b8a6',
                'SEWING' => '#10b981',
                'QA' => '#6366f1',
                'DISPATCH' => '#64748b',
                'UNPAID' => '#ef4444',
                'DONE' => '#22c55e',
            ];
        @endphp
        <div class="stage-count-row">
            <span class="stage-count-title"><i class="fas fa-layer-group"></i> Production Status:</span>
            @php
                // Time Request quick buttons — count ng pending (may request si Manager, wala pang set na time) at set (may needed time na)
                $trBase = collect($filters)->except(['time_request'])->filter(function ($v) { return $v !== '' && $v !== null; })->all();
                $curTr = $filters['time_request'] ?? '';
            @endphp
            <a href="{{ route('sales.team.dashboard', array_merge($trBase, ['time_request' => 'pending'])) }}" class="stage-chip {{ $curTr === 'pending' ? 'active' : '' }}" style="border-color:#dc2626;color:#dc2626;{{ $curTr === 'pending' ? 'background:#dc2626;color:#fff;' : '' }}" title="May request si Manager pero wala pang set na time — i-click para i-filter">⏰ Need Time ({{ $timeRequestCounts['pending'] }})</a>
            <a href="{{ route('sales.team.dashboard', array_merge($trBase, ['time_request' => 'set'])) }}" class="stage-chip {{ $curTr === 'set' ? 'active' : '' }}" style="border-color:#22c55e;color:#22c55e;{{ $curTr === 'set' ? 'background:#22c55e;color:#fff;' : '' }}" title="May set na time na — i-click para i-filter">✅ Time Done ({{ $timeRequestCounts['set'] }})</a>
            <a href="{{ route('sales.team.dashboard', $stageBase) }}" class="stage-chip {{ $curStage === '' ? 'active' : '' }}" style="{{ $curStage === '' ? 'background:#334155;border-color:#334155;color:#fff;' : '' }}">All ({{ array_sum($prodStageCounts) }})</a>
            @foreach($prodStageOptions as $stageKey => $stageLabel)
                @if(isset($prodStageCounts[$stageKey]) && $prodStageCounts[$stageKey] > 0)
                @php
                    $chipColor = $stageChipColors[$stageKey] ?? '#475569';
                    $isActive = $curStage === $stageKey;
                @endphp
                <a href="{{ route('sales.team.dashboard', array_merge($stageBase, ['production_stage' => $stageKey])) }}" class="stage-chip {{ $isActive ? 'active' : '' }}" style="{{ $isActive ? 'background:' . $chipColor . ';border-color:' . $chipColor . ';color:#fff;' : 'border-color:' . $chipColor . ';color:' . $chipColor . ';' }}">
                    {{ $stageLabel }} ({{ $prodStageCounts[$stageKey] }})
                </a>
                @endif
            @endforeach
        </div>
        @endif
    </div>

    <!-- Stats -->
    @php
        $totalSales   = $sales->count();
        $totalAmount  = $sales->sum('total_amount');
        $totalDeposit = $sales->sum('net_paid');
        $pendingPay   = $sales->where('payment_status', 'pending')->count();
        $inProd       = $sales->where('kanban_status', 'production')->count();
        $completedCnt = $sales->where('kanban_status', 'completed')->count();
    @endphp

    <div class="stats-row">
        <div class="stat-card total">
            <div class="stat-value">{{ $totalSales }}</div>
            <div class="stat-label">Total Orders</div>
        </div>
        <div class="stat-card total">
            <div class="stat-value">{{ number_format($totalPieces, 0) }}</div>
            <div class="stat-label">Total Pieces</div>
        </div>
        <div class="stat-card total">
            <div class="stat-value">₱{{ number_format($totalValue, 0) }}</div>
            <div class="stat-label">Total Value</div>
        </div>
        <div class="stat-card pending">
            <div class="stat-value">₱{{ number_format($totalBalance, 0) }}</div>
            <div class="stat-label">Balance Due</div>
        </div>
        <div class="stat-card pending">
            <div class="stat-value">{{ $pendingPay }}</div>
            <div class="stat-label">Pending Payment</div>
        </div>
        <div class="stat-card production">
            <div class="stat-value">{{ $inProd }}</div>
            <div class="stat-label">In Production</div>
        </div>
        <div class="stat-card completed">
            <div class="stat-value">{{ $completedCnt }}</div>
            <div class="stat-label">Completed</div>
        </div>
    </div>

    <!-- Sales List -->
    @forelse($sales as $sale)
    <div class="sale-card">
        <div class="sale-card-header">
            @php
                // Main mockup thumbnail — same logic as the show page (is_main first, else first image)
                $allMockups = is_string($sale->mockup_images) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
                $mainMockupUrl = null;
                foreach ((array)$allMockups as $m) {
                    if (is_array($m) && !empty($m['is_main']) && !empty($m['url'])) { $mainMockupUrl = $m['url']; break; }
                }
                if (!$mainMockupUrl && !empty($allMockups)) {
                    $first = is_array($allMockups[0]) ? ($allMockups[0]['url'] ?? null) : $allMockups[0];
                    $mainMockupUrl = $first ?: null;
                }
            @endphp
            <div class="sale-main-info">
                @if($mainMockupUrl)
                <div class="sale-mockup-thumb" onclick="showMockup('{{ $mainMockupUrl }}')" title="Click to view mockup">
                    <img src="{{ $mainMockupUrl }}" alt="Mockup" loading="lazy">
                    <span class="sale-mockup-zoom"><i class="fas fa-search-plus"></i></span>
                </div>
                @endif
            <div>
                @php
                    // Build descriptive title from services (same as manager order list)
                    $svcItems = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
                    $descParts = [];
                    $totalQty = 0;
                    foreach ((array)$svcItems as $svc) {
                        if (is_array($svc)) {
                            $descParts[] = \App\Models\PrototypeSale::itemSpecSummary($svc);
                            $totalQty += (int)($svc['quantity'] ?? 1);
                        }
                    }
                    $saleTitle = $descParts ? implode(' + ', $descParts) : $sale->sales_number;
                @endphp
                <div class="sale-title">{{ $saleTitle }}</div>
                <div class="sale-number">{{ $sale->sales_number }}@if($totalQty) · {{ $totalQty }} pcs @endif
                    @if(!empty($sale->customer_name) && !in_array(strtoupper(trim($sale->customer_name)), ['TEST', 'TEST ORDER']))
                        — {{ $sale->customer_name }}
                    @endif
                    @if(!empty($sale->is_replacement))
                        <span class="badge" style="background:#0ea5e9;color:#fff;font-size:10px;margin-left:4px;">♻️ REPLACEMENT</span>
                    @endif
                </div>
            </div>
            </div>
            <div>
                <span class="sale-date" title="Date needed — {{ $sale->rescheduled_date ? 'rescheduled from ' . \Carbon\Carbon::parse($sale->estimated_completion_date)->format('M d, Y') : 'estimated completion date' }}">
                    <i class="far fa-calendar-alt"></i>
                    {{ \Carbon\Carbon::parse($sale->rescheduled_date ?: ($sale->estimated_completion_date ?: $sale->created_at))->format('M d, Y') }}
                </span>
                @php
                    // Due date status — same logic as manager order list
                    $dueHiddenStages = ['ready_for_delivery', 'delivered', 'completed'];
                    $dueRaw = $sale->rescheduled_date ?: $sale->estimated_completion_date;
                    $dueCarbon = $dueRaw ? \Carbon\Carbon::parse($dueRaw)->startOfDay() : null;
                    $daysLeft = $dueCarbon ? (int) now()->startOfDay()->diffInDays($dueCarbon, false) : null;
                    $isDelayed = $dueCarbon && $daysLeft !== null && $daysLeft < 0;
                    $isDone = in_array($sale->kanban_status ?? 'new', $dueHiddenStages);
                @endphp
                @if(!$isDone && $isDelayed)
                    <span class="badge bg-danger" style="margin-left:0.5rem;" title="Due {{ $dueCarbon->format('M d, Y') }}">Delayed · Due {{ abs($daysLeft) }}d ago</span>
                @elseif(!$isDone && $dueCarbon)
                    @if($daysLeft === 0)
                        <span class="badge bg-danger" style="margin-left:0.5rem;" title="Due today">Due TODAY</span>
                    @elseif($daysLeft <= 3)
                        <span class="badge bg-warning text-dark" style="margin-left:0.5rem;" title="Due {{ $dueCarbon->format('M d, Y') }}">{{ $daysLeft }}d left</span>
                    @else
                        <span class="badge bg-success" style="margin-left:0.5rem;" title="Due {{ $dueCarbon->format('M d, Y') }}">{{ $daysLeft }}d left</span>
                    @endif
                @endif
                @if($sale->department_name)
                <span class="sale-id-badge" style="margin-left:0.5rem;">{{ $sale->department_name }}</span>
                @endif
            </div>
        </div>

        <div class="sale-card-body">
            <!-- Kanban Progress Bar (matches manager list) -->
            @php
                $currentIdx = array_search($sale->kanban_status ?? 'new', $statuses);
                if ($currentIdx === false) $currentIdx = 0;
                $statusText = $statusLabels[$sale->kanban_status] ?? ucfirst($sale->kanban_status);
            @endphp
            <div style="font-size:0.8rem;font-weight:600;color:#475569;margin-bottom:0.25rem;">
                Status: <span style="color:#3b82f6;">{{ $statusText }}</span>
            </div>
            <div class="pipeline">
                @foreach($statuses as $i => $status)
                    @php
                        $dotClass = '';
                        if ($i < $currentIdx) $dotClass = 'completed';
                        elseif ($i == $currentIdx) $dotClass = 'active';
                        $lineClass = ($i < $currentIdx) ? 'completed' : '';
                    @endphp
                    @if($i > 0)
                    <div class="pipeline-line {{ $lineClass }}"></div>
                    @endif
                    <div class="pipeline-step" title="{{ $statusLabels[$status] }}">
                        <div class="pipeline-dot {{ $dotClass }}"></div>
                    </div>
                @endforeach
            </div>

            {{-- Production Check counts (GA/QA1/QA2) — read-only, katabi ng status progress meter. --}}
            @php $pcc = $prodCheckCounts[$sale->id] ?? null; @endphp
            @if($pcc && (($pcc['ga']['total'] ?? 0) > 0 || ($pcc['qa1']['total'] ?? 0) > 0 || ($pcc['qa2']['total'] ?? 0) > 0))
            <div class="prod-check-mini" title="Production Check — rows na-check/kabuuan · piraso tapos/kabuuan">
                <span class="pc-ga">GA {{ $pcc['ga']['done'] }}/{{ $pcc['ga']['total'] }} · {{ $pcc['ga']['pcs_done'] }}/{{ $pcc['ga']['pcs_total'] }} pcs</span>
                <span class="pc-qa1">QA1 {{ $pcc['qa1']['done'] }}/{{ $pcc['qa1']['total'] }} · {{ $pcc['qa1']['pcs_done'] }}/{{ $pcc['qa1']['pcs_total'] }} pcs</span>
                <span class="pc-qa2">QA2 {{ $pcc['qa2']['done'] }}/{{ $pcc['qa2']['total'] }} · {{ $pcc['qa2']['pcs_done'] }}/{{ $pcc['qa2']['pcs_total'] }} pcs</span>
            </div>
            @endif

            <!-- Sale details -->
            <div class="sale-details">
                <div class="detail-item">
                    <div class="detail-label">Total Amount</div>
                    <div class="detail-value">₱{{ number_format($sale->total_amount, 2) }}</div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Net Paid</div>
                    <div class="detail-value text-success">₱{{ number_format($sale->net_paid ?? 0, 2) }}</div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Balance Due</div>
                    <div class="detail-value {{ ($sale->balance_due_computed ?? 0) > 0 ? 'text-warning' : 'text-success' }}">
                        ₱{{ number_format($sale->balance_due_computed ?? 0, 2) }}
                    </div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Payment Status</div>
                    <div>
                        @php
                            $pStatus = $sale->payment_status ?? 'unpaid';
                            $pBadge  = match($pStatus) {
                                'verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified' => 'verified',
                                'pending'  => 'pending',
                                'po'       => 'po',
                                'rejected', 'reject_pending' => 'unpaid',
                                'edit_pending' => 'pending',
                                default    => 'unpaid',
                            };
                            $pLabel  = match($pStatus) {
                                'verified'                  => 'Verified',
                                'down_payment_verified'     => 'Down Payment Verified',
                                'additional_payment_verified' => 'Additional Verified',
                                'full_payment_verified'     => 'Full Payment Verified',
                                'pending'                   => 'Pending Verification',
                                'po'                        => 'P.O. — No Downpayment',
                                'rejected'                  => 'Rejected',
                                'reject_pending'            => 'Rejection Pending',
                                'edit_pending'              => 'Edit Pending',
                                default                     => 'Unpaid',
                            };
                            $pIcon = match($pStatus) {
                                'verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified' => 'fa-check-circle',
                                'pending', 'reject_pending', 'edit_pending' => 'fa-clock',
                                'po' => 'fa-file-invoice',
                                'rejected' => 'fa-times-circle',
                                default    => 'fa-times-circle',
                            };
                        @endphp
                        <span class="payment-badge {{ $pBadge }}">
                            <i class="fas {{ $pIcon }}"></i>
                            {{ $pLabel }}
                        </span>
                    </div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Status</div>
                    <div class="detail-value">
                        @php
                            // Show the ACTUAL production stage (same as manager list tagging), not a generic label
                            $stageRaw = $sale->production_stage ?: (match($sale->kanban_status ?? 'new') {
                                'new' => 'HOLD',
                                'sample_approval' => 'FOR SAMPLE',
                                'design' => 'FOR FORMAT',
                                'production' => 'PRINTING',
                                'quality_check' => 'QA',
                                'ready_for_delivery' => 'DISPATCH',
                                'delivered' => 'UNPAID',
                                'completed' => 'DONE',
                                default => 'HOLD',
                            });
                            $dispatched = in_array($stageRaw, ['DISPATCH', 'UNPAID', 'DONE']);
                            $stageLabels = [
                                'FOR SAMPLE' => 'For Sample',
                                'FOR APPROVAL' => 'For Approval',
                                'FOR FORMAT' => 'For Format',
                                'PRINTING' => 'Printing',
                                'PRESSING' => 'Pressing',
                                'CUTTING' => 'Cutting',
                                'SEWING' => 'Sewing',
                                'QA' => 'QA',
                                'HOLD' => 'Hold',
                                'DISPATCH' => 'Dispatched',
                                'UNPAID' => 'Delivered (Unpaid)',
                                'DONE' => 'Done',
                            ];
                            $stageLabel = $stageLabels[$stageRaw] ?? ucwords(strtolower(str_replace('_', ' ', $stageRaw)));
                        @endphp
                        @if($dispatched)
                            <span class="badge bg-success"><i class="fas fa-truck"></i> {{ $stageLabel }}</span>
                        @else
                            <span class="badge bg-info text-dark"><i class="fas fa-print"></i> {{ $stageLabel }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer actions -->
        <div class="sale-card-footer">
            <a href="{{ route('sales.prototype.show', $sale->id) }}" class="action-btn">
                <i class="fas fa-eye"></i> View Details
            </a>
            <button type="button" class="action-btn progress-btn" onclick="openProgress({{ $sale->id }}, this)" title="What's happening in production">
                <i class="fas fa-wave-square"></i> Progress
            </button>
            @if(!empty($sale->time_requested_at))
                @if(!empty($sale->needed_by))
                    <button type="button" class="action-btn" style="border-color:#10b981;color:#10b981;line-height:1.3;" data-bs-toggle="modal" data-bs-target="#timeModal{{ $sale->id }}" title="Needed time set — click to change">
                        <i class="fas fa-calendar-day"></i> {{ \Carbon\Carbon::parse($sale->needed_by)->format('M d, Y') }}<br><i class="fas fa-clock"></i> {{ \Carbon\Carbon::parse($sale->needed_by)->format('g:i A') }}
                    </button>
                @else
                    <button type="button" class="action-btn primary" style="animation:pulse-warn 1.5s infinite;" data-bs-toggle="modal" data-bs-target="#timeModal{{ $sale->id }}" title="Manager asked: what time is this project needed?">
                        <i class="fas fa-clock"></i> Set Time ⏰
                    </button>
                @endif
            @endif
            @if(($sale->balance_due_computed ?? 0) > 0)
            <button type="button" class="action-btn primary" data-bs-toggle="modal" data-bs-target="#payBalanceModal{{ $sale->id }}">
                <i class="fas fa-money-bill-wave"></i> Pay Balance
            </button>
            @endif
            @if(in_array($sale->payment_status ?? '', ['pending', 'po']) && $sale->payment_screenshot_path)
            <button class="action-btn" onclick="showScreenshot('{{ $sale->payment_screenshot_path }}')">
                <i class="fas fa-image"></i> {{ $sale->payment_status === 'po' ? 'View P.O. Form' : 'View Proof' }}
            </button>
            @endif
            @if(in_array($sale->payment_status ?? '', ['pending', 'reject_pending', 'edit_pending']))
            @php $verifyCount = $verificationCounts[$sale->id] ?? 0; @endphp
            <button type="button" class="action-btn notify-verifier-btn" data-sale-id="{{ $sale->id }}" data-sale-number="{{ $sale->sales_number }}" onclick="notifyVerifier(this)" title="Notify the verifier to check this pending payment (max once every 24h)">
                <i class="fas fa-bell"></i> Notify Verifier @if($verifyCount > 1) ×{{ $verifyCount }}@endif
            </button>
            @endif
            @php
                // Recompute dispatch state (same logic as Status badge) so the button can be gated
                $delayStageRaw = $sale->production_stage ?: (match($sale->kanban_status ?? 'new') {
                    'new' => 'HOLD',
                    'sample_approval' => 'FOR SAMPLE',
                    'design' => 'FOR FORMAT',
                    'production' => 'PRINTING',
                    'quality_check' => 'QA',
                    'ready_for_delivery' => 'DISPATCH',
                    'delivered' => 'UNPAID',
                    'completed' => 'DONE',
                    default => 'HOLD',
                });
                $delayDispatched = in_array($delayStageRaw, ['DISPATCH', 'UNPAID', 'DONE']);
                $delayLocked = !$isDelayed || $delayDispatched;
                $delayLockReason = $delayDispatched
                    ? 'For Dispatch/Done na ang order — hindi na pwedeng i-delay'
                    : 'Hindi pa lagpas sa due date — hindi pa pwedeng i-delay';
            @endphp
            @if($sale->is_delayed)
                <span class="action-btn" style="border-color:#dc3545;color:#dc3545;cursor:default;">
                    <i class="fas fa-exclamation-triangle"></i> Delayed
                </span>
            @else
                <button type="button" class="action-btn" style="border-color:#dc3545;color:#dc3545;{{ $delayLocked ? 'opacity:0.45;cursor:not-allowed;' : '' }}" {{ $delayLocked ? 'disabled' : '' }} data-bs-toggle="modal" data-bs-target="#delayConfirmModal{{ $sale->id }}" title="{{ $delayLocked ? $delayLockReason : 'Mark this order as delayed' }}">
                    <i class="fas fa-exclamation-triangle"></i> Mark Delayed
                </button>
            @endif
        </div>
    </div>

    <!-- Mark Delayed Confirm Modal -->
    @if(!$delayLocked && !$sale->is_delayed)
    <div class="modal fade" id="delayConfirmModal{{ $sale->id }}" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('sales.team.delay', $sale->id) }}" class="delay-form">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-exclamation-triangle text-danger me-2"></i>Confirm Delay</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-0">Sure ka bang <strong>delayed</strong> ang order na ito?</p>
                        <p class="text-muted small mb-0 mt-1">{{ $sale->sales_number }}</p>
                        <p class="text-danger small mt-2 mb-0">⚠️ Kapag na-confirm, lalabas ito bilang <strong>DELAYED</strong> sa unahan ng manager order list.</p>
                        <hr>
                        <label class="form-label fw-bold small"><i class="fas fa-comment-dots me-1"></i>Feedback / Reason (opsyonal pero recommended)</label>
                        <textarea class="form-control form-control-sm delay-feedback" name="feedback" rows="2" placeholder="Hal. sabi ng customer... / dahil sa supplier... / revision needed..."></textarea>
                        <div class="d-flex flex-wrap gap-1 mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary delay-quick" style="font-size:11px;">👤 Customer requested</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary delay-quick" style="font-size:11px;">📦 Supplier delay</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary delay-quick" style="font-size:11px;">🎨 Revision needed</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary delay-quick" style="font-size:11px;">🖨️ Printing issue</button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger"><i class="fas fa-check"></i> Yes, Delayed</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    <!-- Set Needed Time Modal (manager requested) -->
    @if(!empty($sale->time_requested_at))
    <div class="modal fade" id="timeModal{{ $sale->id }}" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('sales.team.submit-time', $sale->id) }}" class="time-form">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-clock text-primary me-2"></i>Set Needed Time</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-1">Anong oras kailangan ang project na ito?</p>
                        <p class="text-muted small mb-0">{{ $sale->sales_number }}</p>
                        @if(!empty($sale->needed_by))
                            <p class="text-success small mt-2 mb-0"><i class="fas fa-check-circle"></i> Kasalukuyang set: <strong>{{ \Carbon\Carbon::parse($sale->needed_by)->format('M d, Y') }}</strong> · <strong>{{ \Carbon\Carbon::parse($sale->needed_by)->format('g:i A') }}</strong> — pwede mong palitan.</p>
                        @endif
                        <hr>
                        <label class="form-label fw-bold small"><i class="fas fa-calendar-alt me-1"></i>Date &amp; Time Needed</label>
                        <div class="d-flex gap-2">
                            <div style="flex:1;">
                                <label class="form-label small text-muted mb-1">📅 Date</label>
                                <input type="date" name="needed_date" class="form-control" value="{{ !empty($sale->needed_by) ? \Carbon\Carbon::parse($sale->needed_by)->format('Y-m-d') : \Carbon\Carbon::now()->addDay()->format('Y-m-d') }}" required>
                            </div>
                            <div style="flex:1;">
                                <label class="form-label small text-muted mb-1">🕐 Time</label>
                                <input type="time" name="needed_time" class="form-control" value="{{ !empty($sale->needed_by) ? \Carbon\Carbon::parse($sale->needed_by)->format('H:i') : '17:00' }}" required>
                            </div>
                        </div>
                        <small class="text-muted">Piliin ang araw at oras kung kailan dapat handa ang project.</small>
                        <label class="form-label fw-bold small mt-3"><i class="fas fa-comment-alt me-1"></i>Reason / Note <span class="text-danger">*</span></label>
                        <textarea name="time_note" class="form-control" rows="3" placeholder="Bakit ito ang needed date/time? (hal. rush order, may event, pinaghahandaan...)" required>{{ $sale->time_note ?? '' }}</textarea>
                        <small class="text-muted">Ipaliwanag nang maikli ang dahilan — makikita ito ng Manager sa Set Time List at pwede niyang i-arrange depende sa bigat ng reason.</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Save Time</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    <!-- Pay Balance Modal -->
    <div class="modal fade" id="payBalanceModal{{ $sale->id }}" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('sales.prototype.agent.payment.store', $sale->id) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-credit-card me-2"></i>Pay Balance — {{ $sale->sales_number }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        @php
                            $remainingAmt = $sale->balance_due_computed ?? 0;
                            $netPaidAmt = $sale->net_paid ?? 0;
                        @endphp
                        <div class="row g-3">
                            <!-- Summary -->
                            <div class="col-12">
                                <div class="bg-light p-3 rounded d-flex justify-content-around text-center">
                                    <div>
                                        <small class="text-muted d-block">Total</small>
                                        <strong>₱{{ number_format($sale->total_amount ?? 0, 2) }}</strong>
                                    </div>
                                    <div>
                                        <small class="text-muted d-block">Paid</small>
                                        <strong class="text-success">₱{{ number_format($netPaidAmt, 2) }}</strong>
                                    </div>
                                    <div>
                                        <small class="text-muted d-block">Balance</small>
                                        <strong class="text-danger">₱{{ number_format($remainingAmt, 2) }}</strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Amount -->
                            <div class="col-md-6">
                                <label class="form-label">Payment Amount <span class="text-danger">*</span></label>
                                <input type="number" name="payment_amount" class="form-control pay-balance-amount" step="0.01" min="0.01" max="{{ $remainingAmt }}" value="{{ $remainingAmt }}" required>
                                <input type="hidden" name="payment_type" class="pay-balance-type" value="fullpayment">
                            </div>

                            <!-- Date -->
                            <div class="col-md-6">
                                <label class="form-label">Payment Date <span class="text-danger">*</span></label>
                                <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                            </div>

                            <!-- Account -->
                            <div class="col-md-6">
                                <label class="form-label">Payment Account <span class="text-danger">*</span></label>
                                <select name="payment_account_id" class="form-select" required>
                                    <option value="">Select account...</option>
                                    @foreach(\App\Models\PaymentAccount::where('is_active', true)->get() as $acct)
                                        <option value="{{ $acct->id }}">{{ $acct->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Reference -->
                            <div class="col-md-6">
                                <label class="form-label">Reference Number</label>
                                <input type="text" name="reference_number" class="form-control" placeholder="Transaction ref number">
                            </div>

                            <!-- Screenshot -->
                            <div class="col-12">
                                <label class="form-label">Payment Screenshot / Proof</label>
                                <input type="file" name="payment_screenshot" class="form-control" accept="image/*">
                            </div>

                            <!-- Notes -->
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="2" placeholder="Optional notes"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-check me-1"></i>Submit Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @empty
    <div class="empty-state">
        <i class="fas fa-inbox"></i>
        <h3>No sales yet</h3>
        <p>Start by adding your first sale!</p>
        <a href="{{ route('sales.prototype.create') }}" class="action-btn primary" style="padding:0.6rem 1.5rem;">
            <i class="fas fa-plus"></i> Add New Sale
        </a>
    </div>
    @endforelse

</div>

<!-- Urgent Notification Response Modal -->
<div class="modal fade" id="urgentResponseModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background:#fef2f2;border-bottom:1px solid #fecaca;">
                <h5 class="modal-title" style="color:#b91c1c;"><i class="fas fa-exclamation-triangle me-2"></i>Urgent Notification</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="urgentNotifBox" class="mb-3 p-3 rounded" style="background:#f8fafc;border:1px solid #e2e8f0;">
                    <div id="urgentSaleNumber" style="font-weight:700;color:#1e293b;"></div>
                    <div id="urgentTitle" style="font-weight:600;color:#b91c1c;margin-top:4px;"></div>
                    <div id="urgentMessage" style="font-size:13px;color:#64748b;margin-top:4px;"></div>
                    <div id="urgentFrom" style="font-size:12px;color:#94a3b8;margin-top:6px;"></div>
                </div>
                <label for="urgentResponseText" class="form-label fw-semibold">
                    <i class="fas fa-pen me-1"></i> Bakit hindi pa nagbabayad ang customer? (Why hasn't the customer paid yet?)
                </label>
                <textarea id="urgentResponseText" class="form-control" rows="4" maxlength="1000" placeholder="Type your reason here... Ito ay mapo-post sa Comments section ng sale at makikita ng lahat."></textarea>
                <div class="d-flex justify-content-between mt-1">
                    <small class="text-muted">Posted to the sale's Comments section — visible to everyone.</small>
                    <small class="text-muted"><span id="urgentCharCount">0</span>/1000</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" onclick="skipUrgent()">
                    <i class="fas fa-eye me-1"></i> Silipin lang (Just view)
                </button>
                <button type="button" class="btn btn-danger" id="urgentSubmitBtn" onclick="submitUrgentResponse()">
                    <i class="fas fa-paper-plane me-1"></i> Send Reason
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

<!-- PROGRESS Panel (Andrew 2026-10-21) -->
<div class="modal fade" id="progressModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius:14px;border:none;">
            <div class="modal-header" style="border-bottom:1px solid #f1f5f9;">
                <h5 class="modal-title" style="font-weight:800;"><i class="fas fa-wave-square" style="color:#0ea5e9;"></i> Production Progress</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="progressPanel" style="min-height:220px;">
                <div style="text-align:center;padding:2rem;color:#94a3b8;"><i class="fas fa-spinner fa-spin"></i> Loading…</div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
function toggleNotifPanel() {
    var panel = document.getElementById('notifPanel');
    panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
}

// Urgent notifications queue (2nd reminder+, unread, not yet responded)
@php
$urgentQueueJs = $urgentNotifications->map(function ($n) {
    return [
        'id' => $n->id,
        'sale_id' => $n->sale_id,
        'sale_number' => $n->sale->sales_number ?? ('Sale #' . $n->sale_id),
        'title' => $n->title,
        'message' => $n->message,
        'from' => $n->fromUser->display_label ?? 'Manager',
        'reminder_count' => $n->reminder_count ?? 1,
        'time' => $n->created_at ? $n->created_at->diffForHumans() : '',
    ];
})->values();
@endphp
var urgentQueue = @json($urgentQueueJs);
var urgentIndex = 0;
var currentUrgentId = null;

function openUrgentById(id) {
    for (var i = 0; i < urgentQueue.length; i++) {
        if (urgentQueue[i].id === id) {
            fillUrgentModal(urgentQueue[i]);
            currentUrgentId = id;
            var modalEl = document.getElementById('urgentResponseModal');
            var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();
            return false;
        }
    }
    return true; // not in queue → allow normal navigation
}

function fillUrgentModal(n) {
    document.getElementById('urgentSaleNumber').textContent = '🧾 ' + n.sale_number;
    document.getElementById('urgentTitle').textContent = n.title;
    document.getElementById('urgentMessage').textContent = n.message;
    document.getElementById('urgentFrom').textContent = 'From: ' + n.from + ' • Reminder #' + n.reminder_count + ' • ' + n.time;
    document.getElementById('urgentResponseText').value = '';
    document.getElementById('urgentCharCount').textContent = '0';
}

function showNextUrgent() {
    while (urgentIndex < urgentQueue.length) {
        var n = urgentQueue[urgentIndex];
        urgentIndex++;
        if (n) {
            fillUrgentModal(n);
            currentUrgentId = n.id;
            var modalEl = document.getElementById('urgentResponseModal');
            var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();
            return;
        }
    }
}

function submitUrgentResponse() {
    var btn = document.getElementById('urgentSubmitBtn');
    var text = document.getElementById('urgentResponseText').value.trim();
    if (!text) {
        showToastMsg('⚠️ Please type your reason first.', 'warn');
        return;
    }
    if (!currentUrgentId) return;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';

    fetch('{{ route('sales.prototype.respond-urgent', ':ID') }}'.replace(':ID', currentUrgentId), {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ response: text })
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            showToastMsg('✅ ' + data.message);
            var modalEl = document.getElementById('urgentResponseModal');
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            currentUrgentId = null;
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showToastMsg('❌ ' + (data.message || 'Error sending response'), 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i> Send Reason';
        }
    })
    .catch(function() {
        showToastMsg('❌ Error sending response', 'error');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i> Send Reason';
    });
}

function skipUrgent() {
    // Just viewed → mark as read so it doesn't nag again, but leave unresponded
    if (currentUrgentId) {
        markNotifRead(currentUrgentId);
        currentUrgentId = null;
    }
    showToastMsg('👀 Marked as viewed. The notifier will see it was not answered yet.');
}

// Auto-open modal when there are urgent notifications needing a response
document.addEventListener('DOMContentLoaded', function() {
    if (urgentQueue.length > 0) {
        setTimeout(showNextUrgent, 600);
    }
    var ta = document.getElementById('urgentResponseText');
    if (ta) {
        ta.addEventListener('input', function() {
            document.getElementById('urgentCharCount').textContent = ta.value.length;
        });
    }
});

document.addEventListener('click', function(e) {
    var panel = document.getElementById('notifPanel');
    if (panel && !e.target.closest('.notif-wrap')) {
        panel.style.display = 'none';
    }
});

function markNotifRead(id) {
    fetch('{{ route('sales.prototype.notification-read', ':ID') }}'.replace(':ID', id), {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Accept': 'application/json'
        }
    });
}

function markAllRead() {
    fetch('{{ route('sales.prototype.notifications-read-all') }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content,
            'Accept': 'application/json'
        }
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            document.querySelectorAll('.notif-wrap [style*="background:#eff6ff"]').forEach(function(el) {
                el.style.background = '#fff';
            });
            var badge = document.querySelector('.notif-badge');
            if (badge) badge.remove();
            location.reload();
        }
    });
}

function showMockup(src) {
    const win = window.open('', '_blank', 'width=800,height=900');
    if (!win) { alert('Popup blocked. Please allow popups to view mockups.'); return; }
    win.document.write(`
        <html><head><title>Mockup Preview</title>
        <style>body{margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#0f172a;}
        img{max-width:95vw;max-height:95vh;object-fit:contain;border-radius:8px;box-shadow:0 4px 24px rgba(0,0,0,0.4);}</style>
        </head><body><img src="${src}" alt="Mockup"/></body></html>
    `);
}

function showScreenshot(path) {
    const win = window.open('', '_blank', 'width=600,height=700');
    if (!win) { alert('Popup blocked. Please allow popups to view payment proofs.'); return; }
    win.document.write(`
        <html><head><title>Payment Proof</title>
        <style>body{margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#f1f5f9;}
        img{max-width:100%;max-height:100vh;object-fit:contain;border-radius:8px;box-shadow:0 4px 24px rgba(0,0,0,0.12);}</style>
        </head><body><img src="${path}" alt="Payment Screenshot"/></body></html>
    `);
}

function notifyVerifier(btn) {
    var saleId = btn.getAttribute('data-sale-id');
    var saleNumber = btn.getAttribute('data-sale-number');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';

    fetch('{{ route('sales.prototype.notify-verifier', ':ID') }}'.replace(':ID', saleId), {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({})
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            showToastMsg('✅ ' + data.message);
            btn.innerHTML = '<i class="fas fa-check"></i> Notified';
            btn.style.borderColor = '#16a34a';
            btn.style.color = '#16a34a';
            setTimeout(function() { location.reload(); }, 1500);
        } else if (data.cooldown) {
            showToastMsg('⏳ ' + data.message, 'warn');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-bell"></i> Notify Verifier';
        } else {
            showToastMsg('❌ ' + (data.message || 'Error notifying verifier'), 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-bell"></i> Notify Verifier';
        }
    })
    .catch(function() {
        showToastMsg('❌ Error notifying verifier', 'error');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-bell"></i> Notify Verifier';
    });
}

function showToastMsg(msg, type) {
    var container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.style.cssText = 'position:fixed;top:16px;right:16px;z-index:99999;display:flex;flex-direction:column;gap:8px;';
        document.body.appendChild(container);
    }
    var el = document.createElement('div');
    var bg = type === 'error' ? '#dc2626' : (type === 'warn' ? '#d97706' : '#16a34a');
    el.style.cssText = 'background:' + bg + ';color:#fff;padding:10px 16px;border-radius:8px;font-size:13px;font-weight:600;box-shadow:0 4px 16px rgba(0,0,0,0.2);max-width:340px;';
    el.textContent = msg;
    container.appendChild(el);
    setTimeout(function() { el.remove(); }, 4000);
}
// Alias: the time-form/delay handlers call showToast() — point it to showToastMsg()
window.showToast = window.showToast || showToastMsg;

// Auto-set payment_type: fullpayment when amount >= remaining, else additional
function wirePayBalanceType() {
    document.querySelectorAll('.pay-balance-amount').forEach(function(input) {
        var typeInput = input.closest('form').querySelector('.pay-balance-type');
        var maxVal = parseFloat(input.max) || 0;
        if (!typeInput) return;
        var update = function() {
            var val = parseFloat(input.value) || 0;
            typeInput.value = (val >= maxVal - 0.001) ? 'fullpayment' : 'additional';
        };
        input.addEventListener('input', update);
        update();
    });
}
document.addEventListener('DOMContentLoaded', wirePayBalanceType);

// Mark Delayed form — submit via AJAX, then refresh so the Delayed badge shows
function wireDelayForms() {
    // Quick-suggest buttons: append their label to the feedback textarea
    document.querySelectorAll('.delay-quick').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var modal = btn.closest('.modal');
            var ta = modal ? modal.querySelector('.delay-feedback') : null;
            if (!ta) return;
            var val = btn.textContent.trim().replace(/^[^\u1000-\uFFFF\w]+/, ''); // strip leading emoji
            val = btn.textContent.trim();
            var current = ta.value.trim();
            ta.value = current ? current + '; ' + val : val;
            ta.focus();
        });
    });
    document.querySelectorAll('.delay-form').forEach(function(form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = form.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]') ? form.querySelector('input[name="_token"]').value : '',
                    'Accept': 'application/json'
                },
                body: new FormData(form)
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    showToast('✅ Marked as delayed — lalabas sa unahan ng manager list');
                    setTimeout(function() { location.reload(); }, 800);
                } else {
                    showToast('Error: ' + (data.message || 'unknown'), 'error');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check"></i> Yes, Delayed';
                }
            })
            .catch(function() {
                showToast('Network error', 'error');
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check"></i> Yes, Delayed';
            });
        });
    });
    document.querySelectorAll('.time-form').forEach(function(form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var dateVal = form.querySelector('input[name="needed_date"]');
            var timeVal = form.querySelector('input[name="needed_time"]');
            if (dateVal && timeVal && (!dateVal.value || !timeVal.value)) {
                showToast('Piliin ang date at time', 'error');
                return;
            }
            // Reason/note ay mandatory — bawal ang walang reason (Andrew 2026-10-06).
            // Hinaharang din ang puro espasyo lang (trim check).
            var noteVal = form.querySelector('textarea[name="time_note"], input[name="time_note"]');
            if (!noteVal || !noteVal.value.trim()) {
                showToast('Kailangan maglagay ng reason bago i-send — bawal ang walang reason.', 'error');
                if (noteVal) noteVal.focus();
                return;
            }
            var btn = form.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            var fd = new FormData(form);
            if (dateVal && timeVal) {
                // Combine date + time into the needed_by field the server expects
                fd.delete('needed_date');
                fd.delete('needed_time');
                fd.append('needed_by', dateVal.value + ' ' + timeVal.value);
            }
            fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]') ? form.querySelector('input[name="_token"]').value : '',
                    'Accept': 'application/json'
                },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    showToast('✅ ' + (data.message || 'Needed time saved!'));
                    setTimeout(function() { location.reload(); }, 800);
                } else {
                    showToast('Error: ' + (data.message || 'unknown'), 'error');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check"></i> Save Time';
                }
            })
            .catch(function() {
                showToast('Network error', 'error');
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check"></i> Save Time';
            });
        });
    });
}
document.addEventListener('DOMContentLoaded', wireDelayForms);

// ===== PROGRESS panel (Andrew 2026-10-21) =====
function pgEsc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}
function pgDate(v) {
    if (!v) return '—';
    var d = new Date(String(v).replace(' ', 'T'));
    if (isNaN(d)) return pgEsc(v);
    return d.toLocaleString('en-PH', { month:'short', day:'numeric', hour:'numeric', minute:'2-digit' });
}
function slipNote(label, v, stage) {
    var st = String(stage || '').toUpperCase();
    if (!v.total) {
        return '<div class="pg-sub" style="color:#94a3b8;">Wala pang checklist na naitala dito.</div>';
    }
    var rowsLeft = Math.max(0, v.total - v.done);
    var pcsLeft = Math.max(0, (v.pcs_total || 0) - (v.pcs_done || 0));

    if (rowsLeft === 0) {
        var msg = '';
        if (label === 'GA') {
            msg = 'Completo na sa GA — tapos na ang gawa, susunod na ang QA1.';
        } else if (label === 'QA1') {
            if (st === 'SEWING') {
                msg = 'Completo na sa QA1, naka-tag pa na SEWING — possible tinatahi na lahat, wait mo na lang ma-QA.';
            } else if (st === 'QA') {
                msg = 'Completo na sa QA1 at QA na ang tag — hinihintay na lang ang QA2/final check.';
            } else {
                msg = 'Completo na sa QA1 — wait mo na lang ang QA2.';
            }
        } else if (label === 'QA2') {
            msg = (st === 'DISPATCH' || st === 'UNPAID' || st === 'DONE')
                ? 'Completo na sa QA2 — tapos na sa production, for dispatch/delivery na.'
                : 'Completo na sa QA2 — wait mo na lang i-move sa DISPATCH.';
        } else {
            msg = 'Completo na sa ' + label + '.';
        }
        return '<div class="pg-sub ok"><i class="fas fa-check-circle"></i> ' + pgEsc(msg) + '</div>';
    }

    var txt = 'Kulang pa ng ' + rowsLeft + ' row' + (rowsLeft > 1 ? 's' : '');
    if (pcsLeft > 0) txt += ' (' + pcsLeft + ' pcs)';
    var extra = '';
    if (!v.done) {
        extra = ' — wala pang nasimulan dito.';
    } else if (label === 'GA') {
        extra = ' — ginagawa pa lang, hindi pa tapos ang production.';
    } else if (label === 'QA1') {
        extra = ' — hindi pa tapos ang quality check.';
    } else if (label === 'QA2') {
        extra = ' — hinihintay pa ang final check.';
    }
    return '<div class="pg-sub warn"><i class="fas fa-hourglass-half"></i> ' + pgEsc(txt + extra) + '</div>';
}
function openProgress(id, btn) {
    var body = document.getElementById('progressPanel');
    body.innerHTML = '<div style="text-align:center;padding:2rem;color:#94a3b8;"><i class="fas fa-spinner fa-spin"></i> Loading…</div>';
    var modal = new bootstrap.Modal(document.getElementById('progressModal'));
    modal.show();
    fetch('/sales/prototype/' + id + '/progress', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    .then(function (r) { return r.json(); })
    .then(function (d) {
        if (!d.success) { body.innerHTML = '<div class="alert alert-danger">' + pgEsc(d.message || 'Error') + '</div>'; return; }
        var s = d.sale, c = d.counts || {}, bj = d.backjob || {};
        var html = '';
        html += '<div class="pg-head">';
        html += '<div class="pg-thumb">' + (s.mockup_url ? '<img src="' + pgEsc(s.mockup_url) + '" alt="mockup">' : '<i class="fas fa-image" style="color:#cbd5e1;font-size:1.4rem;"></i>') + '</div>';
        html += '<div style="flex:1;min-width:0;">';
        html += '<div style="font-weight:800;font-size:1rem;">' + pgEsc(s.sales_number) + '</div>';
        html += '<div style="font-size:.85rem;color:#64748b;">' + pgEsc(s.customer) + (s.agent ? ' · ' + pgEsc(s.agent) : '') + '</div>';
        html += '<div style="margin-top:.45rem;display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;">';
        html += '<span class="pg-stage">' + pgEsc(s.stage) + '</span>';
        if (s.priority) html += '<span style="background:#fef3c7;color:#92400e;font-weight:700;font-size:.75rem;padding:.25rem .6rem;border-radius:999px;">Prio ' + pgEsc(s.priority) + '</span>';
        if (s.needed_by) html += '<span style="background:#f1f5f9;color:#475569;font-size:.75rem;padding:.25rem .6rem;border-radius:999px;"><i class="far fa-clock"></i> ' + pgDate(s.needed_by) + '</span>';
        html += '</div></div></div>';

        // last movement (+ paliwanag ng stage)
        html += '<div class="pg-sect"><div class="pg-lbl">Last Movement</div>';
        if (d.last_move) {
            html += '<div class="pg-kv"><span>' + pgEsc(d.last_move.from || '—') + ' → <b>' + pgEsc(d.last_move.to || '—') + '</b></span><span style="color:#64748b;">' + pgDate(d.last_move.at) + '</span></div>';
            if (d.last_move.by) html += '<div class="pg-kv"><span style="color:#64748b;">by</span><span>' + pgEsc(d.last_move.by) + '</span></div>';
        } else {
            html += '<div class="pg-kv"><span style="color:#94a3b8;">Wala pang stage movement na naitala</span></div>';
        }
        if (d.stage_note) {
            html += '<div class="pg-note"><i class="fas fa-info-circle"></i> ' + pgEsc(d.stage_note) + '</div>';
        }
        html += '</div>';

        // production slip progress
        var rows = [['GA', c.ga], ['QA1', c.qa1], ['QA2', c.qa2]];
        var any = rows.some(function (r) { return r[1] && r[1].total > 0; });
        html += '<div class="pg-sect"><div class="pg-lbl">Production Slip</div>';
        if (!any) {
            html += '<div style="font-size:.83rem;color:#94a3b8;">Wala pang checklist na naitala.</div>';
        } else {
            rows.forEach(function (r) {
                var v = r[1] || {done:0,total:0,pcs_done:0,pcs_total:0};
                var pct = v.total ? Math.round((v.done / v.total) * 100) : 0;
                html += '<div style="margin-bottom:.7rem;">';
                html += '<div class="pg-kv"><b>' + r[0] + '</b><span>' + v.done + '/' + v.total + ' rows · ' + v.pcs_done + '/' + v.pcs_total + ' pcs</span></div>';
                html += '<div class="pg-bar"><span style="width:' + pct + '%;"></span></div>';
                html += slipNote(r[0], v, s.stage);
                html += '</div>';
            });
        }
        html += '</div>';

        // WH → CLASS schedule + backjob cutoff explanation (Andrew 2026-10-22)
        if (d.wh_class) {
            var w = d.wh_class;
            html += '<div class="pg-sect"><div class="pg-lbl">🚚 WH → CLASS</div>';
            html += '<div class="pg-kv"><span>Naka-schedule</span><b>' + pgEsc(w.scheduled_label) + '</b></div>';
            html += '<div class="pg-kv"><span>Travel time</span><span>' + pgEsc(w.travel_label) + ' → dating ~' + pgEsc(w.arrival_label) + '</span></div>';
            html += '<div class="pg-kv"><span>Backjob bago ang cutoff</span><span>GA done ' + (w.ga_done || 0) + ' / ' + (w.total || 0) + ' · QA verified ' + (w.qa_verified || 0) + ' / ' + (w.total || 0) + '</span></div>';
            if (w.note) html += '<div class="pg-kv"><span>Note</span><span>' + pgEsc(w.note) + '</span></div>';
            var wWarn = (w.pending_ga > 0) ? 'warn' : ((w.pending_qa > 0) ? 'warn' : '');
            html += '<div class="pg-note ' + wWarn + '"><i class="fas fa-truck"></i> ' + pgEsc(w.headline) + '</div>';
            html += '<div class="pg-kv" style="margin-top:.45rem;"><span>Backjob arrival</span><b style="color:' + (w.arrived ? '#047857' : '#b45309') + ';">' + (w.arrived ? 'Dumating ' + pgEsc(w.ack_label) : 'Hindi pa dumating') + '</b></div>';
            html += '<div class="pg-note ' + (w.arrived ? '' : 'warn') + '"><i class="fas fa-box-open"></i> ' + pgEsc(w.arrival_note) + '</div>';
            html += '</div>';
        }

        // backjob
        html += '<div class="pg-sect"><div class="pg-lbl">Backjob</div>';
        if (!bj.active && !bj.waiting_qa) {
            html += '<div style="font-size:.83rem;color:#16a34a;font-weight:600;">✓ Walang active backjob</div>';
        } else {
            html += '<div class="pg-kv" style="margin-bottom:.4rem;"><span>Active</span><b>' + (bj.active || 0) + '</b></div>';
            html += '<div class="pg-kv" style="margin-bottom:.5rem;"><span>Waiting QA</span><b>' + (bj.waiting_qa || 0) + '</b></div>';
            (bj.items || []).slice(0, 5).forEach(function (it) {
                var lbl = it.state === 'waiting_qa' ? '⏳ Waiting QA' : (it.state === 'verified' ? '✓ Verified' : '🔧 Active');
                html += '<div class="pg-bj ' + pgEsc(it.state) + '">';
                html += '<div><b>' + pgEsc(lbl) + '</b> · ' + pgEsc(it.project) + '</div>';
                html += '<div class="pg-hist">';
                if (it.at) html += '<div><i class="far fa-clock"></i> Created: ' + pgDate(it.at) + '</div>';
                if (it.done_at) html += '<div><i class="fas fa-check"></i> GA done: ' + pgDate(it.done_at) + '</div>';
                if (it.verified_at) html += '<div><i class="fas fa-check-double"></i> QA verified: ' + pgDate(it.verified_at) + '</div>';
                if (it.done_at && !it.verified_at) html += '<div style="opacity:.75;"><i class="fas fa-hourglass-half"></i> Hinihintay pa ang QA</div>';
                html += '</div></div>';
            });
        }
        if (bj.last_at) {
            html += '<div class="pg-kv" style="margin-top:.5rem;"><span>Last backjob na tapos</span><b>' + pgEsc(bj.last_at) + '</b></div>';
        }
        html += '</div>';

        html += '<div class="pg-sect" style="display:flex;gap:.5rem;flex-wrap:wrap;">';
        html += '<a href="' + pgEsc(d.show_url) + '" class="action-btn" target="_blank"><i class="fas fa-eye"></i> Open Order</a>';
        html += '<a href="' + pgEsc(d.print_slip_url) + '" class="action-btn" target="_blank"><i class="fas fa-print"></i> Print Slip</a>';
        html += '</div>';

        body.innerHTML = html;
    })
    .catch(function () { body.innerHTML = '<div class="alert alert-danger">Hindi ma-load ang progress. Subukan ulit.</div>'; });
}
</script>
@endpush
