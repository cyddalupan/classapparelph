@extends('layouts.app')

@php
    // Department identity — para alam agad kung iPrint / Consol / Cinco / Class / MTO
    // ang binubuksang sales page (Andrew 2026-11-08).
    $__deptId = (int) ($sale->department_id ?? 0);
    $__deptMap = [
        1 => ['key' => 'iprint', 'label' => 'iPrint', 'icon' => 'fa-print',       'color' => '#0d6efd', 'dark' => '#0a58ca', 'soft' => '#e7f1ff'],
        2 => ['key' => 'consol', 'label' => 'Consol', 'icon' => 'fa-layer-group', 'color' => '#7c3aed', 'dark' => '#5b21b6', 'soft' => '#f3ebff'],
        3 => ['key' => 'cinco',  'label' => 'Cinco',  'icon' => 'fa-hashtag',     'color' => '#d63384', 'dark' => '#a61e63', 'soft' => '#fdeaf4'],
        4 => ['key' => 'class',  'label' => 'Class',  'icon' => 'fa-tshirt',      'color' => '#6f42c1', 'dark' => '#4f2d94', 'soft' => '#f0ebfa'],
        5 => ['key' => 'mto',    'label' => 'MTO',    'icon' => 'fa-industry',    'color' => '#0d9488', 'dark' => '#0b6f66', 'soft' => '#e6f7f5'],
        6 => ['key' => 'other',  'label' => 'Other',  'icon' => 'fa-ellipsis-h',  'color' => '#6b7280', 'dark' => '#4b5563', 'soft' => '#f1f3f5'],
    ];
    $__dept = $__deptMap[$__deptId] ?? [
        'key' => 'na', 'label' => $sale->department_name ?? 'No Dept', 'icon' => 'fa-question-circle',
        'color' => '#adb5bd', 'dark' => '#8f9aa6', 'soft' => '#f8f9fa',
    ];
    if ($__deptId === 0 && !empty($sale->department_name)) {
        $__dept['label'] = $sale->department_name;
    }
    // iPrint & Consol: DESIGN ang pinapa-approve, hindi color (Andrew 2026-11-08).
    $__isDesignDept  = in_array($__deptId, [1, 2], true);
    $__colorPanel    = $__isDesignDept ? 'Approved Design' : 'Approved Sample Color';
    $__colorPanelIco = $__isDesignDept ? '🖼️' : '🎨';
    $__colorPanelSub = $__isDesignDept
        ? 'Screenshot ng na-approve na design / final artwork.'
        : 'Screenshot ng na-approve na sample color.';
    $__colorUploadBtn = $__isDesignDept ? 'Upload Approved Design' : 'Upload Sample Color';
@endphp

@section('title', 'Order #' . $sale->sales_number . ' · ' . $__dept['label'])

@push('styles')
<style>
    .detail-section {
        background: white;
        border-radius: 12px;
        padding: 18px;
        margin-bottom: 14px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.06);
    }
    .ref-image:hover, .payment-img:hover {
        opacity: 0.85;
    }
    .detail-title {
        font-weight: 600;
        font-size: 16px;
        color: #333;
        margin-bottom: 12px;
        padding-bottom: 8px;
        border-bottom: 2px solid #667eea;
    }
    /* Fullsublimation modal styles in partial */
    /* === Department identity (iPrint / Consol / Cinco / Class / MTO) === */
    .dept-strip {
        display: flex; align-items: center; justify-content: space-between; gap: 10px;
        color: #fff; border-radius: 10px; padding: 8px 14px; margin-bottom: 14px;
        font-size: .72rem; font-weight: 800; letter-spacing: .10em; text-transform: uppercase;
        box-shadow: 0 2px 10px rgba(0,0,0,.14);
    }
    .dept-strip .ds-left { display: flex; align-items: center; gap: 8px; }
    .dept-strip .ds-left i { font-size: .95rem; }
    .dept-strip .ds-right { font-weight: 600; letter-spacing: .02em; text-transform: none; opacity: .9; font-size: .72rem; }
    .dept-chip {
        display: inline-flex; align-items: center; gap: 5px;
        font-size: .62rem; font-weight: 800; letter-spacing: .07em; text-transform: uppercase;
        padding: 3px 9px; border-radius: 999px; vertical-align: middle; margin-left: 8px;
        border: 1px solid currentColor;
    }
    .dept-scope .detail-title { border-bottom-color: var(--dept, #667eea); }
    .dept-scope .info-label { color: var(--dept, #6c757d); opacity: .85; font-weight: 600; }

    .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .info-label { color: #6c757d; font-size: 0.85rem; }
    .info-value { font-weight: 500; }
    /* Production Slip (Interactive) */
    #modalProdSlipBody { max-height:70vh; overflow-y:auto; }
    #modalAddProdSlipBody { max-height:70vh; overflow-y:auto; }
    .pslip { font-family: 'Courier New', monospace; font-size: 10pt; color: #000; padding:0 4px; }
    .pslip h1 { font-size: 14pt; margin:0 0 2px; text-align:center; }
    /* (2026-12-09, Andrew) Knitted CUFFS/COLLAR banner sa production slip — malaki at
       kitang-kita agad ng magche-check. Read-only reminder, walang binabago sa data. */
    .knit-banner { display:flex; flex-wrap:wrap; justify-content:center; gap:6px; margin:4px 0 2px; }
    .knit-banner .kb { display:inline-block; padding:4px 12px; border-radius:6px;
        background:#ede9fe; border:2px solid #7c3aed; color:#4c1d95;
        font-size:12pt; font-weight:900; letter-spacing:.04em; line-height:1.2; }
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
    .ps-comment-entry .time { font-size:10px; color:#999; }
    .ps-comment-input { display:flex; gap:4px; margin-top:4px; }
    .ps-comment-input input { flex:1; border:1px solid #dee2e6; border-radius:4px; padding:6px 8px; font-size:12px; }
    .ps-comment-input button { padding:6px 12px; font-size:12px; background:#0d6efd; color:white; border:none; border-radius:4px; cursor:pointer; }
    .ps-count-row { display:flex; gap:4px; margin-top:4px; flex-wrap:wrap; align-items:center; }
    .ps-count-label { font-size:11px; color:#666; font-weight:600; margin-right:2px; }
    .ps-count-btn { padding:3px 8px; font-size:11px; font-weight:600; border:1px solid #ced4da; border-radius:4px; background:#fff; color:#495057; cursor:pointer; line-height:1.4; }
    .ps-count-btn b { margin-left:3px; color:#0d6efd; font-size:12px; }
    .ps-count-btn.active { background:#0d6efd; color:#fff; border-color:#0d6efd; }
    .ps-count-btn.active b { color:#fff; }
    .ps-count-clear { padding:3px 8px; font-size:11px; border:1px dashed #ced4da; border-radius:4px; background:#f8f9fa; color:#999; cursor:pointer; margin-left:auto; }
    .ps-comment-entry { padding:6px 8px; margin-bottom:4px; background:#f8f9fa; border-radius:4px; font-size:12px; border-left:3px solid #0d6efd; line-height:1.4; display:flex; align-items:center; gap:6px; }
    .ps-comment-text { flex:1; }
    .ps-comment-check { background:#198754; color:#fff; border:none; border-radius:4px; width:22px; height:22px; font-size:14px; font-weight:700; line-height:1; cursor:pointer; vertical-align:middle; flex-shrink:0; }
    .ps-comment-check:hover { background:#157347; }
    .ps-bj-btn { border:none; border-radius:4px; height:22px; padding:0 6px; font-size:9px; font-weight:800; letter-spacing:.3px; line-height:1; cursor:pointer; flex-shrink:0; color:#fff; }
    .ps-bj-btn.ga { background:#6f42c1; }
    .ps-bj-btn.ga:hover:not([disabled]) { background:#5a35a0; }
    .ps-bj-btn.qa { background:#0b5ed7; }
    .ps-bj-btn.qa:hover:not([disabled]) { background:#0a53be; }
    .ps-bj-btn.is-done { background:#198754; cursor:default; }
    .ps-bj-btn[disabled] { background:#e9ecef !important; color:#adb5bd !important; cursor:not-allowed; }
    .ps-bj-wait { font-size:9px; font-weight:700; color:#8a5a00; background:#fff3cd; border:1px solid #ffe69c; border-radius:9px; padding:1px 6px; white-space:nowrap; flex-shrink:0; }

    .ps-comment-del { margin-left:auto; background:none; border:1px solid #dc3545; color:#dc3545; border-radius:4px; width:22px; height:22px; font-size:13px; font-weight:700; line-height:1; cursor:pointer; vertical-align:middle; flex-shrink:0; }
    .ps-comment-del:hover { background:#dc3545; color:#fff; }
    .ps-comment-history { margin-top:8px; border-top:1px dashed #dee2e6; padding-top:6px; }
    .ps-comment-history-title { font-size:10px; color:#999; font-weight:600; text-transform:uppercase; letter-spacing:0.4px; margin-bottom:4px; }
    .ps-comment-deleted { padding:5px 8px; margin-bottom:4px; background:#fafafa; border-radius:4px; font-size:11px; color:#adb5bd; border-left:3px solid #dc3545; line-height:1.4; }
    .ps-comment-deleted .time { font-size:10px; color:#bbb; }
    .ps-comment-done { padding:5px 8px; margin-bottom:4px; background:#f0fdf4; border-radius:4px; font-size:11px; color:#166534; border-left:3px solid #198754; line-height:1.4; }
    .ps-comment-done .time { font-size:10px; color:#6aa57e; }
</style>
@endpush

@section('content')
<div class="container-fluid py-4 dept-scope" style="--dept: {{ $__dept['color'] }};">
    <div class="dept-strip" style="background: linear-gradient(90deg, {{ $__dept['color'] }}, {{ $__dept['dark'] }});">
        <span class="ds-left"><i class="fas {{ $__dept['icon'] }}"></i> {{ $__dept['label'] }} Sales</span>
        <span class="ds-right">Department #{{ $__deptId ?: '—' }}</span>
    </div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Order #{{ $sale->sales_number }}<span class="dept-chip" style="background: {{ $__dept['soft'] }}; color: {{ $__dept['dark'] }};"><i class="fas {{ $__dept['icon'] }}"></i> {{ $__dept['label'] }}</span></h1>
            <p class="text-muted mb-0">{{ $sale->customer_name }}</p>
        </div>
        <div class="d-flex gap-2">
            @if($canEdit && !$isGa)
            <button type="button" class="btn btn-success" onclick="openAddProductForSale()">
                <i class="fas fa-plus-circle"></i> Add Product
            </button>
            
            @php
                $canReprocess = !in_array($sale->kanban_status, ['delivered', 'completed', 'cancelled']);
                $reprocessLocked = $productionStarted && !$canOverrideReprocess;
            @endphp
            @if($canEdit && $canReprocess && !$isGa)
                @if($reprocessLocked)
                <button type="button" class="btn btn-warning" disabled title="Naka-FOR FORMAT / PRINTING na ang order — hindi na pwedeng mag-reprocess. CEO / Class Manager / COO lang ang pwedeng mag-override.">
                    <i class="fas fa-sync-alt"></i> Reprocess Order
                </button>
                @else
                <button type="button" class="btn btn-warning" onclick="openReprocessForSale()">
                    <i class="fas fa-sync-alt"></i> Reprocess Order
                </button>
                @endif
            @endif
            @endif
            <button type="button" class="btn btn-outline-info" onclick="openProdSlipModal()">
                <i class="fas fa-clipboard-list"></i> Production Slip
            </button>
            <a href="{{ route('sales.prototype.print-slip', $sale->id) }}" target="_blank" class="btn btn-success">
                <i class="fas fa-print"></i> Print Slip
            </a>
            <button type="button" class="btn btn-primary" onclick="openPdfSelector()">
                <i class="fas fa-file-pdf"></i> Print Order Slip (PDF)
            </button>
            <a href="{{ url('/sales/prototype/kanban/' . ($sale->department_code ?? '')) }}" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> Back
            </a>
        </div>
    </div>

@if(($sale->status ?? '') === 'pending_approval')
    <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2" style="border-left:5px solid #be185d;">
        <div class="d-flex align-items-center">
            <i class="fas fa-hourglass-half me-3 fa-lg"></i>
            <div>
                <strong>⏳ Pending Approval — Class Overload</strong><br>
                <small>This sale exceeds the 180 effective pcs/day capacity. It does not count toward the day load until approved.</small>
            </div>
        </div>
        @if($isManager || ($currentUser && $currentUser->isCoo()))
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-success btn-sm" onclick="overloadAction({{ $sale->id }}, 'approve', this)">✓ Approve</button>
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="overloadAction({{ $sale->id }}, 'reject', this)">✗ Reject</button>
        </div>
        @endif
    </div>
@endif

@if(isset($relatedSales) && $relatedSales->count() > 0)
    <div class="alert alert-info mb-3">
        <div class="d-flex align-items-start">
            <i class="fas fa-layer-group me-3 fa-lg mt-1"></i>
            <div class="flex-grow-1">
                <strong>Multi-Department Transaction</strong><br>
                <small>This sale is part of a group with {{ $relatedSales->count() }} other department sale(s):
                @foreach($relatedSales as $rs)
                    <a href="{{ route('sales.prototype.show', $rs->id) }}" class="alert-link me-2">
                        <span class="badge bg-{{ $rs->department_code ?? 'secondary' }}">{{ $rs->department_name }} ({{ $rs->sales_number }})</span>
                    </a>
                @endforeach
                </small>
                @if(!$isGa)
                <div class="mt-2 p-2 bg-white bg-opacity-25 rounded small">
                    <strong>Overall Transaction Total:</strong>
                    <span class="ms-2">₱{{ number_format($overallGroupTotal, 2) }}</span>
                    <span class="mx-2 text-muted">|</span>
                    <strong>Deposit:</strong>
                    <span class="ms-2">₱{{ number_format($overallGroupDeposit, 2) }}</span>
                    <span class="mx-2 text-muted">|</span>
                    <strong>Balance Due:</strong>
                    <span class="ms-2">₱{{ number_format($overallGroupBalance, 2) }}</span>
                </div>
                @endif
            </div>
        </div>
    </div>
@endif

    <div class="row g-3">
        <div class="col-lg-8">
            <!-- Customer Info -->
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-user me-2"></i>Customer Information</h5>
                @php
                    // Artist / GA — mula sa sublimation designer ng mga item, at GA ng linked layout jobs.
                    $artistGaNames = collect($services ?? [])->map(function ($it) {
                        $sf = $it['sublimationForm'] ?? $it;
                        return trim((string) ($sf['designer'] ?? '')) ?: null;
                    })->merge(
                        collect($linkedLayoutJobs ?? [])->map(fn ($lj) => $lj->gaUser->name ?? null)
                    )->filter()->reject(fn ($n) => in_array(strtolower($n), ['n/a', '-', 'none']))->unique()->values();
                @endphp
                <div class="info-grid">
                    <div>
                        <div class="info-label">Customer Name</div>
                        <div class="info-value">{{ $sale->customer_name }}</div>
                    </div>
                    <div>
                        <div class="info-label">Sales Number</div>
                        <div class="info-value">{{ $sale->sales_number }}</div>
                    </div>
                    @if(!$isGa && $sale->customer_phone)
                    <div>
                        <div class="info-label">Phone</div>
                        <div class="info-value">{{ $sale->customer_phone }}</div>
                    </div>
                    @endif
                    <div>
                        <div class="info-label">Sales Agent</div>
                        <div class="info-value">
                            @if($sale->sales_agent_name)
                                <x-user-chip :user="$sale->salesAgent" :name="$sale->sales_agent_name" :size="20" />
                            @else
                                N/A
                            @endif
                        </div>
                    </div>
                    <div>
                        <div class="info-label">Department</div>
                        <div class="info-value">{{ $sale->department_name ?? 'N/A' }}</div>
                    </div>
                    @if($artistGaNames->isNotEmpty())
                    <div>
                        <div class="info-label">Artist / GA</div>
                        <div class="info-value">
                            @foreach($artistGaNames as $artistName)
                                <span class="badge bg-info text-dark me-1"><i class="fas fa-paint-brush me-1"></i>{{ $artistName }}</span>
                            @endforeach
                        </div>
                    </div>
                    @endif
                    @if(($sale->marketplace ?? false))
                    <div>
                        <div class="info-label">Marketplace</div>
                        <div class="info-value">{{ $sale->marketplace }}</div>
                    </div>
                    @endif
                </div>
                @if($sale->customer_notes)
                    <div class="mt-3 p-3 bg-light rounded">
                        <div class="info-label">Customer Notes</div>
                        <p class="mb-0 mt-1">{{ $sale->customer_notes }}</p>
                    </div>
                @endif
                @if($sale->internal_notes)
                    <div class="mt-3 p-3 bg-light rounded">
                        <div class="info-label">Internal Notes</div>
                        <p class="mb-0 mt-1">{{ $sale->internal_notes }}</p>
                    </div>
                @endif
            </div>

            <!-- Order Items (hidden for GA) -->
            @if(!$isGa)
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-box me-2"></i>Order Items</h5>
                @if($services && count($services) > 0)
                    @foreach($services as $item)
                        @php
                            $itemTotal = $item['totalPrice'] ?? $item['total_price'] ?? $item['price'] ?? 0;
                            $itemName = $item['name'] ?? $item['product_name'] ?? 'Item #' . ($loop->index + 1);
                            $itemSpec = \App\Models\PrototypeSale::itemSpecSummary($item);
                            $itemNotes = $item['notes'] ?? '';
                            $subItems = $item['subItems'] ?? [];
                            $printing = $item['printing'] ?? null;
                            $refImages = $item['referenceImages'] ?? [];
                        @endphp
                        <div class="p-3 mb-2 bg-light rounded">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <strong>{{ $itemSpec }}</strong>
                                    @if(isset($item['department']))
                                        <span class="badge bg-secondary">{{ $item['department'] }}</span>
                                    @endif
                                    @if($itemSpec !== $itemName && $itemName)
                                        <div class="small text-muted">{{ $itemName }}</div>
                                    @endif
                                </div>
                                <div class="fw-bold text-nowrap">₱{{ number_format($itemTotal, 2) }}</div>
                            </div>

                            @if(!empty($subItems))
                                <div class="mb-2">
                                    @foreach($subItems as $si)
                                        @php
                                            $brand = $si['brand'] ?? $si['product_brand'] ?? '';
                                            $size = $si['size'] ?? $si['type'] ?? $si['product_size'] ?? '';
                                            $color = $si['color'] ?? $si['product_color'] ?? '';
                                            $qty = $si['qty'] ?? $si['quantity'] ?? 1;
                                            $unitPrice = $si['price'] ?? $si['unit_price'] ?? 0;
                                            $parts = [];
                                            if ($brand) $parts[] = $brand;
                                            if ($size) $parts[] = $size;
                                            if ($color) $parts[] = $color;
                                            $parts[] = '×' . $qty;
                                            if ($unitPrice > 0) $parts[] = '₱' . number_format($unitPrice, 2);
                                        @endphp
                                        <div class="small text-muted">{{ implode(' • ', $parts) }}</div>
                                    @endforeach
                                </div>
                            @endif

                            @if($printing)
                                <div class="small mb-2 p-2 bg-white rounded">
                                    <div class="fw-semibold mb-1">🖨️ Print Details</div>
                                    @if(isset($printing['printType']))
                                        <div><span class="text-muted">Type:</span> {{ $printing['printType'] }}</div>
                                    @endif
                                    @if(!empty($printing['printSizes'] ?? []))
                                        <div><span class="text-muted">Sizes:</span> {{ is_array($printing['printSizes']) ? implode(', ', $printing['printSizes']) : $printing['printSizes'] }}</div>
                                    @endif
                                    <div><span class="text-muted">Qty:</span> {{ $printing['printQty'] ?? 'N/A' }}</div>
                                    @if(($printing['printSubtotal'] ?? 0) > 0)
                                        <div><span class="text-muted">Print Subtotal:</span> ₱{{ number_format($printing['printSubtotal'], 2) }}</div>
                                    @endif
                                    @if($printing['isSpecialPrice'] ?? false)
                                        <div class="text-warning">⭐ Special Price: {{ $printing['specialReason'] ?? '' }}</div>
                                    @endif
                                </div>
                            @endif

                            @if($itemNotes)
                                <div class="mt-2 small"><span class="text-muted">📝 Notes:</span> {{ $itemNotes }}</div>
                            @endif

                            @if(!empty($refImages))
                                <div class="mt-2">
                                    <div class="small text-muted mb-1">🖼️ Reference Images ({{ count($refImages) }})</div>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach($refImages as $rimg)
                                            @php $src = $rimg['dataUrl'] ?? $rimg['url'] ?? $rimg['src'] ?? ''; @endphp
                                            @if($src)
                                                <img src="{{ $src }}" alt="{{ $rimg['name'] ?? 'Image' }}" style="max-width:100px;max-height:80px;border-radius:4px;cursor:pointer;" class="border ref-image" onclick="openLightbox(this.src)">
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                @else
                    <p class="text-muted mb-0">No items found.</p>
                @endif
            </div>
            @endif

            <!-- Mockups / Main Cover -->
            <div class="detail-section mt-3">
                <h5 class="detail-title"><i class="fas fa-palette me-2"></i>Mockups <span class="text-muted small fw-normal">(pinili ang isa bilang main cover)</span></h5>

                @php
                    $allMockups = is_string($sale->mockup_images) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
                    $mainMockup = null;
                    foreach ($allMockups as $m) {
                        if (is_array($m) && !empty($m['is_main'])) { $mainMockup = $m; break; }
                    }
                    if (!$mainMockup && !empty($allMockups)) $mainMockup = $allMockups[0];
                @endphp

                <div class="d-flex flex-wrap gap-2 mb-2" id="mockupsGallery">
                    @forelse($allMockups as $m)
                        @php
                            $mUrl = is_string($m) ? $m : ($m['url'] ?? '');
                            $mName = is_array($m) ? ($m['name'] ?? 'Mockup') : 'Mockup';
                            $isMain = is_array($m) && !empty($m['is_main']);
                            $canDelete = count($allMockups) > 1;
                        @endphp
                        @if($mUrl)
                            <div style="position:relative;display:inline-block;" class="mockup-item">
                                <img src="{{ $mUrl }}" alt="{{ $mName }}" class="mockup-thumb" style="width:110px;height:90px;object-fit:cover;border-radius:6px;cursor:pointer;border:{{ $isMain ? '3px solid #10b981' : '1px solid #ddd' }};" onclick="openLightbox('{{ $mUrl }}')">
                                @if($isMain)
                                    <span style="position:absolute;top:-8px;left:-8px;background:#10b981;color:#fff;font-size:10px;font-weight:700;padding:2px 7px;border-radius:10px;box-shadow:0 2px 6px rgba(0,0,0,0.25);">⭐ MAIN</span>
                                @endif
                                <div class="d-flex gap-1 mt-1">
                                    @if(!$isMain)
                                        <button type="button" class="btn btn-sm btn-outline-success" style="padding:1px 8px;font-size:11px;" onclick="setMainMockup('{{ $mUrl }}', this)" title="Gamitin bilang main cover sa kanban, manager list, at calendar">Set as Main</button>
                                    @else
                                        <span class="text-success small fw-semibold" style="font-size:11px;"><i class="fas fa-check-circle"></i> Main cover</span>
                                    @endif
                                    @if($canDelete)
                                        <button type="button" class="btn btn-sm btn-outline-danger" style="padding:1px 8px;font-size:11px;margin-left:auto;" onclick="confirmDeleteMockup('{{ $mUrl }}','{{ $mName }}')" title="Delete mockup">✕</button>
                                    @else
                                        <span class="text-muted small" style="font-size:10px;margin-left:auto;" title="Hindi pwedeng burahin ang nag-iisang mockup — mag-upload muna ng bago"><i class="fas fa-lock me-1"></i>1 lang</span>
                                    @endif
                                </div>
                            </div>
                        @endif
                    @empty
                        <div class="text-muted small">Wala pang mockup. Mag-upload para makapili ng main cover.</div>
                    @endforelse
                </div>

                <button type="button" class="btn btn-sm btn-outline-primary" onclick="document.getElementById('mockupUploadInput').click()">
                    <i class="fas fa-upload me-1"></i>Add Mockup
                </button>
                <input type="file" id="mockupUploadInput" accept="image/*" class="d-none" onchange="uploadMockup(this)">
                <div id="mockupUploadMsg" class="small mt-2"></div>
            </div>

            <!-- Design Files & Sample -->
            <div class="detail-section mt-3">
                <h5 class="detail-title"><i class="fas fa-images me-2"></i>Design Files & Sample</h5>

                @php
                    $designImages = $sale->design_images ?? [];
                    $fileShots = collect($designImages)->where('type', 'file_screenshot')->values();
                    $colorShots = collect($designImages)->where('type', 'sample_color')->values();
                @endphp

                <div class="row g-3">
                    <!-- File Screenshot -->
                    <div class="col-md-6">
                        <div class="border rounded p-3 h-100">
                            <div class="fw-semibold mb-2">📄 File Screenshot</div>
                            <div class="small text-muted mb-2">Screenshot ng artwork / print file.</div>
                            <div class="d-flex flex-wrap gap-2 mb-2" id="fileShotsGallery">
                                @forelse($fileShots as $img)
                                    <div style="position:relative;display:inline-block;">
                                        <img src="{{ $img['url'] }}" alt="{{ $img['name'] ?? 'File screenshot' }}" class="design-thumb" style="width:90px;height:70px;object-fit:cover;border-radius:4px;cursor:pointer;border:1px solid #ddd;" onclick="openLightbox('{{ $img['url'] }}')">
                                        <button type="button" class="btn btn-sm btn-danger design-del-btn" style="position:absolute;top:-8px;right:-8px;padding:0 6px;font-size:12px;border-radius:50%;z-index:5;" title="Delete this upload" onclick="event.stopPropagation();confirmDeleteDesignImage('{{ $img['url'] }}','file_screenshot','{{ $img['name'] ?? 'image' }}')">✕</button>
                                    </div>
                                @empty
                                    <div class="text-muted small">Wala pang upload.</div>
                                @endforelse
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="document.getElementById('fileShotInput').click()">
                                <i class="fas fa-upload me-1"></i>Upload File Screenshot
                            </button>
                            @if($canUseProdTags && !$__isDesignDept)
                            <button type="button" class="btn btn-sm btn-outline-success ms-1"
                                    onclick="confirmProductionTag('sample')"
                                    @if(!$tagForSample['allowed']) disabled title="{{ $tagForSample['reason'] }}" @endif>
                                <i class="fas fa-tag me-1"></i>Tag FOR SAMPLE
                            </button>
                            @if(!$tagForSample['allowed'])
                            <div class="small text-muted mt-1" style="font-size:11px;"><i class="fas fa-lock me-1"></i>{{ $tagForSample['reason'] }}</div>
                            @endif
                            @endif
                            <input type="file" id="fileShotInput" accept="image/*" class="d-none" onchange="uploadDesignImage(this, 'file_screenshot')">
                        </div>
                    </div>

                    <!-- Approved Sample Color -->
                    <div class="col-md-6">
                        <div class="border rounded p-3 h-100">
                            <div class="fw-semibold mb-2">{{ $__colorPanelIco }} {{ $__colorPanel }}</div>
                            <div class="small text-muted mb-2">{{ $__colorPanelSub }}</div>
                            <div class="d-flex flex-wrap gap-2 mb-2" id="colorShotsGallery">
                                @forelse($colorShots as $img)
                                    <div style="position:relative;display:inline-block;">
                                        <img src="{{ $img['url'] }}" alt="{{ $img['name'] ?? 'Sample color' }}" class="design-thumb" style="width:90px;height:70px;object-fit:cover;border-radius:4px;cursor:pointer;border:1px solid #ddd;" onclick="openLightbox('{{ $img['url'] }}')">
                                        <button type="button" class="btn btn-sm btn-danger design-del-btn" style="position:absolute;top:-8px;right:-8px;padding:0 6px;font-size:12px;border-radius:50%;z-index:5;" title="Delete this upload" onclick="event.stopPropagation();confirmDeleteDesignImage('{{ $img['url'] }}','sample_color','{{ $img['name'] ?? 'image' }}')">✕</button>
                                    </div>
                                @empty
                                    <div class="text-muted small">Wala pang upload.</div>
                                @endforelse
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="document.getElementById('colorShotInput').click()">
                                <i class="fas fa-upload me-1"></i>{{ $__colorUploadBtn }}
                            </button>
                            @if($canUseProdTags && !$__isDesignDept)
                            <button type="button" class="btn btn-sm btn-outline-success ms-1"
                                    onclick="confirmProductionTag('format')"
                                    @if(!$tagForFormat['allowed']) disabled title="{{ $tagForFormat['reason'] }}" @endif>
                                <i class="fas fa-tag me-1"></i>Tag FOR FORMAT
                            </button>
                            @if(!$tagForFormat['allowed'])
                            <div class="small text-muted mt-1" style="font-size:11px;"><i class="fas fa-lock me-1"></i>{{ $tagForFormat['reason'] }}</div>
                            @endif
                            @endif
                            <input type="file" id="colorShotInput" accept="image/*" class="d-none" onchange="uploadDesignImage(this, 'sample_color')">
                        </div>
                    </div>
                </div>

                <div id="designUploadMsg" class="small mt-2"></div>
            </div>

            <!-- Notes -->
            @if(($sale->reason ?? false))
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-sticky-note me-2"></i>Reason</h5>
                <p>{{ $sale->reason }}</p>
            </div>
            @endif

            <!-- Comment Section -->
            <div class="detail-section mt-3">
                <h5 class="detail-title"><i class="fas fa-comments me-2"></i>Comments</h5>
                
                <div id="commentsContainer">
                    <div class="text-center text-muted py-3" id="commentsLoading">
                        <i class="fas fa-spinner fa-spin"></i> Loading comments...
                    </div>
                </div>
                
                <div class="mt-3">
                    @if($currentUser && $currentUser->isKanbanReadOnlySlip())
                        {{-- Andrew 2026-11-13: CPO/CMO — read-only, walang comment box / Send button. --}}
                        <div class="alert alert-light border mb-0" style="font-size:12px;color:#6c757d;">
                            <i class="fas fa-lock me-1"></i> Read-only access — hindi pwedeng mag-comment.
                        </div>
                    @else
                    <form id="commentForm" method="POST" action="{{ route('sales.prototype.add-comment', $sale->id) }}">
                        @csrf
                        <div class="mb-2">
                            <textarea name="comment" class="form-control" rows="2" placeholder="Add a comment... (visible to everyone)" required maxlength="1000"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-paper-plane"></i> Post Comment
                        </button>
                    </form>
                    @endif
                </div>
            </div>

            <!-- Production Feedback -->
            <div class="detail-section mt-3">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="detail-title mb-0" style="border-bottom:none;padding-bottom:0;">
                        <i class="fas fa-clipboard-check me-2" style="color:#d97706;"></i>Production Feedback
                    </h5>
                    @if($canGiveFeedback ?? $isManager)
                    <button class="btn btn-sm" style="background:#d97706;color:#fff;" onclick="openFeedbackModal()">
                        <i class="fas fa-plus"></i> Give Feedback
                    </button>
                    @endif
                </div>

                @if(($productionFeedbacks ?? collect())->isEmpty())
                <div class="text-muted py-2" style="font-size:13px;">
                    <i class="fas fa-info-circle"></i> No production feedback yet.
                </div>
                @else
                <div class="mt-2" style="max-height:320px;overflow-y:auto;">
                    @foreach($productionFeedbacks as $fb)
                    <div class="border rounded p-2 mb-2" style="border-color:#e5e7eb !important;font-size:13px;">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge" style="background:{{ $fb->status === 'resolved' ? '#059669' : ($fb->status === 'acknowledged' ? '#2563eb' : '#d97706') }};color:#fff;">
                                    {{ ucfirst($fb->status) }}
                                </span>
                                <span class="badge bg-secondary">{{ \App\Models\ProductionFeedback::CATEGORIES[$fb->category] ?? $fb->category }}</span>
                                <strong class="ms-1">{{ $fb->fromUser->display_label ?? 'Manager' }}</strong>
                                <span class="text-muted">→ @if($fb->toUser){{ $fb->toUser->display_label }}@else<span class="badge badge-danger" title="This user was deleted by a manager/admin."><i class="fas fa-user-slash me-1"></i>Deleted user</span>@endif</span>
                                @if($fb->involvedUser)
                                <span class="text-muted" style="color:#d97706;">+ {{ $fb->involvedUser->display_label }}</span>
                                @endif
                            </div>
                            <small class="text-muted">{{ $fb->created_at->diffForHumans() }}</small>
                        </div>
                        <div class="mt-1">{{ $fb->message }}</div>
                        @if($fb->acknowledgement)
                        <div class="mt-1 p-2 rounded" style="background:#f0fdf4;border:1px solid #bbf7d0;font-size:12px;color:#166534;">
                            <i class="fas fa-comment-dots me-1"></i><strong>Acknowledgement:</strong> {{ $fb->acknowledgement }}
                        </div>
                        @endif
                        @if($fb->status === 'open' && !$canGiveFeedback && ($fb->to_user_id === auth()->id() || $fb->involved_user_id === auth()->id()))
                        <div class="mt-1">
                            <button class="btn btn-sm btn-outline-primary" onclick="updateFeedbackStatus({{ $fb->id }}, 'acknowledged')">Acknowledge</button>
                        </div>
                        @endif
                        @if($fb->status === 'acknowledged' && $canGiveFeedback)
                        <div class="mt-1">
                            <button class="btn btn-sm btn-outline-success" onclick="updateFeedbackStatus({{ $fb->id }}, 'resolved')">Mark Resolved</button>
                        </div>
                        @endif
                        @if(($fb->resolved_at ?? null))
                        <small class="text-muted">Resolved {{ $fb->resolved_at->diffForHumans() }}</small>
                        @endif
                    </div>
                    @endforeach
                </div>
                @endif
            </div>

            

            <!-- Damage Reports -->
            <div class="detail-section mt-3">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="detail-title mb-0" style="border-bottom:none;padding-bottom:0;">
                        <i class="fas fa-exclamation-triangle me-2" style="color:#dc3545;"></i>Damage Reports
                    </h5>
                    <a href="{{ route('damage.create', ['sale_id' => $sale->id]) }}" class="btn btn-sm" style="background:#dc3545;color:#fff;">
                        <i class="fas fa-plus"></i> Report Damage
                    </a>
                </div>

                @if(($damageReports ?? collect())->isEmpty())
                <div class="text-muted py-2" style="font-size:13px;">
                    <i class="fas fa-info-circle"></i> No damage reports for this sale.
                </div>
                @else
                <div class="mt-2" style="max-height:320px;overflow-y:auto;">
                    @foreach($damageReports as $dr)
                    <div class="border rounded p-2 mb-2" style="border-color:#e5e7eb !important;font-size:13px;">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <a href="{{ route('damage.show', $dr->id) }}" class="fw-bold text-decoration-none" style="color:#dc3545;">{{ $dr->report_no }}</a>
                                <span class="badge bg-{{ $dr->status === 'dismissed' ? 'secondary' : ($dr->status === 'contested' ? 'danger' : ($dr->status === 'resolved' ? 'success' : ($dr->status === 'acknowledged' ? 'primary' : ($dr->status === 'issued' ? 'warning' : 'info')))) }}">
                                    {{ \App\Models\DamageReport::STATUSES[$dr->status] ?? $dr->status }}
                                </span>
                                <span class="badge bg-secondary">{{ $dr->shop->name ?? '' }}</span>
                            </div>
                            <small class="text-muted">{{ $dr->created_at->diffForHumans() }}</small>
                        </div>
                        <div class="mt-1">{{ \Illuminate\Support\Str::limit($dr->description, 120) }}</div>
                        @if($dr->damage_amount !== null)
                        <div class="mt-1 small">
                            <span class="text-danger fw-bold">₱{{ number_format($dr->damage_amount, 2) }}</span>
                            <span class="badge bg-danger ms-1">{{ $dr->points }} pt</span>
                        </div>
                        @endif
                        @if($dr->accountableUsers->count() > 0)
                        <div class="mt-1 small text-muted">
                            <i class="fas fa-users me-1"></i>
                            @foreach($dr->accountableUsers as $au)
                                <span class="badge bg-{{ $au->acknowledge_status === 'acknowledged' ? 'success' : ($au->acknowledge_status === 'contested' ? 'danger' : 'warning') }} me-1">{{ $au->user->name }}</span>
                            @endforeach
                        </div>
                        @endif
                    </div>
                    @endforeach
                </div>
                @endif
            </div>

            <!-- Freebie Slips -->
            <div class="detail-section mt-3">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="detail-title mb-0" style="border-bottom:none;padding-bottom:0;">
                        <i class="fas fa-gift me-2" style="color:#7c3aed;"></i>Freebie Slips
                    </h5>
                    <button class="btn btn-sm" style="background:#7c3aed;color:#fff;display:none;" id="btnAddFreebie" onclick="openFreebieModal()">
                        <i class="fas fa-plus"></i> Add Freebie Request
                    </button>
                </div>
                <div id="freebiesContainer" class="mt-2">
                    <div class="text-muted py-2" style="font-size:13px;">
                        <i class="fas fa-spinner fa-spin"></i> Loading freebies...
                    </div>
                </div>
            </div>

            <!-- SUBCON (Class Production Manager / CEO / COO only) — Andrew 2026-10-08 -->
            @if($canSubcon)
            <div class="detail-section mt-3" id="subconSection">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="detail-title mb-0" style="border-bottom:none;padding-bottom:0;">
                        <i class="fas fa-truck-loading me-2"></i>Subcon
                    </h5>
                    @if($subconLocked)
                        <span class="badge" style="background:#f59e0b;color:#3b2f00;font-size:12px;">🟡 SUBCON — production status LOCKED</span>
                    @endif
                </div>
                @if($subconLocked)
                    <div class="alert mt-2 mb-2" style="background:#fff8e1;border-left:5px solid #f59e0b;">
                        <div style="font-size:13px;">
                            Naka-tag ang order na ito bilang <strong>SUBCON</strong>. Hindi mababago ang production status hangga't hindi inundo.
                            @if($subconByName)
                                <br><small class="text-muted">Ni-tag ni <strong>{{ $subconByName }}</strong>{{ $subconLog ? ' · ' . $subconLog->created_at : '' }}</small>
                            @endif
                        </div>
                    </div>
                    <button type="button" class="btn btn-outline-warning" onclick="openSubconUndoModal()">
                        <i class="fas fa-undo"></i> Undo Subcon
                    </button>
                @else
                    <p class="text-muted mb-2" style="font-size:13px;">I-tag ang order bilang subcontracted. <strong>Hindi na ito reversible</strong> sa normal na paraan — LOCKED ang production status pagkatapos (i-undo para makagalaw ulit ang production history).</p>
                    <button type="button" class="btn btn-warning" onclick="openSubconConfirmModal()">
                        <i class="fas fa-truck-loading"></i> Subcon
                    </button>
                @endif
            </div>

            <!-- Subcon confirm modals -->
            <div class="modal fade" id="subconConfirmModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header" style="background:#f59e0b;">
                            <h5 class="modal-title" style="color:#3b2f00;">⚠️ I-tag bilang SUBCON?</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>I-tatag ang order <strong>#{{ $sale->sales_number }}</strong> bilang <strong>SUBCON</strong>.</p>
                            <ul style="font-size:13px;">
                                <li>Magiging <strong>LOCKED</strong> ang production status — hindi na mababago hangga't hindi inundo.</li>
                                <li>Dilaw ang magiging card nito sa <strong>Manager Order List</strong>.</li>
                                <li><strong>Hindi na ito reversible</strong> sa normal na paraan. Kailangan ng <strong>Undo Subcon</strong> para makagalaw ulit ang production history.</li>
                            </ul>
                            <p class="mb-0"><strong>Sigurado ka na ba?</strong></p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-warning" id="subconConfirmBtn" onclick="submitSubcon('subcon')"><i class="fas fa-check"></i> Oo, i-SUBCON</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal fade" id="subconUndoModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header" style="background:#64748b;">
                            <h5 class="modal-title text-white">↩️ I-undo ang SUBCON?</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>Ibabalik ang production status sa dating stage (bago na-tag na SUBCON) para makagalaw ulit ang production history.</p>
                            <p class="mb-0"><strong>Sigurado ka na ba?</strong></p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary" id="subconUndoBtn" onclick="submitSubcon('undo-subcon')"><i class="fas fa-undo"></i> Oo, i-undo</button>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <!-- REPLACEMENT (Andrew 2026-10-26) -->
            @if($canRequestReplacement)
            <div class="detail-section mt-3" id="replacementSection">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="detail-title mb-0" style="border-bottom:none;padding-bottom:0;">
                        <i class="fas fa-recycle me-2" style="color:#0ea5e9;"></i>Replacement
                    </h5>
                    @if($replacementStatus === 'approved')
                        <span class="badge" style="background:#0ea5e9;color:#fff;font-size:12px;">♻️ REPLACEMENT — APPROVED</span>
                    @elseif($replacementStatus === 'pending')
                        <span class="badge" style="background:#f59e0b;color:#3b2f00;font-size:12px;">🟡 PENDING APPROVAL</span>
                    @elseif($replacementStatus === 'rejected')
                        <span class="badge" style="background:#dc3545;color:#fff;font-size:12px;">❌ REJECTED</span>
                    @endif
                </div>

                @if($replacementStatus === 'approved')
                    <div class="alert mt-2 mb-0" style="background:#e0f2fe;border-left:5px solid #0ea5e9;">
                        <div style="font-size:13px;">
                            Naka-approve na ang replacement. <strong>ZERO</strong> na ang amounts ng order na ito sa lahat ng dashboards at reports, pero tuloy pa rin ito sa production.
                            <div class="mt-2">
                                Sales number:
                                @if($replacementSaleLink)
                                    <a href="{{ route('sales.prototype.show', $replacementSaleLink->id) }}" target="_blank"><strong>{{ $replacementSaleLink->sales_number }}</strong></a>
                                @else
                                    <strong>{{ $sale->replacement_sales_number }}</strong>
                                @endif
                                &nbsp;·&nbsp; Damage report:
                                @if($replacementDamageLink)
                                    <a href="{{ route('damage.show', $replacementDamageLink->id) }}" target="_blank"><strong>{{ $replacementDamageLink->report_no }}</strong></a>
                                @else
                                    <strong>{{ $sale->replacement_damage_report_no }}</strong>
                                @endif
                            </div>
                            <small class="text-muted">
                                Na-approve ni <strong>{{ $replacementApprovedBy ?: 'CEO' }}</strong>{{ $sale->replacement_approved_at ? ' · ' . \Carbon\Carbon::parse($sale->replacement_approved_at)->format('M d, Y h:i A') : '' }}
                            </small>
                        </div>
                    </div>
                @elseif($replacementStatus === 'pending')
                    <div class="alert mt-2 mb-0" style="background:#fff8e1;border-left:5px solid #f59e0b;">
                        <div style="font-size:13px;">
                            Naka-link ang order na ito sa:
                            <div class="mt-1">
                                Sales number:
                                @if($replacementSaleLink)
                                    <a href="{{ route('sales.prototype.show', $replacementSaleLink->id) }}" target="_blank"><strong>{{ $replacementSaleLink->sales_number }}</strong></a>
                                @else
                                    <strong>{{ $sale->replacement_sales_number }}</strong>
                                @endif
                                &nbsp;·&nbsp; Damage report:
                                @if($replacementDamageLink)
                                    <a href="{{ route('damage.show', $replacementDamageLink->id) }}" target="_blank"><strong>{{ $replacementDamageLink->report_no }}</strong></a>
                                @else
                                    <strong>{{ $sale->replacement_damage_report_no }}</strong>
                                @endif
                            </div>
                            <div class="mt-1">Hinihintay ang approval ni CEO.</div>
                            <small class="text-muted">
                                Ni-request ni <strong>{{ optional(\App\Models\User::find($sale->replacement_requested_by))->name ?: '—' }}</strong>{{ $sale->replacement_requested_at ? ' · ' . \Carbon\Carbon::parse($sale->replacement_requested_at)->format('M d, Y h:i A') : '' }}
                            </small>
                        </div>
                        @if($currentUser && $currentUser->isAdmin())
                        <div class="mt-2 d-flex gap-2 flex-wrap">
                            <button type="button" class="btn btn-sm btn-success" id="replApproveBtn" onclick="approveReplacement()"><i class="fas fa-check"></i> Oo, approve replacement</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="replRejectBtn" onclick="rejectReplacement()"><i class="fas fa-times"></i> Reject</button>
                        </div>
                        @endif
                    </div>
                @else
                    @if($replacementStatus === 'rejected' && $sale->replacement_reject_reason)
                        <div class="alert mt-2 mb-2" style="background:#fdecea;border-left:5px solid #dc3545;font-size:13px;">
                            <strong>Na-reject:</strong> {{ $sale->replacement_reject_reason }}
                        </div>
                    @endif
                    <p class="text-muted mb-2" style="font-size:13px;">
                        I-link ang order na ito sa existing <strong>SALES NUMBER</strong> at <strong>DAMAGE REFERENCE NUMBER</strong>. Kailangan valid pareho para ma-activate ang Approval button.
                    </p>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:12px;font-weight:700;">SALES NUMBER</label>
                            <input type="text" class="form-control form-control-sm" id="replSalesNumber" placeholder="SALE-20261020-XXXXXXXXXXXX" autocomplete="off" oninput="replDebouncedLookup('sale')" onchange="replLookup('sale')">
                            <div id="replSaleFeedback" class="mt-1" style="font-size:12px;"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:12px;font-weight:700;">DAMAGE REFERENCE NUMBER</label>
                            <input type="text" class="form-control form-control-sm" id="replDamageRef" placeholder="DMG-20261026-XXXXXX" autocomplete="off" oninput="replDebouncedLookup('damage')" onchange="replLookup('damage')">
                            <div id="replDamageFeedback" class="mt-1" style="font-size:12px;"></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-info mt-2" id="replSubmitBtn" disabled onclick="submitReplacementRequest()">
                        <i class="fas fa-paper-plane"></i> Submit for Approval
                    </button>
                    <div class="text-muted mt-1" style="font-size:11px;">Disabled hangga't hindi naka-link ang dalawa.</div>
                @endif
            </div>
            @endif

            <!-- Audit History (hidden for GA) -->
            @if(!$isGa)
            <div class="detail-section mt-3">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="detail-title mb-0" style="border-bottom: none; padding-bottom: 0;">
                        <i class="fas fa-history me-2"></i>Audit History
                    </h5>
                    <button class="btn btn-outline-info btn-sm" onclick="toggleAuditLog()">
                        <i class="fas fa-chevron-down"></i> View History
                    </button>
                </div>
                <div id="auditLogContainer" style="display: none;">
                    <p class="text-muted text-center py-3">Loading...</p>
                </div>
            </div>
            @endif
        </div>

        <div class="col-lg-4">
            <!-- Status & Progress -->
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-tasks me-2"></i>Status</h5>
                <div class="mb-3">
                    <div class="info-label">Kanban Status</div>
                    <div class="mt-1">
                        @php $statusLabel = [
                            'new' => 'New',
                            'sample_approval' => 'Sample/Approval',
                            'design' => 'Design',
                            'production' => 'Production',
                            'quality_check' => 'Quality Check',
                            'ready_for_delivery' => 'Ready for Delivery',
                            'delivered' => 'Delivered',
                            'completed' => 'Completed',
                            'cancelled' => 'Cancelled',
                        ][$sale->kanban_status ?? 'new'] ?? ucfirst($sale->kanban_status ?? 'New'); @endphp
                        <span class="badge bg-{{ $sale->kanban_status === 'delivered' || $sale->kanban_status === 'completed' ? 'success' : ($sale->kanban_status === 'cancelled' ? 'danger' : 'primary') }} fs-6">
                            {{ $statusLabel }}
                        </span>
                        @if($sale->production_stage)
                            <span class="badge bg-secondary fs-6">{{ $sale->production_stage }}</span>
                        @endif
                    </div>
                </div>
                <div class="mb-3">
                    <div class="progress" style="height: 8px;">
                        <div class="progress-bar" role="progressbar" style="width: {{ $progressPercent }}%;"></div>
                    </div>
                    <small class="text-muted">{{ $progressPercent }}% complete</small>
                </div>

                {{-- Production Check counts: ilan na ang na-check na GA / QA1 / QA2 checkbox sa slip.
                     Read-only, additive (galing sa ProductionCheckCountService). --}}
                @php $pcc = $prodCheckCounts ?? null; @endphp
                @if($pcc && (($pcc['ga']['total'] ?? 0) > 0 || ($pcc['qa1']['total'] ?? 0) > 0 || ($pcc['qa2']['total'] ?? 0) > 0))
                <div class="mb-3">
                    <div class="info-label"><i class="fas fa-check-square me-1"></i>Production Check (GA / QA1 / QA2)</div>
                    <div class="d-flex flex-wrap gap-2 mt-1">
                        <span class="badge bg-secondary" title="Rows na-check / kabuuan · Piraso tapos / kabuuan">GA {{ $pcc['ga']['done'] }}/{{ $pcc['ga']['total'] }} · {{ $pcc['ga']['pcs_done'] }}/{{ $pcc['ga']['pcs_total'] }} pcs</span>
                        <span class="badge bg-info text-dark" title="Rows na-check / kabuuan · Piraso tapos / kabuuan">QA1 {{ $pcc['qa1']['done'] }}/{{ $pcc['qa1']['total'] }} · {{ $pcc['qa1']['pcs_done'] }}/{{ $pcc['qa1']['pcs_total'] }} pcs</span>
                        <span class="badge bg-success" title="Rows na-check / kabuuan · Piraso tapos / kabuuan">QA2 {{ $pcc['qa2']['done'] }}/{{ $pcc['qa2']['total'] }} · {{ $pcc['qa2']['pcs_done'] }}/{{ $pcc['qa2']['pcs_total'] }} pcs</span>
                    </div>
                </div>
                @endif
                <div>
                    <div class="info-label">Created</div>
                    <div>{{ \Carbon\Carbon::parse($sale->created_at)->format('M d, Y g:i A') }}</div>
                </div>
                @if(($sale->date_needed ?? false))
                <div class="mt-2">
                    <div class="info-label">Date Needed</div>
                    <div>{{ \Carbon\Carbon::parse($sale->date_needed)->format('M d, Y') }}</div>
                </div>
                @endif

                {{-- Tagging Timeline: time tagged + gaano katagal per stage.
                     Manager / CEO / COO lang ang nakakakita (gated sa controller). Read-only. --}}
                @if(!empty($canSeeTagging))
                <div class="mt-3 pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="info-label mb-0">
                            <i class="fas fa-tags me-1"></i>Tagging Timeline
                            <span class="badge bg-dark ms-1">{{ count($stageTimeline) }}</span>
                        </div>
                        @if(count($stageTimeline) > 0)
                        <a class="small" data-bs-toggle="collapse" href="#stageTimelineBody" role="button" aria-expanded="true" aria-controls="stageTimelineBody">
                            <i class="fas fa-chevron-up"></i> hide/show
                        </a>
                        @endif
                    </div>
                    <div id="stageTimelineBody" class="collapse show mt-2">
                        @if(count($stageTimeline) > 0)
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0" style="font-size:.82rem;">
                                <thead>
                                    <tr>
                                        <th>Stage</th>
                                        <th>Time Tagged</th>
                                        <th>Tagal</th>
                                        <th>Nag-tag</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($stageTimeline as $tl)
                                    <tr @if(!empty($tl['is_prio'])) style="background:#fff8e1;" @endif>
                                        <td>
                                            @if(!empty($tl['is_prio']))
                                                <span class="badge bg-warning text-dark">{{ $tl['label'] }}</span>
                                            @else
                                                <span class="badge bg-secondary">{{ $tl['label'] }}</span>
                                            @endif
                                        </td>
                                        <td>{{ $tl['tagged_at'] }}</td>
                                        <td>
                                            @if(!empty($tl['is_prio']))
                                                <span class="text-muted">—</span>
                                            @elseif($tl['current'])
                                                <span class="text-warning fw-semibold">{{ $tl['duration'] }}</span>
                                                <small class="text-muted">(ongoing)</small>
                                            @else
                                                {{ $tl['duration'] }}
                                            @endif
                                        </td>
                                        <td class="text-truncate" style="max-width:120px;" title="{{ $tl['tagged_by'] }}">{{ $tl['tagged_by'] }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @else
                        <div class="small text-muted">Wala pang naka-log na stage tag para sa sale na ito.</div>
                        @endif
                    </div>
                </div>
                @endif

            </div>

            <!-- Pending Changes -->
            {{-- (2026-12-11, Andrew) Kaka-approve lang (48h) — para kitang-kita ng
                 approver na may na-process na, hindi lang nawala ang request. --}}
            @if(isset($recentApprovedChanges) && $recentApprovedChanges->count() > 0)
            <div class="detail-section border-start border-4 border-success">
                <h5 class="detail-title">
                    <i class="fas fa-check-circle text-success me-2"></i>Approved (recent)
                </h5>
                @foreach($recentApprovedChanges as $ac)
                <div class="mb-2 p-3 rounded" style="background:#f0fdf4;border:1px solid #bbf7d0;">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <div>
                            <span class="badge" style="background:#16a34a;color:#fff;">APPROVED</span>
                            <small class="text-muted ms-2">{{ \Carbon\Carbon::parse($ac->approved_at)->diffForHumans() }}</small>
                            <span class="badge ms-1" style="background:#e0f2fe;color:#0369a1;">{{ strtoupper($ac->type ?: 'addition') }}</span>
                        </div>
                        <small class="text-muted">by {{ \App\Models\User::find($ac->approved_by)?->display_label ?? '—' }}</small>
                    </div>
                    <p class="mb-0 mt-1" style="font-size:.85rem;">{{ $ac->change_summary }}</p>
                    <div class="mt-1" style="font-size:.78rem;color:#475569;">
                        ₱{{ number_format((float) $ac->total_before, 2) }} → <strong>₱{{ number_format((float) $ac->total_after, 2) }}</strong>
                    </div>
                </div>
                @endforeach
            </div>
            @endif

            @if(isset($pendingChanges) && $pendingChanges->count() > 0)
            <div class="detail-section border-start border-4 border-warning">
                <h5 class="detail-title">
                    <i class="fas fa-clock text-warning me-2"></i>Pending Changes
                </h5>
                @foreach($pendingChanges as $change)
                <div class="mb-3 p-3 bg-light rounded">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <span class="badge bg-warning text-dark">Awaiting Approval</span>
                            <small class="text-muted ms-2">{{ \Carbon\Carbon::parse($change->created_at)->diffForHumans() }}</small>
                        </div>
                        <small class="text-muted">by {{ \App\Models\User::find($change->submitted_by)?->display_label ?? 'Unknown' }}</small>
                    </div>
                    
                    <p class="mb-2">{{ $change->change_summary }}</p>
                    
                    <div class="row text-center g-2 mb-2">
                        <div class="col-4">
                            <small class="text-muted d-block">Current Total</small>
                            <strong>₱{{ number_format($change->total_before, 2) }}</strong>
                        </div>
                        <div class="col-4">
                            <small class="text-muted d-block">New Total</small>
                            <strong>₱{{ number_format($change->total_after, 2) }}</strong>
                        </div>
                        <div class="col-4">
                            <small class="text-muted d-block">Difference</small>
                            <strong class="{{ $change->total_after >= $change->total_before ? 'text-success' : 'text-danger' }}">
                                {{ $change->total_after >= $change->total_before ? '+' : '-' }}₱{{ number_format(abs($change->total_after - $change->total_before), 2) }}
                            </strong>
                        </div>
                    </div>
                    
                    @if($isManager || !empty($canApproveChanges))
                    <div class="d-flex gap-2">
                        <button class="btn btn-success btn-sm" onclick="approveChange({{ $change->id }})">
                            <i class="fas fa-check"></i> Approve
                        </button>
                        <button class="btn btn-danger btn-sm" onclick="showRejectModal({{ $change->id }})">
                            <i class="fas fa-times"></i> Reject
                        </button>
                    </div>
                    @endif

                    @php
                        $servicesAfter = is_string($change->services_after) ? json_decode($change->services_after, true) : $change->services_after;
                        $servicesBefore = is_string($change->services_before) ? json_decode($change->services_before, true) : $change->services_before;
                        $servicesAfter = is_array($servicesAfter) ? $servicesAfter : [];
                        $servicesBefore = is_array($servicesBefore) ? $servicesBefore : [];
                    @endphp
                    @if(count($servicesAfter) > 0)
                    <div class="mt-2">
                        <button class="btn btn-sm btn-outline-info" type="button" onclick="togglePendingDetails({{ $change->id }})">
                            <i class="fas fa-eye"></i> <span id="pendingDetailsLabel-{{ $change->id }}">View Details</span>
                        </button>
                    </div>
                    <div id="pendingDetails-{{ $change->id }}" style="display:none;" class="mt-2 p-2 border rounded bg-white small">
                        @php
                            // Find added items (in services_after but not in services_before by ID)
                            $beforeIds = [];
                            foreach ($servicesBefore as $sb) { $beforeIds[] = $sb['id'] ?? $sb['itemId'] ?? null; }
                            $afterItems = [];
                            foreach ($servicesAfter as $sa) {
                                $saId = $sa['id'] ?? $sa['itemId'] ?? null;
                                if ($saId && in_array($saId, $beforeIds)) continue;
                                $afterItems[] = $sa;
                            }
                            // If no clear diff, show all
                            if (count($afterItems) === 0) $afterItems = $servicesAfter;
                        @endphp
                        @foreach($afterItems as $item)
                            @php $sf = $item['sublimationForm'] ?? $item; @endphp
                            <div class="mb-2 p-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                                <div class="fw-bold">{{ $item['name'] ?? $sf['projectName'] ?? 'Product' }}</div>
                                <div class="row g-1 mt-1">
                                    <div class="col-6"><span class="text-muted">Fabric:</span> {{ $sf['fabric']['name'] ?? (is_string($sf['fabric'] ?? null) ? $sf['fabric'] : 'N/A') }}</div>
                                    <div class="col-6"><span class="text-muted">Garment:</span> {{ $sf['garment']['name'] ?? $sf['garmentType'] ?? 'N/A' }}</div>
                                    <div class="col-6"><span class="text-muted">Designer:</span> {{ $sf['designer'] ?? 'N/A' }}</div>
                                    <div class="col-6"><span class="text-muted">Qty:</span> {{ $item['quantity'] ?? $sf['totalQty'] ?? '0' }}</div>
                                    @if(!empty($sf['sizes']) && is_array($sf['sizes']) && count($sf['sizes']) > 0)
                                    <div class="col-12">
                                        <span class="text-muted">Sizes:</span>
                                        @foreach($sf['sizes'] as $sz)
                                            {{ $sz['size'] ?? $sz['name'] ?? '?' }}{{ isset($sz['qty']) ? ' x'.$sz['qty'] : '' }}{{ !$loop->last ? ',' : '' }}
                                        @endforeach
                                    </div>
                                    @endif
                                    @if(!empty($sf['roster']))
                                    <div class="col-12">
                                        <span class="text-muted">Roster:</span>
                                        @foreach($sf['roster'] as $ro)
                                            {{ $ro['name'] ?? '' }}{{ !$loop->last ? ',' : '' }}
                                        @endforeach
                                    </div>
                                    @endif
                                    @if(!empty($sf['parts']) && is_array($sf['parts']) && count($sf['parts']) > 0)
                                    <div class="col-12">
                                        <span class="text-muted">Parts:</span>
                                        @foreach($sf['parts'] as $pt)
                                            {{ is_array($pt) ? ($pt['name'] ?? $pt['label'] ?? $pt['value']) : $pt }}{{ !$loop->last ? ',' : '' }}
                                        @endforeach
                                    </div>
                                    @endif
                                    @if(!empty($sf['mockupUrl']) || !empty($sf['mockup']))
                                    <div class="col-12 mt-1">
                                        <img src="{{ $sf['mockupUrl'] ?? $sf['mockup'] }}" style="max-height:120px;max-width:100%;object-fit:contain;border:1px solid #ddd;border-radius:4px;" alt="Mockup">
                                    </div>
                                    @endif
                                </div>
                                <div class="mt-1 text-end fw-bold">₱{{ number_format($item['totalPrice'] ?? $item['price'] ?? 0, 2) }}</div>
                            </div>
                        @endforeach
                    </div>
                    @endif
                </div>
                @endforeach
            </div>
            @endif

            <!-- Payment Info (hidden for GA) -->
            @if(!$isGa)
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-credit-card me-2"></i>Payment</h5>
                @php
                    // (2026-11-26, Andrew) Bilang ng piraso sa Payment box para makita agad
                    // ng cashier/accountant ang QTY bago mag-bayad. READ-ONLY — hindi ito
                    // humahalo sa total, sa balance, o sa kahit anong bayad.
                    // Priority: roster qty → sizes qty → item quantity.
                    $__payQty = 0;
                    foreach (($services ?? []) as $__it) {
                        $__sf  = $__it['sublimationForm'] ?? [];
                        $__row = 0;
                        if (!empty($__sf['roster']) && is_array($__sf['roster'])) {
                            foreach ($__sf['roster'] as $__r) {
                                $__row += (int) ($__r['qty'] ?? $__r['number'] ?? 1);
                            }
                        }
                        if ($__row === 0 && !empty($__sf['sizes']) && is_array($__sf['sizes'])) {
                            foreach ($__sf['sizes'] as $__sz) {
                                $__row += (int) ($__sz['quantity'] ?? $__sz['qty'] ?? 0);
                            }
                        }
                        if ($__row === 0) {
                            $__row = (int) ($__it['quantity'] ?? $__sf['totalQty'] ?? 0);
                        }
                        $__payQty += $__row;
                    }
                @endphp
                @if($__payQty > 0)
                <div class="mb-2">
                    <div class="info-label">Quantity</div>
                    <div class="info-value fw-semibold">{{ number_format($__payQty) }} {{ $__payQty === 1 ? 'pc' : 'pcs' }}</div>
                </div>
                @endif
                <div class="mb-2">
                    <div class="info-label">Total Amount</div>
                    <div class="info-value fw-bold fs-5">₱{{ number_format($sale->total_amount ?? 0, 2) }}</div>
                </div>
                @if(isset($pendingChanges) && $pendingChanges->count() > 0)
                    @php
                        $projectedTotal = $sale->total_amount;
                        foreach ($pendingChanges as $change) {
                            $diff = $change->total_after - $change->total_before;
                            $projectedTotal += $diff;
                        }
                    @endphp
                    @if($projectedTotal > $sale->total_amount)
                    <div class="mb-2 p-2 bg-warning bg-opacity-10 rounded border border-warning">
                        <div class="info-label small text-warning"><i class="fas fa-clock me-1"></i>Projected Total (after pending)</div>
                        <div class="fw-bold" style="color:#856404;">₱{{ number_format($projectedTotal, 2) }}</div>
                    </div>
                    @endif
                @endif
                @if($totalPaid > 0)
                <div class="mb-2">
                    <div class="info-label">Total Paid</div>
                    <div class="info-value text-success">₱{{ number_format($totalPaid, 2) }}</div>
                </div>
                @endif
                @if(($totalRefunded ?? 0) > 0)
                <div class="mb-2">
                    <div class="info-label">Refunded</div>
                    <div class="info-value text-danger">− ₱{{ number_format($totalRefunded, 2) }}</div>
                </div>
                <div class="mb-2">
                    <div class="info-label">Net Paid</div>
                    <div class="info-value text-success">₱{{ number_format($netPaid, 2) }}</div>
                </div>
                @endif
                @php $bal = $balanceDueWithLayout ?? $balanceDue; @endphp
                @if(($layoutTotal ?? 0) > 0)
                <div class="mb-2">
                    <div class="info-label">＋ Layout Fee (naka-link)</div>
                    <div class="info-value" style="color:#b45309;">₱{{ number_format($layoutTotal, 2) }}</div>
                </div>
                @if(($layoutPaidTotal ?? 0) > 0)
                <div class="mb-2">
                    <div class="info-label">− Layout Paid (verified)</div>
                    <div class="info-value text-success">− ₱{{ number_format($layoutPaidTotal, 2) }}</div>
                </div>
                @endif
                <div class="small text-muted mb-2"><i class="fas fa-info-circle me-1"></i>Kasama na ang layout fee sa Balance Due (idagdag kung hindi pa bayad, bawas kung verified na).</div>
                @endif
                @if($bal > 0)
                <div class="mb-2">
                    <div class="info-label">Balance Due</div>
                    <div class="info-value text-danger fw-bold">₱{{ number_format($bal, 2) }}</div>
                </div>
                @endif

                @if($isApprovedReplacement ?? false)
                <div class="mt-3 mb-3 d-grid gap-2">
                    <button type="button" class="btn btn-secondary w-100" disabled style="cursor:not-allowed;opacity:.65;">
                        <i class="fas fa-lock me-2"></i>Pay Balance (disabled — replacement approved)
                    </button>
                </div>
                @elseif($bal > 0)
                <div class="mt-3 mb-3 d-grid gap-2">
                    <button type="button" class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#payBalanceModal">
                        <i class="fas fa-credit-card me-2"></i>Pay Balance
                    </button>
                    @php $canRequestReview = auth()->user() && (auth()->user()->isSalesAgent() || auth()->user()->isSalesRepresentative() || auth()->user()->isAdmin()); @endphp
                    @if($canRequestReview && !isset($activeReviewRequest))
                        @if($hasPendingVerification ?? false)
                            <button type="button" class="btn btn-outline-warning w-100" disabled
                                    title="May pending payment verification pa — hintayin munang ma-verify bago mag-request ng payment review."
                                    style="cursor:not-allowed;opacity:.6;">
                                <i class="fas fa-file-invoice-dollar me-2"></i>For Review Payment
                                <span class="badge bg-warning text-dark ms-1"><i class="fas fa-hourglass-half me-1"></i>May pending verification</span>
                            </button>
                        @else
                            <button type="button" class="btn btn-outline-warning w-100" data-bs-toggle="modal" data-bs-target="#paymentReviewModal">
                                <i class="fas fa-file-invoice-dollar me-2"></i>For Review Payment
                            </button>
                        @endif
                    @endif
                </div>
                @endif

                <hr>
                @if(($sale->overpayment ?? 0) > 0)
                <div class="mb-2 p-2 bg-info bg-opacity-10 rounded border border-info">
                    <div class="info-label small text-info"><i class="fas fa-exclamation-triangle me-1"></i>Overpayment</div>
                    <div class="fw-bold" style="color:#0c5460;">₱{{ number_format($sale->overpayment, 2) }}</div>
                    @if($isManager)
                        <button type="button" class="btn btn-sm btn-outline-info mt-1" onclick="openRefundModal({{ $sale->id }}, {{ $sale->overpayment }})">
                            <i class="fas fa-undo-alt me-1"></i>Request Refund
                        </button>
                    @endif
                </div>
                @endif

                @if(isset($activeRefund))
                <div class="mb-2 p-2 {{ $activeRefund->refund_status === 'approved' ? 'bg-success bg-opacity-10 border-success' : ($activeRefund->refund_status === 'completed' ? 'bg-primary bg-opacity-10 border-primary' : 'bg-warning bg-opacity-10 border-warning') }} rounded border">
                    <div class="info-label small"><i class="fas fa-undo-alt me-1"></i>Refund Status</div>
                    <div>
                        @if($activeRefund->refund_status === 'pending')
                            <span class="badge bg-warning text-dark fs-6">⏳ Pending</span>
                        @elseif($activeRefund->refund_status === 'approved')
                            <span class="badge bg-success fs-6">✅ Approved</span>
                        @elseif($activeRefund->refund_status === 'completed')
                            <span class="badge bg-primary fs-6">✅ Completed</span>
                        @endif
                        <div class="mt-1">
                            <span class="fw-bold">₱{{ number_format($activeRefund->refund_amount, 2) }}</span>
                            <small class="text-muted">via {{ ucfirst($activeRefund->refund_method ?? 'N/A') }}</small>
                        </div>
                        @if($activeRefund->refund_reference)
                            <div class="mt-1 small text-muted">
                                <i class="fas fa-hashtag me-1"></i>Ref. #: {{ $activeRefund->refund_reference }}
                            </div>
                        @endif
                        @if($activeRefund->refund_proof_path)
                            <div class="mt-1">
                                <a href="{{ asset('storage/' . $activeRefund->refund_proof_path) }}" target="_blank" class="small">
                                    <i class="fas fa-image me-1"></i>View Proof Screenshot
                                </a>
                            </div>
                        @endif
                        @if($isManager && $activeRefund->refund_status === 'approved')
                            <button type="button" class="btn btn-sm btn-success mt-1" onclick="openCompleteRefundShow({{ $activeRefund->id }}, {{ $activeRefund->refund_amount }})">
                                <i class="fas fa-check-circle me-1"></i>Mark Completed
                            </button>
                        @endif
                    </div>
                </div>
                @endif
            </div>
            @endif

            <!-- P.O. (Purchase Order) info — no downpayment, PO reference + form photo -->
            @if(($sale->payment_status ?? '') === 'po' || ($sale->po_reference ?? null))
            <div class="detail-section border-start border-4 border-info">
                <h5 class="detail-title"><i class="fas fa-file-invoice me-2"></i>P.O. (Purchase Order)</h5>
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small text-muted">No downpayment required</div>
                        @if($sale->po_reference)
                            <div class="fw-bold mt-1"><i class="fas fa-hashtag me-1"></i>{{ $sale->po_reference }}</div>
                        @endif
                        @if(($sale->payment_status ?? '') === 'po')
                            <span class="badge bg-info text-dark mt-1">📄 P.O.</span>
                        @endif
                    </div>
                    @if($sale->payment_screenshot_path)
                        <div class="ms-2">
                            <img src="{{ $sale->payment_screenshot_path }}" alt="P.O. form" class="rounded" style="width:80px;height:80px;object-fit:cover;cursor:pointer;border:1px solid #ccc;" onclick="openLightbox('{{ $sale->payment_screenshot_path }}')">
                        </div>
                    @endif
                </div>
            </div>
            @endif

            <!-- Payment History (individual payments) — hidden for GA -->
            @if(!$isGa && (($payments->count() ?? 0) > 0 || (isset($linkedLayoutJobs) && $linkedLayoutJobs->count() > 0)))
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-receipt me-2"></i>Payment History ({{ $payments->count() + ($linkedLayoutJobs->count() ?? 0) }})</h5>
                @foreach($payments as $pay)
                    <div class="p-2 mb-2 border rounded {{ $pay->payment_status === 'pending' ? 'border-warning' : 'border-secondary' }}">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                @php
                                    $payLabel = match($pay->payment_type) {
                                        'down_payment' => 'Down Payment',
                                        'additional' => 'Additional Payment',
                                        'fullpayment', 'full_payment' => 'Full Payment',
                                        default => ucwords(str_replace('_', ' ', $pay->payment_type ?? 'Payment'))
                                    };
                                    $payBadge = match($pay->payment_status) {
                                        'verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified' => ['bg-success', '✓ Verified'],
                                        'rejected' => ['bg-danger', '✗ Rejected'],
                                        'reject_pending' => ['bg-warning text-dark', '⏳ Rejection Pending'],
                                        'edit_pending' => ['bg-info', 'Edit Pending'],
                                        default => ['bg-warning text-dark', '⏳ Pending Verification']
                                    };
                                @endphp
                                <span class="badge bg-secondary">{{ $payLabel }}</span>
                                <span class="badge {{ $payBadge[0] }}">{{ $payBadge[1] }}</span>
                                <div class="fw-bold mt-1">₱{{ number_format($pay->amount ?? 0, 2) }}</div>
                                <div class="small text-muted">
                                    {{ ucfirst($pay->payment_method ?? 'N/A') }}
                                    @if($pay->payment_account_id)
                                        @php $payAcct = \App\Models\PaymentAccount::find($pay->payment_account_id); @endphp
                                        @if($payAcct) · {{ $payAcct->name }} @endif
                                    @endif
                                </div>
                                @if($pay->reference_number)
                                    <div class="small text-muted"><i class="fas fa-hashtag me-1"></i>{{ $pay->reference_number }}</div>
                                @endif
                                @if($pay->payment_date)
                                    <div class="small text-muted"><i class="far fa-calendar me-1"></i>{{ \Carbon\Carbon::parse($pay->payment_date)->format('M d, Y') }}</div>
                                @endif
                                @if(!empty($pay->notes) && $pay->notes !== 'Initial deposit')
                                    <div class="small mt-1" style="background:#fffbeb;border-left:3px solid #f59e0b;padding:4px 8px;border-radius:0 6px 6px 0;">
                                        <i class="fas fa-sticky-note me-1"></i><strong>Note:</strong> {!! nl2br(e($pay->notes)) !!}
                                    </div>
                                @endif
                                @if($pay->verified_by)
                                    <div class="small text-success mt-1">
                                        <i class="fas fa-user-check me-1"></i>{{ \App\Models\User::find($pay->verified_by)?->display_label ?? 'Unknown' }}
                                        @if($pay->verified_at) · {{ \Carbon\Carbon::parse($pay->verified_at)->format('M d, g:i A') }} @endif
                                    </div>
                                @endif
                                {{-- REJECTION REASON (Andrew 2026-11-19): ipakita kung BAKIT ni-reject ng
                                     Verifier/Accountant ang payment. Galing sa payment_audit_logs.remarks
                                     (action = reject_requested / rejected). Nakikita lang kapag may
                                     rejection na nangyari — hindi ito lumalabas sa verified payments. --}}
                                @php
                                    // (2026-12-04, Andrew) Ang dahilan na nakalagay sa sale page ay
                                    // dapat ang dahilan ng NAG-REQUEST ng reject (unang verifier),
                                    // hindi ang remark ng nag-confirm. Kaya 'reject_requested' muna,
                                    // at 'rejected'/'reject_confirmed' ang fallback (legacy logs na
                                    // walang katumbas na reject_requested).
                                    $__rejBase = \App\Models\PaymentAuditLog::with('user')
                                        ->where('prototype_sale_id', $sale->id)
                                        ->where(function ($q) use ($pay) {
                                            $q->where('payment_id', $pay->id)
                                              ->orWhere(function ($q2) use ($pay) {
                                                  $q2->whereNull('payment_id')
                                                     ->where('payment_account_id', $pay->payment_account_id);
                                              });
                                        })
                                        ->whereNotNull('remarks')
                                        ->where('remarks', '!=', '');

                                    $__rejLog = (clone $__rejBase)
                                        ->where('action', 'reject_requested')
                                        ->orderByDesc('id')
                                        ->first();

                                    if (!$__rejLog) {
                                        $__rejLog = (clone $__rejBase)
                                            ->whereIn('action', ['rejected', 'reject_confirmed'])
                                            ->orderByDesc('id')
                                            ->first();
                                    }
                                @endphp
                                @if($__rejLog)
                                    <div class="small mt-1" style="background:#fef2f2;border-left:3px solid #dc3545;padding:5px 8px;border-radius:0 6px 6px 0;">
                                        <div style="color:#b91c1c;font-weight:700;">
                                            <i class="fas fa-ban me-1"></i>Dahilan ng pag-reject:
                                        </div>
                                        <div style="color:#7f1d1d;">{{ $__rejLog->remarks }}</div>
                                        <div class="text-muted" style="font-size:10.5px;margin-top:2px;">
                                            — {{ $__rejLog->user?->display_label ?? 'Verifier' }}
                                            @if($__rejLog->created_at) · {{ \Carbon\Carbon::parse($__rejLog->created_at)->format('M d, g:i A') }} @endif
                                        </div>
                                    </div>
                                @endif
                            </div>
                            @if($pay->screenshot_path)
                                <div class="ms-2">
                                    <img src="{{ $pay->screenshot_path }}" alt="Payment screenshot" class="rounded" style="width:70px;height:70px;object-fit:cover;cursor:pointer;" onclick="openLightbox('{{ $pay->screenshot_path }}')">
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
                {{-- Layout payments/verifications (linked paid layout jobs) — Andrew 2026-09-29 --}}
                @if(isset($linkedLayoutJobs) && $linkedLayoutJobs->count() > 0)
                    @foreach($linkedLayoutJobs as $lj)
                        @php
                            $ljBadge = match($lj->payment_status) {
                                'verified' => ['bg-success', '✓ Verified'],
                                'rejected' => ['bg-danger', '✗ Rejected'],
                                default => ['bg-warning text-dark', '⏳ Pending Verification'],
                            };
                        @endphp
                        <div class="p-2 mb-2 border rounded {{ $lj->payment_status === 'verified' ? 'border-success' : ($lj->payment_status === 'rejected' ? 'border-danger' : 'border-warning') }}">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="badge" style="background:#7c3aed;">🎨 Layout</span>
                                    <span class="badge bg-dark">{{ $lj->job_no }}</span>
                                    <span class="badge {{ $ljBadge[0] }}">{{ $ljBadge[1] }}</span>
                                    <div class="fw-bold mt-1">₱{{ number_format($lj->amount ?? 0, 2) }}</div>
                                    <div class="small text-muted">
                                        {{ ucfirst($lj->payment_method ?? 'N/A') }}
                                        @if($lj->paymentAccount) · {{ $lj->paymentAccount->name }} @endif
                                    </div>
                                    @if($lj->payment_reference)
                                        <div class="small text-muted"><i class="fas fa-hashtag me-1"></i>{{ $lj->payment_reference }}</div>
                                    @endif
                                    @if($lj->payment_verified_at)
                                        <div class="small text-success mt-1">
                                            <i class="fas fa-user-check me-1"></i>Na-verify {{ $lj->payment_verified_at->format('M d, g:i A') }}
                                            @if($lj->payment_verified_by && ($v2 = \App\Models\User::find($lj->payment_verified_by))) · {{ $v2->name }} @endif
                                        </div>
                                    @endif
                                </div>
                                @if($lj->payment_screenshot_path)
                                    <div class="ms-2">
                                        <img src="{{ asset('storage/' . $lj->payment_screenshot_path) }}" alt="Layout payment proof" class="rounded" style="width:70px;height:70px;object-fit:cover;cursor:pointer;border:1px solid #ccc;" onclick="openLightbox('{{ asset('storage/' . $lj->payment_screenshot_path) }}')">
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
            @endif
            @if(!$isGa && isset($paymentReviews) && $paymentReviews->count() > 0)
            <div class="detail-section mt-3">
                <h5 class="detail-title"><i class="fas fa-file-invoice-dollar me-2"></i>Payment Review History ({{ $paymentReviews->count() }})</h5>
                <p class="small text-muted mb-2">Balance close-out requests (EWT/taxes/bawas) — sino humawak, anong oras, at ano ang nangyari.</p>
                @foreach($paymentReviews as $rv)
                    @php
                        $rvBadge = match($rv->status) {
                            'requested' => ['border-warning', 'bg-warning text-dark', '⏳ For Accountant Review'],
                            'accepted'  => ['border-success', 'bg-success', '✓ Accepted — for close-out review'],
                            'rejected'  => ['border-danger', 'bg-danger', '✗ Rejected'],
                            'reviewed'  => ['border-secondary', 'bg-secondary', 'Reviewed'],
                            default     => ['border-secondary', 'bg-secondary', ucfirst($rv->status)],
                        };
                    @endphp
                    <div class="p-2 mb-2 border rounded {{ $rvBadge[0] }}">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <span class="badge {{ $rvBadge[1] }}">{{ $rvBadge[2] }}</span>
                                <span class="badge bg-dark ms-1">Close-out ₱{{ number_format($rv->amount, 2) }}</span>
                                @if($rv->reference_number)
                                    <span class="badge bg-light text-dark border ms-1"><i class="fas fa-hashtag"></i> {{ $rv->reference_number }}</span>
                                @endif
                                <div class="small text-muted mt-1">
                                    <i class="fas fa-user me-1"></i>{{ $rv->requested_by_name }}
                                    @if($rv->created_at) · {{ \Carbon\Carbon::parse($rv->created_at)->format('M d, Y g:i A') }} @endif
                                </div>
                                @if($rv->reason)
                                    <div class="small mt-1" style="background:#f0fdfa;border-left:3px solid #2dd4bf;padding:6px 10px;border-radius:0 6px 6px 0;">
                                        <i class="fas fa-comment-dots me-1"></i>{{ $rv->reason }}
                                    </div>
                                @endif
                                @if($rv->status === 'rejected' && $rv->accountant_note)
                                    <div class="small mt-1" style="background:#fff7ed;border-left:3px solid #fbbf24;padding:6px 10px;border-radius:0 6px 6px 0;">
                                        <i class="fas fa-times-circle text-danger me-1"></i><strong>Rejected ({{ $rv->accountant_name ?: 'Accountant' }}):</strong> {{ $rv->accountant_note }}
                                    </div>
                                @endif
                                @if($rv->accountant_action_at)
                                    <div class="small {{ $rv->status === 'rejected' ? 'text-danger' : 'text-success' }} mt-1">
                                        <i class="fas fa-user-check me-1"></i>{{ $rv->accountant_name ?: 'Accountant' }}
                                        @if($rv->status === 'rejected') ✗ Rejected @else ✓ Accepted @endif · {{ \Carbon\Carbon::parse($rv->accountant_action_at)->format('M d, g:i A') }}
                                    </div>
                                @endif
                                @if($rv->status === 'reviewed' && $rv->reviewed_by_name)
                                    <div class="small text-primary mt-1">
                                        <i class="fas fa-clipboard-check me-1"></i>Reviewed by {{ $rv->reviewed_by_name }}
                                        @if($rv->reviewed_at) · {{ \Carbon\Carbon::parse($rv->reviewed_at)->format('M d, g:i A') }} @endif
                                    </div>
                                @endif
                            </div>
                            @if($rv->proof_image)
                                <div class="ms-2 flex-shrink-0">
                                    <img src="{{ $rv->proof_image }}" alt="Proof" class="rounded" style="width:70px;height:70px;object-fit:cover;cursor:pointer;border:1px solid #ccc;" onclick="openLightbox('{{ $rv->proof_image }}')">
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            @endif

            <!-- Linked Layout Fee (paid layout jobs na naka-link sa sale) — display-only, hidden for GA -->
            @if(!$isGa && isset($linkedLayoutJobs) && $linkedLayoutJobs->count() > 0)
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-palette me-2"></i>Linked Layout Fee ({{ $linkedLayoutJobs->count() }})</h5>
                @foreach($linkedLayoutJobs as $lj)
                    <div class="p-2 mb-2 border rounded {{ $lj->payment_status === 'verified' ? 'border-success' : 'border-warning' }}">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="badge bg-dark">🎨 {{ $lj->job_no }}</span>
                                    @if($lj->payment_status === 'verified')
                                        <span class="badge bg-success">✓ Verified</span>
                                    @elseif($lj->payment_status === 'rejected')
                                        <span class="badge bg-danger">✗ Rejected</span>
                                    @else
                                        <span class="badge bg-warning text-dark">⏳ Pending</span>
                                    @endif
                                    <a href="{{ route('sales.layout-jobs') }}" class="small lj-muted">View in Layout Jobs</a>
                                </div>
                                @if($lj->description)
                                    <div class="small text-muted">{{ $lj->description }}</div>
                                @endif
                                <div class="fw-bold mt-1">₱{{ number_format($lj->amount ?? 0, 2) }}</div>
                                <div class="small text-muted">
                                    {{ ucfirst($lj->payment_method ?? 'N/A') }}
                                    @if($lj->paymentAccount) · {{ $lj->paymentAccount->name }} @endif
                                    @if($lj->payment_reference) · <i class="fas fa-hashtag me-1"></i>{{ $lj->payment_reference }} @endif
                                </div>
                                @if($lj->payment_verified_at)
                                    <div class="small text-success mt-1">
                                        <i class="fas fa-user-check me-1"></i>Na-verify {{ $lj->payment_verified_at->format('M d, g:i A') }}
                                        @if($lj->payment_verified_by && ($v = \App\Models\User::find($lj->payment_verified_by))) · {{ $v->name }} @endif
                                    </div>
                                @endif
                                @if($lj->gaUser)
                                    <div class="small text-muted mt-1"><i class="fas fa-paint-brush me-1"></i>GA: {{ $lj->gaUser->name }}</div>
                                @endif
                            </div>
                            @if($lj->payment_screenshot_path)
                                <div class="ms-2">
                                    <img src="{{ asset('storage/' . $lj->payment_screenshot_path) }}" alt="Layout payment proof" class="rounded" style="width:70px;height:70px;object-fit:cover;cursor:pointer;border:1px solid #ccc;" onclick="openLightbox('{{ asset('storage/' . $lj->payment_screenshot_path) }}')">
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
                @if(($layoutTotal ?? 0) > 0)
                <div class="border-top pt-2 mt-2">
                    <div class="d-flex justify-content-between">
                        <span>Order Payments (net)</span>
                        <span>₱{{ number_format($netPaid ?? 0, 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span>Layout Fee (naka-link)</span>
                        <span style="color:#b45309;">+ ₱{{ number_format($layoutTotal ?? 0, 2) }}</span>
                    </div>
                    @if(($layoutPaidTotal ?? 0) > 0)
                    <div class="d-flex justify-content-between">
                        <span>Layout Paid (verified)</span>
                        <span class="text-success">− ₱{{ number_format($layoutPaidTotal, 2) }}</span>
                    </div>
                    @endif
                    <div class="d-flex justify-content-between fw-bold mt-1">
                        <span>Total Collected (order + layout)</span>
                        <span>₱{{ number_format($collectedWithLayout ?? 0, 2) }}</span>
                    </div>
                    <div class="small text-muted mt-1"><i class="fas fa-info-circle me-1"></i>Kasama na sa Pay Balance ang layout fee (idinadagdag kung hindi pa bayad, binabawas kung verified na). Ang layout payment ay may sariling record sa Cash Flow.</div>
                </div>
                @endif
            </div>
            @endif

            <!-- Refund History (all refunds incl. completed) — hidden for GA -->
            @if(!$isGa && isset($refunds) && $refunds->count() > 0)
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-undo-alt me-2"></i>Refund History ({{ $refunds->count() }})</h5>
                @foreach($refunds as $refund)
                    @if($activeRefund && $refund->id === $activeRefund->id) @continue @endif
                    @php
                        $refundStatusBadge = match($refund->refund_status) {
                            'pending' => ['bg-warning text-dark', '⏳ Pending'],
                            'accepted' => ['bg-info text-dark', '✅ Accepted'],
                            'approved' => ['bg-success', '✅ Approved'],
                            'completed' => ['bg-primary', '✅ Completed'],
                            'rejected' => ['bg-danger', '❌ Rejected'],
                            default => ['bg-secondary', ucfirst($refund->refund_status)],
                        };
                        $refundReasonLabel = match($refund->refund_reason) {
                            'reprocess_overpayment' => 'Overpayment Refund',
                            'reprocess' => 'Reprocess',
                            'cancellation' => 'Cancellation',
                            default => ucwords(str_replace('_', ' ', $refund->refund_reason ?? 'Refund')),
                        };
                    @endphp
                    <div class="p-2 mb-2 border rounded {{ in_array($refund->refund_status, ['pending', 'accepted']) ? 'border-warning' : 'border-secondary' }}">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="badge {{ $refundStatusBadge[0] }}">{{ $refundStatusBadge[1] }}</span>
                                    <span class="badge bg-secondary">{{ $refundReasonLabel }}</span>
                                </div>
                                <div class="fw-bold">₱{{ number_format($refund->refund_amount ?? 0, 2) }}</div>
                                @if($refund->refund_method)
                                    <div class="small text-muted">via {{ ucfirst($refund->refund_method) }}@if($refund->refund_account_name) · {{ $refund->refund_account_name }}@endif</div>
                                @endif
                                @if($refund->refund_reference)
                                    <div class="small text-muted"><i class="fas fa-hashtag me-1"></i>{{ $refund->refund_reference }}</div>
                                @endif
                                @if($refund->reason_details)
                                    <div class="small text-muted"><i class="fas fa-comment me-1"></i>{{ $refund->reason_details }}</div>
                                @endif
                                @if($refund->refund_proof_path)
                                    <div class="mt-1 d-flex align-items-center gap-2">
                                        <img src="{{ asset('storage/' . $refund->refund_proof_path) }}" alt="Refund proof" class="rounded" style="width:70px;height:70px;object-fit:cover;cursor:pointer;" onclick="openLightbox('{{ asset('storage/' . $refund->refund_proof_path) }}')">
                                        <a href="{{ asset('storage/' . $refund->refund_proof_path) }}" target="_blank" class="small">
                                            <i class="fas fa-external-link-alt me-1"></i>View Full
                                        </a>
                                    </div>
                                @endif
                            </div>
                            <div class="small text-muted text-end">
                                @if($refund->completed_at)
                                    <div><i class="fas fa-check-circle me-1"></i>{{ \Carbon\Carbon::parse($refund->completed_at)->format('M d, g:i A') }}</div>
                                @elseif($refund->approved_at)
                                    <div><i class="fas fa-check me-1"></i>{{ \Carbon\Carbon::parse($refund->approved_at)->format('M d, g:i A') }}</div>
                                @else
                                    <div>{{ \Carbon\Carbon::parse($refund->created_at)->format('M d, g:i A') }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            @endif

            <!-- Verified By -->
            @if($sale->verified_by)
            <div class="detail-section">
                <h5 class="detail-title"><i class="fas fa-user-check me-2"></i>Verified By</h5>
                <div class="info-value">{{ \App\Models\User::find($sale->verified_by)?->display_label ?? 'Unknown' }}</div>
                @if($sale->verified_at)
                    <div class="text-muted small">{{ \Carbon\Carbon::parse($sale->verified_at)->format('M d, Y g:i A') }}</div>
                @endif
            </div>
            @endif
        </div>
    </div>
</div>
<!-- Pay Balance Modal -->
<div class="modal fade" id="payBalanceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="{{ route('sales.prototype.agent.payment.store', $sale->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-credit-card me-2"></i>Pay Balance</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    @php $remaining = $balanceDueWithLayout ?? $balanceDue; @endphp
                @if(isset($relatedSales) && $relatedSales->count() > 0)
    <div class="alert alert-info mb-3">
        <div class="d-flex align-items-start">
            <i class="fas fa-layer-group me-3 fa-lg mt-1"></i>
            <div class="flex-grow-1">
                <strong>Multi-Department Transaction</strong><br>
                <small>This sale is part of a group with {{ $relatedSales->count() }} other department sale(s):
                @foreach($relatedSales as $rs)
                    <a href="{{ route('sales.prototype.show', $rs->id) }}" class="alert-link me-2">
                        <span class="badge bg-{{ $rs->department_code ?? 'secondary' }}">{{ $rs->department_name }} ({{ $rs->sales_number }})</span>
                    </a>
                @endforeach
                </small>
                @if(!$isGa)
                <div class="mt-2 p-2 bg-white bg-opacity-25 rounded small">
                    <strong>Overall Transaction Total:</strong>
                    <span class="ms-2">₱{{ number_format($overallGroupTotal, 2) }}</span>
                    <span class="mx-2 text-muted">|</span>
                    <strong>Deposit:</strong>
                    <span class="ms-2">₱{{ number_format($overallGroupDeposit, 2) }}</span>
                    <span class="mx-2 text-muted">|</span>
                    <strong>Balance Due:</strong>
                    <span class="ms-2">₱{{ number_format($overallGroupBalance, 2) }}</span>
                </div>
                @endif
            </div>
        </div>
    </div>
@endif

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
                                    <strong class="text-success">₱{{ number_format($netPaid, 2) }}</strong>
                                </div>
                                <div>
                                    <small class="text-muted d-block">Balance</small>
                                    <strong class="text-danger">₱{{ number_format($remaining, 2) }}</strong>
                                </div>
                            </div>
                        </div>

                        <!-- Amount -->
                        <div class="col-md-6">
                            <label class="form-label">Payment Amount <span class="text-danger">*</span></label>
                            <input type="number" name="payment_amount" id="payBalanceAmount" class="form-control" step="0.01" min="0.01" max="{{ $remaining }}" value="{{ $remaining }}" required>
                            <input type="hidden" name="payment_type" id="payBalanceType" value="fullpayment">
                        </div>

                        <!-- Date -->
                        <div class="col-md-6">
                            <label class="form-label">Payment Date <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                        </div>

                        <!-- Payment Method — removed; Payment Account already indicates the type -->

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
                @if($errors->any())
                    <div class="alert alert-danger mt-2">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </form>
        </div>
    </div>
</div>

<!-- Payment Review Modal (balance close-out request) -->
<div class="modal fade" id="paymentReviewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="{{ route('sales.prototype.payment-review.request', $sale->id) }}" method="POST" enctype="multipart/form-data" id="paymentReviewForm">
                @csrf
                <div class="modal-header" style="background:linear-gradient(135deg,#0f766e,#14b8a6);color:#fff;">
                    <h5 class="modal-title"><i class="fas fa-file-invoice-dollar me-2"></i>For Review Payment</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning d-flex align-items-start">
                        <i class="fas fa-info-circle me-2 mt-1"></i>
                        <div class="small">
                            <strong>Balance close-out.</strong> Ginagamit ito kapag may bawas ang client
                            (EWT/withholding tax, receipt fee, iba pang bawas) kaya hindi nagiging ₱0.00 ang balance
                            kahit "fully paid" na. I-a-verify ng <strong>Accountant</strong> ang proof mo — pag na-accept,
                            zero ang balance at pwede nang ma-<strong>DONE</strong>. Buong natitirang balance ang sinesettle dito (walang partial).
                        </div>
                    </div>

                    <div class="bg-light p-3 rounded d-flex justify-content-around text-center mb-3">
                        <div>
                            <small class="text-muted d-block">Total</small>
                            <strong>₱{{ number_format($sale->total_amount ?? 0, 2) }}</strong>
                        </div>
                        <div>
                            <small class="text-muted d-block">Net Paid</small>
                            <strong class="text-success">₱{{ number_format($netPaid, 2) }}</strong>
                        </div>
                        <div>
                            <small class="text-muted d-block">Remaining Balance</small>
                            <strong class="text-danger">₱{{ number_format($balanceDueWithLayout ?? $balanceDue, 2) }}</strong>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Bakit hindi nag-zero ang balance? <span class="text-danger">*</span></label>
                        <textarea name="reason" class="form-control" rows="3" required placeholder="Hal. Nagbawas si client ng ₱5,000 EWT (BIR 2307) bago magbayad — kaya ₱95,000 lang ang na-record vs ₱100,000 total."></textarea>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Reference Number</label>
                            <input type="text" name="reference_number" class="form-control" placeholder="Ref # (BIR 2307 / resibo / transaction)">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Proof Image <span class="text-danger">*</span></label>
                            <input type="file" name="proof_image" class="form-control" accept="image/*" required>
                            <div class="form-text">BIR 2307 / screenshot / resibo — REQUIRED ito, walang request na walang proof.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-paper-plane me-1"></i>Submit for Accountant Review
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Refund Modal -->
<div class="modal fade" id="refundModal" tabindex="-1">
    <div class="modal-dialog modal-md">
        <div class="modal-content">
            <form id="refundForm" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-undo-alt me-2"></i>Request Refund</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="refund_amount" id="refundAmount" value="">
                    <input type="hidden" name="refund_reason" value="reprocess_overpayment">
                    
                    <div class="mb-3">
                        <label class="form-label">Refund Amount</label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="text" class="form-control" id="refundAmountDisplay" readonly>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason <span class="text-muted small">(Overpayment from reprocess)</span></label>
                        <textarea name="reason_details" class="form-control" rows="2" placeholder="Optional details..."></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Refund Method *</label>
                        <select name="refund_method" class="form-select" required>
                            <option value="gcash">GCash</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="paymaya">PayMaya</option>
                            <option value="cash">Cash</option>
                            <option value="credit_card">Credit Card</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Account Name (refund destination)</label>
                        <input type="text" name="refund_account_name" class="form-control" placeholder="e.g. Juan Dela Cruz">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Account Number / Reference</label>
                        <input type="text" name="refund_account_number" class="form-control" placeholder="e.g. GCash #09171234567">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-paper-plane me-1"></i>Submit Refund Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('partials.sublimation-show-modal')
@include('partials.garment-show-modal')

@php
    $__gaddDept = strtolower((string) ($sale->department_code ?? ''));
    $__isGarmentDept = in_array($__gaddDept, ['iprint', 'consol'], true);
@endphp
<script>
// Department-aware dispatch: iPrint/Consol -> Garment modal, Class -> Full Sublimation
window.openAddProductForSale = function () {
    var isGarment = {{ $__isGarmentDept ? 'true' : 'false' }};
    if (!isGarment || typeof window.gadd_open !== 'function') {
        openSubAddProductModal();
        return;
    }
    gadd_open({
        mode: 'add',
        saleId: '{{ $sale->id }}',
        department: '{{ $__gaddDept }}',
        customerName: @json($sale->customer_name ?? ''),
        saleNumber: @json($sale->sales_number ?? ''),
        submitUrl: '{{ route('sales.prototype.add-product', $sale->id) }}'
    });
};
window.openReprocessForSale = function () {
    var isGarment = {{ $__isGarmentDept ? 'true' : 'false' }};
    if (!isGarment || typeof window.gadd_open !== 'function') {
        openSubReprocessModal();
        return;
    }
    gadd_open({
        mode: 'reprocess',
        saleId: '{{ $sale->id }}',
        department: '{{ $__gaddDept }}',
        customerName: @json($sale->customer_name ?? ''),
        saleNumber: @json($sale->sales_number ?? ''),
        submitUrl: '{{ route('sales.prototype.reprocess-order', $sale->id) }}'
    });
};
</script>

<!-- Complete Refund Modal (with proof) -->
<div class="modal fade" id="completeRefundShowModal" tabindex="-1">
    <div class="modal-dialog modal-md">
        <div class="modal-content">
            <form id="completeRefundShowForm" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="action" value="complete">
                <div class="modal-header">
                    <h6 class="modal-title"><i class="fas fa-check-circle me-1 text-success"></i>Complete Refund</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Enter the refund details and upload proof of disbursement to confirm the refund.</p>
                    <div class="mb-3">
                        <label class="form-label">Refund Amount <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" step="0.01" name="refund_amount" class="form-control" id="completeShowRefundAmount" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reference Number <span class="text-danger">*</span></label>
                        <input type="text" name="refund_reference" class="form-control" required placeholder="e.g. GCash Ref #, Bank Transaction ID">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Proof Screenshot</label>
                        <input type="file" name="refund_proof" class="form-control" accept="image/*">
                        <div class="form-text">Upload screenshot of GCash transfer, bank transaction, etc. (max 5MB)</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="admin_notes" class="form-control" rows="2" placeholder="Optional notes..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="fas fa-check-circle me-1"></i>Confirm Refund Completed
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- === PRODUCTION SLIP MODAL === -->
<div class="modal fade" id="prodSlipModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Production Slip — Order #{{ $sale->sales_number }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <!-- Tab bar -->
            <div style="display:flex;border-bottom:2px solid #dee2e6;padding:0 16px;">
                <button class="prod-tab active" data-tab="prodSlip" style="background:none;border:none;padding:10px 16px;font-size:14px;font-weight:600;color:#0d6efd;border-bottom:3px solid #0d6efd;cursor:pointer;margin-bottom:-2px;">
                    <i class="fas fa-clipboard-list me-1"></i>Production Slip
                </button>
                <button class="prod-tab" data-tab="addProdSlip" style="background:none;border:none;padding:10px 16px;font-size:14px;font-weight:500;color:#666;border-bottom:3px solid transparent;cursor:pointer;margin-bottom:-2px;">
                    <i class="fas fa-plus-circle me-1"></i>Additional Production Slip
                </button>
                <button class="prod-tab" data-tab="freebieSlip" style="background:none;border:none;padding:10px 16px;font-size:14px;font-weight:500;color:#666;border-bottom:3px solid transparent;cursor:pointer;margin-bottom:-2px;">
                    <i class="fas fa-gift me-1" style="color:#7c3aed;"></i>Freebie Slip
                </button>
            </div>
            <div class="modal-body" id="modalProdSlipBody">
                <div class="text-center text-muted py-4">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                    <p class="mt-2">Loading production slip...</p>
                </div>
            </div>
            <div class="modal-body" id="modalAddProdSlipBody" style="display:none;"></div>
            <div class="modal-body" id="modalFreebieSlipBody" style="display:none;"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Confirm Delete Comment Modal -->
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

<!-- Freebie Request Modal -->
<div class="modal fade" id="freebieModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-gift me-2" style="color:#7c3aed;"></i>Add Freebie Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2" style="font-size:13px;">
                    <i class="fas fa-info-circle me-1"></i> Freebies are customer appreciation items (tshirt, banner, etc.) given at no charge. Submit for Manager/CEO/COO approval — once approved, a <strong>Freebie Slip</strong> is created automatically.
                </div>
                <div id="freebieItemsContainer"></div>
                <div class="mt-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="addFreebieRow()">
                        <i class="fas fa-plus"></i> Add Item
                    </button>
                </div>
                <div class="mt-3">
                    <label class="form-label">Notes <span class="text-muted">(optional)</span></label>
                    <textarea id="freebieNotes" class="form-control" rows="2" maxlength="1000" placeholder="Extra details for the approver..."></textarea>
                </div>
                <div id="freebieError" class="text-danger mt-2" style="font-size:13px;display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn" style="background:#7c3aed;color:#fff;" id="btnSubmitFreebie" onclick="submitFreebieRequest()">
                    <i class="fas fa-paper-plane"></i> Submit for Approval
                </button>
            </div>
        </div>
    </div>
</div>
{{-- Confirmation modal para sa File Screenshot → FOR SAMPLE at Approved Sample Color → FOR FORMAT --}}
<div class="modal fade" id="prodTagConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:#0f766e;color:#fff;">
                <h6 class="modal-title mb-0"><i class="fas fa-tag me-1"></i>Confirm production tag</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="prodTagConfirmBody" class="small"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-success" id="prodTagConfirmOk"
                        onclick="var k=this.dataset.kind; bootstrap.Modal.getInstance(document.getElementById('prodTagConfirmModal')).hide(); postProductionTag(k);">
                    Oo, i-tag
                </button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    // Auto-set payment_type: fullpayment when amount >= remaining, else additional
    (function() {
        var remaining = {{ $remaining }};
        var amountInput = document.getElementById('payBalanceAmount');
        var typeInput = document.getElementById('payBalanceType');
        function updateType() {
            if (!amountInput || !typeInput) return;
            var val = parseFloat(amountInput.value) || 0;
            typeInput.value = (val >= remaining - 0.001) ? 'fullpayment' : 'additional';
        }
        if (amountInput) {
            amountInput.addEventListener('input', updateType);
            updateType();
        }
    })();

    function toggleAuditLog() {
        var container = document.getElementById('auditLogContainer');
        if (container.style.display !== 'none') {
            container.style.display = 'none';
            return;
        }
        container.style.display = 'block';
        
        fetch('{{ route("sales.prototype.audit-history", $sale->id) }}')
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var html = '';
                if (data.logs && data.logs.length > 0) {
                    data.logs.forEach(function(log) {
                        var date = new Date(log.created_at);
                        var userLabel = log.user_name || 'System';
                        if (log.user_name) {
                            var firstWord = log.user_name.trim().split(' ')[0];
                            userLabel = firstWord + (log.user_position ? ' - ' + log.user_position : '');
                        }
                        html += '<div class="d-flex gap-3 mb-3 pb-2 border-bottom">';
                        html += '<div class="text-center" style="min-width: 60px;">';
                        html += '<div class="small fw-bold">' + ('0' + date.getDate()).slice(-2) + '/' + ('0' + (date.getMonth()+1)).slice(-2) + '</div>';
                        html += '<div class="small text-muted">' + ('0' + date.getHours()).slice(-2) + ':' + ('0' + date.getMinutes()).slice(-2) + '</div>';
                        html += '</div>';
                        html += '<div class="flex-grow-1">';
                        html += '<div><strong>' + userLabel + '</strong> <span class="badge bg-secondary text-uppercase" style="font-size: 0.65rem;">' + log.action.replace(/_/g, ' ') + '</span></div>';
                        html += '<div class="text-muted small">' + log.description + '</div>';
                        html += '</div></div>';
                    });
                } else {
                    html = '<p class="text-muted text-center py-3">No audit history yet.</p>';
                }
                container.innerHTML = html;
            })
            .catch(function() {
                container.innerHTML = '<p class="text-danger text-center py-3">Failed to load history.</p>';
            });
    }
    
    window.toggleBalanceRefFields = function() {
        var method = document.querySelector('[name="payment_method"]').value;
        var show = method !== '' && method !== 'cash';
        document.getElementById('balanceRefGroup').style.display = show ? 'block' : 'none';
        document.getElementById('balanceScreenshotGroup').style.display = show ? 'block' : 'none';
    };

    function showToast(msg, type) {
        type = type || 'info';
        var existing = document.querySelector('.toast-notification-' + type);
        if (existing) existing.remove();
        
        var toast = document.createElement('div');
        toast.className = 'toast-notification-' + type;
        toast.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;padding:12px 20px;border-radius:8px;font-weight:500;box-shadow:0 4px 12px rgba(0,0,0,0.15);max-width:400px;';
        
        var colors = { success: '#d4edda,#155724', danger: '#f8d7da,#721c24', warning: '#fff3cd,#856404', info: '#d1ecf1,#0c5460' };
        var c = colors[type] || colors.info;
        toast.style.background = c.split(',')[0];
        toast.style.color = c.split(',')[1];
        toast.innerHTML = msg;
        
        document.body.appendChild(toast);
        setTimeout(function() { toast.style.opacity = '0'; toast.style.transition = 'opacity 0.3s'; setTimeout(function() { toast.remove(); }, 300); }, 4000);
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
                showToast(d.message || 'Action failed.', 'danger');
                if (btn) { btn.disabled = false; }
            }
        })
        .catch(function() {
            showToast('Network error — please try again.', 'danger');
            if (btn) { btn.disabled = false; }
        });
    }
    
    // ---------- Comment Form Handler ----------
    document.addEventListener('DOMContentLoaded', function() {
        var commentForm = document.getElementById('commentForm');
        if (commentForm) {
            commentForm.addEventListener('submit', function(e) {
                e.preventDefault();
                var btn = this.querySelector('button[type="submit"]');
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Posting...';
                
                fetch(this.action, {
                    method: 'POST',
                    body: new FormData(this),
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.success) {
                        loadComments();
                        commentForm.querySelector('textarea').value = '';
                        showToast('Comment posted.', 'success');
                    } else {
                        showToast(data.message || 'Failed to post.', 'danger');
                    }
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-paper-plane"></i> Post Comment';
                })
                .catch(function() {
                    showToast('Error posting comment.', 'danger');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-paper-plane"></i> Post Comment';
                });
            });
        }
        
        loadComments();
        
        // Check for change_submitted success
        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('change_submitted') === '1') {
            showToast('Change request submitted for manager approval.', 'success');
        }
    });
    
    // ---------- Load Comments ----------
    function loadComments() {
        fetch('{{ route("sales.prototype.comments", $sale->id) }}')
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var html = '';
                if (data.comments && data.comments.length > 0) {
                    data.comments.forEach(function(c) {
                        var date = new Date(c.created_at);
                        var dateStr = date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
                        var userLabel = c.user_name || 'Manager';
                        if (c.user_name) {
                            var firstWord = c.user_name.trim().split(' ')[0];
                            userLabel = firstWord + (c.user_position ? ' - ' + c.user_position : '');
                        }
                        html += '<div class="d-flex gap-3 mb-3 pb-2 border-start border-primary ps-3">';
                        html += '<div class="flex-grow-1">';
                        html += '<div class="d-flex justify-content-between"><strong>' + userLabel + '</strong> <small class="text-muted">' + dateStr + '</small></div>';
                        html += '<div class="mt-1">' + escHtml(c.comment).replace(/\n/g, '<br>') + '</div>';
                        html += '</div></div>';
                    });
                } else {
                    html = '<p class="text-muted text-center py-2">No comments yet.</p>';
                }
                document.getElementById('commentsContainer').innerHTML = html;
            })
            .catch(function() {
                document.getElementById('commentsContainer').innerHTML = '<p class="text-muted text-center py-2">Could not load comments.</p>';
            });
    }
    
    // ---------- Approve / Reject Change ----------
    /* ── Professional Approve Modal ── */
    function togglePendingDetails(changeId) {
        var details = document.getElementById('pendingDetails-' + changeId);
        var label = document.getElementById('pendingDetailsLabel-' + changeId);
        if (details.style.display === 'none') {
            details.style.display = 'block';
            label.textContent = 'Hide Details';
        } else {
            details.style.display = 'none';
            label.textContent = 'View Details';
        }
    }

    function approveChange(changeId) {
        var modal = document.getElementById('approveModal');
        modal.querySelector('.cm-confirm-btn').dataset.changeId = changeId;
        modal.style.display = 'flex';
    }
    function closeApproveModal() {
        document.getElementById('approveModal').style.display = 'none';
    }
    function doApprove(btn) {
        var changeId = btn.dataset.changeId;
        btn.disabled = true;
        btn.innerHTML = '<span class="cm-spinner"></span> Approving...';
        
        fetch('/sales/prototype/change/' + changeId + '/approve', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('[name="csrf-token"]').content
            }
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                showToast('Change approved! Reloading...', 'success');
                setTimeout(function() { location.reload(); }, 1500);
            } else {
                showToast(data.message || 'Failed to approve.', 'danger');
                btn.disabled = false;
                btn.innerHTML = 'Yes, Approve';
            }
        })
        .catch(function() {
            showToast('Error approving change.', 'danger');
            btn.disabled = false;
            btn.innerHTML = 'Yes, Approve';
        });
    }
    
    /* ── Professional Reject Modal ── */
    function showRejectModal(changeId) {
        var modal = document.getElementById('rejectModal');
        modal.querySelector('.cm-confirm-btn').dataset.changeId = changeId;
        modal.querySelector('.cm-reason-input').value = '';
        modal.querySelector('.cm-char-count').textContent = '0';
        modal.style.display = 'flex';
    }
    function closeRejectModal() {
        document.getElementById('rejectModal').style.display = 'none';
    }
    function updateRejectCount(el) {
        el.closest('.cm-modal-body').querySelector('.cm-char-count').textContent = el.value.length;
    }
    function doReject(btn) {
        var changeId = btn.dataset.changeId;
        var reason = document.getElementById('rejectReasonInput').value.trim();
        if (reason.length < 5) {
            document.getElementById('rejectReasonInput').focus();
            document.getElementById('rejectReasonInput').style.borderColor = '#dc3545';
            return;
        }
        document.getElementById('rejectReasonInput').style.borderColor = '';
        btn.disabled = true;
        btn.innerHTML = '<span class="cm-spinner"></span> Rejecting...';
        
        fetch('/sales/prototype/change/' + changeId + '/reject', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('[name="csrf-token"]').content,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ reason: reason })
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                showToast('Change rejected. Reloading...', 'warning');
                setTimeout(function() { location.reload(); }, 1500);
            } else {
                showToast(data.message || 'Failed to reject.', 'danger');
                btn.disabled = false;
                btn.innerHTML = 'Reject';
            }
        })
        .catch(function() {
            showToast('Error rejecting change.', 'danger');
            btn.disabled = false;
            btn.innerHTML = 'Reject';
        });
    }
    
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
    
    /* ── Close modals on Escape key ── */
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeApproveModal();
            closeRejectModal();
        }
    });
    
    window.closeLightbox = function() {
        var overlay = document.getElementById('imageLightbox');
        if (overlay) {
            overlay.remove();
            document.body.style.overflow = '';
        }
    };
</script>

<!-- Approve Confirmation Modal -->
<div id="approveModal" class="cm-overlay" onclick="if(event.target===this)closeApproveModal()">
    <div class="cm-modal">
        <div class="cm-header">
            <h4><i class="fas fa-check-circle text-success me-2"></i>Approve Change Request</h4>
            <button onclick="closeApproveModal()" class="cm-close">&times;</button>
        </div>
        <div class="cm-body">
            <p class="cm-body-text">Are you sure you want to approve this change request?</p>
            <div class="cm-info-box">
                <i class="fas fa-info-circle text-primary me-2"></i>
                The approved changes including additional products and price adjustments will be applied to this order immediately.
            </div>
        </div>
        <div class="cm-footer">
            <button onclick="closeApproveModal()" class="cm-cancel-btn">Cancel</button>
            <button onclick="doApprove(this)" class="cm-confirm-btn cm-approve">Yes, Approve</button>
        </div>
    </div>
</div>

<!-- Reject Reason Modal -->
<div id="rejectModal" class="cm-overlay" onclick="if(event.target===this)closeRejectModal()">
    <div class="cm-modal">
        <div class="cm-header">
            <h4><i class="fas fa-times-circle text-danger me-2"></i>Reject Change Request</h4>
            <button onclick="closeRejectModal()" class="cm-close">&times;</button>
        </div>
        <div class="cm-body">
            <p class="cm-body-text">Please provide a reason for rejection:</p>
            <div class="cm-reject-input-group">
                <textarea id="rejectReasonInput" class="cm-reason-input" rows="3" placeholder="Enter reason for rejection..." oninput="updateRejectCount(this)"></textarea>
                <div class="cm-char-hint"><span class="cm-char-count">0</span> / 500 characters (min 5)</div>
            </div>
        </div>
        <div class="cm-footer">
            <button onclick="closeRejectModal()" class="cm-cancel-btn">Cancel</button>
            <button onclick="doReject(this)" class="cm-confirm-btn cm-reject">Reject</button>
        </div>
    </div>
</div>

<!-- Delete Design Image Modal -->
<div id="deleteDesignModal" class="cm-overlay" onclick="if(event.target===this)closeDeleteDesignModal()">
    <div class="cm-modal">
        <div class="cm-header">
            <h4><i class="fas fa-trash-alt text-danger me-2"></i>Delete Image</h4>
            <button onclick="closeDeleteDesignModal()" class="cm-close">&times;</button>
        </div>
        <div class="cm-body">
            <p class="cm-body-text">Are you sure you want to delete this <strong id="delImgType">image</strong>?</p>
            <div class="cm-info-box">
                <i class="fas fa-info-circle text-warning me-2"></i>
                Wrong upload? You can delete it — this action is logged in the Audit History with your name and reason.
            </div>
            <div class="cm-reject-input-group" style="margin-top:12px;">
                <textarea id="deleteDesignReason" class="cm-reason-input" rows="2" placeholder="Reason (optional) — hal. wrong upload, duplicate..." maxlength="500"></textarea>
            </div>
        </div>
        <div class="cm-footer">
            <button onclick="closeDeleteDesignModal()" class="cm-cancel-btn">Cancel</button>
            <button onclick="doDeleteModalConfirm(this)" class="cm-confirm-btn cm-reject"><i class="fas fa-trash-alt me-1"></i>Delete</button>
        </div>
    </div>
</div>

<!-- Set Main Mockup Modal -->
<div id="setMainModal" class="cm-overlay" onclick="if(event.target===this)closeSetMainModal()">
    <div class="cm-modal" style="max-width:420px;">
        <div class="cm-header" style="border-bottom:1px solid #d1fae5;">
            <h4 style="color:#047857;"><i class="fas fa-star me-2" style="color:#f59e0b;"></i>Set as Main Cover</h4>
            <button onclick="closeSetMainModal()" class="cm-close">&times;</button>
        </div>
        <div class="cm-body" style="text-align:center;">
            <div style="background:#f8fafc;border:2px dashed #cbd5e1;border-radius:12px;padding:14px;margin-bottom:16px;">
                <img id="setMainPreview" src="" alt="Mockup preview" style="max-width:100%;max-height:200px;object-fit:contain;border-radius:8px;background:#fff;" onerror="this.style.display='none'">
            </div>
            <p class="cm-body-text" style="font-size:14px;margin-bottom:12px;">Itakda ang mockup na ito bilang <strong>main cover</strong>?</p>
            <div class="cm-info-box" style="text-align:left;background:#fffbeb;border-left-color:#f59e0b;">
                <i class="fas fa-info-circle me-2" style="color:#f59e0b;"></i>
                Lilitaw ito sa <strong>kanban board</strong>, <strong>manager order list</strong>, at <strong>calendar</strong>.
            </div>
        </div>
        <div class="cm-footer">
            <button onclick="closeSetMainModal()" class="cm-cancel-btn">Cancel</button>
            <button id="setMainConfirmBtn" onclick="doSetMainMockup(this)" class="cm-confirm-btn cm-approve"><i class="fas fa-star me-1"></i>Set as Main</button>
        </div>
    </div>
</div>

<!-- PDF Item Selector Modal -->
<div id="pdfSelectorModal" class="cm-overlay" onclick="if(event.target===this)closePdfSelector()">
    <div class="cm-modal" style="max-width:500px;">
        <div class="cm-header">
            <h4><i class="fas fa-file-pdf text-primary me-2"></i>Select Print Slip Items</h4>
            <button onclick="closePdfSelector()" class="cm-close">&times;</button>
        </div>
        <div class="cm-body">
            <p class="cm-body-text">Pumili kung aling item ang isasama sa PDF:</p>
            <div id="pdfItemList" style="margin:12px 0;">
            </div>
        </div>
        <div class="cm-footer">
            <button onclick="closePdfSelector()" class="cm-cancel-btn">Cancel</button>
            <button onclick="doDownloadPdf()" class="cm-confirm-btn cm-approve">
                <i class="fas fa-download"></i> Download Selected
            </button>
        </div>
    </div>
</div>

<div id="feedbackModal" class="cm-overlay" style="display:none;" onclick="if(event.target===this)closeFeedbackModal()">
    <div class="cm-modal" style="max-width:520px;">
        <div class="cm-header">
            <h4><i class="fas fa-clipboard-check me-2" style="color:#d97706;"></i>Give Production Feedback</h4>
            <button onclick="closeFeedbackModal()" class="cm-close">&times;</button>
        </div>
        <div class="cm-body">
            <p class="cm-body-text">Feedback para sa sales agent o artist — para sa production delay na dulot ng kulang na impormasyon o files.</p>
            <form id="feedbackForm">
                @csrf
                <div class="mb-2">
                    <label style="font-weight:600;font-size:13px;">Include (optional)</label>
                    <select name="to_user_id" class="form-control">
                        <option value="">None — sales agent lang</option>
                        @foreach($artists ?? [] as $recipient)
                        <option value="{{ $recipient->id }}">{{ $recipient->role === 'artist' ? 'Artist — ' . $recipient->name : $recipient->display_label }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">Kung may napiling tao, makakatanggap din siya ng kopya ng feedback — makakakuha pa rin ang sales agent.</small>
                </div>
                <div class="mb-2">
                    <label style="font-weight:600;font-size:13px;">Category</label>
                    <select name="category" class="form-control" required>
                        @foreach(\App\Models\ProductionFeedback::CATEGORIES as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label style="font-weight:600;font-size:13px;">Message</label>
                    <textarea name="message" class="form-control" rows="3" placeholder="Ano ang kulang / anong delay ang na-capture..." required maxlength="2000"></textarea>
                </div>
            </form>
        </div>
        <div class="cm-footer">
            <button onclick="closeFeedbackModal()" class="cm-cancel-btn">Cancel</button>
            <button onclick="submitFeedback()" class="cm-confirm-btn" style="background:#d97706;">
                <i class="fas fa-paper-plane"></i> Send Feedback
            </button>
        </div>
    </div>
</div>

<script>
function openPdfSelector() {
    var items = [];
    @php
        $pdfItems = [];
        if (!empty($services)) {
            foreach ($services as $si => $svc) {
                $sf = $svc['sublimationForm'] ?? [];
                if (!empty($sf)) {
                    $g = $sf['garment']['name'] ?? $sf['garmentType'] ?? '';
                    $f = $sf['fabric']['name'] ?? (is_string($sf['fabric'] ?? null) ? $sf['fabric'] : '');
                    $n = $svc['name'] ?? '';
                    $r = count($sf['roster'] ?? []);
                    $pdfItems[] = ['idx' => $si, 'name' => $n, 'garment' => $g, 'fabric' => $f, 'rosterCount' => $r];
                } elseif (in_array(($svc['productType'] ?? ''), ['garment', 'print_only'], true)) {
                    // GARMENT items walang sublimationForm — dati hindi sila
                    // lumalabas sa selector kaya "No sublimation items found."
                    $gSubs = is_array($svc['subItems'] ?? null) ? $svc['subItems'] : [];
                    $gProducts = [];
                    $gFabric = '';
                    foreach ($gSubs as $gs) {
                        if (!is_array($gs)) continue;
                        $gsName = trim((string) ($gs['name'] ?? $gs['shortName'] ?? ''));
                        if ($gsName !== '') $gProducts[] = $gsName;
                        if ($gFabric === '' && !empty($gs['material'])) $gFabric = trim((string) $gs['material']);
                    }
                    $gName = $gProducts ? implode(', ', array_unique($gProducts)) : (string) ($svc['project_name'] ?? ($svc['name'] ?? ''));
                    $gRosterCount = count(is_array($svc['sizesWithNames'] ?? null) ? $svc['sizesWithNames'] : []);
                    $pdfItems[] = ['idx' => $si, 'name' => (string) ($svc['name'] ?? ''), 'garment' => $gName, 'fabric' => $gFabric, 'rosterCount' => $gRosterCount];
                }
            }
        }
    @endphp
    items = @json($pdfItems);
    
    var container = document.getElementById('pdfItemList');
    container.innerHTML = '';
    
    if (items.length === 0) {
        container.innerHTML = '<p class="text-muted">Walang item na maisasama sa PDF.</p>';
        document.querySelector('#pdfSelectorModal .cm-confirm-btn').style.display = 'none';
    } else {
        document.querySelector('#pdfSelectorModal .cm-confirm-btn').style.display = '';
        items.forEach(function(item, i) {
            var label = item.garment ? (item.garment + (item.fabric ? ' — ' + item.fabric : '')) : (item.name || 'Item #' + (item.idx + 1));
            var rosterInfo = item.rosterCount > 0 ? ' (' + item.rosterCount + ' entries)' : '';
            var div = document.createElement('div');
            div.style.cssText = 'padding:8px 12px;margin:4px 0;border:1px solid #ddd;border-radius:8px;display:flex;align-items:center;';
            div.innerHTML = '<input type="checkbox" class="pdf-item-cb" data-idx="' + item.idx + '" checked style="width:18px;height:18px;margin-right:10px;">' +
                '<span>' + label + rosterInfo + '</span>';
            container.appendChild(div);
        });
    }
    
    document.getElementById('pdfSelectorModal').style.display = 'flex';
}

function closePdfSelector() {
    document.getElementById('pdfSelectorModal').style.display = 'none';
}

function doDownloadPdf() {
    var checkboxes = document.querySelectorAll('.pdf-item-cb:checked');
    if (checkboxes.length === 0) {
        alert('Please select at least one item.');
        return;
    }
    var indices = [];
    checkboxes.forEach(function(cb) {
        indices.push(cb.dataset.idx);
    });
    closePdfSelector();
    var url = "{{ route('sales.prototype.print-slip.pdf', $sale->id) }}?items=" + indices.join(',');
    window.open(url, '_blank');
}

/* Refund Modal */
function openRefundModal(saleId, amount) {
    document.getElementById('refundAmount').value = amount;
    document.getElementById('refundAmountDisplay').value = Number(amount).toFixed(2);
    var form = document.getElementById('refundForm');
    form.action = '{{ url("sales/prototype/refund") }}/' + saleId;
    var modal = new bootstrap.Modal(document.getElementById('refundModal'));
    modal.show();
}

/* Refund form submission via AJAX */
document.addEventListener('DOMContentLoaded', function() {
    var refundForm = document.getElementById('refundForm');
    if (refundForm) {
        refundForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = this.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Submitting...';
            
            fetch(this.action, {
                method: 'POST',
                body: new FormData(this),
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    location.reload();
                } else {
                    alert(data.message || 'Error submitting refund request.');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Submit Refund Request';
                }
            })
            .catch(function() {
                alert('Network error. Please try again.');
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Submit Refund Request';
            });
        });
    }

    /* Complete Refund Modal */
    var completeShowForm = document.getElementById('completeRefundShowForm');
    if (completeShowForm) {
        completeShowForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = this.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Processing...';
            fetch(this.action, {
                method: 'POST',
                body: new FormData(this),
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    var modalEl = document.getElementById('completeRefundShowModal');
                    var modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                    location.reload();
                } else {
                    alert(data.message || 'Error completing refund.');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check-circle me-1"></i>Confirm Refund Completed';
                }
            })
            .catch(function() {
                alert('Network error.');
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check-circle me-1"></i>Confirm Refund Completed';
            });
        });
    }
});

function openCompleteRefundShow(refundId, amount) {
    var form = document.getElementById('completeRefundShowForm');
    form.action = '{{ url("sales/prototype/refund") }}/' + refundId + '/process';
    document.getElementById('completeShowRefundAmount').value = amount;
    var modal = new bootstrap.Modal(document.getElementById('completeRefundShowModal'));
    modal.show();
}

// Tag buttons (Andrew 2026-10-25): File Screenshot → FOR SAMPLE, Approved Sample Color → FOR FORMAT.
// May confirmation muna bago mag-change ng production status; server-side pa rin ang final check.
function confirmProductionTag(kind) {
    var isSample = kind === 'sample';
    var targetStage = isSample ? 'FOR SAMPLE' : 'FOR FORMAT';
    var currentStage = @json($sale->production_stage ?: 'HOLD');
    var body = isSample
        ? 'I-ko-confirm mo ba? Ang production status ay magiging <b>FOR SAMPLE</b> (kasalukuyan: <b>' + currentStage + '</b>).'
        : 'I-ko-confirm mo ba? Ang production status ay magiging <b>FOR FORMAT</b> (kasalukuyan: <b>' + currentStage + '</b>).';
    var extra = ' <span class="text-muted">Malalagay ito sa Tagging Timeline at history.</span>';

    var dlg = document.getElementById('prodTagConfirmModal');
    if (dlg && window.bootstrap) {
        document.getElementById('prodTagConfirmBody').innerHTML = body + extra;
        var btn = document.getElementById('prodTagConfirmOk');
        btn.dataset.kind = kind;
        btn.dataset.stage = targetStage;
        btn.textContent = 'Oo, i-tag ' + targetStage;
        new bootstrap.Modal(dlg).show();
        return;
    }
    if (!window.confirm(body.replace(/<[^>]+>/g, ''))) return;
    postProductionTag(kind);
}

function postProductionTag(kind) {
    var url = kind === 'sample'
        ? '{{ url('/sales/prototype/' . $sale->id . '/tag-for-sample') }}'
        : '{{ url('/sales/prototype/' . $sale->id . '/tag-for-format') }}';
    var msg = document.getElementById('designUploadMsg');
    if (msg) msg.innerHTML = '<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Nag-tatag...</span>';

    fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
        },
        body: JSON.stringify({})
    }).then(function (r) {
        return r.json().then(function (d) { return { ok: r.ok, data: d }; });
    }).then(function (res) {
        if (!res.ok || !res.data.success) {
            if (msg) msg.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-circle me-1"></i>' + (res.data.message || 'Hindi na-save.') + '</span>';
            return;
        }
        if (msg) msg.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i>' + res.data.message + ' — nag-re-reload...</span>';
        setTimeout(function () { window.location.reload(); }, 700);
    }).catch(function () {
        if (msg) msg.innerHTML = '<span class="text-danger">Network error. Subukan ulit.</span>';
    });
}

// Design Files & Sample upload
function uploadDesignImage(input, type) {
    if (!input.files || !input.files[0]) return;
    var file = input.files[0];
    var msg = document.getElementById('designUploadMsg');
    var galleryId = type === 'sample_color' ? 'colorShotsGallery' : 'fileShotsGallery';
    var gallery = document.getElementById(galleryId);
    msg.innerHTML = '<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Uploading...</span>';

    var fd = new FormData();
    fd.append('design_image', file);
    fd.append('type', type);

    fetch('{{ route("sales.prototype.upload-design-image", $sale->id) }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('[name="csrf-token"]').content,
            'Accept': 'application/json'
        },
        body: fd
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            if (gallery.querySelector('.text-muted.small')) {
                gallery.innerHTML = '';
            }
            var wrap = document.createElement('div');
            wrap.style.cssText = 'position:relative;display:inline-block;';
            var img = document.createElement('img');
            img.src = data.image.url;
            img.alt = data.image.name || 'Upload';
            img.style.cssText = 'width:90px;height:70px;object-fit:cover;border-radius:4px;cursor:pointer;border:1px solid #ddd;';
            img.onclick = function() { openLightbox(data.image.url); };
            var delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-sm btn-danger design-del-btn';
            delBtn.style.cssText = 'position:absolute;top:-8px;right:-8px;padding:0 6px;font-size:12px;border-radius:50%;z-index:5;';
            delBtn.title = 'Delete this upload';
            delBtn.innerHTML = '✕';
            delBtn.onclick = function(e) {
                e.stopPropagation();
                confirmDeleteDesignImage(data.image.url, type, data.image.name || 'image');
            };
            wrap.appendChild(img);
            wrap.appendChild(delBtn);
            gallery.appendChild(wrap);
            msg.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i>' + data.message + '</span>';
        } else {
            msg.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-circle me-1"></i>' + (data.message || 'Upload failed.') + '</span>';
        }
    })
    .catch(function() {
        msg.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-circle me-1"></i>Network error. Try again.</span>';
    })
    .finally(function() {
        input.value = '';
    });
}

// --- Delete design image (file screenshot / sample color) ---
var pendingDeleteImage = null;
function confirmDeleteDesignImage(url, type, name) {
    pendingDeleteImage = { url: url, type: type, name: name };
    document.getElementById('delImgType').textContent = type === 'sample_color' ? @json($__colorPanel) : 'File Screenshot';
    document.getElementById('deleteDesignReason').value = '';
    document.getElementById('deleteDesignModal').style.display = 'flex';
}
function closeDeleteDesignModal() {
    document.getElementById('deleteDesignModal').style.display = 'none';
    pendingDeleteImage = null;
    pendingDeleteMockup = null;
}
// Dispatcher: routes modal confirm to the right delete flow (design image vs mockup)
function doDeleteModalConfirm(btn) {
    if (pendingDeleteMockup) {
        doDeleteMockup(btn);
    } else {
        doDeleteDesignImage(btn);
    }
}
function doDeleteDesignImage(btn) {
    if (!pendingDeleteImage) return;
    var delType = pendingDeleteImage.type;
    var delUrl = pendingDeleteImage.url;
    var reason = document.getElementById('deleteDesignReason').value.trim();
    var fd = new FormData();
    fd.append('type', delType);
    fd.append('url', delUrl);
    fd.append('reason', reason);

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Deleting...';

    fetch('{{ route("sales.prototype.delete-design-image", $sale->id) }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('[name="csrf-token"]').content,
            'Accept': 'application/json'
        },
        body: fd
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-trash-alt me-1"></i>Delete';
        closeDeleteDesignModal();
        if (data.success) {
            var galleryId = delType === 'sample_color' ? 'colorShotsGallery' : 'fileShotsGallery';
            var gallery = document.getElementById(galleryId);
            if (gallery) {
                var wraps = gallery.querySelectorAll('div[style*="position:relative"]');
                wraps.forEach(function(w) {
                    var img = w.querySelector('img');
                    if (img && img.src === delUrl) w.remove();
                });
                var thumbs = gallery.querySelectorAll('img.design-thumb');
                thumbs.forEach(function(im) {
                    if (im.src === delUrl) im.parentElement.remove();
                });
                if (!gallery.querySelector('img')) {
                    gallery.innerHTML = '<div class="text-muted small">Wala pang upload.</div>';
                }
            }
            var msg = document.getElementById('designUploadMsg');
            if (msg) msg.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i>' + data.message + '</span>';
        } else {
            alert(data.message || 'Delete failed.');
        }
    })
    .catch(function() {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-trash-alt me-1"></i>Delete';
        alert('Network error. Try again.');
    });
}

// === MOCKUP MANAGEMENT (multiple mockups + main cover) ===
function uploadMockup(input) {
    if (!input.files || !input.files[0]) return;
    var file = input.files[0];
    var msg = document.getElementById('mockupUploadMsg');
    var gallery = document.getElementById('mockupsGallery');
    msg.innerHTML = '<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Uploading...</span>';

    var fd = new FormData();
    fd.append('mockup_image', file);

    fetch('{{ route("sales.prototype.upload-mockup", $sale->id) }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('[name="csrf-token"]').content,
            'Accept': 'application/json'
        },
        body: fd
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            if (gallery.querySelector('.text-muted.small')) gallery.innerHTML = '';
            var wrap = document.createElement('div');
            wrap.style.cssText = 'position:relative;display:inline-block;';
            wrap.className = 'mockup-item';
            var img = document.createElement('img');
            img.src = data.image.url;
            img.alt = data.image.name || 'Mockup';
            img.className = 'mockup-thumb';
            img.style.cssText = 'width:110px;height:90px;object-fit:cover;border-radius:6px;cursor:pointer;border:1px solid #ddd;';
            img.onclick = function() { openLightbox(data.image.url); };
            var actions = document.createElement('div');
            actions.className = 'd-flex gap-1 mt-1';
            if (data.image.is_main) {
                actions.innerHTML = '<span class="text-success small fw-semibold" style="font-size:11px;"><i class="fas fa-check-circle"></i> Main cover</span>';
            } else {
                var btnMain = document.createElement('button');
                btnMain.type = 'button';
                btnMain.className = 'btn btn-sm btn-outline-success';
                btnMain.style.cssText = 'padding:1px 8px;font-size:11px;';
                btnMain.textContent = 'Set as Main';
                btnMain.onclick = function() { setMainMockup(data.image.url, btnMain); };
                actions.appendChild(btnMain);
            }
            var delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-sm btn-outline-danger';
            delBtn.style.cssText = 'padding:1px 8px;font-size:11px;margin-left:auto;';
            delBtn.textContent = '✕';
            delBtn.title = 'Delete mockup';
            delBtn.onclick = function(e) {
                e.stopPropagation();
                confirmDeleteMockup(data.image.url, data.image.name || 'Mockup');
            };
            actions.appendChild(delBtn);
            wrap.appendChild(img);
            wrap.appendChild(actions);
            gallery.appendChild(wrap);
            refreshMockupDeleteState();
            msg.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i>' + data.message + '</span>';
        } else {
            msg.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-circle me-1"></i>' + (data.message || 'Upload failed.') + '</span>';
        }
    })
    .catch(function() {
        msg.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-circle me-1"></i>Network error. Try again.</span>';
    })
    .finally(function() {
        input.value = '';
    });
}

var pendingSetMainUrl = null;
function setMainMockup(url, btn) {
    pendingSetMainUrl = url;
    var preview = document.getElementById('setMainPreview');
    preview.src = url;
    preview.style.display = '';
    document.getElementById('setMainConfirmBtn').disabled = false;
    document.getElementById('setMainConfirmBtn').innerHTML = '<i class="fas fa-star me-1"></i>Set as Main';
    document.getElementById('setMainModal').style.display = 'flex';
}
function closeSetMainModal() {
    document.getElementById('setMainModal').style.display = 'none';
    pendingSetMainUrl = null;
}
function doSetMainMockup(btn) {
    if (!pendingSetMainUrl) return;
    var url = pendingSetMainUrl;
    var fd = new FormData();
    fd.append('url', url);

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';

    fetch('{{ route("sales.prototype.set-main-mockup", $sale->id) }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('[name="csrf-token"]').content,
            'Accept': 'application/json'
        },
        body: fd
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            location.reload();
        } else {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-star me-1"></i>Set as Main';
            alert(data.message || 'Failed to update main cover.');
        }
    })
    .catch(function() {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-star me-1"></i>Set as Main';
        alert('Network error. Try again.');
    });
}

var pendingDeleteMockup = null;
function confirmDeleteMockup(url, name) {
    pendingDeleteMockup = { url: url, name: name };
    document.getElementById('delImgType').textContent = 'mockup';
    document.getElementById('deleteDesignReason').value = '';
    document.getElementById('deleteDesignModal').style.display = 'flex';
}
// Refresh delete button visibility: hide when only 1 mockup remains
function refreshMockupDeleteState() {
    var gallery = document.getElementById('mockupsGallery');
    if (!gallery) return;
    var items = gallery.querySelectorAll('.mockup-item');
    var canDelete = items.length > 1;
    items.forEach(function(w) {
        var img = w.querySelector('img');
        var actions = w.querySelector('.d-flex.gap-1.mt-1');
        if (!img || !actions) return;
        var delBtn = actions.querySelector('.btn-outline-danger');
        var lockSpan = actions.querySelector('.text-muted.small');
        if (canDelete) {
            if (lockSpan) {
                var url = img.getAttribute('src');
                var name = img.alt || 'Mockup';
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-sm btn-outline-danger';
                btn.style.cssText = 'padding:1px 8px;font-size:11px;margin-left:auto;';
                btn.textContent = '✕';
                btn.title = 'Delete mockup';
                btn.onclick = function(e) { e.stopPropagation(); confirmDeleteMockup(url, name); };
                lockSpan.replaceWith(btn);
            }
        } else {
            if (delBtn) {
                var span = document.createElement('span');
                span.className = 'text-muted small';
                span.style.cssText = 'font-size:10px;margin-left:auto;';
                span.title = 'Hindi pwedeng burahin ang nag-iisang mockup — mag-upload muna ng bago';
                span.innerHTML = '<i class="fas fa-lock me-1"></i>1 lang';
                delBtn.replaceWith(span);
            }
        }
    });
}

function doDeleteMockup(btn) {
    if (!pendingDeleteMockup) return;
    var delUrl = pendingDeleteMockup.url;
    var reason = document.getElementById('deleteDesignReason').value.trim();
    var fd = new FormData();
    fd.append('url', delUrl);
    fd.append('reason', reason);

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Deleting...';

    fetch('{{ route("sales.prototype.delete-mockup", $sale->id) }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('[name="csrf-token"]').content,
            'Accept': 'application/json'
        },
        body: fd
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-trash-alt me-1"></i>Delete';
        closeDeleteDesignModal();
        if (data.success) {
            var gallery = document.getElementById('mockupsGallery');
            if (gallery) {
                gallery.querySelectorAll('.mockup-item').forEach(function(w) {
                    var img = w.querySelector('img');
                    if (img && (img.getAttribute('src') === delUrl || img.src === delUrl || img.src.endsWith(delUrl))) w.remove();
                });
                if (!gallery.querySelector('img')) {
                    gallery.innerHTML = '<div class="text-muted small">Wala pang mockup. Mag-upload para makapili ng main cover.</div>';
                }
                refreshMockupDeleteState();
            }
            var msg = document.getElementById('mockupUploadMsg');
            if (msg) msg.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i>' + data.message + '</span>';
        } else {
            alert(data.message || 'Delete failed.');
        }
    })
    .catch(function() {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-trash-alt me-1"></i>Delete';
        alert('Network error. Try again.');
    });
}
</script>

<style>
/* Confirmation Modal Styles */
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
.cm-spinner {
    display: inline-block;
    width: 14px;
    height: 14px;
    border: 2px solid rgba(255,255,255,0.3);
    border-top-color: #fff;
    border-radius: 50%;
    animation: cmSpin 0.6s linear infinite;
    vertical-align: middle;
    margin-right: 6px;
}
@keyframes cmSpin {
    to { transform: rotate(360deg); }
}
</style>
<script>
// ===== Production Slip Modal (ported from kanban) =====
var psSaleId = {{ $sale->id }};
var psCanEdit = {{ $canEditProdSlip ? 'true' : 'false' }};
// (2026-11-26, Andrew) AJ Lastima (CMO) — GA column lang ang pwedeng i-tick.
var psCanTickGa = {{ !empty($canTickGaSlip) ? 'true' : 'false' }};

@php $__canVerifyBj = auth()->user() && (auth()->user()->isAdmin() || auth()->user()->isCoo() || auth()->user()->isProdManager() || auth()->user()->isQa() || auth()->user()->isTrimmerQa() || auth()->user()->role === 'manager'); @endphp
window.psCanVerify = {{ $__canVerifyBj ? 'true' : 'false' }};

var psCurrentUserName = @json(auth()->user()->name ?? '');

function psItemChk(saleId, itemIdx, done) {
    if (!psCanEdit) {
        return '<input type="checkbox" class="chk" disabled ' + (done ? 'checked' : '') + '>';
    }
    return '<input type="checkbox" class="chk" ' + (done ? 'checked' : '') + ' onchange="toggleProdItem(' + saleId + ', ' + itemIdx + ', this.checked)">';
}
function psChk(saleId, itemIdx, field, checked, scope, count) {
    // GA-only accounts: GA checkbox lang ang bukas; QA1/QA2 at counts read-only.
    var dis = !psCanEdit;
    if (!psCanEdit && psCanTickGa) {
        dis = (field !== 'ga_done');
    }
    var cb = '<input type="checkbox"'
        + (dis ? ' disabled' : ' onchange="toggleProdCheck(' + saleId + ', ' + itemIdx + ', \'' + field + '\', this.checked, \'' + (scope || 'main') + '\')"')
        + ' ' + (checked ? 'checked' : '') + '>';
    // Extra optional number box (hal. QA1/QA2 pirasong tapos). Ipinapasa lang kapag may `count` arg.
    if (count === undefined || count === null) return cb;
    var numField = field.replace(/_done$/, '_count');
    var val = (count === 0 || count) ? count : '';
    var num = '<input type="number" min="0" step="1" value="' + val + '" title="Piraso na tapos"'
        + ' style="width:48px;padding:1px 3px;font-size:11px;text-align:center;"'
        + (dis ? ' disabled' : ' onchange="saveProdCount(' + saleId + ', ' + itemIdx + ', \'' + numField + '\', this.value, \'' + (scope || 'main') + '\')"')
        + '>';
    return '<span style="display:inline-flex;align-items:center;gap:3px;justify-content:center;">' + cb + num + '</span>';
}

// Itala ang bilang ng tapos (hal. QA1: 1 sa 3) — per item, read/write sa parehong items JSON.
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
    .then(function(data) {
        if (!data.success) console.error('Failed to save count', data);
    })
    .catch(function(err) { console.error('Failed to save count', err); });
}


function openProdSlipModal() {
    var modalEl = document.getElementById('prodSlipModal');
    var prodBody = document.getElementById('modalProdSlipBody');
    var addProdBody = document.getElementById('modalAddProdSlipBody');
    var fbBody = document.getElementById('modalFreebieSlipBody');
    if (!modalEl || !prodBody) return;

    // Reset tabs to prodSlip
    var tabs = modalEl.querySelectorAll('.prod-tab');
    tabs.forEach(function(t) {
        t.style.color = '#666';
        t.style.borderBottomColor = 'transparent';
        t.style.fontWeight = '500';
    });
    var prodTab = modalEl.querySelector('.prod-tab[data-tab="prodSlip"]');
    if (prodTab) {
        prodTab.style.color = '#0d6efd';
        prodTab.style.borderBottomColor = '#0d6efd';
        prodTab.style.fontWeight = '600';
    }
    prodBody.style.display = '';
    addProdBody.style.display = 'none';
    if (fbBody) fbBody.style.display = 'none';

    // Clear caches
    prodBody.dataset.loaded = '';
    addProdBody.dataset.loaded = '';
    if (fbBody) fbBody.dataset.loaded = '';

    // Load production slip
    prodBody.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Loading production slip...</p></div>';
    loadProductionSlip(psSaleId);

    // Show modal
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();
}

// Tab switching (no Details tab - we're already on the show page)
document.addEventListener('click', function(e) {
    var tab = e.target.closest('.prod-tab');
    if (!tab || !document.getElementById('prodSlipModal')) return;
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

    var prodBody = document.getElementById('modalProdSlipBody');
    var addProdBody = document.getElementById('modalAddProdSlipBody');
    var fbBody = document.getElementById('modalFreebieSlipBody');

    prodBody.style.display = 'none';
    addProdBody.style.display = 'none';
    if (fbBody) fbBody.style.display = 'none';

    if (tabName === 'addProdSlip') {
        addProdBody.style.display = '';
        if (!addProdBody.dataset.loaded || addProdBody.dataset.saleId !== String(psSaleId)) {
            addProdBody.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Loading additional production slip...</p></div>';
            addProdBody.dataset.loaded = '';
            loadAdditionalProductionSlip(psSaleId);
        }
    } else if (tabName === 'freebieSlip') {
        if (fbBody) {
            fbBody.style.display = '';
            if (!fbBody.dataset.loaded || fbBody.dataset.saleId !== String(psSaleId)) {
                loadFreebieSlipTab(psSaleId);
            }
        }
    } else {
        prodBody.style.display = '';
        if (!prodBody.dataset.loaded || prodBody.dataset.saleId !== String(psSaleId)) {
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
// Polo button: COLLAR = bilang ng piraso kada size band (XS-L / XL-3XL / 4XL-8XL),
// PLUCKET = 2 × kabuuang piraso. Display-side lang, walang DB/schema change.
function caCutBandCounts(entries) {
    var xsl = 0, xl3 = 0, x4x8 = 0, total = 0;
    (entries || []).forEach(function(r) {
        var rank = caSizeOrderRank(caRowSize(r));
        var q = parseInt(r && (r.qty != null ? r.qty : (r.quantity != null ? r.quantity : r.number)), 10);
        if (isNaN(q) || q < 1) q = 1;
        total += q;
        if (rank >= 0 && rank <= 3) xsl += q;          // XS, S, M, L
        else if (rank >= 4 && rank <= 6) xl3 += q;     // XL, 2XL, 3XL
        else if (rank >= 7 && rank <= 11) x4x8 += q;   // 4XL..8XL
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

// (2026-12-09, Andrew) Malaking banner kapag may KNITTED CUFFS / KNITTED COLLAR.
// Binabasa lang ang `knitted` na galing sa server; walang binabago sa checklist.
function knitBanner(labels) {
    if (!labels || !labels.length) return '';
    var h = '<div class="knit-banner">';
    for (var i = 0; i < labels.length; i++) {
        h += '<span class="kb">' + escHtml(labels[i]) + '</span>';
    }
    return h + '</div>';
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
        html += knitBanner(slip.knitted);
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
            html += '<td>' + psItemChk(saleId, itemIdx, done) + ' ' + escHtml(row.part) + '</td>';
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
            html += '<td>' + psItemChk(saleId, itemIdx, done) + ' ' + escHtml(row.part) + '</td>';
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
        html += '</div>';
        html += caCutCountsHtml(partRows, hasRoster ? allRosters : sizes);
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
                html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'ga_done', items[itemIdx] && items[itemIdx].ga_done) + '</td>';
                html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'qa1_done', items[itemIdx] && items[itemIdx].qa1_done, undefined, (items[itemIdx] && items[itemIdx].qa1_count) || '') + '</td>';
                html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'qa2_done', items[itemIdx] && items[itemIdx].qa2_done, undefined, (items[itemIdx] && items[itemIdx].qa2_count) || '') + '</td>';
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
                html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'ga_done', items[itemIdx] && items[itemIdx].ga_done) + '</td>';
                html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'qa1_done', items[itemIdx] && items[itemIdx].qa1_done, undefined, (items[itemIdx] && items[itemIdx].qa1_count) || '') + '</td>';
                html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'qa2_done', items[itemIdx] && items[itemIdx].qa2_done, undefined, (items[itemIdx] && items[itemIdx].qa2_count) || '') + '</td>';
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
    var additionalCommentsMap = {};
    try { additionalCommentsMap = JSON.parse(data.additional_comments || '{}'); } catch(e) { additionalCommentsMap = {}; }
    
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
            html += knitBanner(prod.knitted);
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
                // (2026-11-22) HUWAG nang i-sort ayon sa size dito — ang Excel ay
                // nasa original (alphabetical) order, at iyon ang dapat lumabas.
                // Doble ang header (POSITION | POSITION)? Ang unang POSITION ay
                // PANGALAN, ang pangalawa ay COMMITTEE/POSITION. Ilagay sa tamang
                // column para hindi mag-mukhang clone ang bawat row.
                var metaCols = prod.columns_meta || [];
                var posLabelCol = (prod.position_label_col !== undefined) ? prod.position_label_col : -1;
                // (2026-11-22) Kung walang columns_meta (luma/normal na slip), hulaan
                // ang role ng bawat column mula sa header text para tama ang LABEL
                // at hindi lumabas na "COL 4" ang SIZE.
                if (!metaCols.length) {
                    var _firstCols = null;
                    for (var _fi = 0; _fi < rosterData.length; _fi++) {
                        if (rosterData[_fi].columns) { _firstCols = rosterData[_fi].columns; break; }
                    }
                    if (_firstCols) {
                        var _pairArr = Array.isArray(_firstCols) && _firstCols.length && Array.isArray(_firstCols[0]);
                        var _n = _pairArr ? _firstCols.length : Object.keys(_firstCols).length;
                        var _posSeen = 0;
                        for (var _ci2 = 0; _ci2 < _n; _ci2++) {
                            var _h = _pairArr ? String(_firstCols[_ci2][0] || '') : Object.keys(_firstCols)[_ci2];
                            var _hu = _h.toUpperCase().trim().replace(/\s*#\d+$/, '');
                            if (_hu === 'POSITION' || _hu === 'NAME' || _hu === 'SURNAME') {
                                _posSeen++;
                                if (posLabelCol < 0 && _posSeen === 2) posLabelCol = _ci2;
                            }
                            metaCols.push({header: _h, css: ''});
                        }
                    }
                }
                html += '<table class="roster-table" style="width:100%;font-size:9pt;border-collapse:collapse;">';
                html += '<thead><tr><th>#</th>';
                if (hasExcelCols) {
                    // Kung doble ang Excel header (POSITION | POSITION), pangalanan
                    // nang tama: una = NAME, pangalawa = POSITION/COMMITTEE.
                    var _addHasPos = false;
                    for (var _mi = 0; _mi < rosterData.length; _mi++) {
                        var _cm = rosterData[_mi].columns;
                        if (Array.isArray(_cm) && _cm.length > 1) {
                            var _h0 = String(_cm[0] && _cm[0][0] || '').toUpperCase();
                            var _h1 = String(_cm[1] && _cm[1][0] || '').toUpperCase();
                            if ((_h0 === 'POSITION' || _h0 === 'NAME') && _h1 === _h0) { _addHasPos = true; }
                            break;
                        }
                    }
                    // GAMITIN ANG columns_meta para sa header (totoong role ng bawat
                    // column). Kung walang meta, fallback sa allColHeaders.
                    var _hdrSrc = (typeof metaCols !== 'undefined' && metaCols.length) ? metaCols.map(function(m){ return m.header; }) : allColHeaders;
                    _hdrSrc.forEach(function(h, hi) {
                        var label = String(h).replace(/\s*#\d+$/, '');
                        if (_addHasPos && hi === 0) label = (label.toUpperCase() === 'POSITION' ? 'NAME' : label);
                        else if (_addHasPos && hi === 1) label = 'POSITION';
                        html += '<th>' + escHtml(label) + '</th>';
                    });
                    // (2026-11-22) Kulang ang `<th>` kapag hindi tugma ang bilang
                    // ng header at cell. Idagdag/alisin para pantay sila — kundi
                    // lumilipat ang GA/QA1/QA2 sa maling column at may checkbox
                    // na nagmumukhang nawawala (sale 638).
                    var _thCount = _hdrSrc.length;
                    var _tdCount = 0;
                    if (rosterData.length) {
                        var _c0 = rosterData[0].columns;
                        if (Array.isArray(_c0)) _tdCount = _c0.length;
                        else if (_c0) _tdCount = Object.keys(_c0).length;
                    }
                    for (var _k = _thCount; _k < _tdCount; _k++) {
                        // Kunin ang totoong header mula sa columns kung meron
                        var _hdrK = '';
                        if (rosterData.length) {
                            var _ck = rosterData[0].columns;
                            if (Array.isArray(_ck) && _ck[_k]) _hdrK = _ck[_k][0] || '';
                            else if (_ck && !Array.isArray(_ck)) _hdrK = Object.keys(_ck)[_k] || '';
                        }
                        _hdrK = String(_hdrK).replace(/\s*#\d+$/, '') || ('COL ' + (_k + 1));
                        // Doble ang POSITION? pangalanan: una NAME, pangalawa POSITION
                        if (_addHasPos && _k === 0) _hdrK = 'NAME';
                        else if (_addHasPos && _k === 1) _hdrK = 'POSITION';
                        html += '<th>' + escHtml(_hdrK) + '</th>';
                    }
                } else {
                    html += '<th>NAME</th><th>SIZE</th><th>QTY</th>';
                }
                html += '<th>GA</th><th>QA1</th><th>QA2</th></tr></thead>';
                html += '<tbody>';
                var addChkItems = (data.checklist && data.checklist.items) ? data.checklist.items : [];
                var rosterItemIdx = prod.roster_item_idx || [];
                function _cellAt(item, ci) {
                    if (!item.columns) return '';
                    if (Array.isArray(item.columns)) {
                        if (Array.isArray(item.columns[0])) return (item.columns[ci] !== undefined) ? item.columns[ci][1] : '';
                        return '';
                    }
                    var ks = Object.keys(item.columns);
                    return (ks[ci] !== undefined) ? item.columns[ks[ci]] : '';
                }
                // Kung sinimulan sa gitna ang loop (o may nawawalang column),
                // huwag mawala ang SIZE/QTY: kunin mula sa roster entry mismo.
                function _cellFor(item, ci, hdr) {
                    var h = String(hdr || '').toUpperCase().replace(/\s*#\d+$/, '');
                    if (h.indexOf('SIZE') >= 0) {
                        return item.size ? item.size : _cellAt(item, ci);
                    }
                    if (h === 'QTY' || h === 'QUANTITY' || h === 'COUNT') {
                        var q = (item.qty != null) ? item.qty : ((item.number != null) ? item.number : '');
                        return (q === '' || q == null) ? _cellAt(item, ci) : q;
                    }
                    return _cellAt(item, ci);
                }
                function _headerAt(ci) {
                    if (metaCols[ci]) return metaCols[ci].header;
                    return allColHeaders[ci] !== undefined ? allColHeaders[ci] : ('COL ' + (ci + 1));
                }
                rosterData.forEach(function(r, origRi) {
                    var rowItem = (rosterItemIdx[origRi] !== undefined) ? rosterItemIdx[origRi] : -1;
                    html += '<tr>';
                    html += '<td style="text-align:center;">' + (origRi + 1) + '</td>';
                    if (hasExcelCols) {
                        // (2026-11-22) Kung gumagamit ng columns_meta, isagawa ang
                        // loop sa PAREHONG bilang ng columns (header = row cells).
                        // Dati, kapag kulang ang columns[] ng isang row, kulang din
                        // ang <td> kaya lumilipat ang GA/QA1/QA2 sa maling column.
                        var nCols = Math.max(metaCols.length, allColHeaders.length, (r.columns ? r.columns.length : 0), 1);
                        while (nCols > 1 && !_cellFor(r, nCols - 1, metaCols[nCols-1] ? metaCols[nCols-1].header : allColHeaders[nCols-1])
                               && !(metaCols[nCols-1] && String(metaCols[nCols-1].header).toUpperCase().match(/SIZE|QTY/))) {
                            nCols--;   // alisin ang sumobrang blankong dulo
                        }
                        for (var ci = 0; ci < nCols; ci++) {
                            var v = _cellFor(r, ci, metaCols[ci] ? metaCols[ci].header : allColHeaders[ci]);
                            // Kung ito ang POSITION label column at may tao sa
                            // name column, hindi na kailangang ulitin ang pangalan.
                            if (ci === posLabelCol) {
                                var nameVal = _cellAt(r, ci - 1);
                                if (v && nameVal && String(v).toUpperCase() === String(nameVal).toUpperCase()) v = '';
                            }
                            html += '<td>' + escHtml(v) + '</td>';
                        }
                    } else {
                        html += '<td>' + escHtml(r.name || '') + (r.number ? ' - ' + r.number : '') + '</td>';
                        html += '<td>' + escHtml(r.size || '') + '</td>';
                        html += '<td style="text-align:center;">' + (r.qty || 1) + '</td>';
                    }
                    html += '<td style="text-align:center;">' + psChk(saleId, rowItem, 'ga_done', addChkItems[rowItem] && addChkItems[rowItem].ga_done, 'add') + '</td>';
                    html += '<td style="text-align:center;">' + psChk(saleId, rowItem, 'qa1_done', addChkItems[rowItem] && addChkItems[rowItem].qa1_done, 'add', (addChkItems[rowItem] && addChkItems[rowItem].qa1_count) || '') + '</td>';
                    html += '<td style="text-align:center;">' + psChk(saleId, rowItem, 'qa2_done', addChkItems[rowItem] && addChkItems[rowItem].qa2_done, 'add', (addChkItems[rowItem] && addChkItems[rowItem].qa2_count) || '') + '</td>';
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
                    html += '<tr>';
                    html += '<td>' + escHtml(s.size || '') + '</td>';
                    html += '<td style="text-align:center;">' + (s.qty || s.quantity || 0) + '</td>';
                    html += '<td style="text-align:center;">' + psChk(saleId, sItem, 'ga_done', addChkItemsS[sItem] && addChkItemsS[sItem].ga_done, 'add') + '</td>';
                    html += '<td style="text-align:center;">' + psChk(saleId, sItem, 'qa1_done', addChkItemsS[sItem] && addChkItemsS[sItem].qa1_done, 'add', (addChkItemsS[sItem] && addChkItemsS[sItem].qa1_count) || '') + '</td>';
                    html += '<td style="text-align:center;">' + psChk(saleId, sItem, 'qa2_done', addChkItemsS[sItem] && addChkItemsS[sItem].qa2_done, 'add', (addChkItemsS[sItem] && addChkItemsS[sItem].qa2_count) || '') + '</td>';
                    html += '</tr>';
                });
                html += '</tbody></table>';
            } else {
                html += '<div style="text-align:center;padding:8px;font-size:9pt;color:#999;">No items</div>';
            }
            html += '</td></tr></table>';
            html += '<div class="divider"></div>';
            html += psProjectCommentsHtml(saleId, prod.item_id, additionalCommentsMap);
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
            html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'ga_done', items[itemIdx] && items[itemIdx].ga_done) + '</td>';
            html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'qa1_done', items[itemIdx] && items[itemIdx].qa1_done, undefined, (items[itemIdx] && items[itemIdx].qa1_count) || '') + '</td>';
            html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'qa2_done', items[itemIdx] && items[itemIdx].qa2_done, undefined, (items[itemIdx] && items[itemIdx].qa2_count) || '') + '</td>';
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
            html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'ga_done', items[itemIdx] && items[itemIdx].ga_done) + '</td>';
            html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'qa1_done', items[itemIdx] && items[itemIdx].qa1_done, undefined, (items[itemIdx] && items[itemIdx].qa1_count) || '') + '</td>';
            html += '<td style="text-align:center;">' + psChk(saleId, itemIdx, 'qa2_done', items[itemIdx] && items[itemIdx].qa2_done, undefined, (items[itemIdx] && items[itemIdx].qa2_count) || '') + '</td>';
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
    html += psCommentsHtml(saleId, chk);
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

// Counter buttons for production slip comments (FRT/BCK/LS/RS)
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

function verifyComment(saleId, idx) {
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var comments = [];
        try { comments = JSON.parse(data.checklist.ga_notes || '[]'); } catch(e) {}
        if (!Array.isArray(comments) || idx < 0 || idx >= comments.length) return;
        if (!comments[idx].done) { showToast('Hintayin muna ang GA bago mag-verify.', 'warning'); return; }
        if (comments[idx].verified) { showToast('Verified na ito.', 'info'); return; }
        var now = new Date();
        var pad = function(n) { return (n < 10 ? '0' : '') + n; };
        comments[idx].verified = true;
        comments[idx].verified_by = window.psCurrentUserName || 'Unknown';
        comments[idx].verified_at = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());

        return fetch('/api/production/checklist/' + saleId + '/save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
            },
            body: JSON.stringify({ ga_notes: JSON.stringify(comments) })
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

function verifyProjectComment(saleId, itemId, idx) {
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var comments = [];
        var map = {};
        try { map = JSON.parse(data.checklist.additional_comments || '{}'); } catch(e) { map = {}; }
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
            body: JSON.stringify({ additional_comments: JSON.stringify(map) })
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

// Render the full comments section (list + done/deleted history + input) for a production slip
function psCommentsHtml(saleId, chk) {
    var h = '';
    var comments = (chk.ga_notes || '').trim();
    var active = [];
    var done = [];
    var deleted = [];
    if (comments) {
        try { comments = JSON.parse(comments); } catch(e) { comments = []; }
        if (Array.isArray(comments)) {
            comments.forEach(function(c, idx) {
                if (c && c.deleted) deleted.push({c: c, idx: idx});
                else if (c && c.done && c.verified) done.push({c: c, idx: idx});
                else active.push({c: c, idx: idx});
            });
        }
    }
    h += '<div style="margin-top:10px;"><strong style="font-size:11pt;">Comments</strong></div>';
    h += '<div id="ps-comments-' + saleId + '" class="ps-comment-list">';
    active.forEach(function(o) {
        var c = o.c;
        h += '<div class="ps-comment-entry">';
        h += psBjButtons(c, 'markCommentDone(' + saleId + ',' + o.idx + ')', 'verifyComment(' + saleId + ',' + o.idx + ')');
        h += '<span class="ps-comment-text">' + escHtml(c.text) + ' <span class="time">' + escHtml(c.at) + '</span></span>';
        h += (c.done && !c.verified) ? '<span class="ps-bj-wait" title="Na-done na ng GA — hinihintay ang QA verification">⏳ waiting QA</span>' : '';
        if (psCanEdit) {
            h += '<button type="button" class="ps-comment-del" onclick="askDeleteComment(' + saleId + ',' + o.idx + ')" title="Delete comment">✕</button>';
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
    if (psCanEdit) {
        h += '<div class="ps-comment-input">';
        h += '<input type="text" id="ps-comment-input-' + saleId + '" placeholder="Comment note (e.g. ANDREA)..." onkeydown="if(event.key===\'Enter\')addComment(' + saleId + ')">';
        h += '<button onclick="addComment(' + saleId + ')">Send</button></div>';
        if (psCountsAllowed(saleId)) {
            h += '<div class="ps-count-row">';
            h += '<span class="ps-count-label">Parts:</span>';
            h += '<button type="button" class="ps-count-btn" onclick="bumpCount(' + saleId + ',\'FRT\')" title="Click to count Front">FRT <b id="ps-cnt-FRT-' + saleId + '">0</b></button>';
            h += '<button type="button" class="ps-count-btn" onclick="bumpCount(' + saleId + ',\'BCK\')" title="Click to count Back">BCK <b id="ps-cnt-BCK-' + saleId + '">0</b></button>';
            h += '<button type="button" class="ps-count-btn" onclick="bumpCount(' + saleId + ',\'LS\')" title="Click to count Left Sleeve">LS <b id="ps-cnt-LS-' + saleId + '">0</b></button>';
            h += '<button type="button" class="ps-count-btn" onclick="bumpCount(' + saleId + ',\'RS\')" title="Click to count Right Sleeve">RS <b id="ps-cnt-RS-' + saleId + '">0</b></button>';
            h += '<button type="button" class="ps-count-clear" onclick="resetCounts(' + saleId + ')" title="Reset counts">↺</button>';
            h += '</div>';
        }
    }
    return h;
}

// Render comments section for a specific additional project card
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

function psProjectCommentsHtml(saleId, itemId, map) {
    var h = '';
    var key = saleId + '_' + itemId;
    var comments = (map && map[String(itemId)]) || [];
    if (!Array.isArray(comments)) comments = [];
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
    h += '<div id="ps-proj-comments-' + key + '" class="ps-comment-list">';
    active.forEach(function(o) {
        var c = o.c;
        h += '<div class="ps-comment-entry">';
        h += psBjButtons(c, 'markProjectCommentDone(' + saleId + ',' + idArg + ',' + o.idx + ')', 'verifyProjectComment(' + saleId + ',' + idArg + ',' + o.idx + ')');
        h += '<span class="ps-comment-text">' + escHtml(c.text) + ' <span class="time">' + escHtml(c.at) + '</span></span>';
        h += (c.done && !c.verified) ? '<span class="ps-bj-wait" title="Na-done na ng GA — hinihintay ang QA verification">⏳ waiting QA</span>' : '';
        if (psCanEdit) {
            h += '<button type="button" class="ps-comment-del" onclick="askDeleteComment(' + saleId + ',' + o.idx + ',' + idArg + ')" title="Delete comment">✕</button>';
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
    if (psCanEdit) {
        h += '<div class="ps-comment-input">';
        h += '<input type="text" id="ps-proj-input-' + key + '" placeholder="Comment note (e.g. ANDREA)..." onkeydown="if(event.key===\'Enter\')addProjectComment(' + saleId + ',' + idArg + ')">';
        h += '<button onclick="addProjectComment(' + saleId + ',' + idArg + ')">Send</button></div>';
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
    var addBody = document.getElementById('modalAddProdSlipBody');
    if (prodBody && prodBody.dataset.saleId == saleId && prodBody.style.display !== 'none') {
        loadProductionSlip(saleId);
    } else if (addBody && addBody.dataset.saleId == saleId && addBody.style.display !== 'none') {
        loadAdditionalProductionSlip(saleId);
    } else {
        loadProductionSlip(saleId);
        loadAdditionalProductionSlip(saleId);
    }
}

// QA: mark a comment's backjob as done (moves to Done history with who/when)
function markCommentDone(saleId, idx) {
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var comments = [];
        try { comments = JSON.parse(data.checklist.ga_notes || '[]'); } catch(e) {}
        if (!Array.isArray(comments) || idx < 0 || idx >= comments.length) return;
        var now = new Date();
        var pad = function(n) { return (n < 10 ? '0' : '') + n; };
        comments[idx].done = true;
        comments[idx].done_by = window.psCurrentUserName || 'Unknown';
        comments[idx].done_at = pad(now.getMonth()+1) + '/' + pad(now.getDate()) + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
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
            showToast('Failed to update comment.', 'danger');
        }
    })
    .catch(function(err) { console.error('Failed to mark comment done', err); });
}

// QA: mark a project comment's backjob as done (Additional tab per-project)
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

// QA: mark a project comment's backjob as done (Additional tab per-project)
function markProjectCommentDone(saleId, itemId, idx) {
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var map = {};
        try { map = JSON.parse(data.checklist.additional_comments || '{}'); } catch(e) { map = {}; }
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
            body: JSON.stringify({additional_comments: JSON.stringify(map)})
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
    .catch(function(err) { console.error('Failed to mark project comment done', err); });
}

function addComment(saleId) {
    var input = document.getElementById('ps-comment-input-' + saleId);
    if (!input) return;
    var note = input.value.trim();
    var counts = (window.psCounts && window.psCounts[saleId]) || {};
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
    resetCounts(saleId);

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

// Add a comment to a specific additional project card (Additional tab)
function addProjectComment(saleId, itemId) {
    var key = saleId + '_' + itemId;
    var input = document.getElementById('ps-proj-input-' + key);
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

    // Get current checklist to append to this project's comments
    fetch('/api/production/checklist/' + saleId)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        var map = {};
        try { map = JSON.parse(data.checklist.additional_comments || '{}'); } catch(e) { map = {}; }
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
            body: JSON.stringify({additional_comments: JSON.stringify(map)})
        });
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            // Add comment to the list without reloading
            var list = document.getElementById('ps-proj-comments-' + key);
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
        console.error('Failed to add project comment', err);
    })
    .finally(function() {
        if (input) input.disabled = false;
    });
}


function escHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function openFeedbackModal() {
    document.getElementById('feedbackModal').style.display = 'flex';
}
function closeFeedbackModal() {
    document.getElementById('feedbackModal').style.display = 'none';
}
function submitFeedback() {
    var form = document.getElementById('feedbackForm');
    var cat = form.querySelector('[name=category]').value;
    var msg = form.querySelector('[name=message]').value.trim();
    var toUser = form.querySelector('[name=to_user_id]') ? form.querySelector('[name=to_user_id]').value : '';
    if (!msg) { alert('Please enter a message.'); return; }
    var btn = event.target;
    btn.disabled = true;
    fetch('{{ route('sales.prototype.production-feedback.store', $sale->id) }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content,
            'Accept': 'application/json'
        },
        body: JSON.stringify({category: cat, message: msg, to_user_id: toUser})
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            closeFeedbackModal();
            location.reload();
        } else {
            alert(data.message || 'Failed to send feedback.');
            btn.disabled = false;
        }
    })
    .catch(function() { alert('Request failed.'); btn.disabled = false; });
}
function updateFeedbackStatus(feedbackId, status) {
    var ack = '';
    if (status === 'acknowledged') {
        ack = prompt('Mag-iwan ng acknowledgement note bago i-acknowledge ang feedback:');
        if (ack === null) return; // cancelled
        ack = ack.trim();
        if (!ack) { alert('Kailangan ng acknowledgement note para i-acknowledge.'); return; }
    }
    fetch('{{ route('sales.prototype.production-feedback.status', 'FEEDBACK_ID') }}'.replace('FEEDBACK_ID', feedbackId), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content,
            'Accept': 'application/json'
        },
        body: JSON.stringify({status: status, acknowledgement: ack})
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) { location.reload(); }
        else { alert(data.message || 'Failed to update.'); }
    })
    .catch(function() { alert('Request failed.'); });
}

/* ===== Freebie Slip tab (Production Slip modal) — GA/QA/Manager Done checkboxes ===== */
var FREEBIE_PENDING_TPL = '{{ route('sales.prototype.freebie.pending', 'SALE_ID') }}';
var FREEBIE_CHECK_TPL = '{{ route('sales.prototype.freebie.check', 'REQUEST_ID') }}';

function loadFreebieSlipTab(saleId) {
    var body = document.getElementById('modalFreebieSlipBody');
    if (!body) return;
    saleId = saleId || (typeof psSaleId !== 'undefined' ? psSaleId : null);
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
        if (typeof FREEBIE_REFRESH === 'function') FREEBIE_REFRESH();
    })
    .catch(function() { el.disabled = false; el.checked = !checked; alert('Request failed.'); });
}

/* ================= Freebie Slips ================= */
var FREEBIE_SALE_ID = {{ $sale->id }};

function loadFreebies() {
    var container = document.getElementById('freebiesContainer');
    if (!container) return;
    fetch('{{ route('sales.prototype.freebie.pending', $sale->id) }}')
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.error) {
                container.innerHTML = '<div class="text-muted" style="font-size:13px;"><i class="fas fa-info-circle"></i> ' + data.error + '</div>';
                return;
            }
            var addBtn = document.getElementById('btnAddFreebie');
            if (addBtn && data.can_request) { addBtn.style.display = ''; }

            var reqs = data.requests || [];
            if (reqs.length === 0) {
                container.innerHTML = '<div class="text-muted" style="font-size:13px;"><i class="fas fa-info-circle"></i> No freebie requests for this sale.</div>';
                return;
            }

            var html = '';
            reqs.forEach(function(r) {
                var statusBadge = '';
                if (r.status === 'pending') {
                    statusBadge = '<span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>Pending Approval</span>';
                } else if (r.status === 'approved') {
                    statusBadge = '<span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Approved</span>';
                } else {
                    statusBadge = '<span class="badge bg-danger"><i class="fas fa-times-circle me-1"></i>Rejected</span>';
                }

                var slipBadge = '';
                if (r.slip_status === 'open') {
                    slipBadge = '<span class="badge bg-primary"><i class="fas fa-file-alt me-1"></i>Freebie Slip Open</span>';
                } else if (r.slip_status === 'done') {
                    slipBadge = '<span class="badge" style="background:#059669;color:#fff;"><i class="fas fa-check-double me-1"></i>Slip Done' + (r.done_by_name ? ' · ' + r.done_by_name : '') + '</span>';
                }

                var itemsHtml = '';
                (r.items || []).forEach(function(it) {
                    itemsHtml += '<div class="d-flex align-items-start gap-2 py-1">';
                    itemsHtml += '<span class="badge bg-secondary">' + it.quantity + '×</span>';
                    itemsHtml += '<div class="flex-grow-1">';
                    itemsHtml += '<div>' + it.description + (it.purpose ? ' <span class="text-muted small">(' + it.purpose + ')</span>' : '') + '</div>';
                    if (it.reference_image_url) {
                        itemsHtml += '<a href="javascript:void(0)" class="small text-primary" onclick="openLightbox(\'' + escHtml(it.reference_image_url) + '\')"><i class="fas fa-image me-1"></i>Reference image</a>';
                    }
                    itemsHtml += '</div></div>';
                });

                var actionBtns = '';
                if (r.status === 'pending' && data.can_approve) {
                    actionBtns = '<div class="mt-2 d-flex gap-2">' +
                        '<button class="btn btn-sm btn-success" onclick="approveFreebie(' + r.id + ')"><i class="fas fa-check me-1"></i>Approve</button>' +
                        '<button class="btn btn-sm btn-outline-danger" onclick="rejectFreebie(' + r.id + ')"><i class="fas fa-times me-1"></i>Reject</button>' +
                        '</div>';
                }
                if (r.status === 'approved' && r.slip_status === 'open' && data.can_done) {
                    actionBtns = '<div class="mt-2">' +
                        '<button class="btn btn-sm" style="background:#059669;color:#fff;" onclick="doneFreebie(' + r.id + ')"><i class="fas fa-check-double me-1"></i>Mark Slip Done</button>' +
                        '</div>';
                }

                var rejectReason = (r.status === 'rejected' && r.rejection_reason)
                    ? '<div class="small text-danger mt-1"><i class="fas fa-info-circle me-1"></i>Reason: ' + r.rejection_reason + '</div>'
                    : '';

                html += '<div class="border rounded p-2 mb-2" style="border-color:#e5e7eb !important;font-size:13px;">';
                html += '<div class="d-flex justify-content-between align-items-start flex-wrap gap-1">';
                html += '<div>' + statusBadge + ' ' + slipBadge;
                html += '<div class="text-muted small mt-1">#' + r.id + ' · by ' + (r.requested_by_name || 'Unknown') + ' · ' + r.age_hours + 'h ago';
                if (r.notes) { html += '<div class="text-muted mt-1 fst-italic">"' + r.notes + '"</div>'; }
                html += '</div></div>';
                html += '<small class="text-muted">' + new Date(r.created_at).toLocaleString() + '</small></div>';
                html += itemsHtml;
                html += actionBtns;
                html += rejectReason;
                html += '</div>';
            });
            container.innerHTML = html;
        })
        .catch(function() {
            container.innerHTML = '<div class="text-danger" style="font-size:13px;">Failed to load freebie requests.</div>';
        });
}

function openFreebieModal() {
    document.getElementById('freebieItemsContainer').innerHTML = '';
    document.getElementById('freebieNotes').value = '';
    document.getElementById('freebieError').style.display = 'none';
    addFreebieRow();
    new bootstrap.Modal(document.getElementById('freebieModal')).show();
}

function addFreebieRow() {
    var idx = document.querySelectorAll('#freebieItemsContainer .freebie-row').length;
    var div = document.createElement('div');
    div.className = 'freebie-row border rounded p-2 mb-2';
    div.style.cssText = 'border-color:#e5e7eb !important;';
    div.innerHTML = '<div class="d-flex justify-content-between align-items-center mb-1">' +
        '<strong class="small">Item ' + (idx + 1) + '</strong>' +
        '<button type="button" class="btn btn-sm btn-outline-danger" onclick="removeFreebieRow(this)"><i class="fas fa-trash"></i></button>' +
        '</div>' +
        '<div class="row g-2">' +
        '<div class="col-md-5"><input class="form-control form-control-sm freebie-desc" placeholder="Description (e.g. Free tshirt size M)" maxlength="255"></div>' +
        '<div class="col-md-2"><input class="form-control form-control-sm freebie-qty" type="number" min="1" value="1" placeholder="Qty"></div>' +
        '<div class="col-md-5"><input class="form-control form-control-sm freebie-purpose" placeholder="Purpose (optional)" maxlength="500"></div>' +
        '</div>' +
        '<div class="mt-2"><label class="form-label small text-muted mb-1">Reference image (optional)</label>' +
        '<input class="form-control form-control-sm freebie-img" type="file" accept="image/*"></div>';
    document.getElementById('freebieItemsContainer').appendChild(div);
}

function removeFreebieRow(btn) {
    var container = document.getElementById('freebieItemsContainer');
    btn.closest('.freebie-row').remove();
    if (container.children.length === 0) addFreebieRow();
}

function submitFreebieRequest() {
    var rows = document.querySelectorAll('#freebieItemsContainer .freebie-row');
    var formData = new FormData();
    var valid = 0;
    rows.forEach(function(row, i) {
        var desc = row.querySelector('.freebie-desc').value.trim();
        if (!desc) return;
        valid++;
        formData.append('items[' + i + '][description]', desc);
        formData.append('items[' + i + '][quantity]', row.querySelector('.freebie-qty').value || 1);
        formData.append('items[' + i + '][purpose]', row.querySelector('.freebie-purpose').value.trim());
        var img = row.querySelector('.freebie-img');
        if (img.files.length > 0) {
            formData.append('image_' + i, img.files[0]);
        }
    });
    if (valid === 0) {
        document.getElementById('freebieError').textContent = 'Maglagay ng hindi bababa sa isang item na may description.';
        document.getElementById('freebieError').style.display = 'block';
        return;
    }
    formData.append('notes', document.getElementById('freebieNotes').value.trim());

    var btn = document.getElementById('btnSubmitFreebie');
    btn.disabled = true;
    fetch('{{ route('sales.prototype.freebie.request', $sale->id) }}', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content },
        body: formData
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        btn.disabled = false;
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('freebieModal')).hide();
            loadFreebies();
            alert(data.message);
        } else {
            document.getElementById('freebieError').textContent = data.error || 'Failed to submit.';
            document.getElementById('freebieError').style.display = 'block';
        }
    })
    .catch(function() { btn.disabled = false; alert('Request failed.'); });
}

function approveFreebie(id) {
    if (!confirm('Approve freebie request #' + id + '? This will create the Freebie Slip.')) return;
    fetch('{{ route('sales.prototype.freebie.approve', 'REQUEST_ID') }}'.replace('REQUEST_ID', id), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
        },
        body: JSON.stringify({})
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) { loadFreebies(); }
        else { alert(data.error || 'Failed.'); }
    })
    .catch(function() { alert('Request failed.'); });
}

function rejectFreebie(id) {
    var reason = prompt('Ilagay ang dahilan ng pag-reject:');
    if (reason === null) return;
    reason = reason.trim();
    if (!reason) { alert('Kailangan ng dahilan para i-reject.'); return; }
    fetch('{{ route('sales.prototype.freebie.reject', 'REQUEST_ID') }}'.replace('REQUEST_ID', id), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
        },
        body: JSON.stringify({reason: reason})
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) { loadFreebies(); }
        else { alert(data.error || 'Failed.'); }
    })
    .catch(function() { alert('Request failed.'); });
}

function doneFreebie(id) {
    if (!confirm('Mark this Freebie Slip as done?')) return;
    fetch('{{ route('sales.prototype.freebie.done', 'REQUEST_ID') }}'.replace('REQUEST_ID', id), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content
        },
        body: JSON.stringify({})
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) { loadFreebies(); }
        else { alert(data.error || 'Failed.'); }
    })
    .catch(function() { alert('Request failed.'); });
}

document.addEventListener('DOMContentLoaded', function() { loadFreebies(); });

// === SUBCON (Andrew 2026-10-08) ===
function openSubconConfirmModal(){ new bootstrap.Modal(document.getElementById('subconConfirmModal')).show(); }
function openSubconUndoModal(){ new bootstrap.Modal(document.getElementById('subconUndoModal')).show(); }
function submitSubcon(action){
    var btn = action === 'subcon' ? document.getElementById('subconConfirmBtn') : document.getElementById('subconUndoBtn');
    var urls = { 'subcon': '{{ route('sales.prototype.subcon', $sale->id) }}', 'undo-subcon': '{{ route('sales.prototype.undo-subcon', $sale->id) }}' };
    if (btn){ btn.disabled = true; var t = btn.innerHTML; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Please wait...'; }
    var csrf = document.querySelector('meta[name="csrf-token"]');
    fetch(urls[action], { method:'POST', headers:{ 'Content-Type':'application/json', 'X-CSRF-TOKEN': csrf?csrf.content:'', 'Accept':'application/json' }, body: JSON.stringify({}) })
    .then(function(r){ return r.json().catch(function(){return {};}).then(function(d){ return {ok:r.ok,data:d}; }); })
    .then(function(res){
        if (res.ok && res.data.success){ window.location.reload(); }
        else { if (btn){ btn.disabled=false; } alert('⚠️ ' + (res.data.message || 'Failed.')); }
    })
    .catch(function(){ if (btn){ btn.disabled=false; } alert('❌ Network error. Try again.'); });
}


// === REPLACEMENT (Andrew 2026-10-26) ===
var replLookupState = { sale: null, damage: null };
var replLookupTimers = {};
function replDebouncedLookup(type){
    clearTimeout(replLookupTimers[type]);
    replLookupTimers[type] = setTimeout(function(){ replLookup(type); }, 450);
}
function replLookup(type){
    var inputId = type === 'sale' ? 'replSalesNumber' : 'replDamageRef';
    var fbId = type === 'sale' ? 'replSaleFeedback' : 'replDamageFeedback';
    var input = document.getElementById(inputId);
    var fb = document.getElementById(fbId);
    if (!input || !fb) return;
    var q = (input.value || '').trim();
    if (q === '') { fb.innerHTML = ''; replLookupState[type] = null; replUpdateSubmit(); return; }
    fb.innerHTML = '<span class="text-muted"><i class="fas fa-spinner fa-spin"></i> Hinahanap...</span>';
    var url = '{{ route("sales.prototype.replacement.lookup", $sale->id) }}?type=' + encodeURIComponent(type) + '&q=' + encodeURIComponent(q);
    fetch(url, { headers: { 'Accept': 'application/json' } })
        .then(function(r){ return r.json(); })
        .then(function(d){
            if (d.found) {
                replLookupState[type] = d;
                var extra = '';
                if (type === 'damage' && d.sale_number) extra = ' <span class="text-muted">(naka-link sa ' + d.sale_number + ')</span>';
                fb.innerHTML = '✅ <a href="' + d.url + '" target="_blank"><strong>' + d.label + '</strong></a>' + extra;
            } else {
                replLookupState[type] = null;
                fb.innerHTML = '<span style="color:#b45309;">' + (d.message || '⚠️ Walang kaparehas sa system.') + '</span>';
            }
            replUpdateSubmit();
        })
        .catch(function(){
            replLookupState[type] = null;
            fb.innerHTML = '<span style="color:#dc3545;">Lookup failed. Try again.</span>';
            replUpdateSubmit();
        });
}
function replUpdateSubmit(){
    var btn = document.getElementById('replSubmitBtn');
    if (!btn) return;
    btn.disabled = !(replLookupState.sale && replLookupState.damage);
}
function submitReplacementRequest(){
    var btn = document.getElementById('replSubmitBtn');
    if (!btn || btn.disabled) return;
    btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Please wait...';
    var csrf = document.querySelector('meta[name="csrf-token"]');
    fetch('{{ route("sales.prototype.replacement.request", $sale->id) }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf ? csrf.content : '', 'Accept': 'application/json' },
        body: JSON.stringify({
            sales_number: document.getElementById('replSalesNumber').value.trim(),
            damage_reference: document.getElementById('replDamageRef').value.trim()
        })
    }).then(function(r){ return r.json().catch(function(){return {};}).then(function(d){ return { ok: r.ok, data: d }; }); })
      .then(function(res){
          if (res.ok && res.data.success) { window.location.reload(); }
          else {
              btn.disabled = false;
              btn.innerHTML = '<i class="fas fa-paper-plane"></i> Submit for Approval';
              alert('⚠️ ' + (res.data.message || 'Failed.'));
          }
      })
      .catch(function(){
          btn.disabled = false;
          btn.innerHTML = '<i class="fas fa-paper-plane"></i> Submit for Approval';
          alert('❌ Network error. Try again.');
      });
}
function approveReplacement(){
    if (!confirm('I-approve ang replacement? Magiging ZERO ang lahat ng amounts ng order na ito sa dashboards at reports.')) return;
    var btn = document.getElementById('replApproveBtn');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Please wait...'; }
    var csrf = document.querySelector('meta[name="csrf-token"]');
    fetch('{{ route("sales.prototype.replacement.approve", $sale->id) }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf ? csrf.content : '', 'Accept': 'application/json' },
        body: JSON.stringify({})
    }).then(function(r){ return r.json().catch(function(){return {};}).then(function(d){ return { ok: r.ok, data: d }; }); })
      .then(function(res){
          if (res.ok && res.data.success) { window.location.reload(); }
          else { if (btn) { btn.disabled = false; } alert('⚠️ ' + (res.data.message || 'Failed.')); }
      })
      .catch(function(){ if (btn) { btn.disabled = false; } alert('❌ Network error. Try again.'); });
}
function rejectReplacement(){
    var reason = prompt('Reason for rejection (optional):');
    if (reason === null) return;
    var btn = document.getElementById('replRejectBtn');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Please wait...'; }
    var csrf = document.querySelector('meta[name="csrf-token"]');
    fetch('{{ route("sales.prototype.replacement.reject", $sale->id) }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf ? csrf.content : '', 'Accept': 'application/json' },
        body: JSON.stringify({ reason: reason })
    }).then(function(r){ return r.json().catch(function(){return {};}).then(function(d){ return { ok: r.ok, data: d }; }); })
      .then(function(res){
          if (res.ok && res.data.success) { window.location.reload(); }
          else { if (btn) { btn.disabled = false; } alert('⚠️ ' + (res.data.message || 'Failed.')); }
      })
      .catch(function(){ if (btn) { btn.disabled = false; } alert('❌ Network error. Try again.'); });
}

</script>

@endpush
