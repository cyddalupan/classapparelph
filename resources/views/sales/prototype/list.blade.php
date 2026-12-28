@extends('layouts.app')

@section('title', 'Manager List — All Orders')

@push('styles')
<style>
    /* Allow wide table to shrink flex parents so the page itself never scrolls horizontally */
    .main-content, .content-area { min-width: 0; }

    .pipeline-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    .pipeline-table th {
        background: #f8f9fa;
        padding: 10px 12px;
        text-align: left;
        font-weight: 600;
        border-bottom: 2px solid #dee2e6;
        white-space: nowrap;
        position: sticky;
        top: 0;
        z-index: 5;
    }
    .pipeline-table td {
        padding: 12px;
        border-bottom: 1px solid #eee;
        vertical-align: middle;
    }
    .pipeline-table tr:hover td {
        background: #f0f7ff;
    }
    .pipeline-table tr {
        cursor: pointer;
    }

    /* Pipeline line */
    .pipeline {
        display: flex;
        align-items: center;
        gap: 0;
        min-width: 320px;
    }
    .pipeline-step {
        display: flex;
        align-items: center;
    }
    .pipeline-dot {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        border: 2px solid #ccc;
        background: #fff;
        flex-shrink: 0;
        transition: all 0.2s;
    }
    .pipeline-dot.completed {
        background: #28a745;
        border-color: #28a745;
    }
    .pipeline-dot.active {
        background: #007bff;
        border-color: #007bff;
        box-shadow: 0 0 0 3px rgba(0,123,255,0.25);
    }
    .pipeline-dot.completed.active {
        background: #28a745;
        border-color: #28a745;
        box-shadow: 0 0 0 3px rgba(40,167,69,0.25);
    }
    .pipeline-line {
        width: 24px;
        height: 2px;
        background: #ccc;
        flex-shrink: 0;
    }
    .pipeline-line.completed {
        background: #28a745;
    }

    /* Production check mini-counts (GA/QA1/QA2) sa ilalim ng progress meter */
    .prod-check-mini { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 3px; font-size: 9.5px; line-height: 1.2; }
    .prod-check-mini span { padding: 1px 4px; border-radius: 4px; background: #f1f5f9; color: #475569; white-space: nowrap; }
    /* (2026-12-09, Andrew) Knitted CUFFS/COLLAR badge sa Progress column — read-only reminder. */
    .knit-mini { display: flex; flex-wrap: wrap; gap: 3px; margin-top: 3px; }
    .knit-mini .knit { font-size: 9.5px; font-weight: 700; letter-spacing: .02em; padding: 2px 6px; border-radius: 5px;
        background: #ede9fe; color: #5b21b6; border: 1px solid #c4b5fd; white-space: nowrap; line-height: 1.3; }
    .prod-check-mini .pc-ga  { background: #e2e8f0; color: #334155; }
    .prod-check-mini .pc-qa1 { background: #cff4fc; color: #055160; }
    .prod-check-mini .pc-qa2 { background: #d1e7dd; color: #0a3622; }
    /* "Complete" badge — lumalabas kapag tapos na ang GA at QA1 (lahat ng row na-check) */
    .bj-ack-badge { display: inline-flex; align-items: center; gap: 4px; margin-top: 5px; font-size: 10px; font-weight: 700; padding: 3px 9px; border-radius: 10px; border: 1px dashed #d97706; background: #fffbeb; color: #b45309; cursor: pointer; line-height: 1.3; text-align: left; }
    .bj-ack-badge:hover { background: #fef3c7; }
    .bj-ack-badge.done { border: 1px solid #059669; background: #ecfdf5; color: #047857; cursor: default; }
    .prod-complete-badge { display: inline-flex; align-items: center; gap: 4px; margin-top: 4px; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 10px; background: #059669; color: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.12); }

    /* Dept badge */
    .dept-badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 600;
        color: #fff;
    }

    /* Status label */
    .status-label {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 600;
    }

    /* Header area */
    .list-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        flex-wrap: wrap;
        gap: 10px;
        background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 55%, #2563eb 100%);
        border-radius: 14px;
        padding: 20px 24px;
        box-shadow: 0 4px 16px rgba(30, 58, 138, 0.25);
        position: relative;
        overflow: hidden;
    }
    .list-header::before {
        content: '';
        position: absolute;
        top: -40px;
        right: -40px;
        width: 180px;
        height: 180px;
        background: radial-gradient(circle, rgba(255,255,255,0.12) 0%, transparent 70%);
        pointer-events: none;
    }
    .list-header h2 {
        margin: 0;
        color: #ffffff;
        font-size: 22px;
        font-weight: 700;
        letter-spacing: 0.3px;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .list-header .header-sub {
        color: rgba(255,255,255,0.75);
        font-size: 13px;
        margin-top: 3px;
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    .header-stat {
        background: rgba(255,255,255,0.14);
        padding: 2px 10px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        color: #fff;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .list-actions {
        display: flex;
        gap: 10px;
        align-items: center;
        position: relative;
        z-index: 1;
    }
    .list-actions .btn {
        border-radius: 8px;
        font-weight: 600;
        padding: 8px 16px;
        font-size: 13px;
        transition: all 0.2s ease;
        box-shadow: 0 2px 6px rgba(0,0,0,0.15);
    }
    .list-actions .btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 14px rgba(0,0,0,0.25);
    }
    .btn-kanban {
        background: linear-gradient(135deg, #312e81 0%, #6366f1 100%);
        border: 1px solid rgba(255,255,255,0.25);
        color: #fff !important;
    }
    .btn-kanban:hover {
        background: linear-gradient(135deg, #4338ca 0%, #818cf8 100%);
        color: #fff !important;
    }
    .btn-new-order {
        background: linear-gradient(135deg, #059669 0%, #10b981 100%);
        border: none;
        color: #fff !important;
    }
    .btn-new-order:hover {
        background: linear-gradient(135deg, #047857 0%, #34d399 100%);
        color: #fff !important;
    }
    .list-actions .btn-pending-hdr {
        background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);
        border: none;
        color: #fff !important;
    }
    .list-actions .btn-pending-hdr:hover {
        background: linear-gradient(135deg, #b45309 0%, #fbbf24 100%);
        color: #fff !important;
    }

    /* Search & filter */
    .filter-bar {
        display: flex;
        gap: 10px;
        margin-bottom: 16px;
        flex-wrap: wrap;
        align-items: center;
    }
    .filter-bar input,
    .filter-bar select {
        padding: 6px 12px;
        border: 1px solid #ccc;
        border-radius: 6px;
        font-size: 13px;
    }
    .filter-bar input { min-width: 200px; }

    /* Priority toggle (With Priority) */
    .prio-toggle {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 12px;
        border: 1px solid #ccc;
        border-radius: 6px;
        font-size: 13px;
        background: #fff;
        cursor: pointer;
        white-space: nowrap;
        user-select: none;
    }
    .prio-toggle input { min-width: 0; margin: 0; }

    /* Pending notification styles */
    .pending-count-badge {
        position: absolute;
        top: -8px;
        right: -8px;
        background: #dc3545;
        color: #fff;
        font-size: 11px;
        font-weight: 700;
        min-width: 20px;
        height: 20px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0 5px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
    }
    tr.has-pending {
        border-left: 4px solid #ffc107 !important;
        background: #fffef5 !important;
    }
    tr.has-pending:hover td {
        background: #fff8e1 !important;
    }
    /* SUBCON row — yellow (Andrew 2026-10-08) */
    .pipeline-table tbody tr.subcon-row,
    .pipeline-table tbody tr.subcon-row > td { background: #fff59d !important; }
    tr.subcon-row { border-left: 4px solid #f59e0b !important; }
    .pending-row-badge {
        margin-left: 6px;
        font-size: 12px;
        animation: pulse-notif 2s infinite;
        cursor: pointer;
    }
    @keyframes pulse-notif {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.6; }
    }
    #pendingToggleBtn.active {
        background: #ffca2a;
        box-shadow: 0 0 0 3px rgba(255,193,7,0.4);
    }

    /* Pending Modal */
    .pending-modal-overlay {
        display: none;
        position: fixed;
        z-index: 9999;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.4);
        backdrop-filter: blur(3px);
        animation: fadeIn 0.2s;
    }
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }
    .pending-modal-content {
        background: #fff;
        margin: 60px auto;
        max-width: 640px;
        width: 90%;
        border-radius: 12px;
        box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        overflow: hidden;
        animation: slideUp 0.25s ease-out;
    }
    @keyframes slideUp {
        from { transform: translateY(30px); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }
    .pending-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 18px 24px;
        border-bottom: 1px solid #eee;
        background: #fffdf0;
    }
    .pending-modal-header h4 {
        margin: 0;
        font-size: 17px;
        font-weight: 600;
    }
    .pending-modal-close {
        background: none;
        border: none;
        font-size: 28px;
        cursor: pointer;
        color: #999;
        line-height: 1;
        padding: 0 4px;
    }
    .pending-modal-close:hover {
        color: #333;
    }
    .pending-modal-body {
        padding: 8px;
        max-height: 60vh;
        overflow-y: auto;
    }
    .pending-modal-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 16px;
        border-radius: 10px;
        margin: 4px 0;
        text-decoration: none;
        color: inherit;
        transition: background 0.15s;
        cursor: pointer;
    }
    .pending-modal-item:hover {
        background: #fff8e1;
    }
    .pending-item-left {
        min-width: 130px;
    }
    .pending-item-sale {
        display: block;
        font-weight: 700;
        font-size: 13px;
        color: #0d6efd;
    }
    .pending-item-customer {
        display: block;
        font-size: 11px;
        color: #6c757d;
    }
    .pending-item-summary {
        flex: 1;
        font-size: 12px;
        color: #555;
        line-height: 1.3;
    }
    .pending-item-total {
        text-align: right;
        font-size: 12px;
        white-space: nowrap;
        min-width: 100px;
    }
    .pending-item-arrow {
        color: #ccc;
        font-size: 18px;
        font-weight: 300;
    }
    .pending-modal-item:hover .pending-item-arrow {
        color: #0d6efd;
    }
    /* Priority select — taken numbers: disabled (grey) para sa regular users,
       clickable (amber) para sa Manager/CEO/COO na pwedeng mag-force insert */
    .prio-select option:disabled {
        color: #b0b7c0;
        background: #f1f3f5;
        font-weight: 400;
    }
    .prio-select option[data-taken="1"]:not(:disabled) {
        color: #856404;
        background: #fff3cd;
        font-weight: 600;
    }

    /* Custom Force-Insert Confirm Dialog */
    .prio-confirm-overlay {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 12000;
        background: rgba(15,23,42,0.55);
        backdrop-filter: blur(4px);
        align-items: center;
        justify-content: center;
    }
    .prio-confirm-overlay.show {
        display: flex;
        animation: prioFade .18s ease;
    }
    @keyframes prioFade { from { opacity: 0; } to { opacity: 1; } }
    .prio-confirm-card {
        width: 92%;
        max-width: 430px;
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 24px 64px rgba(0,0,0,0.25);
        overflow: hidden;
        animation: prioPop .22s cubic-bezier(.2,.9,.3,1.2);
    }
    @keyframes prioPop {
        from { transform: scale(.92) translateY(14px); opacity: 0; }
        to { transform: none; opacity: 1; }
    }
    .prio-confirm-head {
        padding: 24px 24px 0;
        text-align: center;
    }
    .prio-confirm-icon {
        width: 58px;
        height: 58px;
        margin: 0 auto 10px;
        border-radius: 50%;
        background: linear-gradient(135deg, #fff3cd, #ffe1a1);
        border: 2px solid #ffd76d;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 28px;
    }
    .prio-confirm-title {
        font-size: 18px;
        font-weight: 800;
        color: #1f2937;
    }
    .prio-confirm-sub {
        font-size: 13px;
        color: #6b7280;
        margin-top: 4px;
        word-break: break-word;
    }
    .prio-confirm-body {
        padding: 14px 24px 6px;
    }
    .prio-confirm-warn {
        background: #fff7e6;
        border: 1px solid #ffd76d;
        border-radius: 10px;
        padding: 12px 14px;
        font-size: 13px;
        color: #7a5b12;
        line-height: 1.6;
    }
    .prio-confirm-warn b { color: #b45309; }
    .prio-confirm-foot {
        display: flex;
        gap: 10px;
        padding: 16px 24px 22px;
    }
    .prio-confirm-btn {
        flex: 1;
        padding: 10px 0;
        border-radius: 10px;
        font-weight: 700;
        font-size: 14px;
        cursor: pointer;
        border: none;
        transition: all .15s;
    }
    .prio-confirm-cancel { background: #f3f4f6; color: #4b5563; }
    .prio-confirm-cancel:hover { background: #e5e7eb; }
    .prio-confirm-force {
        background: linear-gradient(135deg, #f59e0b, #d97706);
        color: #fff;
        box-shadow: 0 4px 14px rgba(217,119,6,.35);
    }
    .prio-confirm-force:hover { filter: brightness(1.05); }
    .prio-confirm-holder {
        display: inline-block;
        background: #fff3cd;
        color: #856404;
        font-weight: 700;
        padding: 1px 8px;
        border-radius: 6px;
        font-size: 12.5px;
    }

    /* ================= MOBILE VIEW (<=767.98px) — additive; desktop untouched =================
       Manager List: 12-col table -> labelled stacked cards. Pure CSS (labels via :nth-child),
       so the DOM is unchanged and all JS (td:nth-child(8)/(12), closest('tr'), filters,
       sorting, priority/status selects) keeps working exactly as before. */
    @media (max-width: 767.98px) {
        /* Release the fixed-height horizontal scroll box so the card list flows normally */
        .ml-table-wrap { max-height: none !important; overflow: visible !important; }

        /* Reclaim stacked page paddings so cards use the full phone width */
        .page-content:has(> .container-fluid) { padding-left: 8px !important; padding-right: 8px !important; }
        .page-content > .container-fluid { padding-left: 6px; padding-right: 6px; }

        /* Header: stack title + action buttons */
        .list-header { padding: 16px 18px; }
        .list-header h2 { font-size: 18px; }
        .list-actions { width: 100%; flex-wrap: wrap; }
        .list-actions .btn { flex: 1 1 46%; justify-content: center; }

        /* Filter bar: full-width fields */
        .filter-bar { align-items: stretch; }
        .filter-bar input, .filter-bar select, .filter-bar .prio-toggle { width: 100%; }
        .filter-bar input { min-width: 0; }

        /* Table -> labelled stacked cards */
        .pipeline-table { display: block; font-size: 12.5px; }
        .pipeline-table thead { display: none; }
        .pipeline-table tbody { display: block; }
        .pipeline-table tbody tr {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .45rem .7rem;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: .7rem .75rem;
            margin: 0 0 .7rem;
            background: #fff;
            box-shadow: 0 1px 3px rgba(16,24,40,.06);
        }
        .pipeline-table tbody tr:hover td { background: transparent !important; }
        .pipeline-table tbody td {
            display: block;
            border: 0;
            padding: 0;
            min-width: 0;
            max-width: none !important;
            overflow-wrap: anywhere;
        }
        .pipeline-table tbody td::before {
            display: block;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #94a3b8;
            margin-bottom: 2px;
        }
        /* Labels — DOM order matches the 12 header cells */
        .pipeline-table tbody td:nth-child(1)::before  { content: "Order"; }
        .pipeline-table tbody td:nth-child(2)::before  { content: "Mock Up"; }
        .pipeline-table tbody td:nth-child(3)::before  { content: "Description"; }
        .pipeline-table tbody td:nth-child(4)::before  { content: "Qty"; }
        .pipeline-table tbody td:nth-child(5)::before  { content: "Production Status"; }
        .pipeline-table tbody td:nth-child(6)::before  { content: "Photos"; }
        .pipeline-table tbody td:nth-child(7)::before  { content: "Total"; }
        .pipeline-table tbody td:nth-child(8)::before  { content: "Payment"; }
        .pipeline-table tbody td:nth-child(9)::before  { content: "Progress"; }
        .pipeline-table tbody td:nth-child(10)::before { content: "Dept"; }
        .pipeline-table tbody td:nth-child(11)::before { content: "Customer"; }
        .pipeline-table tbody td:nth-child(12)::before { content: "Agent"; }

        /* Placement: pack small fields 2-up, full width for the busy ones */
        .pipeline-table tbody td:nth-child(1)  { grid-row: 1; grid-column: 1 / -1; }
        .pipeline-table tbody td:nth-child(2)  { grid-row: 2; grid-column: 1; }
        .pipeline-table tbody td:nth-child(4)  { grid-row: 2; grid-column: 2; }
        .pipeline-table tbody td:nth-child(3)  { grid-row: 3; grid-column: 1 / -1; }
        .pipeline-table tbody td:nth-child(5)  { grid-row: 4; grid-column: 1 / -1; }
        .pipeline-table tbody td:nth-child(6)  { grid-row: 5; grid-column: 1 / -1; }
        .pipeline-table tbody td:nth-child(7)  { grid-row: 6; grid-column: 1; }
        .pipeline-table tbody td:nth-child(10) { grid-row: 6; grid-column: 2; }
        .pipeline-table tbody td:nth-child(8)  { grid-row: 7; grid-column: 1 / -1; }
        .pipeline-table tbody td:nth-child(9)  { grid-row: 8; grid-column: 1 / -1; }
        .pipeline-table tbody td:nth-child(11) { grid-row: 9; grid-column: 1; }
        .pipeline-table tbody td:nth-child(12) { grid-row: 9; grid-column: 2; }

        /* Inner controls shrink to the cell */
        .pipeline-table td select,
        .pipeline-table td .form-select { width: 100% !important; min-width: 0 !important; }
        .pipeline-table .pipeline { min-width: 0; flex-wrap: wrap; }
        .pipeline-table td img { max-width: 100%; height: auto; max-height: 80px; }

        /* Empty state (single colspan cell): centre it, no field label */
        .pipeline-table tbody td[colspan] { grid-row: auto !important; grid-column: 1 / -1 !important; text-align: center; }
        .pipeline-table tbody td[colspan]::before { display: none; }
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-4">

    <!-- Header -->
    <div class="list-header">
        <div>
            <h2>📋 Manager's Order List</h2>
            <div class="header-sub">
                <span class="header-stat">📦 {{ $sales->total() }} orders</span>
                @php
                    $headerPending = isset($totalPending) ? (int) $totalPending : 0;
                    $headerActive = $sales->filter(function($s) { return !in_array($s->kanban_status, ['delivered', 'completed', 'cancelled']); })->count();
                    $headerBalance = $sales->filter(function($s) { return $s->balance_due_computed > 0; })->count();
                @endphp
                <span class="header-stat">⚡ {{ $headerActive }} active</span>
                <span class="header-stat">⚠️ {{ $headerBalance }} with balance</span>
                @if($headerPending > 0)
                    <span class="header-stat" style="background:rgba(245,158,11,0.35);">🔔 {{ $headerPending }} pending add-on</span>
                @endif
            </div>
        </div>
        <div class="list-actions">
            @php
                // iPrint / Consol manager (Andrew 2026-11-08): hindi pa gamit ang mga button na ito —
                // greyout muna (o itago) hangga't hindi pa napagdesisyunan kung saan gagamitin.
                $__deptMgr = auth()->user() && auth()->user()->isDeptManager();
                $__ipcMgr = in_array((int) ($scopedDeptId ?? 0), [1, 2], true)
                    && auth()->user() && (auth()->user()->isManager() || $__deptMgr);
                $__greyCls = $__ipcMgr ? 'ipc-disabled' : '';
                $__greyTitle = $__ipcMgr ? 'Hindi pa available para sa iPrint/Consol manager — naka-hold muna.' : '';
            @endphp
            @if(($canSetWhClass ?? false) && !$__ipcMgr)
            <button type="button" class="btn" data-bs-toggle="modal" data-bs-target="#whClassScheduleModal"
                    style="background:#0f766e;color:#fff;"
                    title="Schedule kung kailan ipapadala ang parts from Warehouse papuntang Class">
                🚚 WH → CLASS:
                @if($whClassSchedule)
                    {{ $whClassSchedule->format('M d, g:i A') }}
                @else
                    Set schedule
                @endif
            </button>
            @endif
            @if((!$isAgent || $__deptMgr) && auth()->user() && (auth()->user()->isManager() || $__deptMgr))
            <button class="btn" id="requestTimeAllBtn" onclick="requestTimeAll()" style="background:#0d6efd;color:#fff;" title="Enable the Set Time button for ALL sales due within 1 day (or overdue) in every agent's My Sales">
                ⏰ Request Time (due ≤1d)
            </button>
            @endif
            <a href="{{ route('sales.prototype.kanban') }}" class="btn btn-kanban">📊 Kanban Board</a>
            @if(auth()->user() && (auth()->user()->isAdmin() || auth()->user()->isCoo()))
            {{-- BULK ARCHIVE (Andrew 2026-11-19): CEO/COO lang. May criteria check muna —
                 completed+DONE, fully paid, walang pending close-out review. Yung hindi
                 qualified ay nilalaktawan at ipinapakita ang dahilan. --}}
            <button class="btn" id="archiveCompletedBtn" onclick="archiveCompletedFlow()" style="background:#334155;color:#fff;" title="I-archive lahat ng completed order na bayad na — may preview bago mag-archive">
                📦 Archive Completed
            </button>
            @endif
            @if(auth()->user() && (auth()->user()->isManager() || auth()->user()->isCoo() || $__deptMgr))
            <a href="{{ route('sales.prototype.pending-approvals') }}" class="btn" id="pendingApprovalsBtn" style="background:#be185d;color:#fff;" @class(['ipc-disabled' => $__ipcMgr]) @if($__ipcMgr) aria-disabled="true" tabindex="-1" onclick="return false;" @endif title="{{ $__ipcMgr ? $__greyTitle : 'Class overload sales na naghihintay ng approval' }}">
                ⏳ Pending Approval @if(isset($pendingApprovals) && count($pendingApprovals) > 0)<span class="badge ms-1" style="background:#fff;color:#be185d;">{{ count($pendingApprovals) }}</span>@endif
            </a>
            <a href="{{ route('sales.prototype.rejected-cancelled') }}" class="btn" id="rejectedCancelledBtn" style="background:#475569;color:#fff;" @class(['ipc-disabled' => $__ipcMgr]) @if($__ipcMgr) aria-disabled="true" tabindex="-1" onclick="return false;" @endif title="{{ $__ipcMgr ? $__greyTitle : 'Cancelled sales + rejected change/add-on requests — review & restore' }}">
                ♻️ Rejected &amp; Cancelled
            </a>
            @endif
            @if(!(auth()->user() && auth()->user()->isQa()))
            <a href="{{ route('sales.prototype.delays') }}" class="btn btn-delays" style="background:#dc3545;color:#fff;">⚠️ Delay List @if(($delayCount ?? 0) > 0)<span class="badge ms-1" style="background:#fff;color:#dc3545;">{{ $delayCount }}</span>@endif</a>
            <a href="{{ route('sales.prototype.backjobs') }}" class="btn" style="background:#6d28d9;color:#fff;">🔧 Backjob List @if(($backjobCount ?? 0) > 0)<span class="badge ms-1" style="background:#fff;color:#6d28d9;">{{ $backjobCount }}</span>@endif</a>
            <a href="{{ route('sales.prototype.production-feedback.list') }}" class="btn" style="background:#d97706;color:#fff;">📋 Production Feedback @if(($openFeedbackCount ?? 0) > 0)<span class="badge ms-1" style="background:#fff;color:#d97706;">{{ $openFeedbackCount }}</span>@endif</a>
            @endif
            {{-- On Hold count badge (Andrew 2026-10-06): ilan ang naka-HOLD na project --}}
            <a href="{{ $__ipcMgr ? '#' : request()->fullUrlWithQuery(['stage' => 'HOLD']) }}" class="btn" id="onHoldBtn" style="background:#64748b;color:#fff;" @class(['ipc-disabled' => $__ipcMgr]) @if($__ipcMgr) aria-disabled="true" tabindex="-1" onclick="return false;" @endif title="{{ $__ipcMgr ? $__greyTitle : 'Mga project na naka-HOLD — i-click para i-filter ang listahan' }}">
                ⏸️ On Hold @if(($holdCount ?? 0) > 0)<span class="badge ms-1" style="background:#fff;color:#64748b;">{{ $holdCount ?? 0 }}</span>@endif
            </a>
            {{-- (2026-12-09, Andrew) TRIAL: si Andrew (user #1) lang muna ang may access
                 sa Pending Payment — tinanggal sa Manager List para sa iba pang user. --}}
            @if(!(auth()->user() && auth()->user()->isProdManager()) && auth()->check())
            <a href="{{ route('sales.prototype.pending-payment') }}" class="btn btn-new-order" style="background:linear-gradient(135deg,#b45309 0%,#f59e0b 100%);" title="Mga DISPATCH order na may pending payment — naka-group per agent. Ipa-attach ang payment at ipa-sagot ang notification.">💳 Pending Payment</a>
            @endif
            @if(isset($totalPending) && $totalPending > 0)
                <button class="btn btn-pending-hdr" id="pendingToggleBtn" onclick="showPendingModal()" style="position:relative;">
                    🔔 Add-ons <span class="pending-count-badge">{{ $totalPending }}</span>
                </button>
            @endif
            @if(isset($freebiePendingCount) && $freebiePendingCount > 0 && auth()->user() && (auth()->user()->isManager() || auth()->user()->isCoo() || $__deptMgr))
                <button class="btn btn-pending-hdr" id="freebieToggleBtn" onclick="showFreebiePendingModal()" style="position:relative;background:#7c3aed;color:#fff;">
                    🎁 Freebies <span class="pending-count-badge" style="background:#7c3aed;">{{ $freebiePendingCount }}</span>
                </button>
            @endif
            @if(auth()->user() && (auth()->user()->isManager() || auth()->user()->isCoo() || $__deptMgr))
                <a href="{{ route('sales.prototype.freebie-list') }}" class="btn" style="background:#7c3aed;color:#fff;" title="Lahat ng freebie requests — review, filters, stats">
                    🎁 Freebie List
                </a>
            @endif
        </div>
    </div>

        <style>
            /* iPrint/Consol manager: greyed-out muna ang mga Class-only na button (Andrew 2026-11-08) */
            .ipc-disabled, .ipc-disabled:hover {
                background: #e9ecef !important;
                color: #adb5bd !important;
                border: 1px solid #dee2e6 !important;
                box-shadow: none !important;
                pointer-events: none !important;
                cursor: not-allowed !important;
                opacity: .75 !important;
                filter: grayscale(1);
            }
        </style>

        <!-- Filter Bar -->
    @php
        $agsel = request('agent');
        $agopts = collect($agentOptions ?? []);
        if ($agsel && !$agopts->contains($agsel)) { $agopts = $agopts->prepend($agsel); }
    @endphp
    {{-- Filter Bar — SERVER-SIDE (Andrew 2026-09-18). Filters persist across pages
         via GET query params + withQueryString(). Same semantics as the old client-side JS. --}}
    <form method="GET" action="/sales/prototype/list" class="filter-bar" id="filterForm">
        <input type="text" name="q" id="searchInput" value="{{ request('q') }}" placeholder="Search customer, sales #, phone... (Enter)" onkeyup="if(event.key==='Enter'){this.form.submit();}">
        <input type="date" name="date_from" id="dateFrom" value="{{ request('date_from') }}" title="Date from" onchange="this.form.submit()" style="min-width:140px;">
        <input type="date" name="date_to" id="dateTo" value="{{ request('date_to') }}" title="Date to" onchange="this.form.submit()" style="min-width:140px;">
        <select name="stage" id="stageFilter" onchange="this.form.submit()" title="Filter by production stage">
            <option value="">All Stages</option>
            <option value="__BACKJOB__" @selected(request('stage') === '__BACKJOB__')>🔧 May Backjob</option>
            @foreach($prodStageMap as $stageName => $__st)
                <option value="{{ $stageName }}" @selected(request('stage') === $stageName)>{{ $stageName }}</option>
            @endforeach
        </select>
        <select name="dept" id="deptFilter" onchange="this.form.submit()" @if($scopedDeptId) disabled title="🔒 Department-scoped account — sariling department lang ang nakikita" @endif>
            @if(!$scopedDeptId)<option value="">All Departments</option>@endif
            @foreach(['1'=>'iPrint','2'=>'Consol','3'=>'Cinco','4'=>'Class','5'=>'MTO','6'=>'Other'] as $dv=>$dl)
                @continue($scopedDeptId && (int) $dv !== (int) $scopedDeptId)
                <option value="{{ $dv }}" @selected((string) request('dept') === (string) $dv)>{{ $dl }}</option>
            @endforeach
        </select>
        <select name="status" id="statusFilter" onchange="this.form.submit()">
            <option value="">All Statuses</option>
            @foreach(['new'=>'New','sample_approval'=>'Sample/Approval','design'=>'Design','production'=>'Production','quality_check'=>'Quality Check','ready_for_delivery'=>'Ready for Delivery','delivered'=>'Delivered','completed'=>'Completed'] as $sv=>$sl)
                <option value="{{ $sv }}" @selected(request('status') === $sv)>{{ $sl }}</option>
            @endforeach
        </select>
        <label class="prio-toggle" title="Show only orders with a priority set">
            <input type="checkbox" name="prio" value="1" id="prioFilter" @checked(request()->boolean('prio')) onchange="this.form.submit()"> ⭐ With Priority
        </label>
        <select name="payment" id="paymentFilter" onchange="this.form.submit()">
            <option value="">All Payments</option>
            @foreach(['paid'=>'✅ Paid','refunded'=>'↩ Refunded','pending'=>'⏳ Pending','po'=>'📄 P.O. (No Downpayment)','rejected'=>'❌ Rejected','balance'=>'⚠️ With Balance Due'] as $pv=>$pl)
                <option value="{{ $pv }}" @selected(request('payment') === $pv)>{{ $pl }}</option>
            @endforeach
        </select>
        <select name="agent" id="agentFilter" onchange="this.form.submit()">
            <option value="">All Agents</option>
            @foreach($agopts as $ag)
                <option value="{{ $ag }}" @selected(request('agent') === $ag)>{{ $ag }}</option>
            @endforeach
        </select>
        <select name="photo" id="photoFilter" onchange="this.form.submit()">
            <option value="">All Photos</option>
            <option value="missing" @selected(request('photo') === 'missing')>⚠️ Missing Photos</option>
            <option value="complete" @selected(request('photo') === 'complete')>📄🎨 Complete</option>
        </select>
        <select name="time_req" id="timeReqFilter" onchange="this.form.submit()" title="Filter by Set Time status">
            <option value="">All Set Time</option>
            <option value="requested" @selected(request('time_req') === 'requested')>⏰ Requested (Waiting)</option>
            <option value="set" @selected(request('time_req') === 'set')>✅ Time Set</option>
            <option value="none" @selected(request('time_req') === 'none')>— No Request</option>
        </select>
        <select name="time_sort" id="timeSort" onchange="document.getElementById('dueSort').value='';this.form.submit()" title="Sort by Set Time (ascending/descending)" style="max-width:190px;">
            <option value="">Sort: Default</option>
            <option value="asc" @selected(request('time_sort') === 'asc')>⏫ Set Time: Earliest First</option>
            <option value="desc" @selected(request('time_sort') === 'desc')>⏬ Set Time: Latest First</option>
        </select>
        <select name="due_sort" id="dueSort" onchange="document.getElementById('timeSort').value='';this.form.submit()" title="Sort by remaining days / due date" style="max-width:200px;">
            <option value="">Sort: Remaining Days</option>
            <option value="asc" @selected(request('due_sort') === 'asc')>⏫ Due Soonest First (urgent on top)</option>
            <option value="desc" @selected(request('due_sort') === 'desc')>⏬ Due Farthest First</option>
        </select>
        <select name="days_left" id="daysLeftFilter" onchange="this.form.submit()" title="Filter by due date / days left">
            <option value="">All Days Left</option>
            <option value="overdue" @selected(request('days_left') === 'overdue')>🔴 Overdue</option>
            <option value="today" @selected(request('days_left') === 'today')>⏰ Due Today</option>
            <option value="soon" @selected(request('days_left') === 'soon')>🟠 Due in 1-3 Days</option>
            <option value="later" @selected(request('days_left') === 'later')>🟢 Due in 4+ Days</option>
            <option value="none" @selected(request('days_left') === 'none')>— No Due Date</option>
        </select>
        <a href="/sales/prototype/list" class="btn btn-outline-secondary btn-sm" title="Reset all filters">↺ Reset</a>
        {{-- (2026-11-28, Andrew) ADMIN-ONLY button: text list ng FOR FORMAT -> QA.
             Read-only, hiwalay na page — walang ginagalaw sa filtering/features. --}}
        @if(auth()->check() && auth()->user()->isAdmin())
            <a href="{{ route('sales.prototype.in-production-list') }}" class="btn btn-sm" style="background:#0f766e;color:#fff;font-weight:600;" title="Text list ng lahat ng order na FOR FORMAT → QA (piraso + agent) — read-only">
                🏭 In Production List
            </a>
            <a href="{{ route('production.queue-list') }}" class="btn btn-sm" style="background:#7c3aed;color:#fff;font-weight:600;" title="Production Queue — mockup, project name, at fabric ng mga order na FOR FORMAT → QA (read-only)">
                🧵 Production Queue
            </a>
        @endif
        <span class="text-muted" style="font-size:13px;">{{ $sales->total() }} orders</span>
    </form>

    <!-- Pending Changes Modal -->
    @if(isset($pendingChangesList) && $pendingChangesList->count() > 0)
    <div id="pendingModal" class="pending-modal-overlay" onclick="if(event.target===this)closePendingModal()">
        <div class="pending-modal-content">
            <div class="pending-modal-header">
                <h4><i class="fas fa-clock text-warning me-2"></i>Additional Orders Awaiting Approval</h4>
                <button onclick="closePendingModal()" class="pending-modal-close">&times;</button>
            </div>
            <div class="pending-modal-body">
                @foreach($pendingChangesList as $pc)
                <a href="{{ route('sales.prototype.show', $pc->sale_id) }}" class="pending-modal-item">
                    <div class="pending-item-left">
                        <span class="pending-item-sale">{{ $pc->sales_number }}</span>
                        <span class="pending-item-customer">{{ $pc->customer_name ?: '—' }}</span>
                    </div>
                    <div class="pending-item-summary">{{ $pc->change_summary }}</div>
                    <div class="pending-item-total">
                        <span class="text-muted">₱{{ number_format($pc->total_before, 2) }} → </span>
                        <strong>₱{{ number_format($pc->total_after, 2) }}</strong>
                    </div>
                    <div class="pending-item-arrow">→</div>
                </a>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    <!-- Freebie Requests Modal (Manager/CEO/COO approval inbox) -->
    @if(($freebiePendingCount ?? 0) > 0 && auth()->user() && (auth()->user()->isManager() || auth()->user()->isCoo()))
    <div id="freebiePendingModal" class="pending-modal-overlay" onclick="if(event.target===this)closeFreebiePendingModal()">
        <div class="pending-modal-content" style="max-width:680px;">
            <div class="pending-modal-header" style="background:#f5f0ff;">
                <h4><i class="fas fa-gift me-2" style="color:#7c3aed;"></i>Freebie Requests Awaiting Approval</h4>
                <button onclick="closeFreebiePendingModal()" class="pending-modal-close">&times;</button>
            </div>
            <div class="pending-modal-body" id="freebiePendingBody">
                <div class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin"></i> Loading...</div>
            </div>
        </div>
    </div>
    @endif

    <!-- Table -->
    <div class="ml-table-wrap" style="overflow-x:auto; overflow-y:auto; max-height:calc(100vh - 460px);">
        <table class="pipeline-table" id="orderTable">
            <thead>
                <tr>
                    <th>Sales #</th>
                    <th>Mock Up</th>
                    <th>Description</th>
                    <th>Qty</th>
                    <th>Production Status</th>
                    <th>Photos</th>
                    <th>Total</th>
                    <th>Payment Status</th>
                    <th>Progress</th>
                    <th>Department</th>
                    <th>Customer</th>
                    <th>Agent</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sales as $sale)
                    @php
                        $statusIndex = array_search($sale->kanban_status ?? 'new', $kanbanStatuses);
                        if ($statusIndex === false) $statusIndex = 0;
                        $isActive = false;

                        // Mock up thumbnail
                        $mockups = is_string($sale->mockup_images) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
                        // Main cover = entry with is_main flag, fallback to first
                        $mainMockup = null;
                        foreach ($mockups as $m) {
                            if (is_array($m) && !empty($m['is_main'])) { $mainMockup = $m; break; }
                        }
                        if (!$mainMockup && !empty($mockups)) $mainMockup = $mockups[0];
                        $firstMockup = $mainMockup;
                        $firstMockupUrl = is_string($firstMockup) ? $firstMockup : ($firstMockup['url'] ?? '');

                        // Description + total quantity from services
                        $svcItems = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
                        $descParts = [];
                        $totalQty = 0;
                        foreach ((array)$svcItems as $svc) {
                            if (is_array($svc)) {
                                $spec = \App\Models\PrototypeSale::itemSpecSummary($svc);
                                // Reprocess / Additional orders keep the customer in the item
                                // name ("Reprocess Order - GRACE") but the spec summary drops it —
                                // put the customer name back so the Description column shows
                                // whose order it is, same as a normal order's project prefix
                                // (Andrew 2026-10-11).
                                $svcName = (string) ($svc['name'] ?? '');
                                if (preg_match('/^(Reprocess|Additional)\s+Order\b/i', $svcName)) {
                                    $custName = trim((string) ($sale->customer_name ?? ''));
                                    if ($custName !== '' && $spec !== '—' && stripos($spec, $custName) === false) {
                                        $spec = $custName . ' - ' . $spec;
                                    }
                                }
                                $descParts[] = $spec;
                                $totalQty += (int)($svc['quantity'] ?? 1);
                            }
                        }
                        $description = $descParts ? implode(' + ', $descParts) : '—';

                        // Photos + photo lock
                        $designImgs = $sale->design_images ?? [];
                        $hasFileShot = collect($designImgs)->contains('type', 'file_screenshot');
                        $hasColorShot = collect($designImgs)->contains('type', 'sample_color');
                        $allPhotos = $hasFileShot && $hasColorShot;
                        $photoNotif = $lastNotifs[$sale->id]['photo_reminder'] ?? null;
                        $photoLastAt = $photoNotif['last_at'] ?? null;
                        $photoCount = $photoNotif['reminder_count'] ?? 0;
                        $photoCooldown = $photoLastAt && $photoLastAt->diffInHours(now()) < 24;
                        $photoMinAgo = $photoLastAt ? (int) $photoLastAt->diffInMinutes(now()) : 0;
                        $photoAgoText = $photoMinAgo < 60 ? $photoMinAgo . 'm ago' : round($photoMinAgo / 60) . 'h ago';
                        $canOverride = auth()->user() && auth()->user()->isManager();

                        // Days-left bucket for the filter (same logic as the due badge)
                        $dlStageLabel = $sale->production_stage ?: ($statusToStage[$sale->kanban_status ?? 'new'] ?? 'HOLD');
                        $dlStage = $prodStageMap[$dlStageLabel] ?? $dlStageLabel;
                        $dlHidden = ['ready_for_delivery', 'delivered', 'completed'];
                        $dlDate = (!in_array($dlStage, $dlHidden)) ? ($sale->rescheduled_date ?: $sale->estimated_completion_date) : null;
                        $daysLeftBucket = 'none';
                        if ($dlDate) {
                            $dlCarbon = \Carbon\Carbon::parse($dlDate)->startOfDay();
                            $dlLeft = (int) now()->startOfDay()->diffInDays($dlCarbon, false);
                            if ($dlLeft < 0) $daysLeftBucket = 'overdue';
                            elseif ($dlLeft === 0) $daysLeftBucket = 'today';
                            elseif ($dlLeft <= 3) $daysLeftBucket = 'soon';
                            else $daysLeftBucket = 'later';
                        }
                    @endphp
                    <tr data-photos="{{ $allPhotos ? 'complete' : 'missing' }}" data-date="{{ \Carbon\Carbon::parse($sale->created_at)->format('Y-m-d') }}" data-stage="{{ $sale->production_stage ?: ($statusToStage[$sale->kanban_status ?? 'new'] ?? 'HOLD') }}" data-prio="{{ $sale->priority ?? '' }}" data-time-req="{{ !empty($sale->needed_by) ? 'set' : (!empty($sale->time_requested_at) ? 'requested' : 'none') }}" data-needed-by="{{ !empty($sale->needed_by) ? \Carbon\Carbon::parse($sale->needed_by)->format('Y-m-d H:i:s') : '' }}" data-days-left="{{ $daysLeftBucket }}" data-due="{{ $dlDate ? \Carbon\Carbon::parse($dlDate)->startOfDay()->format('Y-m-d') : '' }}" data-agent="{{ $sale->sales_agent_name ?? '' }}" onclick="window.location.href='{{ route('sales.prototype.show', $sale->id) }}'" class="{{ trim((!empty($pendingCounts[$sale->id]) ? 'has-pending ' : '') . (($sale->production_stage ?? '') === 'SUBCON' ? 'subcon-row' : '')) }}">
                        <td style="max-width:130px;">
                            <select class="form-select form-select-sm prio-select" data-sale-id="{{ $sale->id }}" data-current="{{ $sale->priority ?? '' }}" onclick="event.stopPropagation()" style="font-size:11px;min-width:80px;padding:1px 4px;margin-bottom:3px;{{ $sale->priority ? 'background:#fff3cd;color:#856404;font-weight:600;' : '' }}" title="Priority tag — per department ang Prio 1..15 (Taken = gamit na sa kaparehong department)">
                                <option value="" {{ !$sale->priority ? 'selected' : '' }}>Prio —</option>
                                @for($i = 1; $i <= ($priorityMax ?? 15); $i++)
                                @php
                                    // Taken = ginagamit na ng ibang sales (unique prio per number).
                                    // Managers (admin/manager/prod_manager) + COO lang ang pwedeng mag-force
                                    // insert: ang taken numbers ay selectable + may confirm dialog (i-shift pababa).
                                    // PER-DEPARTMENT (Andrew 2026-11-08): sariling Prio 1..15 per dept
                                    $__deptPrios = $usedPrioritiesByDept[(int) $sale->department_id] ?? [];
                                    $prioTaken = isset($__deptPrios[$i]) && $__deptPrios[$i] !== $sale->sales_number;
                                @endphp
                                <option value="{{ $i }}" {{ $sale->priority === $i ? 'selected' : '' }} {{ ($prioTaken && !($canForcePriority ?? false)) ? 'disabled' : '' }} {{ $prioTaken ? 'data-taken="1" data-holder="' . e($__deptPrios[$i]) . '"' : '' }}>{{ $prioTaken ? 'Prio ' . $i . ' (Taken' . ($canForcePriority ?? false ? ' — click para i-force' : '') . ')' : 'Prio ' . $i }}</option>
                                @endfor
                            </select>
                            @if($sale->is_delayed)
                            <a href="{{ route('sales.prototype.delay-review', $sale->id) }}" onclick="event.stopPropagation();" class="text-decoration-none" title="Review delay feedback (click to view)">
                                <span class="badge bg-danger mb-1" title="Marked delayed {{ $sale->delayed_at ? $sale->delayed_at->format('M d, Y H:i') : '' }}">⚠️ DELAYED</span>
                            </a><br>
                            @endif
                            <strong style="font-size:11px;">{{ $sale->sales_number }}</strong>
                            <div style="font-size:10px;color:#6c757d;white-space:nowrap;">{{ \Carbon\Carbon::parse($sale->created_at)->format('M d, Y') }}</div>
                            @php
                                // Hide due badge once order is dispatched or done
                                $dueStageLabel = $sale->production_stage ?: ($statusToStage[$sale->kanban_status ?? 'new'] ?? 'HOLD');
                                $dueStage = $prodStageMap[$dueStageLabel] ?? $dueStageLabel;
                                $dueHiddenStages = ['ready_for_delivery', 'delivered', 'completed'];
                                $dueDate = (!in_array($dueStage, $dueHiddenStages)) ? ($sale->rescheduled_date ?: $sale->estimated_completion_date) : null;
                                $dueBadge = null;
                                if ($dueDate) {
                                    $dueCarbon = \Carbon\Carbon::parse($dueDate)->startOfDay();
                                    $daysLeft = (int) now()->startOfDay()->diffInDays($dueCarbon, false);
                                    $dueDateShort = $dueCarbon->format('M d');
                                    if ($daysLeft < 0) {
                                        $dueBadge = '<span class="badge bg-danger" title="Due ' . $dueCarbon->format('M d, Y') . '">' . $dueDateShort . ' · ' . abs($daysLeft) . 'd ago</span>';
                                    } elseif ($daysLeft === 0) {
                                        $dueBadge = '<span class="badge bg-danger" title="Due ' . $dueCarbon->format('M d, Y') . '">' . $dueDateShort . ' · TODAY</span>';
                                    } elseif ($daysLeft <= 3) {
                                        $dueBadge = '<span class="badge bg-warning text-dark" title="Due ' . $dueCarbon->format('M d, Y') . '">' . $dueDateShort . ' · ' . $daysLeft . 'd left</span>';
                                    } else {
                                        $dueBadge = '<span class="badge bg-success" title="Due ' . $dueCarbon->format('M d, Y') . '">' . $dueDateShort . ' · ' . $daysLeft . 'd left</span>';
                                    }
                                }
                            @endphp
                            @if($dueBadge)
                                <div style="margin-top:2px;">{!! $dueBadge !!}</div>
                            @endif
                            @if(!empty($pendingCounts[$sale->id]))
                                <span class="badge bg-warning text-dark pending-row-badge" title="Has pending changes for approval">🔔</span>
                            @endif
                        </td>
                        <td>
                            @if($firstMockupUrl)
                                <img src="{{ $firstMockupUrl }}" alt="mockup" style="width:72px;height:auto;max-height:80px;object-fit:contain;border-radius:6px;cursor:pointer;" title="Click to open order" onerror="this.style.display='none'">
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td style="max-width:220px;">
                            <div style="font-size:12px;line-height:1.35;overflow:hidden;text-overflow:ellipsis;" title="{{ $description }}">{{ \Illuminate\Support\Str::limit($description, 60) }}</div>
                        </td>
                        <td style="text-align:center;">{{ $totalQty ?: '—' }}</td>
                        <td>
                            @php $currentStage = $sale->production_stage ?: ($statusToStage[$sale->kanban_status ?? 'new'] ?? 'HOLD'); $balanceDue = (float) $sale->balance_due_computed; $bjStatusSale = in_array((int) $sale->id, $backjobStatusSaleIds ?? [], true); $bjDispatchLock = in_array((int) $sale->id, $backjobLockSaleIds ?? [], true); @endphp
                            @if(!empty($sale->is_replacement))
                                <div class="mb-1"><span class="badge" style="background:#0ea5e9;color:#fff;font-size:10px;">♻️ REPLACEMENT</span></div>
                            @endif
                            <select class="form-select form-select-sm prod-status-select" data-sale-id="{{ $sale->id }}" data-current="{{ $currentStage }}" onclick="event.stopPropagation()" style="font-size:12px;min-width:110px;padding:2px 6px;@if($currentStage === 'SUBCON')background:#fff3a3;color:#7a5300;font-weight:700;border-color:#f0c33c;cursor:not-allowed;@elseif($bjStatusSale)background:#fdecea;color:#b02a37;font-weight:700;border-color:#f1aeb5;cursor:not-allowed;@elseif(!$hasFileShot)background:#e9ecef;color:#adb5bd;cursor:not-allowed;@endif" @if($currentStage === 'SUBCON') disabled title="🔒 Naka-SUBCON — LOCKED ang production status. I-undo muna ang Subcon (Prod Manager / CEO / COO) bago makapag-tag ng ibang stage." @elseif($bjStatusSale) disabled title="🔧 BACKJOB — may active backjob. I-clear muna lahat bago makapag-tag ng ibang production status." @elseif(!$hasFileShot) disabled title="🔒 Kulang File Screenshot — i-upload muna bago i-tag FOR SAMPLE / FOR APPROVAL" @endif>
                                @if($bjStatusSale)
                                    <option value="{{ $currentStage }}" selected>BACKJOB</option>
                                @else
                                @php
                                    // iPrint (1) at Consol (2) = bagong stage list; Class at iba = lumang flow
                                    $__isNewFlow = in_array((int) $sale->department_id, [1, 2], true);
                                    $__order = $__isNewFlow ? $stageOrderNew : $stageOrderClass;
                                    $__flat = array_flip($__order);
                                    $__legacyNow = $currentStage !== '' && $currentStage !== 'SUBCON' && !isset($__flat[$currentStage]);
                                @endphp
                                @if($__legacyNow)
                                    <option value="{{ $currentStage }}" data-status="{{ $prodStageMap[$currentStage] ?? 'production' }}" selected>{{ $currentStage }}</option>
                                @endif
                                @foreach($__order as $stage)
                                    @php $st = $prodStageMap[$stage] ?? 'new'; @endphp
                                    <option value="{{ $stage }}" data-status="{{ $st }}" {{ $currentStage === $stage ? 'selected' : '' }} @if($st === 'completed' && $balanceDue > 0) disabled title="🔒 May pending balance (₱{{ number_format($balanceDue, 2) }}) — bayaran muna bago i-DONE" @elseif($stage === 'DISPATCH' && $bjDispatchLock && $currentStage !== 'DISPATCH') disabled title="🔒 May active backjob / open freebie slip — i-clear muna lahat bago i-DISPATCH" @elseif(in_array($st, ['design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed']) && $hasFileShot && !$hasColorShot) disabled title="🔒 Kulang Approved Sample Color — kumpletuhin muna bago lumampas sa SAMPLE PRINT MUNA / FOR APPROVAL" @endif>{{ $stage }}</option>
                                @endforeach
                                <option value="SUBCON" data-status="production" {{ $currentStage === 'SUBCON' ? 'selected' : '' }} disabled title="🔒 SUBCON — sa sales page button lang (Prod Manager / CEO / COO); hindi piliin dito">SUBCON</option>
                                @endif
                            </select>
                            @if($currentStage === 'SUBCON')
                                <div style="font-size:10px;color:#b45309;margin-top:2px;">🔒 SUBCON — LOCKED ang production status. I-undo sa sales page bago makapag-tag ng iba.</div>
                            @endif
                            @if($bjStatusSale)
                                <div style="font-size:10px;color:#dc3545;margin-top:2px;">🔧 BACKJOB — hindi makakapag-tag ng ibang production status hangga't may active backjob</div>
                            @elseif($bjDispatchLock && $currentStage !== 'DISPATCH')
                                <div style="font-size:10px;color:#dc3545;margin-top:2px;">🔒 may active backjob / open freebie slip — hindi ma-DISPATCH hangga't hindi na-clear</div>
                            @endif
                            @if($balanceDue > 0)
                                <div style="font-size:10px;color:#dc3545;margin-top:2px;">🔒 may pending balance (₱{{ number_format($balanceDue, 2) }}) — bayaran muna bago i-DONE</div>
                            @endif
                            @if(!$hasFileShot)
                                <div style="font-size:10px;color:#dc3545;margin-top:2px;">🔒 kulang File Screenshot — i-upload muna bago i-tag FOR SAMPLE / FOR APPROVAL</div>
                            @elseif(!$hasColorShot)
                                <div style="font-size:10px;color:#dc3545;margin-top:2px;">🎨 pwede na sa FOR SAMPLE / FOR APPROVAL — pero kailangan Approved Sample Color bago FOR FORMAT / PRINTING pataas</div>
                            @endif
                        </td>
                        <td>
                            @if($allPhotos)
                                <span class="badge bg-success" title="File screenshot & sample color uploaded">📄🎨 OK</span>
                            @else
                                @if(!$hasFileShot)
                                    <span class="badge bg-warning text-dark" title="Missing file screenshot">📄 Missing</span>
                                @endif
                                @if(!$hasColorShot)
                                    <span class="badge bg-warning text-dark" title="Missing approved sample color">🎨 Missing</span>
                                @endif
                            @endif
                            @if(!$allPhotos)
                                <div style="margin-top:3px;">
                                    @if(!(auth()->user() && auth()->user()->isQa()))
                                    @if($photoCooldown)
                                        <span class="badge bg-secondary" title="Last notified {{ $photoLastAt->diffForHumans() }}">🔔 {{ $photoAgoText }}</span>
                                        <button type="button" class="btn btn-sm btn-danger notify-btn" style="width:26px;height:26px;padding:0;font-size:14px;line-height:1;border-radius:5px;margin-left:4px;display:inline-flex;align-items:center;justify-content:center;" data-sale-id="{{ $sale->id }}" data-sale-number="{{ $sale->sales_number }}" data-type="photo_reminder" data-urgent="1" title="🚨 URGENT: Notify agent now (bypasses 24h cooldown)" onclick="event.stopPropagation();notifyAgent(this)">🚨</button>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-warning notify-btn" data-sale-id="{{ $sale->id }}" data-sale-number="{{ $sale->sales_number }}" data-type="photo_reminder" title="Notify agent to upload photos{{ $photoCount > 1 ? ' (reminder #'.$photoCount.')' : '' }}" onclick="event.stopPropagation();notifyAgent(this)">🔔{{ $photoCount > 1 ? '×'.$photoCount : '' }}</button>
                                    @endif
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td>₱{{ number_format($sale->total_amount ?? $sale->subtotal ?? 0, 2) }}</td>
                        <td>
                            @php
                                $payNotif = $lastNotifs[$sale->id]['payment_reminder'] ?? null;
                                $payLastAt = $payNotif['last_at'] ?? null;
                                $payCount = $payNotif['reminder_count'] ?? 0;
                                $payCooldown = $payLastAt && $payLastAt->diffInHours(now()) < 24;
                                $payMinAgo = $payLastAt ? (int) $payLastAt->diffInMinutes(now()) : 0;
                                $payAgoText = $payMinAgo < 60 ? $payMinAgo . 'm ago' : round($payMinAgo / 60) . 'h ago';
                            @endphp
                            @if(($sale->balance_due_computed ?? 0) > 0)
                                <span class="badge bg-danger">₱{{ number_format($sale->balance_due_computed, 2) }}</span>
                                @if(!(auth()->user() && auth()->user()->isQa()))
                                @if($payCooldown)
                                    <span class="badge bg-secondary" title="Last notified {{ $payLastAt->diffForHumans() }}">🔔 {{ $payAgoText }}</span>
                                    <button type="button" class="btn btn-sm btn-danger notify-btn" style="width:26px;height:26px;padding:0;font-size:14px;line-height:1;border-radius:5px;margin-left:4px;display:inline-flex;align-items:center;justify-content:center;" data-sale-id="{{ $sale->id }}" data-sale-number="{{ $sale->sales_number }}" data-type="payment_reminder" data-urgent="1" title="🚨 URGENT: Notify agent now (bypasses 24h cooldown)" onclick="event.stopPropagation();notifyAgent(this)">🚨</button>
                                @else
                                    <button type="button" class="btn btn-sm btn-outline-danger notify-btn" data-sale-id="{{ $sale->id }}" data-sale-number="{{ $sale->sales_number }}" data-type="payment_reminder" title="Notify agent to collect payment{{ $payCount > 1 ? ' (reminder #'.$payCount.')' : '' }}" onclick="event.stopPropagation();notifyAgent(this)">🔔{{ $payCount > 1 ? '×'.$payCount : '' }}</button>
                                @endif
                                @endif
                            @endif
                            <div style="margin-top:2px;">
                                @if($sale->payment_status === 'po')
                                    <span class="badge bg-info text-dark" title="Purchase Order — no downpayment">📄 P.O.</span>
                                    @if($sale->po_reference)
                                        <div class="small" style="color:#0c5460;">P.O. #{{ $sale->po_reference }}</div>
                                    @endif
                                    @if($sale->payment_screenshot_path)
                                        <img src="{{ $sale->payment_screenshot_path }}" alt="P.O. form" style="width:44px;height:44px;object-fit:cover;border-radius:4px;cursor:pointer;border:1px solid #ccc;margin-top:3px;" onclick="window.open('{{ $sale->payment_screenshot_path }}','_blank')">
                                    @endif
                                @elseif($sale->payment_status === 'reject_pending')
                                    <span class="badge bg-danger" title="Rejection requested — waiting for second verifier">⏳ Rejection Pending</span>
                                @elseif(($sale->total_refunded ?? 0) > 0 && ($sale->balance_due_computed ?? 0) <= 0 && ($sale->net_paid ?? 0) > 0)
                                    <span class="badge bg-info text-dark">↩ Refunded</span>
                                @elseif(($sale->balance_due_computed ?? 0) > 0 && ($sale->net_paid ?? 0) > 0)
                                    <span class="badge bg-warning text-dark" title="May natitira pang bayad: ₱{{ number_format($sale->balance_due_computed, 2) }}">⚠️ Balance</span>
                                @elseif(($sale->balance_due_computed ?? 0) <= 0 && ($sale->net_paid ?? 0) > 0)
                                    <span class="badge bg-success">✅ Paid</span>
                                @elseif($sale->payment_status === 'pending' && $sale->payment_account_id)
                                    <span class="badge bg-warning text-dark">⏳ Pending</span>
                                @elseif($sale->payment_status === 'rejected')
                                    <span class="badge bg-danger">❌ Rejected</span>
                                @else
                                    <span class="badge bg-secondary">—</span>
                                @endif
                                @if(($sale->total_refunded ?? 0) > 0)
                                    <div class="small" style="color:#dc3545;"><i class="fas fa-undo-alt me-1"></i>−₱{{ number_format($sale->total_refunded, 2) }} refunded</div>
                                @endif
                                @if(in_array($sale->id, $fbPendingIds ?? []))
                                    <span class="badge bg-warning text-dark pending-row-badge" style="font-size:12px;" title="May pending freebie request">🎁</span>
                                @elseif(in_array($sale->id, $fbOpenIds ?? []))
                                    <span class="badge bg-danger pending-row-badge" style="font-size:12px;" title="May freebie slip na hindi pa done">🎁</span>
                                @elseif(in_array($sale->id, $fbDoneIds ?? []))
                                    <span class="badge pending-row-badge" style="font-size:12px;background:#059669;color:#fff;" title="Freebie slips done">🎁✓</span>
                                @endif
                            </div>
                        </td>
                        <td>
                            <div class="pipeline">
                                @foreach($kanbanStatuses as $i => $status)
                                    @php
                                        $dotClass = '';
                                        if ($i < $statusIndex) $dotClass = 'completed';
                                        elseif ($i == $statusIndex) $dotClass = 'active';
                                        $lineClass = ($i < $statusIndex) ? 'completed' : '';
                                    @endphp
                                    @if($i > 0)
                                        <div class="pipeline-line {{ $lineClass }}"></div>
                                    @endif
                                    <div class="pipeline-step" title="{{ $kanbanLabels[$status] }}">
                                        <div class="pipeline-dot {{ $dotClass }}"></div>
                                    </div>
                                @endforeach
                            </div>
                            @php
                                $pcc = $prodCheckCounts[$sale->id] ?? null;
                                // "Complete" kapag tapos na ang GA at QA1 (may row at lahat na-check).
                                $gaTotal  = (int) ($pcc['ga']['total'] ?? 0);
                                $qa1Total = (int) ($pcc['qa1']['total'] ?? 0);
                                $prodComplete = $pcc
                                    && $gaTotal > 0 && (int) ($pcc['ga']['done'] ?? 0) >= $gaTotal
                                    && $qa1Total > 0 && (int) ($pcc['qa1']['done'] ?? 0) >= $qa1Total;
                            @endphp
                            @if($pcc && (($pcc['ga']['total'] ?? 0) > 0 || ($pcc['qa1']['total'] ?? 0) > 0 || ($pcc['qa2']['total'] ?? 0) > 0))
                            <div class="prod-check-mini" title="Production Check — rows na-check/kabuuan · piraso tapos/kabuuan">
                                <span class="pc-ga">GA {{ $pcc['ga']['done'] }}/{{ $pcc['ga']['total'] }} · {{ $pcc['ga']['pcs_done'] }}/{{ $pcc['ga']['pcs_total'] }} pcs</span>
                                <span class="pc-qa1">QA1 {{ $pcc['qa1']['done'] }}/{{ $pcc['qa1']['total'] }} · {{ $pcc['qa1']['pcs_done'] }}/{{ $pcc['qa1']['pcs_total'] }} pcs</span>
                                <span class="pc-qa2">QA2 {{ $pcc['qa2']['done'] }}/{{ $pcc['qa2']['total'] }} · {{ $pcc['qa2']['pcs_done'] }}/{{ $pcc['qa2']['pcs_total'] }} pcs</span>
                            </div>
                            @if($prodComplete)
                                <span class="prod-complete-badge" title="Kompleto na ang GA at QA1 sa production slip"><i class="fas fa-check-circle"></i> Complete</span>
                            @endif
                            @endif
                            @if(!empty($knittedBySale[$sale->id] ?? null))
                            <div class="knit-mini" title="May KNITTED na bahagi ang project na ito">
                                @foreach($knittedBySale[$sale->id] as $__knit)
                                    <span class="knit">{{ $__knit }}</span>
                                @endforeach
                            </div>
                            @endif
                            @if(isset($backjobBadges[$sale->id]))
                                @if($backjobBadges[$sale->id] === 'pending')
                                    <button type="button" class="bj-ack-badge" data-id="{{ $sale->id }}" onclick="event.stopPropagation(); ackBackjob(this)" title="I-click kung dumating na ang backjob sa Class">⚠️ May backjob ito — dumating na ba?</button>
                                @else
                                    <span class="bj-ack-badge done" title="Na-confirm na dumating ang backjob">✓ Dumating na Backjob</span>
                                @endif
                            @endif
                        </td>
                        <td>
                            <span class="dept-badge" style="background:{{ $departmentColors[$sale->department_id] ?? '#6c757d' }};">
                                {{ $departmentLabels[$sale->department_id] ?? 'Unknown' }}
                            </span>
                        </td>
                        <td>
                            {{ $sale->customer_name ?: '—' }}
                            @php
                                // 🔁 Repeat badge (READ-ONLY display — walang touch sa existing logic)
                                $isRepeat = false;
                                if ($sale->customer_id && isset($repeatCustomers[$sale->customer_id])) {
                                    $isRepeat = (int) $sale->id !== (int) $repeatCustomers[$sale->customer_id]->first_id;
                                } elseif ($sale->customer_email && isset($repeatEmails[strtolower(trim($sale->customer_email))])) {
                                    $isRepeat = (int) $sale->id !== (int) $repeatEmails[strtolower(trim($sale->customer_email))]->first_id;
                                }
                            @endphp
                            @if($isRepeat)
                                <span class="badge bg-info" style="font-size:10px;vertical-align:middle;" title="Repeat customer — may nakaraang sale na">🔁 Repeat</span>
                            @endif
                        </td>
                        <td style="font-size:12px;color:#6c757d;">
                            @if($sale->sales_agent_name)
                                <x-user-chip :user="$sale->salesAgent" :name="$sale->sales_agent_name" :size="18" />
                            @else
                                —
                            @endif
                            @if((!$isAgent || $__deptMgr) && auth()->user() && (auth()->user()->isManager() || $__deptMgr))
                                <div style="margin-top:4px;">
                                    @if(!empty($sale->needed_by))
                                        <span class="badge bg-success d-inline-flex flex-column align-items-start" style="line-height:1.25;" title="Sales agent set the needed time">
                                            <span style="font-size:10px;"><i class="fas fa-calendar-day"></i> {{ \Carbon\Carbon::parse($sale->needed_by)->format('M d, Y') }}</span>
                                            <span style="font-size:10px;"><i class="fas fa-clock"></i> {{ \Carbon\Carbon::parse($sale->needed_by)->format('g:i A') }}</span>
                                        </span>
                                    @elseif(!empty($sale->time_requested_at))
                                        <span class="badge bg-warning text-dark" title="Requested — waiting for agent to set time">
                                            <i class="fas fa-hourglass-half"></i> Waiting…
                                        </span>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-primary time-req-btn" style="padding:1px 8px;font-size:11px;" data-sale-id="{{ $sale->id }}" data-sale-number="{{ $sale->sales_number }}" onclick="event.stopPropagation();requestTime(this)" title="Ask the sales agent what time the project is needed">
                                            <i class="fas fa-clock"></i> Request Time
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" style="text-align:center;padding:40px;color:#6c757d;">
                            No orders found.
                            <br><br>
                            @if(!(auth()->user() && auth()->user()->isProdManager()))
                            <a href="{{ route('sales.prototype.create') }}" class="btn btn-primary">➕ Create First Order</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <div class="d-flex justify-content-center mt-4">
        {{ $sales->links() }}
    </div>

</div>
            <div class="modal fade" id="whClassScheduleModal" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog">
                <form method="POST" action="{{ route('sales.prototype.wh-class-schedule.save') }}" class="modal-content">
                  @csrf
                  <div class="modal-header">
                    <h5 class="modal-title">🚚 WH → CLASS Schedule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">
                    <p style="font-size:.85rem;color:#64748b;margin-bottom:.75rem;">Isang schedule lang para sa lahat — kailan ipapadala ang parts from Warehouse papuntang Class.</p>
                    <label class="form-label" style="font-weight:600;font-size:.85rem;">Date &amp; time</label>
                    <input type="datetime-local" name="scheduled_at" class="form-control" required
                           value="{{ $whClassSchedule ? $whClassSchedule->format('Y-m-d\TH:i') : '' }}">
                    <label class="form-label mt-3" style="font-weight:600;font-size:.85rem;">Travel time (minutes)</label>
                    <input type="number" name="travel_minutes" class="form-control" min="0" max="1440" step="5" value="{{ $whClassTravel ?? 120 }}">
                    <div style="font-size:.75rem;color:#94a3b8;margin-top:.25rem;">Default 120 min (2 oras) — WH papuntang CLASS.</div>
                    <label class="form-label mt-3" style="font-weight:600;font-size:.85rem;">Note (optional)</label>
                    <input type="text" name="note" class="form-control" maxlength="255" value="{{ $whClassNote }}" placeholder="e.g. 2 boxes — cotton blanks">
                    @if($whClassSetBy)
                      <div style="font-size:.78rem;color:#94a3b8;margin-top:.6rem;">Last set by {{ $whClassSetBy->name }}{{ $whClassSchedule ? ' · ' . $whClassSchedule->format('M d, Y g:i A') : '' }}</div>
                    @endif
                  </div>
                  <div class="modal-footer">
                    @if($whClassSchedule)
                      <button type="submit" name="clear" value="1" class="btn btn-outline-danger" formnovalidate>Clear</button>
                    @endif
                    <button type="submit" class="btn btn-primary">Save</button>
                  </div>
                </form>
              </div>
            </div>

@endsection

@push('scripts')
<script>
/* "Dumating na Backjob" badge — click to acknowledge (Andrew 2026-10-22) */
function ackBackjob(btn) {
    var id = btn.getAttribute('data-id');
    if (!id) return;
    btn.disabled = true;
    fetch('/sales/prototype/' + id + '/backjob-ack', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/json'
        },
        body: '{}'
    }).then(function (r) { return r.json(); }).then(function (d) {
        if (d && d.success) {
            var span = document.createElement('span');
            span.className = 'bj-ack-badge done';
            span.title = 'Na-confirm na dumating ang backjob';
            span.textContent = '✓ Dumating na Backjob';
            btn.replaceWith(span);
        } else {
            btn.disabled = false;
            alert((d && d.message) || 'Hindi na-save. Subukan ulit.');
        }
    }).catch(function () {
        btn.disabled = false;
        alert('Hindi na-save. Subukan ulit.');
    });
}
function showPendingModal() {
    document.getElementById('pendingModal').style.display = 'block';
}
function closePendingModal() {
    document.getElementById('pendingModal').style.display = 'none';
}

/* ===== Freebie Requests approval inbox (Manager/CEO/COO) ===== */
function showFreebiePendingModal() {
    var modal = document.getElementById('freebiePendingModal');
    if (!modal) return;
    modal.style.display = 'block';
    loadFreebiePendingRequests();
}
function closeFreebiePendingModal() {
    var modal = document.getElementById('freebiePendingModal');
    if (modal) modal.style.display = 'none';
}
function loadFreebiePendingRequests() {
    var body = document.getElementById('freebiePendingBody');
    if (!body) return;
    body.innerHTML = '<div class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin"></i> Loading...</div>';
    fetch('{{ route('sales.prototype.freebie.all-pending') }}')
        .then(function(r) { return r.json(); })
        .then(function(list) {
            if (!Array.isArray(list) || list.length === 0) {
                body.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-check-circle text-success"></i> Wala nang pending freebie request.</div>';
                var btn = document.getElementById('freebieToggleBtn');
                if (btn) btn.style.display = 'none';
                return;
            }
            var html = '';
            list.forEach(function(r) {
                var dept = {1:'iPrint',2:'Consol',3:'Cinco',4:'Class',5:'MTO',6:'Other'}[r.department_id] || '';
                var itemsHtml = '';
                (r.items || []).forEach(function(it) {
                    itemsHtml += '<div class="d-flex align-items-start gap-2 py-1" style="font-size:12px;">';
                    itemsHtml += '<span class="badge bg-secondary">' + it.quantity + '×</span>';
                    itemsHtml += '<div>' + it.description + (it.purpose ? ' <span class="text-muted">(' + it.purpose + ')</span>' : '') + '</div>';
                    itemsHtml += '</div>';
                });
                html += '<div class="border rounded p-2 mb-2" style="border-color:#e5e7eb !important;">';
                html += '<div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">';
                html += '<div>';
                var saleUrl = '{{ route('sales.prototype.show', ':SALE_ID') }}'.replace(':SALE_ID', r.sale_id);
                html += '<a href="' + saleUrl + '" target="_blank" style="font-weight:700;font-size:13px;color:#0d6efd;text-decoration:none;">' + r.sales_number + '</a>';
                if (dept) html += ' <span class="badge bg-secondary" style="font-size:10px;">' + dept + '</span>';
                html += '<div style="font-size:12px;color:#6c757d;">' + (r.customer_name || '—') + '</div>';
                html += '</div>';
                html += '<div class="text-end">';
                html += '<div class="text-muted" style="font-size:11px;">by ' + (r.requested_by_name || 'Unknown') + ' · ' + r.age_hours + 'h ago</div>';
                html += '<div class="mt-1 d-flex gap-1 justify-content-end">';
                html += '<button class="btn btn-sm btn-success" onclick="approveFreebieReq(' + r.id + ', this)"><i class="fas fa-check"></i> Approve</button>';
                html += '<button class="btn btn-sm btn-outline-danger" onclick="rejectFreebieReq(' + r.id + ', this)"><i class="fas fa-times"></i> Reject</button>';
                html += '</div></div>';
                html += '</div>';
                if (r.notes) html += '<div class="text-muted fst-italic" style="font-size:12px;">"' + r.notes + '"</div>';
                html += itemsHtml;
                html += '</div>';
            });
            body.innerHTML = html;
        })
        .catch(function() {
            body.innerHTML = '<div class="text-danger text-center py-3">Failed to load freebie requests.</div>';
        });
}
function approveFreebieReq(id, btn) {
    if (!confirm('Approve freebie request #' + id + '? Bubuo ito ng Freebie Slip.')) return;
    btn.disabled = true;
    fetch('{{ route('sales.prototype.freebie.approve', 'REQUEST_ID') }}'.replace('REQUEST_ID', id), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').getAttribute('content')
        },
        body: JSON.stringify({})
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            loadFreebiePendingRequests();
            refreshFreebieCount();
        } else { alert(data.error || 'Failed.'); btn.disabled = false; }
    })
    .catch(function() { alert('Request failed.'); btn.disabled = false; });
}
function rejectFreebieReq(id, btn) {
    var reason = prompt('Ilagay ang dahilan ng pag-reject:');
    if (reason === null) return;
    reason = reason.trim();
    if (!reason) { alert('Kailangan ng dahilan para i-reject.'); return; }
    btn.disabled = true;
    fetch('{{ route('sales.prototype.freebie.reject', 'REQUEST_ID') }}'.replace('REQUEST_ID', id), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').getAttribute('content')
        },
        body: JSON.stringify({reason: reason})
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            loadFreebiePendingRequests();
            refreshFreebieCount();
        } else { alert(data.error || 'Failed.'); btn.disabled = false; }
    })
    .catch(function() { alert('Request failed.'); btn.disabled = false; });
}
function refreshFreebieCount() {
    fetch('{{ route('sales.prototype.freebie.pending-count') }}')
        .then(function(r) { return r.json(); })
        .then(function(d) {
            var btn = document.getElementById('freebieToggleBtn');
            if (!btn) return;
            var count = d.count || 0;
            if (count > 0) {
                btn.style.display = '';
                var b = btn.querySelector('.pending-count-badge');
                if (b) b.textContent = count;
            } else {
                btn.style.display = 'none';
            }
        })
        .catch(function() {});
}

function requestTime(btn) {
    var saleId = btn.getAttribute('data-sale-id');
    var saleNumber = btn.getAttribute('data-sale-number');
    if (!confirm('I-request ang needed time para sa ' + saleNumber + '? Ma-notify ang sales agent na mag-set ng oras sa My Sales.')) return;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
    fetch('{{ route('sales.prototype.request-time', ':ID') }}'.replace(':ID', saleId), {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({})
    }).then(function(r) { return r.json().then(function(d) { return { ok: r.ok, d: d }; }); })
      .then(function(res) {
        if (res.ok && res.d.success) {
            btn.outerHTML = '<span class="badge bg-warning text-dark"><i class="fas fa-hourglass-half"></i> Waiting…</span>';
            alert(res.d.message);
        } else {
            alert(res.d.message || 'Request failed.');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-clock"></i> Request Time';
        }
      })
      .catch(function() {
        alert('Request failed. Please try again.');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-clock"></i> Request Time';
      });
}

// === BULK ARCHIVE COMPLETED (Andrew 2026-11-19) — CEO/COO only ===
// Preview muna (GET) para makita ang qualified/skipped, tapos POST para ituloy.
// Hindi ito nag-a-archive ng basta: ang server ang nag-a-validate ng criteria.
function archiveCompletedFlow() {
    var btn = document.getElementById('archiveCompletedBtn');
    if (!btn) return;
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '{{ csrf_token() }}';
    var orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking...';

    fetch('{{ route('sales.prototype.archive-completed') }}?preview=1', {
        headers: { 'Accept': 'application/json' }
    })
    .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, data: d }; }); })
    .then(function (res) {
        btn.disabled = false;
        btn.innerHTML = orig;
        if (!res.ok || !res.data.success) {
            alert('⚠️ ' + (res.data.message || 'Hindi ma-check ang completed orders.'));
            return;
        }
        var d = res.data;
        if (d.eligible_count === 0) {
            var msgZero = 'Walang order na qualified i-archive ngayon.\n\n';
            msgZero += 'Nakita: ' + d.candidates + ' completed order(s)\n';
            msgZero += 'Qualified: 0\n';
            if (d.skipped_count) msgZero += 'Nilaktawan: ' + d.skipped_count + ' — ' + d.skipped[0].reason;
            alert(msgZero);
            return;
        }

        var msg = '📦 ARCHIVE COMPLETED\n\n';
        msg += 'Qualified i-archive: ' + d.eligible_count + ' order(s)\n';
        msg += 'Kabuuang halaga: ₱' + Number(d.eligible_amount).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2}) + '\n';
        if (d.skipped_count) {
            msg += '\nNilaktawan: ' + d.skipped_count + '\n';
            d.skipped.slice(0, 5).forEach(function (s) {
                msg += '  • ' + (s.sales_number || ('#' + s.id)) + ' — ' + s.reason + '\n';
            });
            if (d.skipped_count > 5) msg += '  ... at ' + (d.skipped_count - 5) + ' pa\n';
        }
        msg += '\nItuloy ang archive? (nababalik pa ito sa Archived page)';
        if (!confirm(msg)) return;

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Archiving...';
        fetch('{{ route('sales.prototype.archive-completed') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({ confirm: 1 })
        })
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, data: d }; }); })
        .then(function (res2) {
            if (res2.ok && res2.data.success) {
                alert('✅ ' + res2.data.message);
                location.reload();
            } else {
                btn.disabled = false;
                btn.innerHTML = orig;
                alert('⚠️ ' + (res2.data.message || 'Hindi natuloy ang archive.'));
            }
        })
        .catch(function () {
            btn.disabled = false;
            btn.innerHTML = orig;
            alert('❌ Network error. Please try again.');
        });
    })
    .catch(function () {
        btn.disabled = false;
        btn.innerHTML = orig;
        alert('❌ Network error. Please try again.');
    });
}

function requestTimeAll() {
    var btn = document.getElementById('requestTimeAllBtn');
    if (!confirm('I-enable ang Set Time button para sa LAHAT ng sales na due within 1 day (o overdue)? Magagawa ng mga sales agent na mag-set ng date at oras sa My Sales nila.')) return;
    btn.disabled = true;
    var orig = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Enabling...';
    fetch('{{ route('sales.prototype.request-time-all') }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({})
    }).then(function(r) { return r.json().then(function(d) { return { ok: r.ok, d: d }; }); })
      .then(function(res) {
        if (res.ok && res.d.success) {
            alert(res.d.message);
            location.reload();
        } else {
            alert(res.d.message || 'Request failed.');
            btn.disabled = false;
            btn.innerHTML = orig;
        }
      })
      .catch(function() {
        alert('Request failed. Please try again.');
        btn.disabled = false;
        btn.innerHTML = orig;
      });
}

function notifyAgent(btn) {
    var saleId = btn.getAttribute('data-sale-id');
    var saleNumber = btn.getAttribute('data-sale-number');
    var type = btn.getAttribute('data-type');
    var urgent = btn.getAttribute('data-urgent') === '1';

    btn.disabled = true;
    btn.innerHTML = '⏳';

    fetch('{{ route('sales.prototype.notify-agent', ':ID') }}'.replace(':ID', saleId), {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ type: type, urgent: urgent })
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            showToast('✅ ' + data.message);
            // Huwag nang mag-full reload (Andrew 2026-09-24) — i-update in place ang badge
            // para hindi na "naglo-loading" kada notify.
            var wrap = btn.parentNode;
            if (wrap) {
                wrap.innerHTML = '<span class="badge bg-secondary" title="Last notified just now">🔔 just now</span>' +
                    '<button type="button" class="btn btn-sm btn-danger notify-btn" style="width:26px;height:26px;padding:0;font-size:14px;line-height:1;border-radius:5px;margin-left:4px;display:inline-flex;align-items:center;justify-content:center;" data-sale-id="' + saleId + '" data-sale-number="' + saleNumber + '" data-type="' + type + '" data-urgent="1" title="🚨 URGENT: Notify agent now (bypasses 24h cooldown)" onclick="event.stopPropagation();notifyAgent(this)">🚨</button>';
            } else {
                btn.disabled = false;
                btn.innerHTML = urgent ? '🚨' : '🔔';
            }
        } else if (data.cooldown) {
            showToast('⏳ ' + data.message, 'error');
            btn.disabled = false;
            btn.innerHTML = urgent ? '🚨' : '🔔';
        } else {
            showToast('⚠️ ' + (data.message || 'Failed to notify agent.'), 'error');
            btn.disabled = false;
            btn.innerHTML = urgent ? '🚨' : '🔔';
        }
    })
    .catch(function() {
        showToast('❌ Network error. Please try again.', 'error');
        btn.disabled = false;
        btn.innerHTML = urgent ? '🚨' : '🔔';
    });
}

function showToast(msg, type) {
    var existing = document.getElementById('notifyToast');
    if (existing) existing.remove();
    var toast = document.createElement('div');
    toast.id = 'notifyToast';
    toast.textContent = msg;
    toast.style.cssText = 'position:fixed;bottom:24px;right:24px;z-index:9999;background:' + (type === 'error' ? '#dc3545' : '#198754') + ';color:#fff;padding:12px 20px;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,0.2);font-size:14px;font-weight:600;max-width:360px;transition:opacity 0.3s;';
    document.body.appendChild(toast);
    setTimeout(function() { toast.style.opacity = '0'; setTimeout(function() { toast.remove(); }, 300); }, 2500);
}

// Phase 3: approve/reject an overloaded Class sale (pending_approval)
function overloadAction(saleId, action, btn) {
    if (!confirm(action === 'approve' ? 'Approve this overloaded sale? It will count toward the day load.' : 'Reject this overloaded sale? It will be cancelled.')) return;
    if (btn) { btn.disabled = true; }
    var csrf = document.querySelector('meta[name="csrf-token"]');
    fetch('/sales/prototype/' + saleId + '/' + (action === 'approve' ? 'approve-overload' : 'reject-overload'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf ? csrf.content : '{{ csrf_token() }}', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({})
    })
    .then(function(r) { return r.json(); })
    .then(function(d) {
        if (d.success) {
            showToast('✅ ' + d.message, 'success');
            setTimeout(function() { window.location.reload(); }, 800);
        } else {
            showToast(d.message || 'Action failed.', 'error');
            if (btn) { btn.disabled = false; }
        }
    })
    .catch(function() {
        showToast('Network error — please try again.', 'error');
        if (btn) { btn.disabled = false; }
    });
}

function togglePendingRows() {
    var btn = document.getElementById('pendingToggleBtn');    var rows = document.querySelectorAll('#orderTable tbody tr.has-pending');
    var allHidden = true;
    rows.forEach(function(row) { if (row.style.display !== 'none') allHidden = false; });
    
    if (allHidden) {
        // Show only pending rows
        var allRows = document.querySelectorAll('#orderTable tbody tr');
        allRows.forEach(function(r) {
            if (r.querySelector('td[colspan]')) return;
            r.style.display = r.classList.contains('has-pending') ? '' : 'none';
        });
        btn.classList.add('active');
    } else {
        // Show all rows
        var allRows = document.querySelectorAll('#orderTable tbody tr');
        allRows.forEach(function(r) { r.style.display = ''; });
        btn.classList.remove('active');
    }
}

function filterTable() {
    var search = document.getElementById('searchInput').value.toLowerCase();
    var dept = document.getElementById('deptFilter').value;
    var status = document.getElementById('statusFilter').value;
    var payment = document.getElementById('paymentFilter').value;
    var agent = document.getElementById('agentFilter').value;
    var photo = document.getElementById('photoFilter').value;
    var dateFrom = document.getElementById('dateFrom').value;
    var dateTo = document.getElementById('dateTo').value;
    var stage = document.getElementById('stageFilter').value;
    var prio = document.getElementById('prioFilter').checked;
    var rows = document.querySelectorAll('#orderTable tbody tr');
    
    rows.forEach(function(row) {
        // Skip empty row
        if (row.querySelector('td[colspan]')) return;
        
        var text = row.textContent.toLowerCase();
        var rowDept = row.querySelector('.dept-badge') ? row.querySelector('.dept-badge').textContent.trim() : '';
        var deptMatch = !dept || rowDept === document.querySelector('#deptFilter option[value="' + dept + '"]').textContent;
        
        var activeDot = row.querySelector('.pipeline-dot.active');
        var statusMatch = !status || (activeDot && activeDot.closest('.pipeline-step').title === document.querySelector('#statusFilter option[value="' + status + '"]').textContent);
        
        // Payment filter: match badge text in the Payment Status column (8th td)
        var payBadge = '';
        var payTd = row.querySelector('td:nth-child(8) .badge');
        if (payTd) payBadge = payTd.textContent.trim();
        var paymentMatch = true;
        if (payment === 'paid') paymentMatch = payBadge.indexOf('Paid') !== -1;
        else if (payment === 'refunded') paymentMatch = payBadge.indexOf('Refunded') !== -1;
        else if (payment === 'pending') paymentMatch = payBadge.indexOf('Pending') !== -1;
        else if (payment === 'rejected') paymentMatch = payBadge.indexOf('Rejected') !== -1;
        else if (payment === 'balance') {
            // With Balance Due: red badge with amount in Payment Status column (8th td)
            var balBadge = row.querySelector('td:nth-child(8) .badge.bg-danger');
            paymentMatch = !!balBadge;
        }
        
        // Agent filter: match clean data-agent attribute (raw sales_agent_name),
        // NOT the whole 12th td (which includes time badge / Waiting… / Request Time text).
        var rowAgent = (row.getAttribute('data-agent') || '').trim();
        var agentMatch = !agent || rowAgent === agent;
        
        // Photo filter: row has data-photos attribute
        var photoStatus = row.getAttribute('data-photos') || '';
        var photoMatch = !photo || photoStatus === photo;
        
        // Set Time filter: row has data-time-req attribute (none/requested/set)
        var timeReq = row.getAttribute('data-time-req') || '';
        var timeReqFilterVal = document.getElementById('timeReqFilter').value;
        var timeReqMatch = !timeReqFilterVal || timeReq === timeReqFilterVal;
        
        // Days Left filter: row has data-days-left attribute (overdue/today/soon/later/none)
        var daysLeft = row.getAttribute('data-days-left') || '';
        var daysLeftVal = document.getElementById('daysLeftFilter').value;
        var daysLeftMatch = !daysLeftVal || daysLeft === daysLeftVal;
        
        // Date filter: row has data-date attribute (YYYY-MM-DD)
        var rowDate = row.getAttribute('data-date') || '';
        var dateMatch = true;
        if (dateFrom && rowDate < dateFrom) dateMatch = false;
        if (dateTo && rowDate > dateTo) dateMatch = false;
        
        // Stage filter: row has data-stage attribute
        var rowStage = row.getAttribute('data-stage') || '';
        // __BACKJOB__ ay server-side na-filter na (walang data-stage na tumutugma) —
        // huwag nang i-hide lahat ng rows dito.
        var stageMatch = !stage || stage === '__BACKJOB__' || rowStage === stage;
        
        // Priority filter: row has data-prio attribute (toggle — show only rows WITH a priority)
        var rowPrio = row.getAttribute('data-prio') || '';
        var prioMatch = !prio || rowPrio !== '';
        
        var searchMatch = !search || text.indexOf(search) !== -1;
        
        row.style.display = (deptMatch && statusMatch && paymentMatch && agentMatch && photoMatch && dateMatch && stageMatch && prioMatch && searchMatch && timeReqMatch && daysLeftMatch) ? '' : 'none';
    });
}

// Sort table rows by needed-by time (Set Time) — ascending or descending
function sortByNeededTime() {
    document.getElementById('dueSort').value = ''; // one sort active at a time
    var dir = document.getElementById('timeSort').value;
    var tbody = document.querySelector('#orderTable tbody');
    var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr')).filter(function(row) {
        return !row.querySelector('td[colspan]');
    });
    
    rows.sort(function(a, b) {
        var ta = a.getAttribute('data-needed-by') || '';
        var tb = b.getAttribute('data-needed-by') || '';
        // Rows without a set time always sink to the bottom
        if (!ta && !tb) return 0;
        if (!ta) return 1;
        if (!tb) return -1;
        if (dir === 'desc') return ta < tb ? 1 : (ta > tb ? -1 : 0);
        return ta < tb ? -1 : (ta > tb ? 1 : 0);
    });
    
    rows.forEach(function(row) {
        tbody.appendChild(row);
    });
}

// Sort table rows by due date (remaining days) — ascending (soonest/overdue first) or descending
function sortByDueDate() {
    document.getElementById('timeSort').value = ''; // one sort active at a time
    var dir = document.getElementById('dueSort').value;
    var tbody = document.querySelector('#orderTable tbody');
    var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr')).filter(function(row) {
        return !row.querySelector('td[colspan]');
    });

    rows.sort(function(a, b) {
        var da = a.getAttribute('data-due') || '';
        var db = b.getAttribute('data-due') || '';
        // Rows without a due date (dispatched/done/never set) sink to the bottom
        if (!da && !db) return 0;
        if (!da) return 1;
        if (!db) return -1;
        if (dir === 'desc') return da < db ? 1 : (da > db ? -1 : 0);
        return da < db ? -1 : (da > db ? 1 : 0);
    });

    rows.forEach(function(row) {
        tbody.appendChild(row);
    });
}

// Populate agent filter options from table rows
// NOTE: use the clean data-agent attribute (raw sales_agent_name). Reading the 12th td's
// textContent would include the time badge / "Waiting…" / "Request Time" button text,
// which polluted the dropdown with entries like "Joie Dacuyan Sep 18, 2026 5:00 PM".
function populateAgentFilter() {
    var agentSelect = document.getElementById('agentFilter');
    // Reset to the placeholder so re-runs don't duplicate options
    agentSelect.innerHTML = '<option value="">All Agents</option>';
    var seen = {};
    var names = [];
    document.querySelectorAll('#orderTable tbody tr').forEach(function(row) {
        if (row.querySelector('td[colspan]')) return;
        var a = (row.getAttribute('data-agent') || '').trim();
        if (a && !seen[a]) {
            seen[a] = true;
            names.push(a);
        }
    });
    names.sort(function(x, y) { return x.localeCompare(y); });
    names.forEach(function(a) {
        var opt = document.createElement('option');
        opt.value = a;
        opt.textContent = a;
        agentSelect.appendChild(opt);
    });
}

function resetFilters() {
    ['searchInput', 'deptFilter', 'statusFilter', 'paymentFilter', 'agentFilter', 'photoFilter', 'dateFrom', 'dateTo', 'stageFilter', 'timeReqFilter', 'timeSort', 'dueSort', 'daysLeftFilter'].forEach(function(id) {
        document.getElementById(id).value = '';
    });
    document.getElementById('prioFilter').checked = false;
    filterTable();
}

// === PRODUCTION STATUS DROPDOWN — move kanban card ===
document.addEventListener('change', function(e) {
    var sel = e.target.closest('.prod-status-select');
    if (!sel) return;
    var saleId = sel.getAttribute('data-sale-id');
    var opt = sel.options[sel.selectedIndex];
    var stage = opt.value;
    var newStatus = opt.getAttribute('data-status');
    var oldStage = sel.getAttribute('data-current');
    var row = sel.closest('tr');
    sel.disabled = true;
    var csrf = document.querySelector('meta[name="csrf-token"]');
    fetch('/sales/prototype/' + saleId + '/update-status', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf ? csrf.content : ''
        },
        body: JSON.stringify({ kanban_status: newStatus, production_stage: stage })
    })
    .then(function(r) { return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, data: d }; }); })
    .then(function(res) {
        sel.disabled = false;
        if (res.ok && res.data.success) {
            sel.setAttribute('data-current', stage);
            showToast('✅ Tagged ' + stage + ' → ' + newStatus + ' sa kanban', 'success');
            updatePipelineInRow(row, newStatus);
            // INSTANT PRIO: auto-clear sa DISPATCH + auto-promote (no reload)
            applyPriorityMap(res.data.priority_map);
        } else {
            sel.value = oldStage;
            showToast('⚠️ ' + (res.data.message || 'Failed to update status.'), 'error');
        }
    })
    .catch(function() {
        sel.disabled = false;
        sel.value = oldStage;
        showToast('❌ Network error. Please try again.', 'error');
    });
});

// === PRIORITY DROPDOWN — tag Prio 1-15 (Manager/CEO/COO may force insert) ===
var priorityMax = @json($priorityMax ?? 15);
var canForcePriority = @json($canForcePriority ?? false);
// Custom styled confirm dialog (replaces plain browser confirm())
function prioForceDialog(prio, holder, onYes) {
    var ov = document.getElementById('prioForceOverlay');
    if (ov) ov.remove();
    ov = document.createElement('div');
    ov.id = 'prioForceOverlay';
    ov.className = 'prio-confirm-overlay';
    ov.innerHTML =
        '<div class="prio-confirm-card">' +
            '<div class="prio-confirm-head">' +
                '<div class="prio-confirm-icon">⚡</div>' +
                '<div class="prio-confirm-title">Force insert Prio ' + prio + '?</div>' +
                '<div class="prio-confirm-sub">Taken na ang slot na ito &mdash; hawak ni <span class="prio-confirm-holder">' + (holder || 'isa pang order') + '</span></div>' +
            '</div>' +
            '<div class="prio-confirm-body">' +
                '<div class="prio-confirm-warn">⚠️ Kapag itinuloy: uurong ng <b>+1</b> ang lahat ng may Prio &ge; <b>' + prio + '</b>, at ang kasalukuyang <b>Prio ' + priorityMax + '</b> ay mawawalan ng tag. Ang order na ito ang kukuha ng Prio <b>' + prio + '</b>.</div>' +
            '</div>' +
            '<div class="prio-confirm-foot">' +
                '<button type="button" class="prio-confirm-btn prio-confirm-cancel">Cancel</button>' +
                '<button type="button" class="prio-confirm-btn prio-confirm-force">⚡ Force Insert</button>' +
            '</div>' +
        '</div>';
    document.body.appendChild(ov);
    requestAnimationFrame(function() { ov.classList.add('show'); });
    var done = false;
    function close(result) {
        if (done) return;
        done = true;
        ov.classList.remove('show');
        setTimeout(function() { ov.remove(); if (result && onYes) onYes(); }, 150);
    }
    ov.addEventListener('click', function(e) { if (e.target === ov) close(false); });
    ov.querySelector('.prio-confirm-cancel').addEventListener('click', function() { close(false); });
    ov.querySelector('.prio-confirm-force').addEventListener('click', function() { close(true); });
}
function sendPriority(saleId, sel, oldPrio, prio, force) {
    var csrf = document.querySelector('meta[name="csrf-token"]');
    sel.disabled = true;
    fetch('/sales/prototype/' + saleId + '/priority', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf ? csrf.content : ''
        },
        body: JSON.stringify({ priority: prio, force: force })
    })
    .then(function(r) { return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, data: d }; }); })
    .then(function(res) {
        sel.disabled = false;
        if (res.ok && res.data.success) {
            sel.setAttribute('data-current', prio);
            if (prio) {
                sel.style.background = '#fff3cd';
                sel.style.color = '#856404';
                sel.style.fontWeight = '600';
            } else {
                sel.style.background = '';
                sel.style.color = '';
                sel.style.fontWeight = '';
            }
            showToast(res.data.message || '✅ Priority saved', 'success');
            // AUTO-PROMOTE / force shift: i-refresh agad ang lahat ng dropdown (no reload)
            applyPriorityMap(res.data.priority_map);
        } else if (!force && res.data && res.data.can_force && canForcePriority) {
            // Server: Taken ang napili pero pwede kang mag-force — prompt at auto-retry.
            // (Hindi umaasa sa client-side Taken detection para hindi ma-stale ang dropdown.)
            sel.value = oldPrio;
            var holder = res.data.holder || 'isa pang order';
            prioForceDialog(prio, holder, function() {
                sendPriority(saleId, sel, oldPrio, prio, true);
            });
        } else {
            sel.value = oldPrio;
            showToast('⚠️ ' + (res.data.message || 'Failed to save priority.'), 'error');
        }
    })
    .catch(function() {
        sel.disabled = false;
        sel.value = oldPrio;
        showToast('❌ Network error. Please try again.', 'error');
    });
}
document.addEventListener('change', function(e) {
    var sel = e.target.closest('.prio-select');
    if (!sel) return;
    var saleId = sel.getAttribute('data-sale-id');
    var oldPrio = sel.getAttribute('data-current');
    var prio = sel.value;
    var opt = sel.options[sel.selectedIndex];
    var isTaken = prio && opt && opt.getAttribute('data-taken') === '1';
    if (isTaken) {
        if (!canForcePriority) {
            sel.value = oldPrio;
            showToast('⚠️ Taken na ang Prio ' + prio + ' — Manager/CEO/COO lang ang pwedeng mag-force insert.', 'error');
            return;
        }
        var holder = (opt.getAttribute('data-holder') || 'isa pang order');
        prioForceDialog(prio, holder, function() {
            sendPriority(saleId, sel, oldPrio, prio, true);
        });
        return;
    }
    sendPriority(saleId, sel, oldPrio, prio, false);
});

function updatePipelineInRow(row, status) {
    var statuses = ['new', 'sample_approval', 'design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed'];
    var idx = statuses.indexOf(status);
    if (idx < 0 || !row) return;
    row.querySelectorAll('.pipeline-step').forEach(function(step, i) {
        var dot = step.querySelector('.pipeline-dot');
        dot.classList.remove('completed', 'active');
        if (i < idx) dot.classList.add('completed');
        else if (i === idx) dot.classList.add('active');
    });
    row.querySelectorAll('.pipeline-line').forEach(function(line, i) {
        line.classList.remove('completed');
        if (i < idx) line.classList.add('completed');
    });
}

// === INSTANT PRIO UI UPDATE (auto-clear sa DISPATCH + auto-promote) — no reload ===
// Ang priority_map ay [sale_id => priority|null] na galing sa server response.
function applyPriorityMap(priorityMap) {
    if (!priorityMap) return;
    var used = {};
    Object.keys(priorityMap).forEach(function(saleId) {
        var prio = priorityMap[saleId];
        if (prio) used[prio] = saleId;
        var sel = document.querySelector('.prio-select[data-sale-id="' + saleId + '"]');
        if (!sel) return;
        var row = sel.closest('tr');
        sel.value = prio ? String(prio) : '';
        sel.setAttribute('data-current', prio ? String(prio) : '');
        if (row) row.setAttribute('data-prio', prio ? String(prio) : '');
        if (prio) {
            sel.style.background = '#fff3cd';
            sel.style.color = '#856404';
            sel.style.fontWeight = '600';
        } else {
            sel.style.background = '';
            sel.style.color = '';
            sel.style.fontWeight = '';
        }
    });
    // Rebuild "Taken" options batay sa bagong map (auto-promote/force insert ay maaaring
    // magbakante o mag-occupy ng slots) — para consistent agad kahit walang reload.
    document.querySelectorAll('.prio-select').forEach(function(s) {
        var sid = s.getAttribute('data-sale-id');
        Array.prototype.forEach.call(s.options, function(opt) {
            if (!opt.value) return;
            var n = parseInt(opt.value, 10);
            var taken = used[n] && used[n] !== sid;
            opt.disabled = taken && !canForcePriority;
            if (taken) {
                opt.setAttribute('data-taken', '1');
                // Hanapin ang sales number ng may-ari ng slot para sa confirm message
                var holderSel = document.querySelector('.prio-select[data-sale-id="' + used[n] + '"]');
                var holderSn = '';
                if (holderSel) {
                    var hrow = holderSel.closest('tr');
                    if (hrow) {
                        var link = hrow.querySelector('a[href*="/sales/prototype/"]');
                        if (link) holderSn = link.textContent.trim();
                    }
                }
                opt.setAttribute('data-holder', holderSn);
                opt.textContent = canForcePriority ? 'Prio ' + n + ' (Taken — click para i-force)' : 'Prio ' + n + ' (Taken)';
            } else {
                opt.removeAttribute('data-taken');
                opt.removeAttribute('data-holder');
                opt.textContent = 'Prio ' + n;
            }
        });
    });
}

// Agent options are now rendered server-side (persisted across pages). Only fall back to
// JS population when the server rendered no options (e.g. empty scope) — Andrew 2026-09-18.
document.addEventListener('DOMContentLoaded', function () {
    var ag = document.getElementById('agentFilter');
    if (ag && ag.options.length <= 1) populateAgentFilter();
});
</script>
@endpush
