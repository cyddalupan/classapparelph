@extends('layouts.app')

@section('title', 'Production Calendar')

@push('styles')
<style>
/* ========== SALE DETAIL MODAL STYLES (shared with kanban) ========== */
.sale-detail-section {
        margin-bottom: 20px;
    }
    .sale-detail-section h6 {
        font-weight: 600;
        color: #495057;
        border-bottom: 2px solid #e9ecef;
        padding-bottom: 6px;
        margin-bottom: 12px;
    }
    .sale-detail-section .item-card {
        background: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: 8px;
        padding: 12px;
        margin-bottom: 10px;
    }
    .sale-detail-section .item-card .item-label {
        font-size: 11px;
        color: #6c757d;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .sale-detail-section .item-card .item-value {
        font-size: 13px;
        font-weight: 500;
    }
    .sale-detail-section .subitem-row {
        display: inline-flex;
        align-items: center;
        background: white;
        border: 1px solid #e9ecef;
        border-radius: 6px;
        padding: 4px 10px;
        margin: 2px;
        font-size: 12px;
    }
    .sale-detail-section .print-detail {
        background: #e7f5ff;
        border-radius: 6px;
        padding: 8px 12px;
        margin-top: 8px;
        font-size: 12px;
    }
    .sale-detail-section .ref-image {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 6px;
        border: 1px solid #dee2e6;
        margin: 3px;
        cursor: pointer;
        transition: transform 0.2s;
    }
    .sale-detail-section .ref-image:hover {
        transform: scale(1.1);
    }
    .sale-detail-section .payment-img {
        max-width: 100%;
        max-height: 200px;
        border-radius: 8px;
        border: 1px solid #dee2e6;
    }
    .sale-detail-section .subtotal-row {
        display: flex;
        justify-content: space-between;
        padding: 4px 0;
        font-size: 13px;
    }
    .sale-detail-section .total-row {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        font-weight: 700;
        font-size: 15px;
        border-top: 2px solid #dee2e6;
        margin-top: 4px;
    }
/* ========== BASE ========== */
.calendar-wrapper {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06);
    overflow: hidden;
}
.calendar-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 1.2rem 2rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.5rem;
}
.calendar-header h4 { margin: 0; font-weight: 700; }
.calendar-nav { display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap; }
.calendar-nav .btn-outline-light { border-color: rgba(255,255,255,0.3); color: white; }
.calendar-nav .btn-outline-light:hover { background: rgba(255,255,255,0.15); border-color: rgba(255,255,255,0.5); }
.week-label { font-size: 1rem; font-weight: 600; min-width: 200px; text-align: center; }

/* ========== DEPT TABS ========== */
.dept-tabs {
    padding: 0.8rem 2rem;
    border-bottom: 1px solid #eef1ff;
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
    background: #fafbff;
}
.dept-tab {
    padding: 0.4rem 1rem;
    border-radius: 20px;
    border: 2px solid #e0e0e0;
    background: white;
    font-weight: 600;
    font-size: 0.85rem;
    cursor: pointer;
    transition: all 0.2s;
}
.dept-tab:hover { border-color: #667eea; background: #f0f2ff; }
.dept-tab.active { background: #667eea; color: white; border-color: #667eea; }
.dept-tab.all-tab.active { background: #6c757d; color: white; border-color: #6c757d; }

/* ========== DATE RANGE PICKER BAR ========== */
.range-bar {
    padding: 0.8rem 2rem;
    background: #f8f9ff;
    border-bottom: 1px solid #eef1ff;
    display: flex;
    align-items: center;
    gap: 1rem;
    flex-wrap: wrap;
}
.range-bar label { font-weight: 600; font-size: 0.85rem; color: #555; margin: 0; }
.range-bar input[type="date"] {
    border: 1px solid #d0d5e0;
    border-radius: 6px;
    padding: 0.35rem 0.6rem;
    font-size: 0.85rem;
    color: #333;
}
.range-bar .btn-apply {
    background: #667eea;
    color: white;
    border: none;
    border-radius: 6px;
    padding: 0.35rem 1.2rem;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
}
.range-bar .btn-apply:hover { background: #5568d0; }
    /* Priority toggle (With Priority) */
    .range-bar .prio-toggle {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 0.35rem 0.7rem;
        border: 1px solid #d0d5e0;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 600;
        background: #fff;
        cursor: pointer;
        white-space: nowrap;
        user-select: none;
    }
    .range-bar .prio-toggle input { margin: 0; }

/* ========== WEEKLY GRID ========== */
.week-container { padding: 1rem 2rem; }

/* Month ribbon — ONE ribbon for the whole visible range */
.month-ribbon {
    text-align: center;
    padding: 0.4rem 0;
    margin-bottom: 0.6rem;
    background: linear-gradient(90deg, transparent, #f0f2ff, transparent);
    font-size: 0.9rem;
    font-weight: 700;
    color: #555;
    letter-spacing: 1px;
}

.week-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 5px;
    margin-bottom: 1.5rem;
}
.day-header {
    text-align: center;
    font-weight: 700;
    font-size: 0.75rem;
    color: #888;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 0.4rem 0;
    border-bottom: 2px solid #eef1ff;
}

/* Scrollable day cell — PARA MADAMING PROJECTS */
.day-cell {
    min-height: 120px;
    max-height: 280px;
    background: #fafbff;
    border-radius: 8px;
    padding: 0.3rem;
    border: 1px solid #e8ecf5;
    display: flex;
    flex-direction: column;
    min-width: 0;
}
.day-cell .day-head {
    display: flex;
    align-items: center;
    gap: 3px;
    margin-bottom: 0.15rem;
    flex-shrink: 0;
    flex-wrap: wrap;
}
.day-cell .day-number {
    font-size: 0.75rem;
    font-weight: 700;
    color: #666;
    padding: 0.15rem 0.3rem;
    flex-shrink: 0;
}
.day-cell .day-totals {
    display: flex;
    gap: 2px;
    margin-left: auto;
    flex-wrap: wrap;
    justify-content: flex-end;
}
.day-cell .day-total {
    display: inline-block;
    font-size: 0.72rem;
    font-weight: 800;
    color: #fff;
    border-radius: 10px;
    padding: 0.12rem 0.5rem;
    line-height: 1.3;
    white-space: nowrap;
}
.day-cell .day-total-1 {
    background: #667eea;
}
.day-cell .day-total-2 {
    background: #f0932b;
}
.day-cell .day-total-3 {
    background: #28a745;
}
.day-cell .day-total-eff {
    background: #6f42c1;
}
.day-cell .day-total-eff.over {
    background: #dc3545;
}
.day-cell.overload {
    border-color: #dc3545;
    box-shadow: 0 0 0 2px rgba(220,53,69,0.2);
    background: rgba(220,53,69,0.05);
}
.day-cell.today { border-color: #667eea; box-shadow: 0 0 0 2px rgba(102,126,234,0.15); }
.day-cell.drag-over { border-color: #198754; box-shadow: 0 0 0 2.5px rgba(25,135,84,0.4); background: rgba(25,135,84,0.06); }
.day-cell { position: relative; }
/* Class CLOSED date (Prod Manager / CEO / COO switch) */
.day-cell.closed { border-color:#991b1b; box-shadow:0 0 0 2px rgba(153,27,27,.25); background:repeating-linear-gradient(45deg, rgba(153,27,27,.08), rgba(153,27,27,.08) 8px, rgba(153,27,27,.02) 8px, rgba(153,27,27,.02) 16px); }
.day-cell.closed .day-number { color:#991b1b; }
.day-close-btn { position:absolute; top:3px; right:3px; border:none; background:#fff; border-radius:6px; font-size:11px; line-height:1; padding:2px 3px; cursor:pointer; box-shadow:0 1px 3px rgba(0,0,0,.18); z-index:6; }
.day-close-btn:hover { background:#fef3c7; }
.day-close-btn.is-closed { background:#fee2e2; }
.closed-note { font-size:9px; font-weight:800; letter-spacing:.6px; color:#991b1b; text-align:center; padding:2px 0 3px; }
.day-cell.today .day-number {
    background: #667eea;
    color: white;
    border-radius: 50%;
    width: 22px;
    height: 22px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.7rem;
}
.day-cell .day-projects-list {
    flex: 1;
    overflow-y: auto;
    overflow-x: hidden;
    min-height: 0;
}
/* Thin scrollbar */
.day-cell .day-projects-list::-webkit-scrollbar { width: 3px; }
.day-cell .day-projects-list::-webkit-scrollbar-thumb { background: #d0d5e0; border-radius: 3px; }

.day-project {
    font-size: 0.68rem;
    padding: 0.3rem 0.4rem;
    margin-bottom: 0.2rem;
    border-radius: 4px;
    cursor: pointer;
    transition: transform 0.1s;
    line-height: 1.25;
    flex-shrink: 0;
    min-width: 0;
    max-width: 100%;
}
.day-project:hover { transform: translateX(2px); }
.day-project.moved {
    box-shadow: 0 0 0 1.5px #fd7e14;
    background-image: linear-gradient(135deg, rgba(253,126,20,0.08) 0%, rgba(253,126,20,0.02) 100%);
}
.day-project.dragging {
    opacity: 0.5;
    transform: scale(0.97);
}
.day-project .dp-moved-badge {
    display: inline-block;
    background: #fd7e14;
    color: #fff;
    font-size: 0.5rem;
    font-weight: 700;
    padding: 1px 5px;
    border-radius: 8px;
    margin-bottom: 2px;
    letter-spacing: 0.3px;
}
.day-project .dp-prio-badge {
    display: inline-block;
    font-size: 0.5rem;
    font-weight: 700;
    padding: 1px 5px;
    border-radius: 8px;
    margin-bottom: 2px;
    letter-spacing: 0.3px;
}
.cal-view-btn {
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 600;
    padding: 4px 12px;
}
.cal-view-btn.active {
    background: #667eea;
    border-color: #667eea;
    color: #fff;
}
.cal-view-btn.active:hover { color: #fff; }
.day-project .dp-title-row {
    display: flex;
    align-items: center;
    gap: 3px;
    min-width: 0;
}
.day-project .dp-title-row .dp-name {
    flex: 1 1 auto;
    min-width: 0;
}
.day-project .dp-title-row .dp-split-btn {
    flex: 0 0 auto;
    font-size: 0.7rem;
    padding: 3px 6px;
}
.day-project .dp-name {
    font-weight: 700;
    display: block;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.day-project .dp-mockup {
    width: 100%;
    height: 68px;
    object-fit: contain;
    object-position: center;
    background: #fff;
    border-radius: 4px;
    margin-bottom: 3px;
    display: block;
    border: 1px solid rgba(0,0,0,0.08);
}
.day-project .dp-qty {
    font-size: 0.6rem;
    font-weight: 800;
    color: #fff;
    background: #667eea;
    border-radius: 8px;
    padding: 0.05rem 0.4rem;
    white-space: nowrap;
}
.day-project .dp-split-chip {
    display: inline-block;
    font-size: 0.52rem;
    font-weight: 800;
    color: #fff;
    background: #e67e22;
    border-radius: 8px;
    padding: 0.04rem 0.35rem;
    margin-left: 3px;
    vertical-align: middle;
    white-space: nowrap;
}
.day-project .dp-split-btn {
    border: none;
    background: #e67e22;
    color: #fff;
    font-size: 0.6rem;
    line-height: 1;
    border-radius: 6px;
    padding: 2px 5px;
    margin-left: 3px;
    vertical-align: middle;
    cursor: pointer;
}
.day-project .dp-split-btn:hover { background: #cf5f1a; }
.day-project.is-split { box-shadow: inset 0 0 0 1px rgba(230,126,34,0.35); }
.day-project .dp-stage {
    display: inline-block;
    font-size: 0.5rem;
    font-weight: 700;
    padding: 0.05rem 0.35rem;
    border-radius: 8px;
    margin-top: 2px;
    white-space: nowrap;
}
.day-project .dp-stage-select {
    width: 100%;
    font-size: 0.55rem;
    font-weight: 700;
    padding: 0.1rem 0.2rem;
    border-radius: 4px;
    border: 1px solid rgba(0,0,0,0.12);
    margin-top: 2px;
    cursor: pointer;
    background: #fff;
    color: #495057;
    max-width: 100%;
}
.day-project .dp-meta {
    font-size: 0.6rem;
    opacity: 0.8;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.day-project .dp-dept {
    font-size: 0.55rem;
    padding: 0.05rem 0.35rem;
    border-radius: 6px;
    font-weight: 700;
    display: inline-block;
}
.day-project .dp-amount {
    font-weight: 700;
    white-space: nowrap;
}
.day-project .dp-items {
    display: flex;
    flex-wrap: wrap;
    gap: 2px;
    margin-top: 3px;
}
.day-project .dp-item {
    font-size: 0.55rem;
    background: rgba(255,255,255,0.7);
    color: #555;
    padding: 0.05rem 0.3rem;
    border-radius: 3px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
    border: 1px solid rgba(0,0,0,0.06);
}


/* ========== SIDE SUMMARY ========== */
.summary-panel {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06);
    padding: 1.5rem;
    position: sticky;
    top: 1rem;
}
.summary-panel h6 {
    font-weight: 700;
    color: #667eea;
    border-bottom: 2px solid #667eea;
    padding-bottom: 0.5rem;
    margin-bottom: 1rem;
}
.summary-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.4rem 0;
    border-bottom: 1px solid #f0f0f0;
    font-size: 0.85rem;
}
.summary-item:last-child { border-bottom: none; }
.legend-item {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.72rem;
    color: #555;
    padding: 0.15rem 0;
}
.legend-dot {
    display: inline-block;
    width: 12px;
    height: 12px;
    border-radius: 4px;
    flex-shrink: 0;
}
.summary-item-compact { padding: 0.2rem 0; font-size: 0.75rem; }
.summary-item-compact .value { font-size: 0.8rem; }
.summary-item .value { font-weight: 700; }
.summary-stat { text-align: center; padding: 0.4rem 0.5rem; }
.summary-stat .stat-number { font-size: 1.4rem; font-weight: 800; color: #667eea; }
.summary-stat .stat-label { font-size: 0.7rem; color: #999; text-transform: uppercase; letter-spacing: 0.5px; }
    /* Clickable summary toggles */
    .summ-toggle {
        cursor: pointer;
        border-radius: 6px;
        padding: 0.2rem 0.4rem;
        transition: background 0.15s;
        margin: 0 -0.4rem;
    }
    .summ-toggle:hover { background: #f0f2ff; }
    .summ-toggle.active { background: #667eea; color: #fff; }
    .summ-toggle.active .value { color: #fff; }

/* ========== STATUS ========== */
.status-new { background: #e3f2fd; color: #1565c0; }
.status-sample_approval { background: #fef9e7; color: #b7950b; }
.status-design { background: #fff3e0; color: #e65100; }
.status-production { background: #fce4ec; color: #c62828; }
.status-quality_check { background: #f3e5f5; color: #6a1b9a; }
.status-ready_for_delivery { background: #e8f5e9; color: #2e7d32; }
.status-delivered { background: #e0f7fa; color: #00838f; }
.status-completed { background: #e8f5e9; color: #1b5e20; }

.loading-spinner { text-align: center; padding: 3rem; color: #999; }

@media (max-width: 992px) {
    .week-grid { gap: 3px; }
    .day-project { font-size: 0.62rem; padding: 0.2rem 0.3rem; }
}

/* Production Slip (Interactive) */
#modalProdSlipBody { max-height:70vh; overflow-y:auto; }
#modalAddProdSlipBody { max-height:70vh; overflow-y:auto; }
.pslip { font-family: 'Courier New', monospace; font-size: 10pt; color: #000; padding:0 4px; }
.pslip h1 { font-size: 14pt; margin:0 0 2px; text-align:center; }
.pslip .divider { border-top:2px solid #000; margin:2px 0; }
.pslip table { width:100%; border-collapse:collapse; }
.pslip td, .pslip th { border:1px solid #000; padding:2px 4px; text-align:left; font-size:9pt; vertical-align:top; }
.pslip .field-label { font-weight:bold; background:#f0f0f0; white-space:nowrap; width:1%; }
.pslip .mockup-box { border:2px dashed #999; display:flex; align-items:center; justify-content:center; text-align:center; color:#999; font-size:9pt; overflow:hidden; width:100%; aspect-ratio:4/3; max-height:250px; }
.pslip .mockup-box img { max-width:100%; max-height:100%; object-fit:contain; cursor:pointer; }
.pslip .section-title { font-weight:bold; font-size:11pt; margin:2px 0; }
.pslip .cut-counts { margin-top:6px; border:1.5px solid #000; padding:4px 6px; background:#fafafa; }
.pslip .cut-counts .section-title { margin:0 0 2px; font-size:10pt; }
.pslip .cut-counts table { border-collapse:collapse; margin-bottom:4px; }
.pslip .cut-counts td { border:none; font-size:9pt; padding:0 2px; }
.pslip .chk { width:16px; height:16px; cursor:pointer; accent-color:#198754; margin:0; vertical-align:middle; }
.pslip tr.done td { text-decoration:line-through; color:#999; }
.pslip .no-border td, .pslip .no-border { border:none; }

    /* NAME LIST light-gray full grid (roster tables) — overrides .no-border & black borders */
    .pslip table.roster-table th, .pslip table.roster-table td { border:1px solid #bbb !important; }
    .pslip table.roster-table tr.roster-filler td { border:1px solid #bbb !important; height:14px; }
.ps-comment-list { margin-top:6px; max-height:150px; overflow-y:auto; }
.ps-comment-entry { padding:6px 8px; margin-bottom:4px; background:#f8f9fa; border-radius:4px; font-size:12px; border-left:3px solid #0d6efd; line-height:1.4; }
    .ps-bj-btn { border:none; border-radius:4px; height:22px; padding:0 6px; font-size:9px; font-weight:800; letter-spacing:.3px; line-height:1; cursor:pointer; flex-shrink:0; color:#fff; }
    .ps-bj-btn.ga { background:#6f42c1; }
    .ps-bj-btn.ga:hover:not([disabled]) { background:#5a35a0; }
    .ps-bj-btn.qa { background:#0b5ed7; }
    .ps-bj-btn.qa:hover:not([disabled]) { background:#0a53be; }
    .ps-bj-btn.is-done { background:#198754; cursor:default; }
    .ps-bj-btn[disabled] { background:#e9ecef !important; color:#adb5bd !important; cursor:not-allowed; }
    .ps-bj-wait { font-size:9px; font-weight:700; color:#8a5a00; background:#fff3cd; border:1px solid #ffe69c; border-radius:9px; padding:1px 6px; white-space:nowrap; flex-shrink:0; }

.ps-comment-entry .time { font-size:10px; color:#999; }
.ps-comment-input { display:flex; gap:4px; margin-top:4px; }
.ps-comment-input input { flex:1; border:1px solid #dee2e6; border-radius:4px; padding:6px 8px; font-size:12px; }
.ps-comment-input button { padding:6px 12px; font-size:12px; background:#0d6efd; color:white; border:none; border-radius:4px; cursor:pointer; }
@media (max-width: 768px) {
    .calendar-header { flex-direction: column; padding: 1rem; }
    .dept-tabs, .range-bar { padding: 0.5rem 1rem; }
    .week-container { padding: 0.5rem; }
}
.cm-overlay {
    display: none;
    position: fixed;
    z-index: 10000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.45);
    backdrop-filter: blur(3px);
    align-items: center;
    justify-content: center;
    animation: cmFadeIn 0.2s;
}
@keyframes cmFadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}
.cm-modal {
    background: #fff;
    max-width: 480px;
    width: 90%;
    border-radius: 14px;
    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
    overflow: hidden;
    animation: cmSlideUp 0.25s ease-out;
}
@keyframes cmSlideUp {
    from { transform: translateY(20px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.cm-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 24px;
    border-bottom: 1px solid #eee;
}
.cm-header h4 {
    margin: 0;
    font-size: 17px;
    font-weight: 600;
}
.cm-close {
    background: none;
    border: none;
    font-size: 28px;
    cursor: pointer;
    color: #999;
    line-height: 1;
    padding: 0 4px;
}
.cm-close:hover { color: #333; }
.cm-body {
    padding: 24px;
}
.cm-body-text {
    margin: 0 0 16px;
    font-size: 15px;
    color: #333;
    line-height: 1.5;
}
.cm-info-box {
    background: #f0f7ff;
    border-left: 4px solid #0d6efd;
    padding: 12px 14px;
    border-radius: 8px;
    font-size: 13px;
    color: #555;
    line-height: 1.4;
}
.cm-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 16px 24px;
    border-top: 1px solid #eee;
    background: #fafafa;
}
.cm-cancel-btn {
    padding: 8px 20px;
    border: 1px solid #ddd;
    border-radius: 8px;
    background: #fff;
    color: #555;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.15s;
}
.cm-cancel-btn:hover {
    background: #f5f5f5;
    border-color: #ccc;
}
.cm-confirm-btn {
    padding: 8px 20px;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    color: #fff;
    transition: all 0.15s;
    min-width: 130px;
}
.cm-confirm-btn:disabled {
    opacity: 0.7;
    cursor: not-allowed;
}
.cm-approve {
    background: #198754;
}
.cm-approve:hover:not(:disabled) {
    background: #157347;
}
.cm-reject {
    background: #dc3545;
}
.cm-reject:hover:not(:disabled) {
    background: #bb2d3b;
}
.cm-reject-input-group {
    margin-top: 8px;
}
.cm-reason-input {
    width: 100%;
    padding: 10px 14px;
    border: 2px solid #dee2e6;
    border-radius: 10px;
    font-size: 14px;
    resize: vertical;
    transition: border-color 0.2s;
    box-sizing: border-box;
    font-family: inherit;
}
.cm-reason-input:focus {
    outline: none;
    border-color: #0d6efd;
    box-shadow: 0 0 0 3px rgba(13,110,253,0.1);
}
.cm-char-hint {
    font-size: 12px;
    color: #999;
    margin-top: 6px;
    text-align: right;
}
.cm-char-count {
    font-weight: 600;
}

</style>
@endpush

@section('content')
<div class="container-fluid py-4">
    <div class="row">
        <div class="col-lg-9">
            <div class="calendar-wrapper">
                <!-- Header -->
                <div class="calendar-header">
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                        <h4 style="margin:0;"><i class="fas fa-calendar-alt me-2"></i>Production Calendar</h4>
                        <div class="btn-group btn-group-sm" role="group" style="margin:0;">
                            <button type="button" class="btn btn-outline-light cal-view-btn" id="viewWeekBtn" onclick="setView('week')"><i class="fas fa-calendar-week"></i> Week</button>
                            <button type="button" class="btn btn-light cal-view-btn active" id="viewMonthBtn" onclick="setView('month')"><i class="fas fa-calendar-alt"></i> Month</button>
                        </div>
                    </div>
                    <div class="calendar-nav">
                        <button class="btn btn-sm btn-outline-light" onclick="changeWeek(-1)">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <span class="week-label" id="weekLabel">This Week</span>
                        <button class="btn btn-sm btn-outline-light" onclick="changeWeek(1)">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-light ms-2" onclick="goToToday()">
                            <i class="fas fa-calendar-day"></i> Today
                        </button>
                    </div>
                </div>

                <!-- Department Tabs -->
                <div class="dept-tabs" id="deptTabs">
                    @if(!(auth()->user() && auth()->user()->isProdManager()))
                    <button class="dept-tab all-tab active" data-dept="all" onclick="filterDept('all')">All</button>
                    @endif
                    @if(!(auth()->user() && auth()->user()->isProdManager()))
                    <button class="dept-tab" data-dept="iPrint" onclick="filterDept('iPrint')" style="border-color:#0d6efd;color:#0d6efd;"><i class="fas fa-print"></i> iPrint</button>
                    @endif
                    @if(!(auth()->user() && auth()->user()->isProdManager()))
                    <button class="dept-tab" data-dept="Consol" onclick="filterDept('Consol')" style="border-color:#198754;color:#198754;"><i class="fas fa-layer-group"></i> Consol</button>
                    @endif
                    <button class="dept-tab @if(!(auth()->user() && auth()->user()->isProdManager()))@else active @endif" data-dept="Class" onclick="filterDept('Class')" style="border-color:#6f42c1;color:#6f42c1;"><i class="fas fa-tshirt"></i> Class</button>
                    @if(!(auth()->user() && auth()->user()->isProdManager()))
                    <button class="dept-tab" data-dept="Cinco" onclick="filterDept('Cinco')" style="border-color:#dc3545;color:#dc3545;"><i class="fas fa-star"></i> Cinco</button>
                    <button class="dept-tab" data-dept="MTO" onclick="filterDept('MTO')" style="border-color:#fd7e14;color:#fd7e14;"><i class="fas fa-ruler-combined"></i> MTO</button>
                    <button class="dept-tab" data-dept="Other" onclick="filterDept('Other')" style="border-color:#6c757d;color:#6c757d;"><i class="fas fa-ellipsis-h"></i> Other</button>
                    @endif
                </div>

                <!-- Date Range Picker -->
                <div class="range-bar" id="rangeBar">
                    <label><i class="fas fa-calendar-range me-1"></i> Show from:</label>
                    <input type="date" id="rangeStart">
                    <label>to:</label>
                    <input type="date" id="rangeEnd">
                    <button class="btn-apply" onclick="applyRange()">Apply</button>
                    <button class="btn btn-sm btn-outline-secondary" onclick="resetToWeek()" style="font-size:0.8rem;">This Week</button>
                    <label class="prio-toggle" title="Show only projects with a priority">
                        <input type="checkbox" id="calPrioFilter" onchange="applyCalPrioFilter()"> ⭐ With Priority
                    </label>
                    @if($canFilterAgent ?? false)
                    <label class="agent-filter" title="Filter by sales agent" style="display:inline-flex;align-items:center;gap:0.4rem;font-weight:600;font-size:0.85rem;color:#555;margin:0;">
                        <i class="fas fa-user-tie"></i> Agent:
                        <select id="calAgentFilter" onchange="applyCalAgentFilter()" style="padding:3px 8px;border-radius:6px;border:1px solid #dee2e6;font-size:0.8rem;max-width:170px;">
                            <option value="">All agents</option>
                        </select>
                    </label>
                    @endif
                </div>

                <!-- Weekly Grid -->
                <div class="week-container" id="weekContainer">
                    <div class="loading-spinner">
                        <i class="fas fa-spinner fa-spin fa-2x mb-2"></i>
                        <p>Loading calendar...</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Side Summary -->
        <div class="col-lg-3">
            <div class="summary-panel" id="summaryPanel">
                <h6><i class="fas fa-chart-pie me-2"></i>Summary</h6>
                <div id="summaryContent">
                    <p class="text-muted small">Select dates to see summary</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Project Detail Modal -->
<div class="modal fade" id="projectModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-info-circle me-2"></i>Project Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <!-- Tab bar -->
            <div style="display:flex;border-bottom:2px solid #dee2e6;padding:0 16px;">
                <button class="prod-tab active" data-tab="details" style="background:none;border:none;padding:10px 16px;font-size:14px;font-weight:600;color:#0d6efd;border-bottom:3px solid #0d6efd;cursor:pointer;margin-bottom:-2px;">
                    <i class="fas fa-info-circle me-1"></i>Details
                </button>
                <button class="prod-tab" data-tab="prodSlip" style="background:none;border:none;padding:10px 16px;font-size:14px;font-weight:500;color:#666;border-bottom:3px solid transparent;cursor:pointer;margin-bottom:-2px;">
                    <i class="fas fa-clipboard-list me-1"></i>Production Slip
                </button>
                <button class="prod-tab" data-tab="addProdSlip" style="background:none;border:none;padding:10px 16px;font-size:14px;font-weight:500;color:#666;border-bottom:3px solid transparent;cursor:pointer;margin-bottom:-2px;">
                    <i class="fas fa-plus-circle me-1"></i>Additional Production Slip
                </button>
                <button class="prod-tab" data-tab="freebieSlip" style="background:none;border:none;padding:10px 16px;font-size:14px;font-weight:500;color:#666;border-bottom:3px solid transparent;cursor:pointer;margin-bottom:-2px;">
                    <i class="fas fa-gift me-1" style="color:#7c3aed;"></i>Freebie Slip
                </button>
            </div>
            <div class="modal-body" id="projectModalBody">Loading...</div>
            <div class="modal-body" id="modalProdSlipBody" style="display:none;"></div>
            <div class="modal-body" id="modalAddProdSlipBody" style="display:none;"></div>
            <div class="modal-body" id="modalFreebieSlipBody" style="display:none;"></div>
            <div class="modal-footer">
                <a href="#" id="calendarEditBtn" class="btn btn-primary" target="_blank" style="display:none;">
                    <i class="fas fa-edit"></i> Edit
                </a>
                <a href="#" id="calendarPrintSlipBtn" class="btn btn-success" target="_blank" style="display:none;">
                    <i class="fas fa-print"></i> Print Slip
                </a>
                <button type="button" id="calendarSplitBtn" class="btn btn-warning" style="display:none;" title="Hatiin sa ilang dates (Class projects)">
                    <i class="fas fa-scissors me-1"></i>I-split
                </button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Calendar Info/Notification Modal (replaces browser alert) -->
<div class="modal fade" id="calInfoModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="calInfoTitle"><i class="fas fa-info-circle me-2"></i>Notice</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="calInfoBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<!-- Calendar Reschedule Confirm Modal (replaces browser confirm) -->
<div class="modal fade" id="calConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-calendar-plus me-2"></i>Confirm Reschedule</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="calConfirmBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="calConfirmBtn"><i class="fas fa-check"></i> Confirm Move</button>
            </div>
        </div>
    </div>
</div>

<!-- Calendar Split Confirm Modal (Class big projects → hati sa ilang dates) -->
<div class="modal fade" id="calSplitModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-scissors me-2"></i>I-split ang Project (Class)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="calSplitBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger me-auto" id="calSplitRemoveBtn" style="display:none;"><i class="fas fa-undo me-1"></i> Alisin ang Split</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="calSplitOkBtn"><i class="fas fa-check"></i> OK — I-split</button>
            </div>
        </div>
    </div>
</div>

<!-- Class Calendar: Close/Open Date confirm modal (pinalit sa plain browser confirm) -->
<style>
#calCloseModal .cclose-content { border:0; border-radius:18px; overflow:hidden; box-shadow:0 24px 60px rgba(15,23,42,.28); }
#calCloseModal .cclose-hero { position:relative; padding:26px 24px 22px; text-align:center; color:#fff; }
#calCloseModal .cclose-hero.is-close { background:linear-gradient(135deg,#7f1d1d 0%,#dc2626 55%,#f97316 135%); }
#calCloseModal .cclose-hero.is-open { background:linear-gradient(135deg,#065f46 0%,#10b981 55%,#34d399 135%); }
#calCloseModal .cclose-hero::after { content:""; position:absolute; inset:0; background:radial-gradient(circle at 82% -10%, rgba(255,255,255,.28), transparent 58%); pointer-events:none; }
#calCloseModal .cclose-icon { width:62px; height:62px; margin:0 auto 12px; border-radius:50%; background:rgba(255,255,255,.18); border:2px solid rgba(255,255,255,.5); display:flex; align-items:center; justify-content:center; font-size:25px; position:relative; }
#calCloseModal .cclose-title { font-size:1.14rem; font-weight:800; margin:0 0 4px; letter-spacing:.2px; position:relative; }
#calCloseModal .cclose-sub { font-size:.78rem; opacity:.94; position:relative; }
#calCloseModal .cclose-date { display:flex; align-items:center; justify-content:center; gap:10px; font-size:1.02rem; font-weight:800; color:#0f172a; padding:14px 12px; margin:-32px 18px 0; background:#fff; border-radius:14px; box-shadow:0 10px 26px rgba(15,23,42,.14); position:relative; z-index:2; }
#calCloseModal .cclose-body { padding:18px 22px 4px; }
#calCloseModal .cclose-box { display:flex; gap:10px; font-size:.8rem; line-height:1.45; padding:12px 14px; border-radius:12px; margin-top:16px; }
#calCloseModal .cclose-box.warn { background:#fef2f2; border:1px solid #fecaca; color:#7f1d1d; }
#calCloseModal .cclose-box.ok { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; }
#calCloseModal .cclose-box i { font-size:1rem; margin-top:2px; }
</style>
<div class="modal fade" id="calCloseModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content cclose-content">
      <div class="cclose-hero is-close" id="calCloseHero">
        <div class="cclose-icon" id="calCloseIcon"><i class="fas fa-lock"></i></div>
        <div class="cclose-title" id="calCloseTitle">Isara ang Petsang Ito?</div>
        <div class="cclose-sub" id="calCloseSub">Class department — block ng bagong sale</div>
      </div>
      <div class="cclose-body">
        <div class="cclose-date"><i class="far fa-calendar-alt" style="color:#94a3b8;"></i><span id="calCloseDate">—</span></div>
        <div class="cclose-box warn" id="calCloseBox"><i class="fas fa-exclamation-triangle"></i><div id="calCloseBoxText"></div></div>
        <div id="calCloseReasonWrap" class="mt-3">
          <label class="form-label mb-1" style="font-size:.78rem;font-weight:700;">Reason <span class="text-muted fw-normal">(opsyonal)</span></label>
          <textarea class="form-control form-control-sm" id="calCloseReason" rows="2" placeholder="Hal. holiday, puno na ang araw, machine maintenance..."></textarea>
        </div>
      </div>
      <div class="modal-footer border-0 pt-1 pb-3 px-3">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" id="calCloseConfirmBtn"><i class="fas fa-lock me-1"></i> Oo, Isara</button>
      </div>
    </div>
  </div>
</div>

<div id="confirmDeleteCommentModal" class="cm-overlay" onclick="if(event.target===this)cancelDeleteComment()">
    <div class="cm-modal" style="max-width:420px;">
        <div class="cm-header">
            <h4><i class="fas fa-trash-alt text-danger me-2"></i>Delete Comment</h4>
            <button onclick="cancelDeleteComment()" class="cm-close">&times;</button>
        </div>
        <div class="cm-body">
            <p class="cm-body-text">Are you sure you want to delete this comment?</p>
            <div class="cm-info-box">
                <i class="fas fa-info-circle text-warning me-2"></i>
                The comment will be removed from the list and recorded in the <strong>Deleted history</strong> below with your name and time.
            </div>
        </div>
        <div class="cm-footer">
            <button onclick="cancelDeleteComment()" class="cm-cancel-btn">No</button>
            <button onclick="doDeleteComment()" class="cm-confirm-btn cm-reject"><i class="fas fa-trash-alt me-1"></i>Yes, Delete</button>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
// ========== CONFIG ==========
const DAYS = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
const MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];

const dc = {'iPrint':'#0d6efd','Consol':'#198754','Cinco':'#dc3545','Class':'#6f42c1','MTO':'#fd7e14','Other':'#6c757d','iprint':'#0d6efd','consol':'#198754','cinco':'#dc3545','class':'#6f42c1','mto':'#fd7e14','other':'#6c757d'};

// Same production stage map as manager order list (stage → kanban status)
const PROD_STAGE_MAP = @json($prodStageMap);
const STATUS_TO_STAGE = @json($statusToStage);
// PER-DEPARTMENT stage list (Andrew 2026-11-08): Class = lumang flow, iPrint/Consol = bagong list
const STAGE_ORDER_CLASS = ['FOR SAMPLE','FOR APPROVAL','FOR FORMAT','PRINTING','PRESSING','CUTTING','SEWING','QA','HOLD','DISPATCH','UNPAID','DONE','SUBCON'];
const STAGE_ORDER_NEW   = ['HOLD','STOCK PREPARATION','STOCK LACKING','SAMPLE PRINT MUNA','FOR APPROVAL','FOR FORMAT','PRINTING','PRESSING','QA','DISPATCH','UNPAID','DONE','SUBCON'];
function stageOrderFor(deptId) {
    return [1, 2].indexOf(parseInt(deptId, 10)) !== -1 ? STAGE_ORDER_NEW : STAGE_ORDER_CLASS;
}
// Sales Agents/Reps: read-only calendar — no prices, no card dragging
const IS_SALES_AGENT = @json(auth()->user() && (auth()->user()->isSalesAgent() || auth()->user()->isSalesRepresentative()));
const IS_GA = @json(auth()->user() && auth()->user()->isGa());
const IS_QA = @json(auth()->user() && auth()->user()->isQa());
const psCanEdit = !IS_SALES_AGENT && !IS_GA && !IS_QA;

@php $__canVerifyBj = auth()->user() && (auth()->user()->isAdmin() || auth()->user()->isCoo() || auth()->user()->isProdManager() || auth()->user()->isQa() || auth()->user()->isTrimmerQa() || auth()->user()->role === 'manager'); @endphp
window.psCanVerify = {{ $__canVerifyBj ? 'true' : 'false' }};

// CEO (admin) / COO / managers / Class Production Manager lang ang pwedeng mag-split
const CAN_SPLIT = @json(auth()->user() && (auth()->user()->isManager() || auth()->user()->isCoo()));
// Class per-date CLOSED switch: Prod Manager / CEO / COO lang (same roles as split)
const CAN_CLOSE_DATE = CAN_SPLIT;
var psCurrentUserName = @json(auth()->user()->name ?? '');
const STAGE_COLORS = {
    'STOCK PREPARATION': '#0891b2', 'STOCK LACKING': '#dc3545', 'SAMPLE PRINT MUNA': '#ea580c',
    'SUBCON': '#6c757d',
    'FOR SAMPLE': '#fd7e14', 'FOR APPROVAL': '#fd7e14',
    'FOR FORMAT': '#0d6efd', 'PRINTING': '#0d6efd',
    'PRESSING': '#6f42c1', 'CUTTING': '#6f42c1', 'SEWING': '#6f42c1',
    'QA': '#20c997', 'HOLD': '#6c757d', 'DISPATCH': '#17a2b8',
    'UNPAID': '#dc3545', 'DONE': '#28a745'
};

let curDate = new Date();
@if(!empty($focusDate)) curDate = new Date('{{ $focusDate }}T00:00:00'); @endif
let activeDept = 'all';
let customRange = null; // null = nav mode, {start, end} = range mode
let currentView = 'month'; // 'week' | 'month'  // (Andrew 2026-10-03: naka-default na sa Month/current month)

// ========== VIEW TOGGLE ==========
function setView(view) {
    currentView = view;
    customRange = null; // switching view clears any applied date range
    document.getElementById('viewWeekBtn').classList.toggle('active', view === 'week');
    document.getElementById('viewWeekBtn').classList.toggle('btn-outline-light', view !== 'week');
    document.getElementById('viewMonthBtn').classList.toggle('active', view === 'month');
    document.getElementById('viewMonthBtn').classList.toggle('btn-outline-light', view !== 'month');
    loadCal();
}

// ========== HELPERS ==========
function getMon(d) {
    const date = new Date(d);
    const day = date.getDay();
    date.setDate(date.getDate() - (day === 0 ? 6 : day - 1));
    date.setHours(0,0,0,0);
    return date;
}
function getSun(m) { const d=new Date(m); d.setDate(d.getDate()+6); return d; }
function fmt(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth()+1).padStart(2,'0');
    const day = String(d.getDate()).padStart(2,'0');
    return y+'-'+m+'-'+day;
}
function parseD(s) { if (!s) return null; const d=new Date(s); return isNaN(d.getTime())?null:d; }
function curr(n) { return '₱'+parseFloat(n||0).toLocaleString('en-PH',{minimumFractionDigits:2}); }

function changeWeek(delta) {
    customRange = null;
    if (currentView === 'month') {
        curDate.setMonth(curDate.getMonth() + delta);
    } else {
        curDate.setDate(curDate.getDate()+(delta*7));
    }
    loadCal();
}
function goToToday() {
    customRange = null;
    curDate = new Date();
    loadCal();
}
// With Priority toggle — show only projects that have a priority tag
function applyCalPrioFilter() {
    var cb = document.getElementById('calPrioFilter');
    calFilters.prio = cb ? cb.checked : false;
    applyCalFilters();
    syncSummToggles();
}

// Agent filter — populate dropdown mula sa mga naka-load na project (id → pangalan)
function populateAgentOptions() {
    var sel = document.getElementById('calAgentFilter');
    if (!sel) return;
    var map = {};
    (window.calProjects || []).forEach(function(p) {
        if (p.sales_agent_id != null && p.sales_agent_id !== '') {
            if (!map[p.sales_agent_id]) map[p.sales_agent_id] = p.sales_agent_name || ('Agent #' + p.sales_agent_id);
        }
    });
    var ids = Object.keys(map).sort(function(a, b) {
        return String(map[a]).toLowerCase().localeCompare(String(map[b]).toLowerCase());
    });
    var cur = sel.value;
    var html = '<option value="">All agents</option>';
    ids.forEach(function(id) { html += '<option value="' + id + '">' + map[id] + '</option>'; });
    sel.innerHTML = html;
    if (cur && map[cur]) { sel.value = cur; }
    else { sel.value = ''; calFilters.agent = ''; }
}
function applyCalAgentFilter() {
    var sel = document.getElementById('calAgentFilter');
    calFilters.agent = sel ? sel.value : '';
    applyCalFilters();
}

function filterDept(dept) {
    const changed = String(activeDept) !== String(dept);
    activeDept = dept;
    document.querySelectorAll('.dept-tab').forEach(t=>t.classList.remove('active'));
    document.querySelector(`.dept-tab[data-dept="${dept}"]`).classList.add('active');
    // Andrew 2026-11-13: kapag nagpalit ng department, i-clear ang SUMMARY toggles
    // (garments/fabrics/parts/printsizes/stage/prio/agent). Kung hindi, nananatili ang
    // lumang filter at na-z-zero ang summary (hal. SEWING mula sa Class, tapos lumipat sa iPrint).
    if (changed) {
        calFilters = { prio: false, garments: {}, fabrics: {}, parts: {}, stage: {}, agent: '', printsizes: {} };
        const prio = document.getElementById('calPrioFilter');
        if (prio) prio.checked = false;
        const ag = document.getElementById('calAgentFilter');
        if (ag) ag.value = '';
    }
    loadCal();
}

// ========== DATE RANGE ==========
function applyRange() {
    const s = document.getElementById('rangeStart').value;
    const e = document.getElementById('rangeEnd').value;
    if (!s || !e) { alert('Pumili ng start at end date.'); return; }
    if (s > e) { alert('End date dapat mas bago sa start date.'); return; }
    customRange = {start: new Date(s+'T00:00:00'), end: new Date(e+'T23:59:59')};
    loadCal();
}
function resetToWeek() {
    customRange = null;
    curDate = new Date();
    document.getElementById('rangeStart').value = '';
    document.getElementById('rangeEnd').value = '';
    loadCal();
}

// ========== RENDER ==========
function renderWeek(monday, projects) {
    const today = fmt(new Date());

    // Build 7 day cells
    let html = '<div class="week-grid">';

    // Day headers
    DAYS.forEach(n => { html+=`<div class="day-header">${n}</div>`; });

    for (let i=0; i<7; i++) {
        const d = new Date(monday);
        d.setDate(d.getDate()+i);
        const dateStr = fmt(d);
        const isToday = dateStr === today;

        // Build day projects: split sales render on EVERY date inside their split range
        // (each date gamit ang chunk quantities ng araw na yun); regular sales sa effective date.
        const dayProjects = [];
        projects.forEach(pp => {
            const chunks = (pp.split_chunks && typeof pp.split_chunks === 'object' && Object.keys(pp.split_chunks).length) ? pp.split_chunks : null;
            if (chunks) {
                if (chunks[dateStr]) dayProjects.push(Object.assign({}, pp, { _splitChunk: chunks[dateStr] }));
                return;
            }
            const pd = parseD(pp.rescheduled_date || pp.estimated_completion_date || pp.created_at);
            if (pd && fmt(pd) === dateStr) dayProjects.push(Object.assign({}, pp, { _splitChunk: null }));
        });

        var gt = { g1: 0, g2: 0, g3: 0 };
        dayProjects.forEach(pp => {
            if (pp._splitChunk) {
                gt.g1 += parseInt(pp._splitChunk.g1) || 0;
                gt.g2 += parseInt(pp._splitChunk.g2) || 0;
                gt.g3 += parseInt(pp._splitChunk.g3) || 0;
            } else {
                const tt = getProjectGarmentTotals(pp);
                gt.g1 += tt.g1; gt.g2 += tt.g2; gt.g3 += tt.g3;
            }
        });
        // Effective pcs: JERSEY UP AND DOWN counts 2x (Class capacity: 180/day)
        var effPcs = gt.g1 + (gt.g2 * 2) + gt.g3;
        var isClassCal = activeDept === 'Class';
        var overloaded = isClassCal && effPcs > 180;
        var isClosed = window.closedDates && window.closedDates.indexOf(dateStr) !== -1;
        html += `<div class="day-cell ${isToday?'today':''}${overloaded ? ' overload' : ''}${isClosed ? ' closed' : ''}" data-date="${dateStr}">`;
        html += `<div class="day-head">`;
        html += `<div class="day-number">${d.getDate()}</div>`;
        if (CAN_CLOSE_DATE && isClassCal) html += `<button type="button" class="day-close-btn${isClosed ? ' is-closed' : ''}" data-date="${dateStr}" title="${isClosed ? 'Sarado — i-click para buksan' : 'Isara ang petsang ito (block bagong Class sale)'}">${isClosed ? '🔒' : '🔓'}</button>`;
        if (dayProjects.length > 0) {
            html += `<div class="day-totals" title="${GARMENT_GROUP1.join(' + ')} | ${GARMENT_GROUP2.join(' + ')} (×2) | Iba pang garments${isClassCal ? ' | Effective: ' + effPcs + '/180' : ''}">`;
            html += `<span class="day-total day-total-1">${gt.g1}</span>`;
            html += `<span class="day-total day-total-2">${gt.g2}</span>`;
            html += `<span class="day-total day-total-3">${gt.g3}</span>`;
            if (isClassCal) html += `<span class="day-total day-total-eff${overloaded ? ' over' : ''}">${effPcs}/180</span>`;
            html += '</div>';
        }
        html += '</div>';
        if (isClosed) html += '<div class="closed-note"><i class="fas fa-lock"></i> CLOSED</div>';
        html += '<div class="day-projects-list">';

        if (dayProjects.length === 0) {
            html += `<div style="font-size:0.55rem;color:#ddd;text-align:center;padding:0.5rem 0;">—</div>`;
        } else {
            // Sort: priority-tagged first (Prio 1 → 2 → 3), then original order
            dayProjects.sort(function(a, b) {
                var pa = a.priority ? parseInt(a.priority) : 99;
                var pb = b.priority ? parseInt(b.priority) : 99;
                if (pa !== pb) return pa - pb;
                return 0;
            });
            dayProjects.forEach(p => {
                const splitChunk = p._splitChunk || null;
                const splitKeys = splitChunk && p.split_chunks ? Object.keys(p.split_chunks).sort() : [];
                const splitIdx = splitChunk ? splitKeys.indexOf(dateStr) + 1 : 0;
                const splitTotal = splitKeys.length;
                const dept = p.department_name || 'other';
                const color = dc[dept] || '#6c757d';
                const name = (p.product_label ? p.product_label + (p.sales_agent_name ? ' - ' + p.sales_agent_name : '') : (p.customer_name || 'Unknown'));
                const amt = parseFloat(p.subtotal || p.total_amount || 0);
                const qty = splitChunk ? (parseInt(splitChunk.qty) || 0) : (parseInt(p.total_qty) || 0);
                const stage = p.production_stage || p.kanban_status || '';
                const mockupUrl = p.mockup_url || '';
                const isMoved = !splitChunk && !!p.rescheduled_date && p.rescheduled_date !== p.estimated_completion_date;
                const orig = p.estimated_completion_date ? parseD(p.estimated_completion_date) : null;
                const bd = getProjBreakdown(p);
                const pt = splitChunk ? { g1: parseInt(splitChunk.g1)||0, g2: parseInt(splitChunk.g2)||0, g3: parseInt(splitChunk.g3)||0 } : getProjectGarmentTotals(p);
                const canSplitHere = CAN_SPLIT && !IS_SALES_AGENT && !IS_GA && !IS_QA && String(dept).toLowerCase() === 'class';
                
                html += `<div class="day-project ${isMoved?'moved':''}${splitChunk?' is-split':''}" style="background:${color}15;border-left:3px solid ${splitChunk ? '#e67e22' : (isMoved ? '#fd7e14' : color)};"
                    draggable="${(IS_SALES_AGENT || IS_GA || IS_QA || splitChunk) ? 'false' : 'true'}" data-id="${p.id}" data-split="${splitChunk ? '1' : '0'}" data-prio="${p.priority || ''}" data-agent="${p.sales_agent_id || ''}" data-g1="${pt.g1}" data-g2="${pt.g2}" data-g3="${pt.g3}" data-garments="${bd.garments.join(',')}" data-fabrics="${bd.fabrics.join(',')}" data-parts="${bd.parts.join(',')}" data-printsizes="${bd.printsizes.join(',')}" data-stage="${(p.production_stage || STATUS_TO_STAGE[p.kanban_status] || 'HOLD').replace(/"/g,'&quot;')}" onclick="${(IS_SALES_AGENT || IS_GA || IS_QA) ? '' : `showDetail(${p.id})`}" title="${name}${splitChunk ? ' — ✂ araw ' + splitIdx + '/' + splitTotal : ''}${(IS_SALES_AGENT || IS_GA) ? '' : ' - ' + curr(amt)}">`;
                if (isMoved) {
                    html += `<span class="dp-moved-badge" title="Original: ${orig ? orig.toLocaleDateString('en-US',{month:'short',day:'numeric'}) : '—'}">↗ Moved</span>`;
                }
                if (p.priority) {
                    const prio = parseInt(p.priority);
                    const hue = Math.max(0, Math.min(45, (prio - 1) * 5));
                    const pc = `hsl(${hue}, 85%, 45%)`;
                    html += `<span class="dp-prio-badge" style="background:${pc};color:#fff;font-weight:700;">PRIO ${prio}</span>`;
                }
                // Mockup thumbnail — sa unang chunk lang para hindi maulit-ulit (same as manager list)
                if (mockupUrl && (!splitChunk || splitIdx === 1)) {
                    html += `<img src="${mockupUrl}" alt="mockup" class="dp-mockup" loading="lazy" onerror="this.style.display='none'">`;
                }
                html += `<div class="dp-title-row">`;
                html += `<span class="dp-name">${name}${splitChunk ? '<span class="dp-split-chip">✂ ' + splitIdx + '/' + splitTotal + '</span>' : ''}</span>`;
                if (canSplitHere) {
                    html += `<button type="button" class="dp-split-btn" data-id="${p.id}" title="${splitChunk ? 'Ayusin o alisin ang split' : 'I-split sa ilang dates (Class)'}" onclick="event.stopPropagation();openSplitModal(${p.id})">✂</button>`;
                }
                html += `</div>`;
                html += `<div class="dp-meta">`;
                html += `<span class="dp-dept" style="background:${color};color:white;">${dept}</span>`;
                // Quantity badge
                if (qty > 0) {
                    html += `<span class="dp-qty">×${qty}</span>`;
                }
                if (p.payment_status === 'verified') {
                    html += `<span class="dp-status" style="color:#198754;font-weight:600;">✅</span>`;
                } else if (p.payment_status === 'pending' && p.payment_account_id) {
                    html += `<span class="dp-status" style="color:#856404;">⏳</span>`;
                } else if (p.payment_status === 'rejected') {
                    html += `<span class="dp-status" style="color:#842029;font-weight:600;">❌</span>`;
                }
                if (!IS_SALES_AGENT && !IS_GA && !splitChunk) {
                    html += `<span class="dp-amount">${curr(amt)}</span>`;
                }
                html += `</div>`;
                // Production stage tagging (same rules as manager order list) — hidden for sales agents/reps
                // Sa split cards: sa unang chunk lang para hindi maulit-ulit sa bawat araw
                const curStage = p.production_stage || STATUS_TO_STAGE[p.kanban_status] || 'HOLD';
                // Tiered photo lock — KAPAREHAS ng manager order list (Andrew 2026-11-08):
                //  • walang File Screenshot  → LOCKED lahat (disabled ang buong dropdown)
                //  • may File Screenshot pero walang Sample Color / Approved Design
                //      → pwede pa rin sa FOR SAMPLE / FOR APPROVAL / SAMPLE PRINT MUNA;
                //        naka-lock lang ang Design pataas (hindi na kailangang pumunta sa Kanban)
                const hasFileShot = (p.has_file_shot !== undefined) ? !!p.has_file_shot : !!(p.has_photos);
                const hasColorShot = (p.has_color_shot !== undefined) ? !!p.has_color_shot : !!(p.has_photos);
                const lockedNoPhotos = !hasFileShot;
                const colorLockStages = ['design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed'];
                if (!IS_SALES_AGENT && !IS_GA && (!splitChunk || splitIdx === 1)) {
                    let stageOpts = '';
                    const __order = stageOrderFor(p.department_id);
                    // Legacy stage na hindi kasama sa bagong list — ipakita pa rin para sa row na ito
                    if (curStage && __order.indexOf(curStage) === -1) {
                        stageOpts += `<option value="${curStage}" data-status="${PROD_STAGE_MAP[curStage] || 'production'}" selected>${curStage}</option>`;
                    }
                    __order.forEach(function(st) {
                        const stStatus = PROD_STAGE_MAP[st] || 'new';
                        let dis = '';
                        const balDue = parseFloat(p.balance_due_computed ?? p.balance_due ?? 0);
                        if (stStatus === 'completed' && balDue > 0) {
                            dis = 'disabled';
                        } else if (hasFileShot && !hasColorShot && colorLockStages.indexOf(stStatus) !== -1) {
                            dis = 'disabled';
                        } else if (st === 'SUBCON') {
                            dis = 'disabled';
                        }
                        stageOpts += `<option value="${st}" data-status="${stStatus}" ${st === curStage ? 'selected' : ''} ${dis}>${st}</option>`;
                    });
                    const lockTitle = lockedNoPhotos
                        ? '🔒 Kulang File Screenshot — i-upload muna bago mag-tag ng production status'
                        : (!hasColorShot ? 'Sample/Approval stages lang muna — kailangan ng Sample Color / Approved Design bago lumampas' : 'Production status → kanban');
                    html += `<select class="dp-stage-select" data-sale-id="${p.id}" data-current="${curStage}" ${lockedNoPhotos ? 'disabled' : ''} title="${lockTitle}" onclick="event.stopPropagation()" style="${lockedNoPhotos ? 'background:#e9ecef;color:#adb5bd;cursor:not-allowed;' : ''}">${stageOpts}</select>`;
                }
                html += `</div>`;
            });
        }

        html += '</div></div>';
    }

    html += '</div></div></div>';
    return html;
}

// ========== LOAD ==========
// ========== CLASS CLOSED DATES (Prod Manager / CEO / COO) ==========
window.closedDates = [];
function loadClosedDates(from, to) {
    if (activeDept !== 'Class') { window.closedDates = []; applyClosedDates(); return; }
    fetch('/sales/prototype/blocked-dates?from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to), {
        headers: {'X-Requested-With':'XMLHttpRequest'}
    })
    .then(r => r.ok ? r.json() : {closed_dates:[]})
    .then(data => { window.closedDates = data.closed_dates || []; applyClosedDates(); })
    .catch(() => { window.closedDates = []; applyClosedDates(); });
}
function applyClosedDates() {
    document.querySelectorAll('.day-cell[data-date]').forEach(cell => {
        const d = cell.getAttribute('data-date');
        const isClosed = window.closedDates.indexOf(d) !== -1;
        cell.classList.toggle('closed', isClosed);
        const btn = cell.querySelector('.day-close-btn');
        if (btn) { btn.classList.toggle('is-closed', isClosed); btn.textContent = isClosed ? '\uD83D\uDD12' : '\uD83D\uDD13'; }
        let note = cell.querySelector('.closed-note');
        if (isClosed && !note) {
            const list = cell.querySelector('.day-projects-list');
            note = document.createElement('div'); note.className = 'closed-note';
            note.innerHTML = '<i class="fas fa-lock"></i> CLOSED';
            if (list && list.parentNode) list.parentNode.insertBefore(note, list);
        } else if (!isClosed && note) { note.remove(); }
    });
}
let _closeDateTarget = null;
function _fmtLongDate(dateStr) {
    try { return new Date(dateStr + 'T00:00:00').toLocaleDateString('en-US', {weekday:'long', month:'long', day:'numeric', year:'numeric'}); }
    catch(e) { return dateStr; }
}
function toggleClosingDate(dateStr, currentlyClosed) {
    _closeDateTarget = {date: dateStr, wasClosed: !!currentlyClosed};
    var willClose = !currentlyClosed;
    document.getElementById('calCloseHero').className = 'cclose-hero ' + (willClose ? 'is-close' : 'is-open');
    document.getElementById('calCloseIcon').innerHTML = willClose ? '<i class="fas fa-lock"></i>' : '<i class="fas fa-lock-open"></i>';
    document.getElementById('calCloseTitle').textContent = willClose ? 'Isara ang Petsang Ito?' : 'Buksan Muli ang Petsa?';
    document.getElementById('calCloseSub').textContent = willClose ? 'Class department — block ng bagong sale' : 'Class department — payagan muli ang bagong sale';
    document.getElementById('calCloseDate').textContent = _fmtLongDate(dateStr);
    var box = document.getElementById('calCloseBox');
    box.className = 'cclose-box ' + (willClose ? 'warn' : 'ok');
    box.querySelector('i').className = 'fas ' + (willClose ? 'fa-exclamation-triangle' : 'fa-check-circle');
    document.getElementById('calCloseBoxText').innerHTML = willClose
        ? 'Hindi na makakapag-<strong>create / add product</strong> ng bagong Class sale sa araw na ito. Hindi apektado ang mga <strong>existing</strong> at <strong>pending approval</strong> na sale.'
        : 'Papayagan na ulit ang paggawa ng <strong>bagong</strong> Class sale sa araw na ito.';
    document.getElementById('calCloseReasonWrap').style.display = willClose ? '' : 'none';
    document.getElementById('calCloseReason').value = '';
    var btn = document.getElementById('calCloseConfirmBtn');
    btn.className = 'btn ' + (willClose ? 'btn-danger' : 'btn-success');
    btn.innerHTML = willClose ? '<i class="fas fa-lock me-1"></i> Oo, Isara' : '<i class="fas fa-lock-open me-1"></i> Oo, Buksan';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('calCloseModal')).show();
}
document.addEventListener('click', function(e) {
    if (!e.target.closest('#calCloseConfirmBtn')) return;
    if (!_closeDateTarget) return;
    var t = _closeDateTarget;
    var reason = document.getElementById('calCloseReason').value.trim();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('calCloseModal')).hide();
    doToggleClosingDate(t.date, t.wasClosed, reason);
});
function doToggleClosingDate(dateStr, currentlyClosed, reason) {
    fetch('/sales/prototype/blocked-date/toggle', {
        method:'POST',
        headers:{'Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')||'{{ csrf_token() }}','X-Requested-With':'XMLHttpRequest'},
        body: JSON.stringify({date: dateStr, closed: !currentlyClosed, reason: reason || null})
    })
    .then(r => r.json())
    .then(res => {
        if (!res.success) { showCalInfo('error', res.message || 'Hindi nagawa ang pagbabago.'); return; }
        if (res.closed) { if (window.closedDates.indexOf(dateStr) === -1) window.closedDates.push(dateStr); }
        else { window.closedDates = window.closedDates.filter(x => x !== dateStr); }
        applyClosedDates();
        showCalToast((res.closed ? '🔒 ' : '🔓 ') + res.message);
    })
    .catch(() => showCalInfo('error', 'Network error. Subukan muli.'));
}
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.day-close-btn');
    if (!btn) return;
    e.stopPropagation(); e.preventDefault();
    toggleClosingDate(btn.getAttribute('data-date'), btn.classList.contains('is-closed'));
});

function loadCal() {
    let weeks;
    let label = '';
    let dateStart, dateEnd;

    // A custom date range ("Show from / to" → Apply) takes precedence over the
    // month/week toggle. Fixes: range picker had no effect while in Month view
    // (default since 2026-10-03), so the side Summary never updated (Andrew 2026-10-09).
    if (currentView === 'month' && !customRange) {
        // MONTH MODE — show the full month grid (weeks from 1st to last day)
        const firstOfMonth = new Date(curDate.getFullYear(), curDate.getMonth(), 1);
        const lastOfMonth = new Date(curDate.getFullYear(), curDate.getMonth() + 1, 0);
        const firstMon = getMon(firstOfMonth);
        const lastSun = getSun(getMon(lastOfMonth));
        weeks = [];
        let w = new Date(firstMon);
        while (w <= lastSun) {
            weeks.push(new Date(w));
            w.setDate(w.getDate()+7);
        }
        dateStart = fmt(firstMon);
        dateEnd = fmt(lastSun);
        label = MONTHS[curDate.getMonth()] + ' ' + curDate.getFullYear();
    } else if (customRange) {
        // RANGE MODE — show all weeks between start and end
        const firstMon = getMon(customRange.start);
        const lastSun = getSun(getMon(customRange.end));
        weeks = [];
        let w = new Date(firstMon);
        while (w <= lastSun) {
            weeks.push(new Date(w));
            w.setDate(w.getDate()+7);
        }
        dateStart = fmt(customRange.start);
        dateEnd = fmt(customRange.end);

        const opts = {month:'short', day:'numeric', year:'numeric'};
        label = customRange.start.toLocaleDateString('en-US',opts) + ' — ' + customRange.end.toLocaleDateString('en-US',opts);
    } else {
        // NAV MODE — show 3 weeks (prev, current, next)
        const monday = getMon(curDate);
        weeks = [];
        for (let i=-1; i<=1; i++) {
            const w = new Date(monday);
            w.setDate(w.getDate()+(i*7));
            weeks.push(w);
        }
        dateStart = fmt(weeks[0]);
        dateEnd = fmt(getSun(weeks[weeks.length-1]));

        label = MONTHS[monday.getMonth()]+' '+monday.getDate()+' — '+
                MONTHS[getSun(monday).getMonth()]+' '+getSun(monday).getDate()+', '+monday.getFullYear();
    }

    document.getElementById('weekLabel').textContent = label;

    const container = document.getElementById('weekContainer');
    container.innerHTML = '<div class="loading-spinner"><i class="fas fa-spinner fa-spin fa-2x mb-2"></i><p>Loading calendar...</p></div>';

    fetch('/sales/prototype/calendar-data', {
        method:'POST',
        headers:{'Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')||'{{ csrf_token() }}'},
        body:JSON.stringify({
            start_date: dateStart,
            end_date: dateEnd,
            department: activeDept
        })
    })
    .then(r=>r.json())
    .then(data => {
        const projects = data.projects || [];
        window.calProjects = projects;

        // Single month ribbon across all weeks
        let html = '';
        const allMonths = new Set();
        weeks.forEach(w => {
            for (let i=0; i<7; i++) {
                const d = new Date(w); d.setDate(d.getDate()+i);
                allMonths.add(MONTHS[d.getMonth()]+' '+d.getFullYear());
            }
        });
        html += `<div class="month-ribbon"><i class="far fa-calendar-alt me-2"></i>${[...allMonths].join(' · ')}</div>`;

        weeks.forEach(w => {
            html += renderWeek(w, projects);
        });

        container.innerHTML = html;
        loadClosedDates(dateStart, dateEnd);
        updateSummary(projects);
        initSummToggleClicks();
        populateAgentOptions();
        applyCalFilters();
        syncSummToggles();
    })
    .catch(() => {
        container.innerHTML = '<div class="alert alert-danger">Failed to load calendar. Try refreshing.</div>';
    });
}

// ========== DRAG & DROP RESCHEDULE ==========
let dragSaleId = null;
let dragSaleFromDate = null;

document.addEventListener('dragstart', function(e) {
    if (IS_SALES_AGENT || IS_GA || IS_QA) return;
    const card = e.target.closest('.day-project');
    if (!card) return;
    dragSaleId = card.getAttribute('data-id');
    // Current effective date = the day-cell this card sits in
    const cell = card.closest('.day-cell');
    dragSaleFromDate = cell ? cell.getAttribute('data-date') : null;
    card.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/plain', dragSaleId); } catch(err) {}
});

document.addEventListener('dragend', function(e) {
    const card = e.target.closest('.day-project');
    if (card) card.classList.remove('dragging');
    document.querySelectorAll('.day-cell.drag-over').forEach(function(c) { c.classList.remove('drag-over'); });
    dragSaleId = null;
    dragSaleFromDate = null;
});

document.addEventListener('dragover', function(e) {
    if (IS_SALES_AGENT || IS_GA || IS_QA) return;
    const cell = e.target.closest('.day-cell');
    if (!cell || !dragSaleId) return;
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    document.querySelectorAll('.day-cell.drag-over').forEach(function(c) { c.classList.remove('drag-over'); });
    cell.classList.add('drag-over');
});

document.addEventListener('drop', function(e) {
    if (IS_SALES_AGENT || IS_GA || IS_QA) return;
    const cell = e.target.closest('.day-cell');
    if (!cell || !dragSaleId) return;
    e.preventDefault();
    document.querySelectorAll('.day-cell.drag-over').forEach(function(c) { c.classList.remove('drag-over'); });

    const newDate = cell.getAttribute('data-date');
    if (!newDate) return;

    const saleId = dragSaleId;
    const fromDate = dragSaleFromDate;
    dragSaleId = null;
    dragSaleFromDate = null;

    // NO-PAST RULE: pwede pa bumalik basta hindi pa tapos ang araw sa PH (e.g. Sept 1 pa ngayon →
    // pwede i-usog sa Sept 1). Pag lumipas na ang araw (Sept 2 na), bawal na bumalik sa Sept 1.
    // Compare against Manila date (UTC+8), not the project's own date.
    const manilaToday = new Date(Date.now() + 8 * 3600 * 1000).toISOString().slice(0, 10);
    if (newDate < manilaToday) {
        document.getElementById('calInfoTitle').innerHTML = '<i class="fas fa-exclamation-triangle text-warning me-2"></i>Hindi Pwedeng I-usog Paurong';
        document.getElementById('calInfoBody').innerHTML = '<p class="mb-1">Hindi pwedeng i-usog ang project sa <strong>nakaraang araw</strong>.</p><p class="mb-0 text-muted">Pwede lang sa <strong>' + new Date(manilaToday + 'T00:00:00').toLocaleDateString('en-US', {month:'short', day:'numeric', year:'numeric'}) + '</strong> (ngayon, PH) o mas future date.</p>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('calInfoModal')).show();
        return;
    }

    // Confirm via modal — maghihintay ng confirmation bago mag-fetch
    pendingReschedule = { saleId: saleId, newDate: newDate };
    document.getElementById('calConfirmBody').innerHTML =
        '<p class="mb-1">Ilipat ang project na ito sa <strong>' + new Date(newDate + 'T00:00:00').toLocaleDateString('en-US', {month:'short', day:'numeric', year:'numeric'}) + '</strong>?</p>' +
        '<p class="mb-0 text-muted small">Original date will be kept.<br>(Drag = reschedule dahil na-delay)</p>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('calConfirmModal')).show();
    return;
});

document.addEventListener('click', function(e) {
    if (e.target.closest('#calConfirmBtn')) {
        doReschedule();
    }
});

let pendingReschedule = null;

function doReschedule() {
    if (!pendingReschedule) return;
    const saleId = pendingReschedule.saleId;
    const newDate = pendingReschedule.newDate;
    pendingReschedule = null;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('calConfirmModal')).hide();

    fetch('/sales/prototype/' + saleId + '/reschedule', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}'
        },
        body: JSON.stringify({ date: newDate })
    })
    .then(function(r) { return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, data: d }; }); })
    .then(function(res) {
        if (res.ok && res.data.success) {
            loadCal();
            showCalToast('✅ ' + res.data.message);
        } else {
            showCalInfo('error', res.data.message || 'Failed to reschedule.');
        }
    })
    .catch(function() {
        showCalInfo('error', 'Network error. Please try again.');
    });
}

function showCalInfo(type, msg) {
    document.getElementById('calInfoTitle').innerHTML = (type === 'error' ? '<i class="fas fa-times-circle text-danger me-2"></i>Error' : '<i class="fas fa-info-circle me-2"></i>Notice');
    document.getElementById('calInfoBody').innerHTML = '<p class="mb-0">' + msg + '</p>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('calInfoModal')).show();
}

function showCalToast(msg) {
    const toast = document.createElement('div');
    toast.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;background:#198754;color:#fff;padding:12px 18px;border-radius:8px;box-shadow:0 4px 14px rgba(0,0,0,0.25);font-size:14px;font-weight:600;';
    toast.textContent = msg;
    document.body.appendChild(toast);
    setTimeout(function() { toast.remove(); }, 4000);
}

// ========== SPLIT PROJECT ACROSS MULTIPLE DATES (Class big projects) ==========
// Same garment grouping as server getSplitChunkMap(): evenly divides each garment
// group across the date range, remainder goes to the earliest dates (84/83/83...).
function splitChunkPreview(p, startStr, endStr) {
    const s = parseD(startStr), e = parseD(endStr);
    if (!s || !e || e < s) return { error: 'End date dapat hindi mauna sa start date.' };
    const n = Math.round((e - s) / 86400000) + 1;
    if (n < 2) return { error: 'Pumili ng hindi bababa sa 2 araw.' };
    if (n > 45) return { error: 'Masyadong mahaba (max 45 araw).' };
    const t = getProjectGarmentTotals(p);
    function splitQ(Q) {
        if (Q <= 0) return Array(n).fill(0);
        const base = Math.floor(Q / n), rem = Q % n;
        const out = [];
        for (let i = 0; i < n; i++) out.push(base + (i < rem ? 1 : 0));
        return out;
    }
    const a1 = splitQ(t.g1), a2 = splitQ(t.g2), a3 = splitQ(t.g3);
    const rows = [];
    for (let i = 0; i < n; i++) {
        const d = new Date(s); d.setDate(d.getDate() + i);
        rows.push({
            date: fmt(d),
            label: d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }),
            qty: a1[i] + a2[i] + a3[i],
            eff: a1[i] + (a2[i] * 2) + a3[i]
        });
    }
    return { rows: rows, n: n };
}

let splitTargetId = null;

function openSplitModal(id) {
    const p = (window.calProjects || []).find(x => String(x.id) === String(id));
    if (!p) { showCalInfo('error', 'Project data not found. Reload calendar.'); return; }
    const dept = String(p.department_name || '').toLowerCase();
    if (dept !== 'class') {
        showCalInfo('error', 'Pwede lang i-split ang <strong>Class</strong> department projects.');
        return;
    }
    splitTargetId = id;
    const name = (p.product_label ? p.product_label + (p.sales_agent_name ? ' - ' + p.sales_agent_name : '') : (p.customer_name || 'Unknown'));
    const t = getProjectGarmentTotals(p);
    const totalQty = parseInt(p.total_qty) || 0;
    const eff = t.g1 + (t.g2 * 2) + t.g3;
    const isSplitNow = !!(p.split_start_date && p.split_end_date);
    // Suggestion: start = original effective date (kung future) o ngayon; end = sapat na araw para ≤180 eff/day
    const manilaToday = new Date(Date.now() + 8 * 3600 * 1000).toISOString().slice(0, 10);
    let startVal = isSplitNow ? p.split_start_date : (p.rescheduled_date || p.estimated_completion_date || manilaToday);
    if (startVal < manilaToday) startVal = manilaToday;
    let endVal = isSplitNow ? p.split_end_date : startVal;
    if (!isSplitNow) {
        const needDays = Math.max(2, Math.ceil(eff / 180));
        const d = new Date(startVal + 'T00:00:00');
        d.setDate(d.getDate() + needDays - 1);
        endVal = fmt(d);
    }
    const startLabel = parseD(startVal) ? parseD(startVal).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : startVal;
    const endLabel = parseD(endVal) ? parseD(endVal).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : endVal;
    let html = `
        <p class="mb-1"><strong>${name}</strong></p>
        <p class="mb-2 small text-muted">Qty: <strong>${totalQty}</strong> pcs · Effective: <strong>${eff}</strong> (Class 180/day max).
        <br>Hahatiin nang pantay sa mga dates na pipiliin mo. Original date placement mananatili sa sale.</p>`;
    html += isSplitNow ? `<div class="alert alert-warning py-2 small">⚠️ Naka-split na ang project na ito (${startLabel} → ${endLabel}). Pwede mong baguhin o alisin ang split.</div>` : '';
    html += `
        <div class="row g-2 mb-2">
            <div class="col-6">
                <label class="form-label small mb-1 fw-semibold">Start date</label>
                <input type="date" class="form-control form-control-sm" id="calSplitStart" min="${manilaToday}" value="${startVal}">
            </div>
            <div class="col-6">
                <label class="form-label small mb-1 fw-semibold">End date</label>
                <input type="date" class="form-control form-control-sm" id="calSplitEnd" min="${manilaToday}" value="${endVal}">
            </div>
        </div>
        <div id="calSplitPreview" class="small"></div>`;
    document.getElementById('calSplitBody').innerHTML = html;
    const rmBtn = document.getElementById('calSplitRemoveBtn');
    if (rmBtn) rmBtn.style.display = isSplitNow ? '' : 'none';
    updateSplitPreview(p);
    bootstrap.Modal.getOrCreateInstance(document.getElementById('calSplitModal')).show();
}

function updateSplitPreview(p) {
    const startStr = document.getElementById('calSplitStart') ? document.getElementById('calSplitStart').value : '';
    const endStr = document.getElementById('calSplitEnd') ? document.getElementById('calSplitEnd').value : '';
    const box = document.getElementById('calSplitPreview');
    if (!box) return;
    if (!startStr || !endStr) { box.innerHTML = '<span class="text-muted">Pumili ng start at end date.</span>'; return; }
    const res = splitChunkPreview(p, startStr, endStr);
    if (res.error) { box.innerHTML = '<span class="text-danger">⚠️ ' + res.error + '</span>'; return; }
    const manilaToday = new Date(Date.now() + 8 * 3600 * 1000).toISOString().slice(0, 10);
    if (startStr < manilaToday) { box.innerHTML = '<span class="text-danger">⚠️ Hindi pwedeng pumili ng nakaraang araw (PH).</span>'; return; }
    let rowsHtml = '';
    let hasOver = false;
    res.rows.forEach(function(r) {
        const over = r.eff > 180;
        if (over) hasOver = true;
        rowsHtml += `<div class="d-flex justify-content-between border-bottom py-1 ${over ? 'text-danger fw-bold' : ''}"><span>${r.label}</span><span>${r.qty} pcs · eff ${r.eff}${over ? ' ⚠️' : ''}</span></div>`;
    });
    box.innerHTML = '<div class="fw-semibold mb-1">📅 Preview — ' + res.n + ' araw:</div>' + rowsHtml +
        (hasOver ? '<div class="text-danger mt-1 fw-bold">⚠️ May araw na lalampas sa 180 effective pcs — pumili ng mas maraming araw.</div>' : '');
}

function submitSplit() {
    if (!splitTargetId) return;
    const startStr = document.getElementById('calSplitStart') ? document.getElementById('calSplitStart').value : '';
    const endStr = document.getElementById('calSplitEnd') ? document.getElementById('calSplitEnd').value : '';
    if (!startStr || !endStr) { showCalInfo('error', 'Pumili ng start at end date.'); return; }
    fetch('/sales/prototype/' + splitTargetId + '/split', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}'
        },
        body: JSON.stringify({ split_start_date: startStr, split_end_date: endStr })
    })
    .then(function(r) { return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, data: d }; }); })
    .then(function(res) {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('calSplitModal')).hide();
        if (res.ok && res.data.success) {
            loadCal();
            showCalToast('✅ ' + res.data.message);
        } else {
            showCalInfo('error', res.data.message || 'Failed to split project.');
        }
    })
    .catch(function() {
        showCalInfo('error', 'Network error. Please try again.');
    });
}

function removeSplit() {
    if (!splitTargetId) return;
    fetch('/sales/prototype/' + splitTargetId + '/remove-split', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}'
        },
        body: JSON.stringify({})
    })
    .then(function(r) { return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, data: d }; }); })
    .then(function(res) {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('calSplitModal')).hide();
        if (res.ok && res.data.success) {
            loadCal();
            showCalToast('✅ ' + res.data.message);
        } else {
            showCalInfo('error', res.data.message || 'Failed to remove split.');
        }
    })
    .catch(function() {
        showCalInfo('error', 'Network error. Please try again.');
    });
}

document.addEventListener('click', function(e) {
    if (e.target.closest('.dp-split-btn')) {
        const id = e.target.closest('.dp-split-btn').getAttribute('data-id');
        if (id) openSplitModal(id);
    }
});
document.addEventListener('click', function(e) {
    if (e.target.closest('#calSplitOkBtn')) submitSplit();
    if (e.target.closest('#calSplitRemoveBtn')) removeSplit();
});
document.addEventListener('change', function(e) {
    if (e.target.closest('#calSplitStart') || e.target.closest('#calSplitEnd')) {
        const p = (window.calProjects || []).find(x => String(x.id) === String(splitTargetId));
        if (p) updateSplitPreview(p);
    }
});

// ========== PRODUCTION STAGE TAGGING (same rules as manager order list) ==========
document.addEventListener('change', function(e) {
    const sel = e.target.closest('.dp-stage-select');
    if (!sel) return;
    const saleId = sel.getAttribute('data-sale-id');
    const opt = sel.options[sel.selectedIndex];
    const stage = opt.value;
    const newStatus = opt.getAttribute('data-status');
    const oldStage = sel.getAttribute('data-current');
    sel.disabled = true;
    const csrf = document.querySelector('meta[name="csrf-token"]');
    fetch('/sales/prototype/' + saleId + '/update-status', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf ? csrf.content : '{{ csrf_token() }}'
        },
        body: JSON.stringify({ kanban_status: newStatus, production_stage: stage })
    })
    .then(function(r) { return r.json().catch(function() { return {}; }).then(function(d) { return { ok: r.ok, data: d }; }); })
    .then(function(res) {
        if (res.ok && res.data.success) {
            showToast('✅ Tagged ' + stage + ' → kanban: ' + newStatus, 'success');
            loadCal(); // refresh so kanban/list stay in sync
        } else {
            sel.value = oldStage;
            sel.disabled = false;
            showToast('⚠️ ' + (res.data.message || 'Failed to update status.'), 'error');
        }
    })
    .catch(function() {
        sel.value = oldStage;
        sel.disabled = false;
        showToast('❌ Network error. Please try again.', 'error');
    });
});

function showToast(msg, type) {
    const colors = { success: '#198754', error: '#dc3545' };
    const toast = document.createElement('div');
    toast.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;background:' + (colors[type] || '#0d6efd') + ';color:#fff;padding:12px 18px;border-radius:8px;box-shadow:0 4px 14px rgba(0,0,0,0.25);font-size:14px;font-weight:600;';
    toast.textContent = msg;
    document.body.appendChild(toast);
    setTimeout(function() { toast.remove(); }, 4000);
}

// ========== SUMMARY ==========
// === SUMMARY CLICKABLE FILTERS ===
var calFilters = { prio: false, garments: {}, fabrics: {}, parts: {}, stage: {}, agent: '', printsizes: {} };

// Extract per-project garment/fabric/parts lists (same logic as summary breakdown)
var GARMENT_GROUP1 = ['TSHIRT ROUNDNECK', 'TSHIRT VNECK', 'JERSEY UP'];
var GARMENT_GROUP2 = ['JERSEY UP AND DOWN'];

// Totals per day: G1 = 3 shirt/jersey-up types, G2 = JERSEY UP AND DOWN, G3 = all other garments
function getProjectGarmentTotals(p) {
    var g1 = 0, g2 = 0, g3 = 0;
    (p.services || []).forEach(function(it) {
        var sf = it.sublimationForm || {};
        var g = (sf.garment && sf.garment.name) ? String(sf.garment.name).trim().toUpperCase() : '';
        if (!g) return;
        var qty = parseInt(it.quantity || it.qty || 1) || 1;
        if (GARMENT_GROUP1.indexOf(g) !== -1) g1 += qty;
        else if (GARMENT_GROUP2.indexOf(g) !== -1) g2 += qty;
        else g3 += qty;
    });
    return { g1: g1, g2: g2, g3: g3 };
}

function getGarmentTotals(projects) {
    var g1 = 0, g2 = 0, g3 = 0;
    projects.forEach(function(p) {
        var t = getProjectGarmentTotals(p);
        g1 += t.g1; g2 += t.g2; g3 += t.g3;
    });
    return { g1: g1, g2: g2, g3: g3 };
}

function getProjBreakdown(p) {
    var bd = { garments: {}, fabrics: {}, parts: {}, printsizes: {} };
    (p.services || []).forEach(function(it) {
        var sf = it.sublimationForm || {};
        var g = (sf.garment && sf.garment.name) ? String(sf.garment.name).trim() : '';
        if (g) bd.garments[g] = 1;
        var f = (sf.fabric && sf.fabric.name) ? String(sf.fabric.name).trim() : '';
        if (f) bd.fabrics[f] = 1;
        (sf.parts || []).forEach(function(pa) { if (pa && pa.name) bd.parts[String(pa.name).trim().toUpperCase()] = 1; });
        var specs = sf.specifications || {};
        if (specs.slit && String(specs.slit).toUpperCase() !== 'NO' && String(specs.slit).toUpperCase() !== 'NONE' && String(specs.slit).trim() !== '') bd.parts['SLIT'] = 1;
        if (specs.shoulder && String(specs.shoulder).toUpperCase() === 'RAGLAN') bd.parts['RAGLAN'] = 1;
        if (specs.pocket && String(specs.pocket).toUpperCase() !== 'NO' && String(specs.pocket).toUpperCase() !== 'NONE') bd.parts['POCKET'] = 1;
        Object.keys(specs).forEach(function(k) {
            var v = String(specs[k]).trim().toUpperCase();
            // Only a literal KNITTED COLLAR spec counts — SUBLI/SUBILI PRINT collars are a different option
            if (v.indexOf('KNITTED COLLAR') !== -1) bd.parts['KNITTED COLLAR'] = 1;
        });
        // Print sizes (Logo, A4, Half A4, A3, ...) — Andrew 2026-11-13
        var psz = it.printing && it.printing.printSizes;
        if (Array.isArray(psz)) {
            psz.forEach(function(s) {
                var k = String(s == null ? '' : s).trim();
                if (k) bd.printsizes[k] = 1;
            });
        }
    });
    return { garments: Object.keys(bd.garments), fabrics: Object.keys(bd.fabrics), parts: Object.keys(bd.parts), printsizes: Object.keys(bd.printsizes) };
}

function hasActive(obj) { for (var k in obj) { if (obj[k]) return true; } return false; }
function matchesAny(obj, list) { for (var k in obj) { if (obj[k] && list.indexOf(k) !== -1) return true; } return false; }

// Apply priority + summary toggles to all day-project cards
function applyCalFilters() {
    document.querySelectorAll('#weekContainer .day-project').forEach(function(card) {
        var show = true;
        if (calFilters.prio && !(card.getAttribute('data-prio') || '')) show = false;
        if (show && calFilters.agent) {
            if (String(card.getAttribute('data-agent') || '') !== String(calFilters.agent)) show = false;
        }
        if (show && hasActive(calFilters.garments)) {
            var gl = (card.getAttribute('data-garments') || '').split(',');
            if (!matchesAny(calFilters.garments, gl)) show = false;
        }
        if (show && hasActive(calFilters.fabrics)) {
            var fl = (card.getAttribute('data-fabrics') || '').split(',');
            if (!matchesAny(calFilters.fabrics, fl)) show = false;
        }
        if (show && hasActive(calFilters.parts)) {
            var pl2 = (card.getAttribute('data-parts') || '').split(',');
            if (!matchesAny(calFilters.parts, pl2)) show = false;
        }
        if (show && hasActive(calFilters.printsizes)) {
            var sl = (card.getAttribute('data-printsizes') || '').split(',');
            if (!matchesAny(calFilters.printsizes, sl)) show = false;
        }
        if (show && hasActive(calFilters.stage)) {
            var stl = (card.getAttribute('data-stage') || '').split(',');
            if (!matchesAny(calFilters.stage, stl)) show = false;
        }
        card.style.display = show ? '' : 'none';
    });
    updateDayBadges();
    // Recompute summary from the filtered project set too
    updateSummary(getFilteredProjects());
    syncSummToggles();
}

// Projects matching the currently active filters (same rules as applyCalFilters)
function getFilteredProjects() {
    if (!window.calProjects) return [];
    return window.calProjects.filter(function(p) {
        if (calFilters.prio && !p.priority) return false;
        if (calFilters.agent) {
            if (String(p.sales_agent_id || '') !== String(calFilters.agent)) return false;
        }
        var bd = getProjBreakdown(p);
        if (hasActive(calFilters.garments) && !matchesAny(calFilters.garments, bd.garments)) return false;
        if (hasActive(calFilters.fabrics) && !matchesAny(calFilters.fabrics, bd.fabrics)) return false;
        if (hasActive(calFilters.parts) && !matchesAny(calFilters.parts, bd.parts)) return false;
        if (hasActive(calFilters.printsizes) && !matchesAny(calFilters.printsizes, bd.printsizes)) return false;
        if (hasActive(calFilters.stage)) {
            var pStage = p.production_stage || STATUS_TO_STAGE[p.kanban_status] || 'HOLD';
            if (!calFilters.stage[pStage]) return false;
        }
        return true;
    });
}

// Recompute day badges from currently visible cards (follows active filters)
function updateDayBadges() {
    document.querySelectorAll('#weekContainer .day-cell').forEach(function(cell) {
        var t1 = 0, t2 = 0, t3 = 0;
        cell.querySelectorAll('.day-project').forEach(function(card) {
            if (card.style.display === 'none') return;
            t1 += parseInt(card.getAttribute('data-g1') || 0) || 0;
            t2 += parseInt(card.getAttribute('data-g2') || 0) || 0;
            t3 += parseInt(card.getAttribute('data-g3') || 0) || 0;
        });
        var b1 = cell.querySelector('.day-total-1');
        var b2 = cell.querySelector('.day-total-2');
        var b3 = cell.querySelector('.day-total-3');
        if (b1) b1.textContent = t1;
        if (b2) b2.textContent = t2;
        if (b3) b3.textContent = t3;
    });
}

// Toggle a summary filter (click the summary item)
function toggleSummFilter(type, val, el) {
    if (type === 'prio') {
        calFilters.prio = !calFilters.prio;
        var cb = document.getElementById('calPrioFilter');
        if (cb) cb.checked = calFilters.prio;
    } else {
        if (!calFilters[type]) calFilters[type] = {};
        calFilters[type][val] = !calFilters[type][val];
    }
    applyCalFilters();
    syncSummToggles();
}

// Restore active states on summary items (after re-render)
function syncSummToggles() {
    document.querySelectorAll('#summaryContent .summ-toggle').forEach(function(el) {
        var t = el.getAttribute('data-f-type');
        var v = el.getAttribute('data-f-val');
        var on = false;
        if (t === 'prio') on = calFilters.prio;
        else if (calFilters[t]) on = !!calFilters[t][v];
        el.classList.toggle('active', on);
        var valEl = el.querySelector('.value');
        if (t === 'prio' && valEl) valEl.textContent = on ? 'ON' : 'OFF';
    });
}

// Click delegation for summary toggles
function initSummToggleClicks() {
    var sc = document.getElementById('summaryContent');
    if (sc && !sc.getAttribute('data-toggle-init')) {
        sc.setAttribute('data-toggle-init', '1');
        sc.addEventListener('click', function(e) {
            var el = e.target.closest('.summ-toggle');
            if (!el) return;
            toggleSummFilter(el.getAttribute('data-f-type'), el.getAttribute('data-f-val'), el);
        });
    }
}

function updateSummary(projects) {
    const total = projects.length;
    const totalQty = projects.reduce((s,p)=>s+(parseInt(p.total_qty)||0),0);
    const totalAmt = projects.reduce((s,p)=>s+parseFloat(p.subtotal || p.total_amount || 0),0);
    const totalDep = projects.reduce((s,p)=>s+parseFloat(p.deposit_paid||0),0);

    const db = {}, garb = {}, fab = {}, partb = {}, stb = {}, prsz = {};
    projects.forEach(p => {
        const d = p.department_name || 'other';
        db[d] = (db[d] || 0) + 1;
        // By production stage (SEWING, FOR FORMAT, ...) — project count + pieces
        const st = p.production_stage || STATUS_TO_STAGE[p.kanban_status] || 'HOLD';
        if (!stb[st]) stb[st] = { count: 0, qty: 0 };
        stb[st].count++;
        stb[st].qty += (parseInt(p.total_qty) || 0);
        
        // Per-item breakdown: garment type, fabric, and parts (from services data)
        (p.services || []).forEach(it => {
            const qty = parseInt(it.quantity || it.qty || 1) || 1;
            const sf = it.sublimationForm || {};
            // Garment type (TSHIRT VNECK, JERSEY SHORT, POLO, ...)
            const g = (sf.garment && sf.garment.name) ? String(sf.garment.name).trim() : (it.name || 'Unknown');
            garb[g] = (garb[g] || 0) + qty;
            // Fabric (DRIFIT, AIRCOOL, POLYDEX 180, ...)
            const f = (sf.fabric && sf.fabric.name) ? String(sf.fabric.name).trim() : '';
            if (f) fab[f] = (fab[f] || 0) + qty;
            // Parts — from parts array + derived from specifications (SLIT, RAGLAN, POCKET, KNITTED COLLAR)
            const parts = [];
            (sf.parts || []).forEach(pa => { if (pa && pa.name) parts.push(String(pa.name).trim().toUpperCase()); });
            const specs = sf.specifications || {};
            if (specs.slit && String(specs.slit).toUpperCase() !== 'NO' && String(specs.slit).toUpperCase() !== 'NONE' && String(specs.slit).trim() !== '') parts.push('SLIT');
            if (specs.shoulder && String(specs.shoulder).toUpperCase() === 'RAGLAN') parts.push('RAGLAN');
            if (specs.pocket && String(specs.pocket).toUpperCase() !== 'NO' && String(specs.pocket).toUpperCase() !== 'NONE') parts.push('POCKET');
            Object.keys(specs).forEach(k => {
                const v = String(specs[k]).trim().toUpperCase();
                // Only a literal KNITTED COLLAR spec counts — SUBLI/SUBILI PRINT collars are a different option
                if (v.indexOf('KNITTED COLLAR') !== -1) parts.push('KNITTED COLLAR');
            });
            // Print sizes (Logo, A4, Half A4, A3, ...) — Andrew 2026-11-13.
            // PIRASO ang bilang (hindi items): printQty (fallback sa item quantity).
            const psz = it.printing && it.printing.printSizes;
            if (Array.isArray(psz)) {
                const pq = parseInt((it.printing && it.printing.printQty) || it.quantity || it.qty) || 0;
                psz.forEach(function (s) {
                    const key = String(s == null ? '' : s).trim();
                    if (key) prsz[key] = (prsz[key] || 0) + pq;
                });
            }
            // De-duplicate per item so qty is not double-counted
            const seen = {};
            parts.forEach(pn => { if (!seen[pn]) { seen[pn] = 1; partb[pn] = (partb[pn] || 0) + qty; } });
        });
    });

    let html = `
        <div class="d-flex justify-content-around mb-3 pb-2 border-bottom">
            <div class="summary-stat"><div class="stat-number">${total}</div><div class="stat-label">Projects</div></div>
            <div class="summary-stat"><div class="stat-number" style="color:#667eea;">${totalQty}</div><div class="stat-label">Pieces</div></div>
            ${(IS_SALES_AGENT || IS_GA) ? '' : `<div class="summary-stat"><div class="stat-number" style="color:#28a745;">${curr(totalAmt)}</div><div class="stat-label">Value</div></div>`}
        </div>`;

    // With Priority clickable toggle
    html += `<div class="summary-item summary-item-compact summ-toggle" data-f-type="prio" data-f-val="1"><span>⭐ With Priority</span><span class="value">${calFilters.prio ? 'ON' : 'OFF'}</span></div>`;

    // By Garment (pieces per garment type — per item, para hiwalay ang Jersey Short sa Polo)
    html += `<h6 style="font-size:0.8rem;color:#666;margin-bottom:0.5rem;"><i class="fas fa-tshirt me-1"></i> By Garment</h6>`;
    const sortedGarbs = Object.keys(garb).sort((a,b) => garb[b]-garb[a]);
    sortedGarbs.forEach(pl => {
        const q = garb[pl];
        html += `<div class="summary-item summary-item-compact summ-toggle" data-f-type="garments" data-f-val="${pl.replace(/"/g,'&quot;')}"><span>${pl}</span><span class="value">${q} pc${q>1?'s':''}</span></div>`;
    });

    // By Fabric (pieces per fabric type)
    if (Object.keys(fab).length) {
        html += `<h6 style="font-size:0.8rem;color:#666;margin:0.8rem 0 0.5rem;"><i class="fas fa-layer-group me-1"></i> By Fabric</h6>`;
        const sortedFabs = Object.keys(fab).sort((a,b) => fab[b]-fab[a]);
        sortedFabs.forEach(f => {
            const q = fab[f];
            html += `<div class="summary-item summary-item-compact summ-toggle" data-f-type="fabrics" data-f-val="${f.replace(/"/g,'&quot;')}"><span>${f}</span><span class="value">${q} pc${q>1?'s':''}</span></div>`;
        });
    }

    // By Parts (pieces with each specific part — SLIT, RAGLAN, KNITTED COLLAR, ...)
    if (Object.keys(partb).length) {
        html += `<h6 style="font-size:0.8rem;color:#666;margin:0.8rem 0 0.5rem;"><i class="fas fa-tools me-1"></i> By Parts</h6>`;
        const sortedParts = Object.keys(partb).sort((a,b) => partb[b]-partb[a]);
        sortedParts.forEach(pn => {
            const q = partb[pn];
            html += `<div class="summary-item summary-item-compact summ-toggle" data-f-type="parts" data-f-val="${pn.replace(/"/g,'&quot;')}"><span>${pn}</span><span class="value">${q} pc${q>1?'s':''}</span></div>`;
        });
    }

    // By Print Size (Logo, A4, Half A4, A3 — piraso kada size)
    if (Object.keys(prsz).length) {
        // Standard order muna (Logo -> Half A4 -> A4 -> A3), tapos alphabetical para sa iba.
        const sizeOrder = ['Logo', 'Half A4', 'A4', 'A3', 'A2', 'A1'];
        const sortedSizes = Object.keys(prsz).sort(function (a, b) {
            const ia = sizeOrder.indexOf(a), ib = sizeOrder.indexOf(b);
            if (ia !== -1 || ib !== -1) {
                if (ia === -1) return 1;
                if (ib === -1) return -1;
                return ia - ib;
            }
            return prsz[b] - prsz[a];
        });
        html += `<h6 style="font-size:0.8rem;color:#666;margin:0.8rem 0 0.5rem;"><i class="fas fa-expand me-1"></i> By Print Size</h6>`;
        sortedSizes.forEach(sz => {
            const q = prsz[sz];
            html += `<div class="summary-item summary-item-compact summ-toggle" data-f-type="printsizes" data-f-val="${sz.replace(/"/g,'&quot;')}"><span>${sz}</span><span class="value">${q} pc${q>1?'s':''}</span></div>`;
        });
    }

    // By Stage (production flow order)
    html += `<h6 style="font-size:0.8rem;color:#666;margin:0.8rem 0 0.5rem;"><i class="fas fa-industry me-1"></i> By Stage</h6>`;
    const stageOrder = ['FOR SAMPLE','FOR APPROVAL','FOR FORMAT','PRINTING','PRESSING','CUTTING','SEWING','QA','HOLD','DISPATCH','UNPAID','DONE'];
    stageOrder.forEach(st => {
        if (stb[st]) {
            const c = STAGE_COLORS[st] || '#6c757d';
            html += `<div class="summary-item summary-item-compact summ-toggle" data-f-type="stage" data-f-val="${st.replace(/"/g,'&quot;')}"><span><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${c};margin-right:0.4rem;"></span>${st}</span><span class="value">${stb[st].count} proj · ${stb[st].qty} pc${stb[st].qty>1?'s':''}</span></div>`;
        }
    });

    // By Department
    html += `<h6 style="font-size:0.8rem;color:#666;margin:0.8rem 0 0.5rem;"><i class="fas fa-building me-1"></i> By Department</h6>`;
    const dor = ['iPrint','Consol','Cinco','Class','MTO','Other'];
    dor.forEach(d => {
        if (db[d]) {
            const c = dc[d] || '#6c757d';
            html += `<div class="summary-item"><span><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${c};margin-right:0.4rem;"></span>${d}</span><span class="value">${db[d]}</span></div>`;
        }
    });

    // Legend (color coding ng day badges)
    html += `<div style="margin-top:1rem;padding-top:0.8rem;border-top:2px solid #667eea;">`;
    html += `<div style="font-size:0.75rem;font-weight:700;color:#666;margin-bottom:0.4rem;"><i class="fas fa-palette me-1"></i> Legend (per day badges)</div>`;
    html += `<div class="legend-item"><span class="legend-dot" style="background:#667eea;"></span>${GARMENT_GROUP1.join(' + ')}</div>`;
    html += `<div class="legend-item"><span class="legend-dot" style="background:#f0932b;"></span>${GARMENT_GROUP2.join(' + ')}</div>`;
    html += `<div class="legend-item"><span class="legend-dot" style="background:#28a745;"></span>Iba pang garments</div>`;
    html += '</div>';

    document.getElementById('summaryContent').innerHTML = html;
}

function showDetail(id) {
    const modal = new bootstrap.Modal(document.getElementById('projectModal'));
    const body = document.getElementById('projectModalBody');
    body.innerHTML = '<p class="text-center"><i class="fas fa-spinner fa-spin"></i> Loading...</p>';

    // Store sale ID immediately (before fetch completes) for Production Slip tab
    psSaleId = id;
    body.dataset.saleId = id;

    // Clear production slip caches so they reload when switching tabs
    var prodBody = document.getElementById('modalProdSlipBody');
    var addProdBody = document.getElementById('modalAddProdSlipBody');
    var fbBodyC = document.getElementById('modalFreebieSlipBody');
    if (prodBody) prodBody.dataset.loaded = '';
    if (addProdBody) addProdBody.dataset.loaded = '';
    if (fbBodyC) fbBodyC.dataset.loaded = '';

    // Reset to Details tab on open
    var allTabs = document.querySelectorAll('#projectModal .prod-tab');
    allTabs.forEach(function(t) {
        t.style.color = '#666';
        t.style.borderBottomColor = 'transparent';
        t.style.fontWeight = '500';
    });
    var detailsTab = document.querySelector('#projectModal .prod-tab[data-tab="details"]');
    if (detailsTab) {
        detailsTab.style.color = '#0d6efd';
        detailsTab.style.borderBottomColor = '#0d6efd';
        detailsTab.style.fontWeight = '600';
    }
    body.style.display = '';
    if (prodBody) prodBody.style.display = 'none';
    if (addProdBody) addProdBody.style.display = 'none';
    if (fbBodyC) fbBodyC.style.display = 'none';

    modal.show();
    fetch(`/sales/prototype/${id}/details`)
        .then(r=>r.json())
        .then(function(data) {
            var mt = document.querySelector('#projectModal .modal-title');
            mt.innerHTML = '<i class="fas fa-info-circle me-2"></i>' + (data.title || 'Sale #' + id);
            body.innerHTML = data.html;
            // Attach lightbox click handlers to dynamically loaded images
            body.querySelectorAll('.ref-image, .payment-img').forEach(function(img) {
                img.addEventListener('click', function() {
                    window.openLightbox(this.src);
                });
            });
            // Update Edit and Print Slip button links
            var editBtn = document.getElementById('calendarEditBtn');
            var printBtn = document.getElementById('calendarPrintSlipBtn');
            if (editBtn) {
                editBtn.href = '/sales/prototype/' + id + '/edit';
                editBtn.style.display = '';
            }
            if (printBtn) {
                printBtn.href = '/sales/prototype/' + id + '/print-slip';
                printBtn.style.display = '';
            }
            // Split (Class) — backup entry point para sa maliit na screen / laptop
            var splitModalBtn = document.getElementById('calendarSplitBtn');
            if (splitModalBtn) {
                var proj = (window.calProjects || []).find(function(x){ return String(x.id) === String(id); });
                var isClassProj = proj && String(proj.department_name || '').toLowerCase() === 'class';
                var canSplitHere2 = CAN_SPLIT && !IS_SALES_AGENT && !IS_GA && !IS_QA && isClassProj;
                splitModalBtn.style.display = canSplitHere2 ? '' : 'none';
                splitModalBtn.onclick = function() {
                    var pm = bootstrap.Modal.getInstance(document.getElementById('projectModal'));
                    if (pm) pm.hide();
                    openSplitModal(id);
                };
            }
        })
        .catch(()=>{ body.innerHTML = '<p class="text-danger">Failed to load details.</p>'; });
}

// Lightbox functions (shared with kanban modal)
window.openLightbox = function(src) {
    var old = document.getElementById('imageLightbox');
    if (old) old.remove();
    
    var overlay = document.createElement('div');
    overlay.id = 'imageLightbox';
    overlay.style.cssText = 'display:flex!important;align-items:center;justify-content:center;position:fixed;top:0;left:0;width:100%;height:100%;z-index:100000;background:rgba(0,0,0,0.85);cursor:zoom-out;';
    
    var closeBtn = document.createElement('button');
    closeBtn.innerHTML = '&times;';
    closeBtn.style.cssText = 'position:absolute;top:15px;right:25px;font-size:32px;color:white;background:none;border:none;cursor:pointer;z-index:100001;';
    closeBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        closeLightbox();
    });
    
    var imgContainer = document.createElement('div');
    imgContainer.style.cssText = 'display:flex;align-items:center;justify-content:center;height:100%;padding:40px;';
    
    var img = document.createElement('img');
    img.id = 'lightboxImage';
    img.style.cssText = 'max-width:100%;max-height:90vh;object-fit:contain;border-radius:8px;';
    img.alt = '';
    
    imgContainer.appendChild(img);
    overlay.appendChild(closeBtn);
    overlay.appendChild(imgContainer);
    
    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) {
            closeLightbox();
        }
    });
    
    document.body.appendChild(overlay);
    document.body.style.overflow = 'hidden';
    img.src = src;
};
window.closeLightbox = function() {
    var overlay = document.getElementById('imageLightbox');
    if (overlay) {
        overlay.remove();
        document.body.style.overflow = '';
    }
};

document.addEventListener('DOMContentLoaded', loadCal);
// ===== Production Slip Modal (kanban-style tabs in project modal) =====
var psSaleId = null;

// Tab switching (Details / Production Slip / Additional Production Slip)
document.addEventListener('click', function(e) {
    var tab = e.target.closest('.prod-tab');
    if (!tab || !document.getElementById('projectModal')) return;
    var tabName = tab.dataset.tab;
    var tabs = tab.parentElement.querySelectorAll('.prod-tab');
    tabs.forEach(function(t) {
        t.style.color = '#666';
        t.style.borderBottomColor = 'transparent';
        t.style.fontWeight = '500';
    });
    tab.style.color = '#0d6efd';
    tab.style.borderBottomColor = '#0d6efd';
    tab.style.fontWeight = '600';

    var detailsBody = document.getElementById('projectModalBody');
    var prodBody = document.getElementById('modalProdSlipBody');
    var addProdBody = document.getElementById('modalAddProdSlipBody');
    var fbBody = document.getElementById('modalFreebieSlipBody');

    if (tabName === 'details') {
        detailsBody.style.display = '';
        prodBody.style.display = 'none';
        addProdBody.style.display = 'none';
        if (fbBody) fbBody.style.display = 'none';
    } else if (tabName === 'addProdSlip') {
        detailsBody.style.display = 'none';
        prodBody.style.display = 'none';
        addProdBody.style.display = '';
        if (fbBody) fbBody.style.display = 'none';
        // Reload if different sale or not loaded yet
        var needReload = !addProdBody.dataset.loaded || addProdBody.dataset.saleId !== String(psSaleId);
        if (needReload && psSaleId) {
            addProdBody.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Loading additional production slip...</p></div>';
            addProdBody.dataset.loaded = '';
            loadAdditionalProductionSlip(psSaleId);
        }
    } else if (tabName === 'freebieSlip') {
        detailsBody.style.display = 'none';
        prodBody.style.display = 'none';
        addProdBody.style.display = 'none';
        if (fbBody) {
            fbBody.style.display = '';
            if (psSaleId && (!fbBody.dataset.loaded || fbBody.dataset.saleId !== String(psSaleId))) {
                loadFreebieSlipTab(psSaleId);
            }
        }
    } else {
        detailsBody.style.display = 'none';
        prodBody.style.display = '';
        addProdBody.style.display = 'none';
        if (fbBody) fbBody.style.display = 'none';
        // Reload if different sale or not loaded yet
        var needReload = !prodBody.dataset.loaded || prodBody.dataset.saleId !== String(psSaleId);
        if (needReload && psSaleId) {
            prodBody.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Loading production slip...</p></div>';
            prodBody.dataset.loaded = '';
            loadProductionSlip(psSaleId);
        }
    }
});


function padRosterGrids(root){
    if (!root) return;
    var tables = root.querySelectorAll('table.roster-table');
    for (var i=0;i<tables.length;i++){
        var t = tables[i];
        var tbody = t.querySelector('tbody'); if (!tbody) continue;
        var n = tbody.querySelectorAll('tr').length;
        var fill = Math.max(0, Math.min(8, 12 - n));
        if (!fill) continue;
        var headRow = t.querySelector('thead tr');
        var cols = headRow ? headRow.cells.length : 0;
        if (!cols) continue;
        for (var f=0; f<fill; f++){
            var tr = document.createElement('tr'); tr.className = 'roster-filler';
            for (var c=0; c<cols; c++){
                var td = document.createElement('td'); td.innerHTML = '&nbsp;'; tr.appendChild(td);
            }
            tbody.appendChild(tr);
        }
    }
}

/* ===== Freebie Slip tab (Production Slip modal) — GA/QA/Manager Done checkboxes ===== */
var FREEBIE_PENDING_TPL = '{{ route('sales.prototype.freebie.pending', 'SALE_ID') }}';
var FREEBIE_CHECK_TPL = '{{ route('sales.prototype.freebie.check', 'REQUEST_ID') }}';

function loadFreebieSlipTab(saleId) {
    var body = document.getElementById('modalFreebieSlipBody');
    if (!body) return;
    saleId = saleId || psSaleId;
    if (!saleId) { body.innerHTML = '<div class="alert alert-warning">Sale not found.</div>'; return; }
    body.dataset.saleId = String(saleId);
    body.dataset.loaded = '1';
    body.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Loading freebie slips...</p></div>';
    fetch(FREEBIE_PENDING_TPL.replace('SALE_ID', saleId))
        .then(function(r) { return r.json(); })
        .then(function(data) { renderFreebieSlipTab(data); })
        .catch(function() { body.innerHTML = '<div class="alert alert-danger">Failed to load freebie slips.</div>'; });
}

function renderFreebieSlipTab(data) {
    var body = document.getElementById('modalFreebieSlipBody');
    if (!body) return;
    if (data.error) { body.innerHTML = '<div class="alert alert-danger">' + escHtml(data.error) + '</div>'; return; }

    var slips = (data.requests || []).filter(function(r) { return r.slip_status; });
    if (slips.length === 0) {
        body.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-gift fa-2x" style="color:#c4b5fd;"></i><p class="mt-2">Walang freebie slip para sa order na ito.</p></div>';
        return;
    }

    var html = '';
    slips.forEach(function(r) {
        var checkedCount = [r.slip_ga_by, r.slip_qa_by, r.slip_mgr_by].filter(Boolean).length;
        var done = (r.slip_status === 'done');
        var badge = done
            ? '<span class="badge" style="background:#059669;color:#fff;"><i class="fas fa-check-double me-1"></i>DONE</span>'
            : '<span class="badge bg-warning text-dark"><i class="fas fa-hourglass-half me-1"></i>' + checkedCount + '/3 checked</span>';

        html += '<div class="border rounded p-3 mb-3" style="border-color:#e5e7eb !important;">';
        html += '<div class="d-flex justify-content-between align-items-center mb-2">';
        html += '<div><i class="fas fa-gift me-1" style="color:#7c3aed;"></i><strong>Freebie Slip</strong> <span class="text-muted small">#' + r.id + '</span></div>';
        html += badge + '</div>';

        html += '<div class="mb-2">';
        (r.items || []).forEach(function(it) {
            html += '<div class="d-flex align-items-start gap-2 py-1" style="font-size:13px;">';
            html += '<span class="badge bg-secondary">' + it.quantity + '\u00d7</span>';
            html += '<div class="flex-grow-1">' + escHtml(it.description) + (it.purpose ? ' <span class="text-muted small">(' + escHtml(it.purpose) + ')</span>' : '');
            if (it.reference_image_url) {
                html += ' <a href="javascript:void(0)" class="small text-primary" onclick="if(typeof openLightbox===\'function\')openLightbox(\'' + it.reference_image_url + '\')"><i class="fas fa-image"></i> ref</a>';
            }
            html += '</div></div>';
        });
        html += '</div>';

        html += '<div class="d-flex flex-wrap gap-4 align-items-center" style="border-top:1px dashed #e5e7eb;padding-top:10px;">';
        html += freebieCheckBox(r, 'ga', 'GA', data.can_ga);
        html += freebieCheckBox(r, 'qa', 'QA', data.can_qa);
        html += freebieCheckBox(r, 'mgr', 'Manager', data.can_mgr);
        html += '</div>';
        html += '</div>';
    });
    body.innerHTML = html;
}

function freebieCheckBox(r, role, label, enabled) {
    var by = r['slip_' + role + '_by'];
    var at = r['slip_' + role + '_at'];
    var nm = r['slip_' + role + '_name'];
    var id = 'fbchk_' + r.id + '_' + role;
    var s = '<label for="' + id + '" class="d-flex align-items-center gap-2 mb-0" style="cursor:' + (enabled ? 'pointer' : 'not-allowed') + ';font-size:13px;' + (enabled ? '' : 'opacity:.55;') + '">';
    s += '<input class="form-check-input mt-0" type="checkbox" id="' + id + '" ' + (by ? 'checked' : '') + ' ' + (enabled ? '' : 'disabled') + ' onchange="freebieToggleCheck(' + r.id + ', \'' + role + '\', this)">';
    s += '<span><strong>' + label + '</strong>';
    if (by && nm) s += ' <span class="text-success"><i class="fas fa-check"></i> ' + escHtml(nm) + '</span>' + (at ? ' <span class="text-muted small">\u00b7 ' + new Date(at).toLocaleString() + '</span>' : '');
    s += '</span></label>';
    return s;
}

function freebieToggleCheck(requestId, role, el) {
    var checked = el.checked;
    el.disabled = true;
    fetch(FREEBIE_CHECK_TPL.replace('REQUEST_ID', requestId), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content, 'Accept': 'application/json' },
        body: JSON.stringify({ role: role, checked: checked })
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        el.disabled = false;
        if (data.error) { el.checked = !checked; alert(data.error); return; }
        loadFreebieSlipTab();
        if (typeof loadFreebies === 'function') loadFreebies();
    })
    .catch(function() { el.disabled = false; el.checked = !checked; alert('Request failed.'); });
}

function loadProductionSlip(saleId) {
    var prodBody = document.getElementById('modalProdSlipBody');
    if (!saleId || !prodBody) return;

    fetch('/api/production/checklist/' + saleId)
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.error) {
                prodBody.innerHTML = '<div class="alert alert-danger">' + escHtml(data.error) + '</div>';
                return;
            }
            renderProductionSlip(data);
        })
        .catch(function(err) {
            prodBody.innerHTML = '<div class="alert alert-danger">Failed to load production slip</div>';
        });
}

// ===== Size auto-arrange (XS → 8XL) para sa NAME LIST ng Production Slip =====
// Display-side lang: HINDI ginagalaw ang saved data. Ang checkbox mapping
// (findNthItemIdx) ay nananatili sa ORIGINAL index, kaya tama pa rin ang GA/QA1/QA2.
function caSizeOrderRank(sizeStr) {
    var ORDER = ['XS','S','M','L','XL','2XL','3XL','4XL','5XL','6XL','7XL','8XL'];
    var s = String(sizeStr == null ? '' : sizeStr).toUpperCase().trim();
    var A = {'SMALL':'S','MEDIUM':'M','LARGE':'L','XLARGE':'XL','EXTRA SMALL':'XS','XSMALL':'XS','EXTRA LARGE':'XL',
             '2XLARGE':'2XL','3XLARGE':'3XL','4XLARGE':'4XL','5XLARGE':'5XL','6XLARGE':'6XL','7XLARGE':'7XL','8XLARGE':'8XL'};
    if (A[s]) s = A[s];
    var i = ORDER.indexOf(s);
    if (i >= 0) return i;                 // XS..8XL -> 0..11
    var n = parseFloat(s);
    if (!isNaN(n)) return 1000 + n;       // numeric sizes (waist) -> pagkatapos ng letter sizes
    return 99999;                         // unknown/blank -> hulihan (stable)
}
function caRowSize(r) {
    if (!r) return '';
    if (r.size) return r.size;
    if (r.label) return r.label;
    if (r.columns) {
        if (Array.isArray(r.columns)) {
            for (var i = 0; i < r.columns.length; i++) { if (String(r.columns[i][0]).toUpperCase().indexOf('SIZE') >= 0) return r.columns[i][1]; }
        } else {
            for (var k in r.columns) { if (String(k).toUpperCase().indexOf('SIZE') >= 0) return r.columns[k]; }
        }
    }
    return '';
}
function caSortedIdxBySize(list, getter) {
    var idxs = list.map(function(_, i) { return i; });
    idxs.sort(function(a, b) {
        var ra = caSizeOrderRank(getter(list[a])), rb = caSizeOrderRank(getter(list[b]));
        if (ra !== rb) return ra - rb;
        return a - b;   // stable: pantay na size -> orihinal na order
    });
    return idxs;
}

// ===== CUT COUNTS (Collar / Placket) sa ilalim ng MOCK UP =====
function caCutBandCounts(entries) {
    var xsl = 0, xl3 = 0, x4x8 = 0, total = 0;
    (entries || []).forEach(function(r) {
        var rank = caSizeOrderRank(caRowSize(r));
        var q = parseInt(r && (r.qty != null ? r.qty : (r.quantity != null ? r.quantity : r.number)), 10);
        if (isNaN(q) || q < 1) q = 1;
        total += q;
        if (rank >= 0 && rank <= 3) xsl += q;
        else if (rank >= 4 && rank <= 6) xl3 += q;
        else if (rank >= 7 && rank <= 11) x4x8 += q;
    });
    return { xsl: xsl, xl3: xl3, x4x8: x4x8, total: total, placket: total * 2 };
}
function caCutCountRules(partRows) {
    var rows = partRows || [];
    for (var i = 0; i < rows.length; i++) {
        var part = String((rows[i] && (rows[i].part || rows[i][0])) || '').toUpperCase().replace(/\s+/g, ' ').trim();
        var detail = String((rows[i] && (rows[i].detail || rows[i][1])) || '').toUpperCase().replace(/\s+/g, ' ').trim();
        if (part.indexOf('GARMENT') < 0) continue;
        if (detail === 'POLO BUTTON' || detail.indexOf('POLO BUTTON ') === 0 || detail.indexOf('CC POLO BUTTON') === 0) return { collar: true, placket: true };
        if (detail === 'POLO ZIPPER' || detail.indexOf('POLO ZIPPER ') === 0 || detail.indexOf('CC POLO ZIPPER') === 0) return { collar: true, placket: false };
    }
    return null;
}
function caCutCountsHtml(partRows, entries) {
    var rule = caCutCountRules(partRows);
    if (!rule) return '';
    var c = caCutBandCounts(entries);
    if (c.total <= 0) return '';
    var h = '<div class="cut-counts">';
    h += '<div class="section-title">COLLAR</div>';
    h += '<table><tr><td>XS-L</td><td style="text-align:right;">= ' + c.xsl + '</td></tr>';
    h += '<tr><td>XL-3XL</td><td style="text-align:right;">= ' + c.xl3 + '</td></tr>';
    h += '<tr><td>4XL-8XL</td><td style="text-align:right;">= ' + c.x4x8 + '</td></tr></table>';
    if (rule.placket) {
        h += '<div class="section-title">PLUCKET</div>';
        h += '<table><tr><td>Total</td><td style="text-align:right;">= ' + c.placket + '</td></tr></table>';
    }
    h += '</div>';
    return h;
}

function renderProductionSlip(data) {
    var chk = data.checklist || {};
    psSetSaleDept(chk.sale_id || 0, data.department_id);
    var saleId = chk.sale_id || 0;
    var items = chk.items || [];
    var slips = (data.slips && data.slips.length) ? data.slips : (data.slip ? [data.slip] : []);
    if (!slips.length) slips = [{}];

    // Helper: product index of a checklist item (legacy items default to 0)
    function itemProduct(it) {
        return (it && it.product !== undefined && it.product !== null) ? it.product : 0;
    }

    // Helper: find item index by type and label match (scoped to a product)
    function findItemIdx(type, matchStr, product) {
        var prod = (product === undefined || product === null) ? 0 : product;
        for (var i = 0; i < items.length; i++) {
            if (items[i].type === type && itemProduct(items[i]) === prod && items[i].label.indexOf(matchStr) >= 0) {
                return i;
            }
        }
        return -1;
    }

    // Helper: find nth item of a type (scoped to a product)
    function findNthItemIdx(type, n, product) {
        var prod = (product === undefined || product === null) ? 0 : product;
        var count = 0;
        for (var i = 0; i < items.length; i++) {
            if (items[i].type === type && itemProduct(items[i]) === prod) {
                if (count === n) return i;
                count++;
            }
        }
        return -1;
    }

    var html = '';
    html += '<div class="pslip" id="pslipContent">';

    // Per-product comments map (keyed by item id) — like the additional slip
    var productCommentsMap = {};
    try { productCommentsMap = JSON.parse(chk.product_comments || '{}'); } catch(e) { productCommentsMap = {}; }
    var legacyComments = [];
    try { legacyComments = JSON.parse(chk.ga_notes || '[]'); } catch(e) { legacyComments = []; }

    slips.forEach(function(slip, pIdx) {
        var product = (slip.product !== undefined && slip.product !== null) ? slip.product : pIdx;
        var partRows = slip.partRows || [];
        var allRosters = slip.allRosters || [];
        var sizes = slip.sizes || [];
        var hasRoster = slip.hasRoster || false;
        var mockupImages = slip.mockupImages || [];
        var mainMockup = null;
        for (var mi = 0; mi < mockupImages.length; mi++) {
            if (mockupImages[mi] && typeof mockupImages[mi] === 'object' && mockupImages[mi].is_main) { mainMockup = mockupImages[mi]; break; }
        }
        if (!mainMockup && mockupImages.length > 0) mainMockup = mockupImages[0];
        var firstMockup = mainMockup;
        var firstMockupUrl = firstMockup ? (typeof firstMockup === 'string' ? firstMockup : (firstMockup.url || null)) : null;
        if (!firstMockupUrl && slip.mockupUrl) firstMockupUrl = slip.mockupUrl;

        // Split parts into two columns
        var splitMid = Math.ceil(partRows.length / 2);
        var leftParts = partRows.slice(0, splitMid);
        var rightParts = partRows.slice(splitMid);

        // Card container when there are multiple products
        if (slips.length > 1) {
            html += '<div class="pslip-card" style="margin-bottom:16px;' + (pIdx > 0 ? 'border-top:2px dashed #999;padding-top:12px;' : '') + '">';
            html += '<div style="background:#eef4ff;border:1px solid #b6d4fe;border-radius:6px;padding:4px 10px;margin-bottom:10px;font-weight:bold;font-size:11pt;">' + escHtml(slip.itemName || ('Product ' + (pIdx + 1))) + '</div>';
        }

        // Title
        html += '<h1>CUSTOMER FORM SPECIFICATIONS</h1>';
        if (slip.salesNumber) {
            html += '<div style="text-align:center;font-size:9pt;margin-bottom:2px;">' + escHtml(slip.salesNumber) + '</div>';
        }
        html += '<div class="divider"></div>';

        // Top: 2 columns — Info (33%) | Parts (67%)
        html += '<table><tr>';
        html += '<td style="width:33%;vertical-align:top;" class="no-border">';
        var infoFields = [
            ['PROJECT:', slip.projectName],
            ['DESCRIPTION:', slip.description],
            ['FABRIC:', slip.fabric],
            ['DESIGNER:', slip.designer],
            ['QTY:', slip.totalQty + ' PCS'],
            ['DATE NEEDED:', slip.dateNeeded],
            ['AGENT:', slip.agent],
            ['CUSTOMER:', slip.customer],
        ];
        infoFields.forEach(function(f) {
            html += '<table style="width:100%;"><tr><td class="field-label" style="width:100px;">' + f[0] + '</td><td>' + escHtml(f[1] || '') + '</td></tr></table>';
        });
        html += '</td>';

        // Parts column (67%)
        html += '<td style="width:67%;vertical-align:top;">';
        html += '<div style="width:100%;">';
        // Left parts
        html += '<table style="width:49%;float:left;">';
        html += '<tr><th>Part</th><th>Color/Details</th></tr>';
        leftParts.forEach(function(row) {
            var itemIdx = findItemIdx('part', row.part, product);
            var done = itemIdx >= 0 && items[itemIdx].status === 'done';
            html += '<tr' + (done ? ' class="done"' : '') + '>';
            html += '<td><input type="checkbox" class="chk" ' + (done ? 'checked' : '') + ' onchange="toggleProdItem(' + saleId + ', ' + itemIdx + ', this.checked)"> ' + escHtml(row.part) + '</td>';
            html += '<td>' + escHtml(row.detail) + '</td></tr>';
        });
        html += '</table>';
        // Right parts
        html += '<table style="width:49%;float:right;">';
        html += '<tr><th>Part</th><th>Color/Details</th></tr>';
        rightParts.forEach(function(row) {
            var itemIdx = findItemIdx('part', row.part, product);
            var done = itemIdx >= 0 && items[itemIdx].status === 'done';
            html += '<tr' + (done ? ' class="done"' : '') + '>';
            html += '<td><input type="checkbox" class="chk" ' + (done ? 'checked' : '') + ' onchange="toggleProdItem(' + saleId + ', ' + itemIdx + ', this.checked)"> ' + escHtml(row.part) + '</td>';
            html += '<td>' + escHtml(row.detail) + '</td></tr>';
        });
        html += '</table>';
        html += '<div style="clear:both;"></div>';
        html += '</div></td>';
        html += '</tr></table>';

        html += '<div class="divider"></div>';

        // Bottom: Mock-up (30%) | Name List (70%)
        html += '<table><tr>';
        html += '<td style="width:30%;vertical-align:top" class="no-border">';
        html += '<div class="section-title">MOCK UP</div>';
        html += '<div class="mockup-box">';
        if (firstMockupUrl) {
            html += '<img src="' + escHtml(firstMockupUrl) + '" alt="mockup" style="cursor:pointer;" onclick="window.openLightbox(\'' + escHtml(firstMockupUrl) + '\')" onerror="this.style.display=\'none\';this.parentElement.innerHTML=\'<span>MOCK UP HERE</span>\'">';
        } else {
            html += '<span>MOCK UP HERE</span>';
        }
        html += caCutCountsHtml(partRows, allRosters.length > 0 ? allRosters : sizes);
        html += '</div>';
        html += '</td>';
        html += '<td style="width:70%;vertical-align:top" class="no-border">';
        html += '<div class="section-title">NAME LIST</div>';
        // Check if ANY roster entry has Excel columns data
        var hasExcelCols = false;
        var allColHeaders = [];
        var isArrFormat = false;
        allRosters.forEach(function(r) {
            if (r.columns && (Array.isArray(r.columns) ? r.columns.length > 0 : Object.keys(r.columns).length > 0)) {
                hasExcelCols = true;
                // Detect format: array of [header,value] pairs vs object
                if (!isArrFormat && Array.isArray(r.columns) && r.columns.length > 0 && Array.isArray(r.columns[0])) {
                    isArrFormat = true;
                }
                if (isArrFormat) {
                    // Array of pairs: [["BACK NAMES","dfsdf"], ["SIZE","XL"], ...]
                    r.columns.forEach(function(pair) {
                        if (allColHeaders.indexOf(pair[0]) < 0) allColHeaders.push(pair[0]);
                    });
                } else {
                    // Object format (backward compat): {"BACK NAMES":"dfsdf", "SIZE":"XL", ...}
                    Object.keys(r.columns).forEach(function(h) {
                        if (allColHeaders.indexOf(h) < 0) allColHeaders.push(h);
                    });
                }
            }
        });
        // Helper: get column value from whichever format
        function getColVal(cols, hdr) {
            if (!cols) return '';
            if (isArrFormat && Array.isArray(cols)) {
                for (var ci = 0; ci < cols.length; ci++) {
                    if (cols[ci][0] === hdr) return cols[ci][1];
                }
                return '';
            }
            return cols[hdr] || '';
        }
        if (hasRoster && allRosters.length > 0) {
            html += '<table class="roster-table">';
            html += '<thead><tr><th>#</th>';
            if (hasExcelCols) {
                // Excel-imported: use ALL original column headers
                allColHeaders.forEach(function(h) { html += '<th>' + escHtml(h) + '</th>'; });
            } else {
                // No Excel columns: use standard hardcoded headers
                html += '<th>NAME</th><th>SIZE</th><th>QTY</th>';
            }
            html += '<th>GA</th><th>QA1</th><th>QA2</th></tr></thead>';
            html += '<tbody>';
            caSortedIdxBySize(allRosters, caRowSize).forEach(function(origIdx, dispIdx) {
                var rosterItem = allRosters[origIdx];
                var idx = origIdx;
                var itemIdx = findNthItemIdx('roster', idx, product);
                var done = itemIdx >= 0 && items[itemIdx].status === 'done';
                html += '<tr' + (done ? ' class="done"' : '') + '>';
                html += '<td>' + (dispIdx + 1) + '</td>';
                if (hasExcelCols) {
                    allColHeaders.forEach(function(h) {
                        html += '<td>' + escHtml(getColVal(rosterItem.columns, h)) + '</td>';
                    });
                } else {
                    html += '<td>' + escHtml(rosterItem.name || '') + (rosterItem.number ? ' - ' + rosterItem.number : '') + '</td>';
                    html += '<td>' + escHtml(rosterItem.size || '') + '</td>';
                    html += '<td>' + (rosterItem.qty || 1) + '</td>';
                }
                html += '<td style="text-align:center;"><input type="checkbox" onchange="toggleProdCheck(' + saleId + ', ' + itemIdx + ', \'ga_done\', this.checked)" ' + ((items[itemIdx] && items[itemIdx].ga_done) ? 'checked' : '') + '></td>';
                html += '<td style="text-align:center;">' + psQaCell(saleId, itemIdx, 'qa1_done', (items[itemIdx] && items[itemIdx].qa1_done), (items[itemIdx] && items[itemIdx].qa1_count) || '', 'main', false) + '</td>';
                html += '<td style="text-align:center;">' + psQaCell(saleId, itemIdx, 'qa2_done', (items[itemIdx] && items[itemIdx].qa2_done), (items[itemIdx] && items[itemIdx].qa2_count) || '', 'main', false) + '</td>';
                html += '</tr>';
            });
            html += '</tbody></table>';
        } else if (sizes.length > 0) {
            html += '<table class="roster-table">';
            html += '<thead><tr><th>SIZE</th><th>QUANTITY</th><th>GA</th><th>QA1</th><th>QA2</th></tr></thead>';
            html += '<tbody>';
            caSortedIdxBySize(sizes, caRowSize).forEach(function(origIdx, dispIdx) {
                var s = sizes[origIdx];
                var idx = origIdx;
                var itemIdx = findNthItemIdx('size', idx, product);
                var done = itemIdx >= 0 && items[itemIdx].status === 'done';
                html += '<tr' + (done ? ' class="done"' : '') + '>';
                html += '<td>' + escHtml(s.size || '') + '</td>';
                html += '<td>' + (s.quantity || s.qty || 0) + '</td>';
                html += '<td style="text-align:center;"><input type="checkbox" onchange="toggleProdCheck(' + saleId + ', ' + itemIdx + ', \'ga_done\', this.checked)" ' + ((items[itemIdx] && items[itemIdx].ga_done) ? 'checked' : '') + '></td>';
                html += '<td style="text-align:center;">' + psQaCell(saleId, itemIdx, 'qa1_done', (items[itemIdx] && items[itemIdx].qa1_done), (items[itemIdx] && items[itemIdx].qa1_count) || '', 'main', false) + '</td>';
                html += '<td style="text-align:center;">' + psQaCell(saleId, itemIdx, 'qa2_done', (items[itemIdx] && items[itemIdx].qa2_done), (items[itemIdx] && items[itemIdx].qa2_count) || '', 'main', false) + '</td>';
                html += '</tr>';
            });
            html += '</tbody></table>';
        } else {
            html += '<div style="text-align:center;padding:8px;font-size:9pt;color:#999;">No items</div>';
        }
        html += '</td>';
        html += '</tr></table>';

        // Notes from sale
        if (slip.notes) {
            html += '<div style="margin-top:6px;font-size:11pt;text-align:left;border-top:1px solid #000;padding:6px 8px;background:#fffbe6;border-left:3px solid #f0ad4e;line-height:1.5;">📝 ' + escHtml(slip.notes) + '</div>';
        }

        // Per-product comments (main slip) — like the additional production slip
        html += psProductCommentsHtml(saleId, slip.itemId, productCommentsMap, legacyComments);

        if (slips.length > 1) {
            html += '</div>'; // end product card
        }
    });

    if (!slips.length) {
        html += psProductCommentsHtml(saleId, null, {}, legacyComments);
    }

    html += '</div>'; // end .pslip

    var prodBody = document.getElementById('modalProdSlipBody');
    prodBody.innerHTML = html;
    padRosterGrids(prodBody);
    prodBody.dataset.loaded = '1';
    prodBody.dataset.saleId = saleId;
}

function loadAdditionalProductionSlip(saleId) {
    var addProdBody = document.getElementById('modalAddProdSlipBody');
    if (!saleId || !addProdBody) return;

    fetch('/api/production/additional/' + saleId)
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.error) {
                addProdBody.innerHTML = '<div class="alert alert-danger">' + escHtml(data.error) + '</div>';
                return;
            }
            renderAdditionalProductionSlip(saleId, data);
        })
        .catch(function(err) {
            addProdBody.innerHTML = '<div class="alert alert-danger">Failed to load additional production slip</div>';
        });
}

function renderAdditionalProductionSlip(saleId, data) {
    psSetSaleDept(saleId, data.department_id);
    var html = '';
    
    // Header banner
    html += '<div style="margin-bottom:16px;padding:12px;background:#fff3cd;border:1px solid #ffc107;border-radius:6px;">'
        + '<strong><i class="fas fa-plus-circle me-1"></i> Additional Production Slip</strong><br>'
        + '<span style="font-size:12px;color:#856404;">Products added after the original order via change requests.</span>'
        + '</div>';
    
    if (data.has_additional && data.products && data.products.length > 0) {
        data.products.forEach(function(prod, idx) {
            var partRows = prod.partRows || [];
            var roster = prod.roster || [];
            var sizes = prod.sizes || [];
            var nameList = roster.length > 0 ? roster : sizes;
            var hasRoster = roster.length > 0;
            
            // Card header
            html += '<div class="pslip" style="margin-bottom:16px;">';
            html += '<h1 style="font-size:16pt;">CUSTOMER FORM SPECIFICATIONS</h1>';
            if (data.sales_number) {
                html += '<div style="text-align:center;font-size:9pt;margin-bottom:2px;">' + escHtml(data.sales_number) + '</div>';
            }
            html += '<div class="divider"></div>';
            
            // Info + Parts table
            html += '<table><tr>';
            html += '<td style="width:33%;vertical-align:top;" class="no-border">';
            function fmtDate(d) {
                if (!d) return '';
                var parts = d.split('-');
                if (parts.length === 3) return parts[2] + '/' + parts[1] + '/' + parts[0];
                return d;
            }
            var infoFields = [
                ['PROJECT:', prod.name],
                ['DESCRIPTION:', prod.description],
                ['FABRIC:', prod.fabric],
                ['DESIGNER:', prod.designer],
                ['QTY:', (prod.quantity || prod.qty || 0) + ' PCS'],
                ['DATE NEEDED:', fmtDate(prod.dateNeeded)],
                ['AGENT:', data.agent || ''],
                ['CUSTOMER:', data.customer_name || '']
            ];
            infoFields.forEach(function(f) {
                if (f[1]) {
                    html += '<table style="width:100%;"><tr><td class="field-label" style="width:100px;">' + escHtml(f[0]) + '</td><td>' + escHtml(f[1]) + '</td></tr></table>';
                }
            });
            html += '</td>';
            html += '<td style="width:67%;vertical-align:top;">';
            html += '<div style="width:100%;">';
            // Parts table (dynamic from partRows)
            html += '<table style="width:100%;"><tr><th style="width:100px;">Part</th><th>Color/Details</th></tr>';
            partRows.forEach(function(row) {
                html += '<tr><td>' + escHtml(row.part || row[0]) + '</td><td>' + escHtml(row.detail || row[1]) + '</td></tr>';
            });
            html += '</table>';
            html += '<div style="clear:both;"></div></div></td></tr></table>';
            
            html += '<div class="divider"></div>';
            
            // Mockup + Name list
            html += '<table><tr>';
            html += '<td style="width:30%;vertical-align:top" class="no-border">';
            html += '<div class="section-title">MOCK UP</div>';
            html += '<div class="mockup-box">';
            if (prod.hasMockup && prod.mockupUrl) {
                html += '<img src="' + escHtml(prod.mockupUrl) + '" alt="mockup" style="cursor:pointer;max-width:100%;max-height:100%;object-fit:contain;" onclick="window.openLightbox(\'' + escHtml(prod.mockupUrl) + '\')">';
            } else {
                html += '<span style="color:#999;">No mockup</span>';
            }
            html += '</div>';
            html += caCutCountsHtml(partRows, roster.length > 0 ? roster : sizes);
            html += '</td>';
            
            // Name list
            html += '<td style="width:70%;vertical-align:top" class="no-border">';
            html += '<div class="section-title">NAME LIST</div>';
            
            if (hasRoster) {
                // Check for Excel columns in roster
                var hasExcelCols = false;
                var allColHeaders = [];
                var isArrFormat = false;
                var rosterData = roster;
                for (var ri = 0; ri < rosterData.length; ri++) {
                    if (rosterData[ri].columns && (Array.isArray(rosterData[ri].columns) ? rosterData[ri].columns.length > 0 : Object.keys(rosterData[ri].columns).length > 0)) {
                        hasExcelCols = true;
                        if (!isArrFormat && Array.isArray(rosterData[ri].columns[0])) {
                            isArrFormat = true;
                        }
                        if (isArrFormat) {
                            for (var cj = 0; cj < rosterData[ri].columns.length; cj++) {
                                if (allColHeaders.indexOf(rosterData[ri].columns[cj][0]) === -1) allColHeaders.push(rosterData[ri].columns[cj][0]);
                            }
                        } else {
                            for (var key in rosterData[ri].columns) {
                                if (allColHeaders.indexOf(key) === -1) allColHeaders.push(key);
                            }
                        }
                    }
                }
                function getColValAddon(item, hdr) {
                    if (!item.columns) return '';
                    if (isArrFormat && Array.isArray(item.columns)) {
                        for (var ci = 0; ci < item.columns.length; ci++) {
                            if (item.columns[ci][0] === hdr) return item.columns[ci][1];
                        }
                        return '';
                    }
                    return item.columns[hdr] || '';
                }
                html += '<table class="roster-table" style="width:100%;font-size:9pt;border-collapse:collapse;">';
                html += '<thead><tr><th>#</th>';
                if (hasExcelCols) {
                    allColHeaders.forEach(function(h) { html += '<th>' + escHtml(h) + '</th>'; });
                } else {
                    html += '<th>NAME</th><th>SIZE</th><th>QTY</th>';
                }
                html += '<th>GA</th><th>QA1</th><th>QA2</th></tr></thead>';
                html += '<tbody>';
                var addChkItems = (data.checklist && data.checklist.items) ? data.checklist.items : [];
                var rosterItemIdx = prod.roster_item_idx || [];
                caSortedIdxBySize(rosterData, caRowSize).forEach(function(origRi, dispRi) {
                    var r = rosterData[origRi];
                    var ri = origRi;
                    var rowItem = (rosterItemIdx[ri] !== undefined) ? rosterItemIdx[ri] : -1;
                    var rowDone = addChkItems[rowItem] || {};
                    html += '<tr>';
                    html += '<td style="text-align:center;">' + (dispRi + 1) + '</td>';
                    if (hasExcelCols) {
                        allColHeaders.forEach(function(h) {
                            html += '<td>' + escHtml(getColValAddon(r, h)) + '</td>';
                        });
                    } else {
                        html += '<td>' + escHtml(r.name || '') + (r.number ? ' - ' + r.number : '') + '</td>';
                        html += '<td>' + escHtml(r.size || '') + '</td>';
                        html += '<td style="text-align:center;">' + (r.qty || 1) + '</td>';
                    }
                    html += '<td style="text-align:center;"><input type="checkbox" onchange="toggleProdCheck(' + saleId + ', ' + rowItem + ', \'ga_done\', this.checked, \'add\')" ' + (rowDone.ga_done ? 'checked' : '') + (rowItem < 0 ? ' disabled' : '') + '></td>';
                    html += '<td style="text-align:center;">' + psQaCell(saleId, rowItem, 'qa1_done', rowDone.qa1_done, rowDone.qa1_count || '', 'add', rowItem < 0) + '</td>';
                    html += '<td style="text-align:center;">' + psQaCell(saleId, rowItem, 'qa2_done', rowDone.qa2_done, rowDone.qa2_count || '', 'add', rowItem < 0) + '</td>';
                    html += '</tr>';
                });
                html += '</tbody></table>';
            } else if (sizes.length > 0) {
                html += '<table class="roster-table" style="width:100%;font-size:9pt;border-collapse:collapse;">';
                html += '<thead><tr><th>SIZE</th><th>QUANTITY</th><th>GA</th><th>QA1</th><th>QA2</th></tr></thead>';
                html += '<tbody>';
                var addChkItemsS = (data.checklist && data.checklist.items) ? data.checklist.items : [];
                var sizeItemIdx = prod.size_item_idx || [];
                caSortedIdxBySize(sizes, caRowSize).forEach(function(origSi, dispSi) {
                    var s = sizes[origSi];
                    var si = origSi;
                    var sItem = (sizeItemIdx[si] !== undefined) ? sizeItemIdx[si] : -1;
                    var sDone = addChkItemsS[sItem] || {};
                    html += '<tr>';
                    html += '<td>' + escHtml(s.size || '') + '</td>';
                    html += '<td style="text-align:center;">' + (s.qty || s.quantity || 0) + '</td>';
                    html += '<td style="text-align:center;"><input type="checkbox" onchange="toggleProdCheck(' + saleId + ', ' + sItem + ', \'ga_done\', this.checked, \'add\')" ' + (sDone.ga_done ? 'checked' : '') + (sItem < 0 ? ' disabled' : '') + '></td>';
                    html += '<td style="text-align:center;">' + psQaCell(saleId, sItem, 'qa1_done', sDone.qa1_done, sDone.qa1_count || '', 'add', sItem < 0) + '</td>';
                    html += '<td style="text-align:center;">' + psQaCell(saleId, sItem, 'qa2_done', sDone.qa2_done, sDone.qa2_count || '', 'add', sItem < 0) + '</td>';
                    html += '</tr>';
                });
                html += '</tbody></table>';
            } else {
                html += '<div style="text-align:center;padding:8px;font-size:9pt;color:#999;">No items</div>';
            }
            html += '</td></tr></table>';
            html += '</div>'; // end .pslip
        });
    } else {
        html += '<div class="text-center text-muted py-5">';
        html += '<i class="fas fa-inbox fa-3x mb-3" style="display:block;color:#ccc;"></i>';
        html += '<p>No additional products found for this sale.</p>';
        html += '<p style="font-size:12px;">Additional products appear here after a change request with new items is approved.</p>';
        html += '</div>';
    }
    
    var addProdBody = document.getElementById('modalAddProdSlipBody');
    addProdBody.innerHTML = html;
    padRosterGrids(addProdBody);
    addProdBody.dataset.loaded = '1';
    addProdBody.dataset.saleId = saleId;
}

function renderProductionSlipHtml(data, showProductLabel) {
    // Reuse the same rendering as renderProductionSlip but return HTML
    var chk = data.checklist || {};
    psSetSaleDept(chk.sale_id || 0, data.department_id);
    var slip = data.slip || {};
    var saleId = chk.sale_id || 0;
    var items = chk.items || [];
    var partRows = slip.partRows || [];
    var allRosters = slip.allRosters || [];
    var sizes = slip.sizes || [];
    var hasRoster = slip.hasRoster || false;
    var mockupImages = slip.mockupImages || [];
    var mainMockup = null;
    for (var mi = 0; mi < mockupImages.length; mi++) {
        if (mockupImages[mi] && typeof mockupImages[mi] === 'object' && mockupImages[mi].is_main) { mainMockup = mockupImages[mi]; break; }
    }
    if (!mainMockup && mockupImages.length > 0) mainMockup = mockupImages[0];
    var firstMockup = mainMockup;
    var firstMockupUrl = firstMockup ? (typeof firstMockup === 'string' ? firstMockup : (firstMockup.url || null)) : null;

    var splitMid = Math.ceil(partRows.length / 2);
    var leftParts = partRows.slice(0, splitMid);
    var rightParts = partRows.slice(splitMid);

    function findNthItemIdx(type, n) {
        var count = 0;
        for (var i = 0; i < items.length; i++) {
            if (items[i].type === type) {
                if (count === n) return i;
                count++;
            }
        }
        return -1;
    }

    function getColVal(item, hdr) {
        if (!item.columns) return '';
        if (Array.isArray(item.columns) && Array.isArray(item.columns[0])) {
            for (var j = 0; j < item.columns.length; j++) {
                if (item.columns[j][0] === hdr) return item.columns[j][1];
            }
            return '';
        }
        return item.columns[hdr] || '';
    }

    var html = '';
    html += '<div class="pslip" id="pslipContent">';

    html += '<h1>CUSTOMER FORM SPECIFICATIONS</h1>';
    if (slip.salesNumber) {
        html += '<div style="text-align:center;font-size:9pt;margin-bottom:2px;">' + escHtml(slip.salesNumber) + '</div>';
    }
    html += '<div class="divider"></div>';

    html += '<table><tr>';
    html += '<td style="width:33%;vertical-align:top;" class="no-border">';
    var infoFields = [
        ['PROJECT:', slip.projectName],
        ['DESCRIPTION:', slip.description],
        ['FABRIC:', slip.fabric],
        ['DESIGNER:', slip.designer],
        ['QTY:', slip.totalQty + ' PCS'],
        ['DATE NEEDED:', slip.dateNeeded],
        ['AGENT:', slip.agent],
        ['CUSTOMER:', slip.customer]
    ];
    infoFields.forEach(function(f) {
        if (f[1]) {
            html += '<table style="width:100%;"><tr><td class="field-label" style="width:100px;">' + escHtml(f[0]) + '</td><td>' + escHtml(f[1]) + '</td></tr></table>';
        }
    });
    html += '</td>';
    html += '<td style="width:67%;vertical-align:top;">';
    html += '<div style="width:100%;">';
    html += '<table style="width:49%;float:left;"><tr><th style="width:100px;">Part</th><th>Color/Details</th></tr>';
    leftParts.forEach(function(row) {
        html += '<tr><td>' + escHtml(row.part || row[0]) + '</td><td>' + escHtml(row.detail || row[1]) + '</td></tr>';
    });
    html += '</table>';
    html += '<table style="width:49%;float:right;"><tr><th style="width:100px;">Part</th><th>Color/Details</th></tr>';
    rightParts.forEach(function(row) {
        html += '<tr><td>' + escHtml(row.part || row[0]) + '</td><td>' + escHtml(row.detail || row[1]) + '</td></tr>';
    });
    html += '</table>';
    html += '<div style="clear:both;"></div></div></td></tr></table>';

    html += '<div class="divider"></div>';

    html += '<table><tr>';
    html += '<td style="width:30%;vertical-align:top" class="no-border">';
    html += '<div class="section-title">MOCK UP</div>';
    html += '<div class="mockup-box">';
    if (firstMockupUrl) {
        html += '<img src="' + escHtml(firstMockupUrl) + '" alt="mockup" style="cursor:pointer;max-width:100%;max-height:100%;object-fit:contain;" onclick="window.openLightbox(\'' + escHtml(firstMockupUrl) + '\')">';
    } else {
        html += '<span>MOCK UP HERE</span>';
    }
    html += '</div>';
    html += caCutCountsHtml(partRows, allRosters.length > 0 ? allRosters : sizes);
    html += '</td>';

    html += '<td style="width:70%;vertical-align:top" class="no-border">';
    html += '<div class="section-title">NAME LIST</div>';

    if (allRosters.length > 0) {
        var hasExcelCols = false;
        var allColHeaders = [];
        var isArrFormat = false;
        for (var ri = 0; ri < allRosters.length; ri++) {
            var r = allRosters[ri];
            if (r.columns && (Array.isArray(r.columns) ? r.columns.length > 0 : Object.keys(r.columns).length > 0)) {
                hasExcelCols = true;
                if (!isArrFormat && Array.isArray(r.columns[0])) {
                    isArrFormat = true;
                }
                if (isArrFormat) {
                    for (var cj = 0; cj < r.columns.length; cj++) {
                        if (allColHeaders.indexOf(r.columns[cj][0]) === -1) allColHeaders.push(r.columns[cj][0]);
                    }
                } else {
                    for (var key in r.columns) {
                        if (allColHeaders.indexOf(key) === -1) allColHeaders.push(key);
                    }
                }
            }
        }
        html += '<table class="roster-table"><thead><tr><th>#</th>';
        if (hasExcelCols) {
            allColHeaders.forEach(function(h) { html += '<th>' + escHtml(h) + '</th>'; });
        } else {
            html += '<th>NAME</th><th>SIZE</th><th>QTY</th>';
        }
        html += '<th>GA</th><th>QA1</th><th>QA2</th></tr></thead><tbody>';
        caSortedIdxBySize(allRosters, caRowSize).forEach(function(origIdx, dispIdx) {
            var rosterItem = allRosters[origIdx];
            var idx = origIdx;
            var itemIdx = findNthItemIdx('roster', idx);
            var done = itemIdx >= 0 && items[itemIdx] && items[itemIdx].status === 'done';
            html += '<tr' + (done ? ' class="done"' : '') + '>';
            html += '<td>' + (dispIdx + 1) + '</td>';
            if (hasExcelCols) {
                allColHeaders.forEach(function(h) {
                    html += '<td>' + escHtml(getColVal(rosterItem, h)) + '</td>';
                });
            } else {
                html += '<td>' + escHtml(rosterItem.name || '') + (rosterItem.number ? ' - ' + rosterItem.number : '') + '</td>';
                html += '<td>' + escHtml(rosterItem.size || '') + '</td>';
                html += '<td>' + (rosterItem.qty || 1) + '</td>';
            }
            html += '<td style="text-align:center;"><input type="checkbox" onchange="toggleProdCheck(' + saleId + ', ' + itemIdx + ', \'ga_done\', this.checked)" ' + ((items[itemIdx] && items[itemIdx].ga_done) ? 'checked' : '') + '></td>';
            html += '<td style="text-align:center;">' + psQaCell(saleId, itemIdx, 'qa1_done', (items[itemIdx] && items[itemIdx].qa1_done), (items[itemIdx] && items[itemIdx].qa1_count) || '', 'main', false) + '</td>';
            html += '<td style="text-align:center;">' + psQaCell(saleId, itemIdx, 'qa2_done', (items[itemIdx] && items[itemIdx].qa2_done), (items[itemIdx] && items[itemIdx].qa2_count) || '', 'main', false) + '</td>';
            html += '</tr>';
        });
        html += '</tbody></table>';
    } else if (sizes.length > 0) {
        html += '<table class="roster-table"><thead><tr><th>SIZE</th><th>QUANTITY</th><th>GA</th><th>QA1</th><th>QA2</th></tr></thead><tbody>';
        caSortedIdxBySize(sizes, caRowSize).forEach(function(origIdx, dispIdx) {
            var s = sizes[origIdx];
            var idx = origIdx;
            var itemIdx = findNthItemIdx('size', idx);
            var done = itemIdx >= 0 && items[itemIdx] && items[itemIdx].status === 'done';
            html += '<tr' + (done ? ' class="done"' : '') + '>';
            html += '<td>' + escHtml(s.size || '') + '</td>';
            html += '<td>' + (s.quantity || s.qty || 0) + '</td>';
            html += '<td style="text-align:center;"><input type="checkbox" onchange="toggleProdCheck(' + saleId + ', ' + itemIdx + ', \'ga_done\', this.checked)" ' + ((items[itemIdx] && items[itemIdx].ga_done) ? 'checked' : '') + '></td>';
            html += '<td style="text-align:center;">' + psQaCell(saleId, itemIdx, 'qa1_done', (items[itemIdx] && items[itemIdx].qa1_done), (items[itemIdx] && items[itemIdx].qa1_count) || '', 'main', false) + '</td>';
            html += '<td style="text-align:center;">' + psQaCell(saleId, itemIdx, 'qa2_done', (items[itemIdx] && items[itemIdx].qa2_done), (items[itemIdx] && items[itemIdx].qa2_count) || '', 'main', false) + '</td>';
            html += '</tr>';
        });
        html += '</tbody></table>';
    } else {
        html += '<div style="text-align:center;padding:8px;font-size:9pt;color:#999;">No items</div>';
    }
    html += '</td></tr></table>';

    if (slip.notes) {
        html += '<div style="margin-top:6px;font-size:11pt;text-align:left;border-top:1px solid #000;padding:6px 8px;background:#fffbe6;border-left:3px solid #f0ad4e;line-height:1.5;">📝 ' + escHtml(slip.notes) + '</div>';
    }

    html += '<div class="divider"></div>';
    html += '<div style="margin-top:10px;"><strong style="font-size:11pt;">Comments</strong></div>';
    html += '<div id="ps-comments-' + saleId + '" class="ps-comment-list">';
    var comments = (chk.ga_notes || '').trim();
    if (comments) {
        try { comments = JSON.parse(comments); } catch(e) { comments = []; }
        if (Array.isArray(comments)) {
            comments.forEach(function(c) {
                html += '<div class="ps-comment-entry">' + escHtml(c.text) + ' <span class="time">' + escHtml(c.at) + '</span></div>';
            });
        }
    }
    html += '</div>';
    if (psCanEdit) {
    html += '<div class="ps-comment-input">';
    html += '<input type="text" id="ps-comment-input-' + saleId + '" placeholder="Add a comment..." onkeydown="if(event.key===\'Enter\')addComment(' + saleId + ')">';
    html += '<button onclick="addComment(' + saleId + ')">Send</button></div>';
    }
    html += '</div>';

    return html;
}

// Global helper functions (must be outside IIFE for inline event handlers)
function toggleProdItem(saleId, index, checked) {
    if (index < 0) return;
    fetch('/api/production/checklist/' + saleId + '/save', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
        },
        body: JSON.stringify({
            items: [{index: index, status: checked ? 'done' : 'pending'}]
        })
    }).then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            var cb = event && event.target;
            if (cb) {
                var tr = cb.closest('tr');
                if (tr) tr.classList.toggle('done', checked);
            }
        }
    })
    .catch(function(err) {
        console.error('Failed to update item', err);
    });


}

// QA1/QA2 cell: checkbox + maliit na number box ("piraso na tapos"). Additive lang.
function psQaCell(saleId, idx, doneField, done, count, scope, rowDisabled) {
    var sc = scope || 'main';
    var rowDis = rowDisabled ? ' disabled' : '';
    var numField = doneField.replace(/_done$/, '_count');
    var val = (count === 0 || count) ? count : '';
    var numDis = (!psCanEdit || rowDisabled) ? ' disabled' : '';
    return '<span style="display:inline-flex;align-items:center;gap:3px;justify-content:center;">'
        + '<input type="checkbox" onchange="toggleProdCheck(' + saleId + ', ' + idx + ', \'' + doneField + '\', this.checked, \'' + sc + '\')" ' + (done ? 'checked' : '') + rowDis + '>'
        + '<input type="number" min="0" step="1" value="' + val + '" title="Piraso na tapos" style="width:46px;padding:1px 3px;font-size:11px;text-align:center;" onchange="saveProdCount(' + saleId + ', ' + idx + ', \'' + numField + '\', this.value, \'' + sc + '\')"' + numDis + '>'
        + '</span>';
}

// Itala ang bilang ng tapos (QA1/QA2) — parehong items JSON.
function saveProdCount(saleId, index, field, value, scope) {
    if (index < 0) return;
    var n = parseInt(value, 10);
    if (isNaN(n) || n < 0) n = 0;
    var itemUpdate = {index: index};
    itemUpdate[field] = n;
    var payload = (scope === 'add') ? {additional_items: [itemUpdate]} : {items: [itemUpdate]};
    fetch('/api/production/checklist/' + saleId + '/save', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
        },
        body: JSON.stringify(payload)
    }).then(function(r) { return r.json(); })
    .then(function(data) { if (!data.success) console.error('Failed to save count', data); })
    .catch(function(err) { console.error('Failed to save count', err); });
}


function toggleProdCheck(saleId, index, field, checked, scope) {
    if (index < 0) return;
    var itemUpdate = {index: index};
    itemUpdate[field] = checked;
    var payload = (scope === 'add') ? {additional_items: [itemUpdate]} : {items: [itemUpdate]};
    fetch('/api/production/checklist/' + saleId + '/save', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
        },
        body: JSON.stringify(payload)
    }).then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            var cb = event && event.target;
            if (cb) {
                var tr = cb.closest('tr');
                if (tr) tr.style.backgroundColor = checked ? '#e8f5e9' : '';
            }
        }
    })
    .catch(function(err) {
        console.error('Failed to update check', err);
    });
}


function toggleQaCheck(saleId, type, checked) {
    var payload = {};
    payload[type + '_done'] = checked;

    fetch('/api/production/checklist/' + saleId + '/save', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
        },
        body: JSON.stringify(payload)
    }).then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            var qaCls = checked ? 'checked' : '';
            var labels = document.querySelectorAll('.ps-check-item label');
            var idx = (type === 'ga') ? 0 : (type === 'qa1') ? 1 : 2;
            if (labels[idx]) labels[idx].className = qaCls;
        }
    }).catch(function(err) {
        console.error('Failed to update check', err);
    });
}

function addComment(saleId) {
    if (!psCanEdit) return;
    var input = document.getElementById('ps-comment-input-' + saleId);
    if (!input || !input.value.trim()) return;
    var text = input.value.trim();
    input.value = '';
    input.disabled = true;

    // Get current checklist to append to existing comments
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var existing = [];
        try { existing = JSON.parse(data.checklist.ga_notes || '[]'); } catch(e) {}
        if (!Array.isArray(existing)) existing = [];

        var now = new Date();
        var pad = function(n) { return (n < 10 ? '0' : '') + n; };
        var ts = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
        existing.push({text: text, at: ts});

        return fetch('/api/production/checklist/' + saleId + '/save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
            },
            body: JSON.stringify({ga_notes: JSON.stringify(existing)})
        });
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            // Add comment to the list without reloading
            var list = document.getElementById('ps-comments-' + saleId);
            if (list) {
                var entry = document.createElement('div');
                entry.className = 'ps-comment-entry';
                var now = new Date();
                var pad = function(n) { return (n < 10 ? '0' : '') + n; };
                var ts = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
                entry.innerHTML = escHtml(text) + ' <span class="time">' + ts + '</span>';
                list.appendChild(entry);
                list.scrollTop = list.scrollHeight;
            }
        }
    })
    .catch(function(err) {
        console.error('Failed to add comment', err);
    })
    .finally(function() {
        if (input) input.disabled = false;
    });
}



// Two-stage backjob buttons (Andrew 2026-10-21): GA = stage 1 (done), QA = stage 2 (verify).
// QA button greyed out hangga't hindi pa na-done ng GA. Kapag na-verify = fully closed (history).
function psBjButtons(c, fnGa, fnQa) {
    var h = '';
    if (!(psCanEdit || window.psCanVerify)) return h;
    var doneInfo = c.done_by ? (' — ' + c.done_by + (c.done_at ? ' ' + c.done_at : '')) : '';
    if (c.done) {
        h += '<button type="button" class="ps-bj-btn ga is-done" disabled title="GA: tapos na' + escHtml(doneInfo) + '">GA ✓</button>';
    } else if (psCanEdit) {
        h += '<button type="button" class="ps-bj-btn ga" onclick="' + fnGa + '" title="GA: tapusin ang backjob">GA</button>';
    } else {
        h += '<button type="button" class="ps-bj-btn ga" disabled title="GA stage">GA</button>';
    }
    if (c.done && window.psCanVerify) {
        h += '<button type="button" class="ps-bj-btn qa" onclick="' + fnQa + '" title="QA: i-verify (2nd done)">QA</button>';
    } else {
        h += '<button type="button" class="ps-bj-btn qa" disabled title="' + (c.done ? 'QA: walang permission mag-verify' : 'QA: hintayin muna ang GA') + '">QA</button>';
    }
    return h;
}

function verifyProductComment(saleId, itemId, idx) {
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var comments = [];
        var map = {};
        try { map = JSON.parse(data.checklist.product_comments || '{}'); } catch(e) { map = {}; }
        comments = map[String(itemId)] || [];
        if (!Array.isArray(comments) || idx < 0 || idx >= comments.length) return;
        if (!comments[idx].done) { showToast('Hintayin muna ang GA bago mag-verify.', 'warning'); return; }
        if (comments[idx].verified) { showToast('Verified na ito.', 'info'); return; }
        var now = new Date();
        var pad = function(n) { return (n < 10 ? '0' : '') + n; };
        comments[idx].verified = true;
        comments[idx].verified_by = window.psCurrentUserName || 'Unknown';
        comments[idx].verified_at = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
        map[String(itemId)] = comments;
        return fetch('/api/production/checklist/' + saleId + '/save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
            },
            body: JSON.stringify({ product_comments: JSON.stringify(map) })
        });
    })
    .then(function(r) { return r ? r.json() : null; })
    .then(function(data) {
        if (data && data.success) {
            refreshPsComments(saleId);
        } else if (data) {
            showToast('Failed to verify comment.', 'danger');
        }
    })
    .catch(function(err) { console.error('Failed to verify comment', err); });
}

function psProductCommentsHtml(saleId, itemId, map, legacyComments) {
    var h = '';
    var key;
    var comments;
    if (itemId === null || itemId === undefined) {
        // No product items — fall back to legacy sale-level ga_notes (read-only)
        comments = legacyComments || [];
        key = saleId + '_legacy';
        if (!comments.length) return h;
    } else {
        key = saleId + '_' + itemId;
        comments = (map && map[String(itemId)]) || [];
    }
    if (!Array.isArray(comments)) comments = [];
    var isLegacy = (itemId === null || itemId === undefined);
    var active = [];
    var done = [];
    var deleted = [];
    comments.forEach(function(c, idx) {
        if (c && c.deleted) deleted.push({c: c, idx: idx});
        else if (c && c.done && c.verified) done.push({c: c, idx: idx});
        else active.push({c: c, idx: idx});
    });
    var idArg = "'" + String(itemId).replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
    h += '<div style="margin-top:10px;"><strong style="font-size:11pt;">Comments</strong></div>';
    h += '<div id="ps-prod-comments-' + key + '" class="ps-comment-list">';
    active.forEach(function(o) {
        var c = o.c;
        h += '<div class="ps-comment-entry">';
        if (!isLegacy) {
            h += psBjButtons(c, 'markProductCommentDone(' + saleId + ',' + idArg + ',' + o.idx + ')', 'verifyProductComment(' + saleId + ',' + idArg + ',' + o.idx + ')');
        }
        h += '<span class="ps-comment-text">' + escHtml(c.text) + ' <span class="time">' + escHtml(c.at) + '</span></span>';
        h += (c.done && !c.verified) ? '<span class="ps-bj-wait" title="Na-done na ng GA — hinihintay ang QA verification">⏳ waiting QA</span>' : '';
        if (psCanEdit && !isLegacy) {
            h += '<button type="button" class="ps-comment-del" onclick="askDeleteComment(' + saleId + ',' + o.idx + ',' + idArg + ',\'product\')" title="Delete comment">✕</button>';
        }
        h += '</div>';
    });
    h += '</div>';
    if (done.length) {
        h += '<div class="ps-comment-history"><div class="ps-comment-history-title">✅ Done history</div>';
        done.forEach(function(o) {
            var c = o.c;
            h += '<div class="ps-comment-done">✓ ' + escHtml(c.text) + ' <span class="time">' + escHtml(c.at) + '</span> <span class="time">— done by ' + escHtml(c.done_by || '?') + ' at ' + escHtml(c.done_at || '') + (c.verified_by ? ' · ✓ verified by ' + escHtml(c.verified_by) + ' at ' + escHtml(c.verified_at || '') : '') + '</span></div>';
        });
        h += '</div>';
    }
    if (deleted.length) {
        h += '<div class="ps-comment-history"><div class="ps-comment-history-title">🗑 Deleted history</div>';
        deleted.forEach(function(o) {
            var c = o.c;
            h += '<div class="ps-comment-deleted">' + escHtml(c.text) + ' <span class="time">' + escHtml(c.at) + '</span> <span class="time">— deleted by ' + escHtml(c.deleted_by || '?') + ' at ' + escHtml(c.deleted_at || '') + '</span></div>';
        });
        h += '</div>';
    }
    if (psCanEdit && !isLegacy) {
        h += '<div class="ps-comment-input">';
        h += '<input type="text" id="ps-prod-input-' + key + '" placeholder="Comment note (e.g. ANDREA)..." onkeydown="if(event.key===\'Enter\')addProductComment(' + saleId + ',' + idArg + ')">';
        h += '<button onclick="addProductComment(' + saleId + ',' + idArg + ')">Send</button></div>';
        if (psCountsAllowed(saleId)) {
            h += '<div class="ps-count-row">';
            h += '<span class="ps-count-label">Parts:</span>';
            h += '<button type="button" class="ps-count-btn" onclick="bumpCount(\'' + key + '\',\'FRT\')" title="Click to count Front">FRT <b id="ps-cnt-FRT-' + key + '">0</b></button>';
            h += '<button type="button" class="ps-count-btn" onclick="bumpCount(\'' + key + '\',\'BCK\')" title="Click to count Back">BCK <b id="ps-cnt-BCK-' + key + '">0</b></button>';
            h += '<button type="button" class="ps-count-btn" onclick="bumpCount(\'' + key + '\',\'LS\')" title="Click to count Left Sleeve">LS <b id="ps-cnt-LS-' + key + '">0</b></button>';
            h += '<button type="button" class="ps-count-btn" onclick="bumpCount(\'' + key + '\',\'RS\')" title="Click to count Right Sleeve">RS <b id="ps-cnt-RS-' + key + '">0</b></button>';
            h += '<button type="button" class="ps-count-clear" onclick="resetCounts(\'' + key + '\')" title="Reset counts">↺</button>';
            h += '</div>';
        }
    }
    return h;
}

// Delete comment: ask confirmation, then mark as deleted with who/when
var psDeletePending = null;
function askDeleteComment(saleId, idx, itemId, kind) {
    psDeletePending = {saleId: saleId, idx: idx, itemId: itemId || null, kind: kind || 'main'};
    var modal = document.getElementById('confirmDeleteCommentModal');
    if (modal) modal.style.display = 'flex';
}
function cancelDeleteComment() {
    psDeletePending = null;
    var modal = document.getElementById('confirmDeleteCommentModal');
    if (modal) modal.style.display = 'none';
}
function doDeleteComment() {
    if (!psDeletePending) return;
    var saleId = psDeletePending.saleId;
    var idx = psDeletePending.idx;
    var itemId = psDeletePending.itemId;
    var kind = psDeletePending.kind || 'main';
    psDeletePending = null;
    var modal = document.getElementById('confirmDeleteCommentModal');
    if (modal) modal.style.display = 'none';

    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (kind === 'product') {
            // Per-product comment (main production slip, keyed by item id)
            var map = {};
            try { map = JSON.parse(data.checklist.product_comments || '{}'); } catch(e) { map = {}; }
            var comments = map[String(itemId)] || [];
            if (!Array.isArray(comments) || idx < 0 || idx >= comments.length) return;
            var now = new Date();
            var pad = function(n) { return (n < 10 ? '0' : '') + n; };
            comments[idx].deleted = true;
            comments[idx].deleted_by = window.psCurrentUserName || 'Unknown';
            comments[idx].deleted_at = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
            map[String(itemId)] = comments;
            return fetch('/api/production/checklist/' + saleId + '/save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
                },
                body: JSON.stringify({product_comments: JSON.stringify(map)})
            });
        }
        if (itemId) {
            // Per-project comment (additional production slip)
            var map = {};
            try { map = JSON.parse(data.checklist.additional_comments || '{}'); } catch(e) { map = {}; }
            var comments = map[String(itemId)] || [];
            if (!Array.isArray(comments) || idx < 0 || idx >= comments.length) return;
            var now = new Date();
            var pad = function(n) { return (n < 10 ? '0' : '') + n; };
            comments[idx].deleted = true;
            comments[idx].deleted_by = window.psCurrentUserName || 'Unknown';
            comments[idx].deleted_at = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
            map[String(itemId)] = comments;
            return fetch('/api/production/checklist/' + saleId + '/save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
                },
                body: JSON.stringify({additional_comments: JSON.stringify(map)})
            });
        }
        var comments = [];
        try { comments = JSON.parse(data.checklist.ga_notes || '[]'); } catch(e) {}
        if (!Array.isArray(comments) || idx < 0 || idx >= comments.length) return;
        var now = new Date();
        var pad = function(n) { return (n < 10 ? '0' : '') + n; };
        comments[idx].deleted = true;
        comments[idx].deleted_by = window.psCurrentUserName || 'Unknown';
        comments[idx].deleted_at = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
        return fetch('/api/production/checklist/' + saleId + '/save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
            },
            body: JSON.stringify({ga_notes: JSON.stringify(comments)})
        });
    })
    .then(function(r) { return r ? r.json() : null; })
    .then(function(data) {
        if (data && data.success) {
            refreshPsComments(saleId);
        } else if (data) {
            showToast('Failed to delete comment.', 'danger');
        }
    })
    .catch(function(err) { console.error('Failed to delete comment', err); });
}
function refreshPsComments(saleId) {
    // Re-render whichever slip body is currently showing this sale
    var prodBody = document.getElementById('modalProdSlipBody');
    if (prodBody && prodBody.dataset.saleId == saleId) {
        loadProductionSlip(saleId);
    } else {
        loadProductionSlip(saleId);
    }
}

// QA: mark a product comment's backjob as done (Main slip per-product)
function markProductCommentDone(saleId, itemId, idx) {
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var map = {};
        try { map = JSON.parse(data.checklist.product_comments || '{}'); } catch(e) { map = {}; }
        var comments = map[String(itemId)] || [];
        if (!Array.isArray(comments) || idx < 0 || idx >= comments.length) return;
        var now = new Date();
        var pad = function(n) { return (n < 10 ? '0' : '') + n; };
        comments[idx].done = true;
        comments[idx].done_by = window.psCurrentUserName || 'Unknown';
        comments[idx].done_at = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
        map[String(itemId)] = comments;
        return fetch('/api/production/checklist/' + saleId + '/save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
            },
            body: JSON.stringify({product_comments: JSON.stringify(map)})
        });
    })
    .then(function(r) { return r ? r.json() : null; })
    .then(function(data) {
        if (data && data.success) {
            refreshPsComments(saleId);
        } else if (data) {
            showToast('Failed to update comment.', 'danger');
        }
    })
    .catch(function(err) { console.error('Failed to mark product comment done', err); });
}

// Add a comment to a specific product card (Main production slip, per-product)
function addProductComment(saleId, itemId) {
    var key = saleId + '_' + itemId;
    var input = document.getElementById('ps-prod-input-' + key);
    if (!input) return;
    var note = input.value.trim();
    var counts = (window.psCounts && window.psCounts[key]) || {};
    var labels = {FRT:'FRONT', BCK:'BACK', LS:'LEFTSLEEVE', RS:'RIGHTSLEEVE'};
    var parts = [];
    ['FRT','BCK','LS','RS'].forEach(function(code) {
        if (counts[code] > 0) parts.push(counts[code] + ' ' + labels[code]);
    });
    var text;
    if (note && parts.length) text = note + ' - ' + parts.join(', ');
    else if (note) text = note;
    else if (parts.length) text = parts.join(', ');
    else return; // nothing to send
    input.value = '';
    input.disabled = true;
    resetCounts(key);

    // Get current checklist to append to this product's comments
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var map = {};
        try { map = JSON.parse(data.checklist.product_comments || '{}'); } catch(e) { map = {}; }
        var existing = map[String(itemId)] || [];
        if (!Array.isArray(existing)) existing = [];

        var now = new Date();
        var pad = function(n) { return (n < 10 ? '0' : '') + n; };
        var ts = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
        existing.push({text: text, at: ts});
        map[String(itemId)] = existing;

        return fetch('/api/production/checklist/' + saleId + '/save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
            },
            body: JSON.stringify({product_comments: JSON.stringify(map)})
        });
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            // Add comment to the list without reloading
            var list = document.getElementById('ps-prod-comments-' + key);
            if (list) {
                var entry = document.createElement('div');
                entry.className = 'ps-comment-entry';
                var now = new Date();
                var pad = function(n) { return (n < 10 ? '0' : '') + n; };
                var ts = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
                entry.innerHTML = escHtml(text) + ' <span class="time">' + ts + '</span>';
                list.appendChild(entry);
                list.scrollTop = list.scrollHeight;
            }
        }
    })
    .catch(function(err) {
        console.error('Failed to add product comment', err);
    })
    .finally(function() {
        if (input) input.disabled = false;
    });
}

window.psCounts = window.psCounts || {};
// ---- Parts counting (FRT / BCK / LS / RS + reset) — CLASS full sublimation ONLY ----
// Andrew 2026-11-08: iPrint & Consol slips must NOT show the counting row.
// Department ids: iprint=1, consol=2, cinco=3, class=4, mto=5, other=6.
window.psSaleDept = window.psSaleDept || {};
function psSetSaleDept(saleId, dept) {
    if (dept === undefined || dept === null || dept === '') return;
    window.psSaleDept[saleId] = Number(dept);
}
function psCountsAllowed(saleId) {
    return Number(window.psSaleDept[saleId] || 0) === 4;
}

function bumpCount(saleId, code) {
    if (!window.psCounts[saleId]) window.psCounts[saleId] = {FRT:0, BCK:0, LS:0, RS:0};
    window.psCounts[saleId][code] = (window.psCounts[saleId][code] || 0) + 1;
    var el = document.getElementById('ps-cnt-' + code + '-' + saleId);
    if (el) {
        el.textContent = window.psCounts[saleId][code];
        el.closest('.ps-count-btn').classList.toggle('active', window.psCounts[saleId][code] > 0);
    }
}
function resetCounts(saleId) {
    if (window.psCounts[saleId]) {
        ['FRT','BCK','LS','RS'].forEach(function(code) {
            window.psCounts[saleId][code] = 0;
            var el = document.getElementById('ps-cnt-' + code + '-' + saleId);
            if (el) {
                el.textContent = '0';
                el.closest('.ps-count-btn').classList.remove('active');
            }
        });
    }
}

function escHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}


</script>

@endpush
