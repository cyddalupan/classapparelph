@extends('layouts.app')

@section('title', 'Payment Verification')

@push('styles')
<style>
    .payment-card { transition: all 0.2s; border-left: 4px solid #dee2e6; }
    .payment-card.pending { border-left-color: #ffc107; }
    .payment-card.verified { border-left-color: #198754; }
    .payment-card.rejected { border-left-color: #dc3545; }
    .payment-card.down_payment_verified { border-left-color: #0dcaf0; }
    .payment-card.additional_payment_verified { border-left-color: #6f42c1; }
    .payment-card.full_payment_verified { border-left-color: #198754; }
    .payment-card:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.1); transform: translateX(2px); }
    .status-badge { font-size: 0.75rem; padding: 0.25rem 0.6rem; border-radius: 50px; }
    .audit-entry { padding: 0.5rem 0; border-bottom: 1px solid #f0f0f0; }
    .audit-entry:last-child { border-bottom: none; }
    .audit-time { font-size: 0.75rem; color: #999; }
    .modal-xl-custom { max-width: 900px; }
    .verification-sidebar { position: sticky; top: 80px; }
    .section-title { font-weight: 600; color: #333; margin-bottom: 1rem; padding-bottom: 0.5rem; border-bottom: 2px solid #e9ecef; }
    .amount-display { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 0.5rem 0.75rem; margin-top: 0.5rem; display: inline-block; }
    .amount-display .amount-label { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.04em; color: #166534; }
    .amount-display .amount-value { font-size: 1.1rem; font-weight: 700; color: #15803d; }
    .payment-amount-row { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }
    .payment-type-badge { font-size: 0.65rem; padding: 0.2rem 0.5rem; border-radius: 50px; text-transform: uppercase; letter-spacing: 0.03em; }

    /* ================= MOBILE VIEW (<=767.98px) — additive; desktop untouched ================= */
    @media (max-width: 767.98px) {
        /* Reclaim stacked page paddings so cards use the full phone width */
        .page-content:has(> .container-fluid) { padding-left: 8px !important; padding-right: 8px !important; }
        .page-content > .container-fluid { padding-left: 6px; padding-right: 6px; }

        /* Page header: stack title + Cash Flow button */
        .container-fluid > .d-flex.justify-content-between { flex-direction: column; align-items: stretch !important; gap: .5rem; }
        .container-fluid > .d-flex.justify-content-between .btn,
        .container-fluid > .d-flex.justify-content-between > div:last-child { width: 100%; }

        /* Payment card: stack content above the action buttons (fixes the button overflow) */
        .payment-card > .d-flex { flex-direction: column; align-items: stretch !important; }
        .payment-card .flex-grow-1.me-3 { margin-right: 0 !important; }
        .payment-card > .d-flex > .text-end,
        .payment-card > .d-flex > .btn-group { width: 100%; min-width: 0 !important; margin-top: .6rem; text-align: left !important; }

        /* Buttons row: full-width, evenly spread (Verify on top, then the icon group) */
        .payment-card .text-end > .btn,
        .payment-card .text-end > .btn-group { width: 100%; }
        .payment-card .btn-group { display: flex; width: 100%; }
        .payment-card .btn-group > .btn { flex: 1 1 0; }

        /* Right sidebar: no longer sticky on phones */
        .verification-sidebar { position: static; top: auto; }
        #auditLogBody { max-height: none !important; }

        /* Amount chip + badges flow full width */
        .amount-display { display: block; width: 100%; }
        .payment-amount-row { gap: .5rem; }
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-4">
<div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999"></div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Payment Verification</h1>
            <p class="text-muted mb-0">Verify, re-tag, or manage individual payment records</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('sales.verification.duplicates') }}" class="btn btn-outline-danger">
                <i class="fas fa-clone"></i> Duplicate Refs
                @if(!empty($dupRefCount))
                    <span class="badge bg-danger ms-1">{{ $dupRefCount }}</span>
                @endif
            </a>
            <a href="{{ route('sales.cash-flow') }}" class="btn btn-outline-success">
                <i class="fas fa-chart-line"></i> Cash Flow
            </a>
        </div>
    </div>

    {{-- Filter bar (Andrew 2026-10-22) — payment date range + search. Pure client-side, hindi ginagalaw ang queries. --}}
    <form method="GET" action="{{ route('sales.verification') }}" id="pv-form" class="card shadow-sm mb-3">
        <div class="card-body py-3">
            <div class="d-flex flex-wrap align-items-end gap-3">
                <div>
                    <label class="form-label small fw-semibold text-muted mb-1">Payment date — Mula</label>
                    <input type="date" name="pfrom" value="{{ $pvFrom ?? '' }}" class="form-control form-control-sm" id="pv-from" style="min-width:150px;">
                </div>
                <div>
                    <label class="form-label small fw-semibold text-muted mb-1">Hanggang</label>
                    <input type="date" name="pto" value="{{ $pvTo ?? '' }}" class="form-control form-control-sm" id="pv-to" style="min-width:150px;">
                </div>
                <div>
                    <label class="form-label small fw-semibold text-muted mb-1 d-block">Mabilis na pili</label>
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-secondary pv-quick" data-range="today">Today</button>
                        <button type="button" class="btn btn-outline-secondary pv-quick" data-range="yesterday">Kahapon</button>
                        <button type="button" class="btn btn-outline-secondary pv-quick" data-range="7">Last 7 days</button>
                        <button type="button" class="btn btn-outline-secondary pv-quick" data-range="30">Last 30 days</button>
                        <button type="button" class="btn btn-outline-secondary pv-quick" data-range="month">This month</button>
                        <button type="button" class="btn btn-outline-secondary pv-quick" data-range="all">Lahat</button>
                    </div>
                </div>
                <div class="ms-auto" style="min-width:260px;">
                    <label class="form-label small fw-semibold text-muted mb-1">Search</label>
                    <input type="text" class="form-control form-control-sm" id="pv-search"
                           placeholder="Customer, sales #, ref #, account…">
                </div>
                <div>
                    <span class="badge bg-dark" id="pv-count">—</span>
                </div>
            </div>
            <div class="small text-muted mt-2" id="pv-active-filter" style="display:none;"></div>
        </div>
    </form>

    <div class="row g-3">
        <!-- Pending Payments (Left column - wider) -->
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-clock text-warning me-2"></i> Pending Verification</h5>
                    <span class="badge bg-warning rounded-pill">{{ $pendingPayments->count() }}</span>
                </div>
                <div class="card-body p-0">
                    @if($pendingPayments->isEmpty())
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-check-circle fa-3x mb-3 text-success"></i>
                            <p class="mb-0">All caught up! No pending payments.</p>
                        </div>
                    @else
                        <div class="list-group list-group-flush">
                            @foreach($pendingPayments as $payment)
                                @php
                                    // Filter basis: petsa ng BAYAD (hindi created date) — Andrew 2026-10-22
                                    $pvDate = $payment->payment_date ?? null;
                                @endphp
                                <div class="list-group-item payment-card {{ $payment->payment_status }}"
                                     data-payment-id="{{ $payment->id }}"
                                     data-sale-id="{{ $payment->prototype_sale_id }}"
                                     data-pdate="{{ $pvDate ? \Carbon\Carbon::parse($pvDate)->format('Y-m-d') : '' }}"
                                     data-search="{{ strtolower(trim(($payment->customer_name ?? '').' '.($payment->sales_number ?? '').' '.($payment->reference_number ?? '').' '.($payment->account_name ?? ''))) }}">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1 me-3">
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <a href="{{ route('sales.prototype.show', $payment->prototype_sale_id) }}" class="fw-semibold text-decoration-none">
                                                    {{ $payment->customer_name ?? 'Sale #'.$payment->prototype_sale_id }}
                                                </a>
                                                @if($payment->payment_status === 'pending')
                                                    <span class="badge bg-warning status-badge">Pending</span>
                                                @elseif($payment->payment_status === 'rejected')
                                                    <span class="badge bg-danger status-badge">Rejected</span>
                                                @endif
                                                {{-- Sale status (Andrew 2026-10-13): ipakita kung hindi pa approved ang sale --}}
                                                @if(($payment->sale_status ?? null) === 'pending_approval')
                                                    <span class="badge bg-warning text-dark status-badge" title="Hinihintay pa ang approval ng manager (overload) — pwede pa ring i-verify ang bayad."><i class="fas fa-hourglass-half"></i> Awaiting manager approval</span>
                                                @elseif(($payment->sale_status ?? null) === 'cancelled')
                                                    <span class="badge bg-danger status-badge" title="Cancelled na ang sale — hindi na mane-verify ang bayad."><i class="fas fa-ban"></i> Sale cancelled</span>
                                                @elseif(($payment->sale_status ?? null) === 'draft')
                                                    <span class="badge bg-secondary status-badge" title="Draft pa ang sale."><i class="fas fa-pencil-alt"></i> Draft</span>
                                                @endif
                                                <span class="payment-type-badge badge bg-secondary">
                                                    @if($payment->payment_type === 'down_payment') Down Payment
                                                    @elseif($payment->payment_type === 'additional') Additional
                                                    @elseif($payment->payment_type === 'full_payment') Full Payment
                                                    @else {{ $payment->payment_type }}
                                                    @endif
                                                </span>
                                            </div>
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <span class="fw-bold text-success">₱{{ number_format($payment->amount, 2) }}</span>
                                                @if($payment->payment_date)
                                                    <span class="badge bg-success" title="Petsa ng bayad ni client — ito ang base ng filter" style="font-size:.72rem;">
                                                        <i class="fas fa-calendar-check"></i> Bayad: {{ \Carbon\Carbon::parse($payment->payment_date)->format('M d, Y') }}
                                                    </span>
                                                @endif
                                                @if($payment->total_amount)
                                                    <span class="small text-muted">of ₱{{ number_format($payment->total_amount, 2) }} total</span>
                                                @endif
                                            </div>
                                            <div class="small mt-1">
                                                @if($payment->account_name)
                                                    <span class="badge bg-light text-dark me-1">
                                                        <i class="fas fa-user"></i> {{ $payment->account_name }}
                                                    </span>
                                                @endif
                                                @if($payment->reference_number)
                                                    <span class="badge bg-light text-dark me-1">
                                                        <i class="fas fa-hashtag"></i> {{ $payment->reference_number }}
                                                    </span>
                                                @endif
                                                @if(!empty($payment->dup_matches))
                                                    @if(!empty($payment->dup_verified_count))
                                                        <span class="badge bg-danger me-1" title="May katulad nang reference # na NABERIFY na sa ibang sale">
                                                            <i class="fas fa-exclamation-triangle"></i> Duplicate ref (verified)
                                                        </span>
                                                    @endif
                                                    @if(!empty($payment->dup_pending_count))
                                                        <span class="badge bg-warning text-dark me-1" title="May katulad na reference # sa isa pang PENDING pa lang na payment (hindi pa verified)">
                                                            <i class="fas fa-exclamation-triangle"></i> Duplicate ref (pending)
                                                        </span>
                                                    @endif
                                                @endif
                                                @if($payment->payment_date)
                                                    <span class="badge bg-success me-1" title="Petsa ng bayad ni client — ito ang base ng filter" style="font-size:.75rem;">
                                                        <i class="fas fa-calendar-check"></i> Bayad: {{ \Carbon\Carbon::parse($payment->payment_date)->format('M d, Y') }}
                                                    </span>
                                                @endif
                                            </div>
                                            @if(!empty($payment->notes) && $payment->notes !== 'Initial deposit')
                                                <div class="alert alert-warning py-1 px-2 mt-2 mb-0 small">
                                                    <i class="fas fa-sticky-note me-1"></i><strong>Note:</strong> {!! nl2br(e($payment->notes)) !!}
                                                </div>
                                            @endif
                                            <div class="mt-2">
                                                @if($payment->screenshot_path)
                                                    <a href="#" onclick="window.openScreenshot('{{ $payment->screenshot_path }}');return false;" class="text-primary text-decoration-none" title="View Payment Screenshot">
                                                        <i class="fas fa-image me-1"></i> View Screenshot
                                                    </a>
                                                @endif
                                            </div>
                                            @php $pvPHist = $pvPaymentEditHist[$payment->payment_id ?? $payment->id] ?? null; @endphp
                                            @if($pvPHist)
                                                <div class="small mt-2 p-2 rounded" style="background:#e7f6fb;border-left:3px solid #0dcaf0;">
                                                    <i class="fas fa-pen text-info me-1"></i>
                                                    <strong>Ni-edit na</strong> — na-confirm ni <strong>{{ $pvPHist['by'] }}</strong>
                                                    @if($pvPHist['at'])
                                                        · {{ \Carbon\Carbon::parse($pvPHist['at'])->format('M d, g:i A') }}
                                                    @endif
                                                    @if($pvPHist['new'])
                                                        <div class="text-muted mt-1">Nabago: <strong style="color:#055160;">{{ $pvPHist['new'] }}</strong>
                                                            @if($pvPHist['old'])
                                                                <span class="ms-1">(dati: <span class="text-decoration-line-through">{{ $pvPHist['old'] }}</span>)</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                    @if(!empty($pvPHist['remarks']))
                                                        <div class="text-muted fst-italic">"{{ \Illuminate\Support\Str::limit($pvPHist['remarks'], 140) }}"</div>
                                                    @endif
                                                </div>
                                            @endif
                                            <div class="small text-muted mt-1">
                                                <i class="fas fa-clock"></i> Na-post: {{ \Carbon\Carbon::parse($payment->created_at)->format('M d, g:i A') }}
                                            </div>
                                        </div>
                                        <div class="text-end" style="min-width: 100px;">
                                            @if(in_array($payment->sale_status ?? '', ['cancelled', 'draft']))
                                                <span class="badge bg-danger" style="white-space:normal;font-size:.68rem;line-height:1.15;" title="Hindi na mane-verify — {{ $payment->sale_status }} ang sale. I-restore muna sa Rejected & Cancelled page kung kailangan.">
                                                    <i class="fas fa-ban"></i> Hindi ma-verify<br>({{ $payment->sale_status === 'cancelled' ? 'Cancelled' : 'Draft' }} sale)
                                                </span>
                                            @else
                                            <button class="btn btn-sm btn-success w-100 mb-1" onclick="openVerifyModal({{ json_encode([
                                                'payment_id' => $payment->payment_id ?? null,
                                                'sale_id' => $payment->prototype_sale_id,
                                                'sales_number' => $payment->sales_number ?? '',
                                                'customer_name' => $payment->customer_name ?? '',
                                                'payment_type' => $payment->payment_type ?? '',
                                                'amount' => $payment->amount ?? 0,
                                                'reference_number' => $payment->reference_number ?? '',
                                                'payment_date' => $payment->payment_date ?? '',
                                                'account_name' => $payment->account_name ?? '',
                                            ]) }})" title="Verify Payment">
                                                <i class="fas fa-check"></i> Verify
                                            </button>
                                            <div class="btn-group w-100">
                                                <button class="btn btn-sm btn-outline-danger" onclick="verifyPayment({{ $payment->payment_id ?? 'null' }}, {{ $payment->prototype_sale_id }}, 'reject')" title="Reject Payment">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-secondary" onclick="showTagModal({{ $payment->payment_id ?? 'null' }}, {{ $payment->prototype_sale_id }}, {{ $payment->payment_account_id ?? 'null' }})" title="Re-tag Account">
                                                    <i class="fas fa-tag"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-info" onclick="showEditModal({{ $payment->payment_id ?? 'null' }}, {{ $payment->prototype_sale_id }}, {{ $payment->amount ?? 'null' }})" title="Edit Ref/Date/Amount">
                                                    <i class="fas fa-pen"></i>
                                                </button>
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Pending Layout Job Payments (connected sa hub) -->
            <div class="card shadow-sm mt-3">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-palette me-2" style="color:#6f42c1"></i> Pending Layout Payments</h5>
                    <span class="badge rounded-pill" style="background:#6f42c1">{{ $pendingLayoutJobs->count() }}</span>
                </div>
                <div class="card-body p-0">
                    @if($pendingLayoutJobs->isEmpty())
                        <div class="text-center py-4 text-muted">
                            <small>No pending layout payments for your accounts.</small>
                        </div>
                    @else
                        <div class="list-group list-group-flush">
                            @foreach($pendingLayoutJobs as $lj)
                                @php $pvLJDate = $lj->payment_date ?? null; @endphp
                                <div class="list-group-item payment-card pending"
                                     data-pdate="{{ $pvLJDate ? \Carbon\Carbon::parse($pvLJDate)->format('Y-m-d') : '' }}"
                                     data-search="{{ strtolower(trim(($lj->job_no ?? '').' '.($lj->customer_name ?? '').' '.($lj->payment_reference ?? '').' '.($lj->account_name ?? ''))) }}">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1 me-3">
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <span class="fw-semibold">🎨 {{ $lj->job_no }}</span>
                                                <span class="badge bg-warning status-badge">Pending</span>
                                                @if($lj->customer_name)
                                                    <span class="small text-muted">{{ $lj->customer_name }}</span>
                                                @endif
                                            </div>
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <span class="fw-bold text-success">₱{{ number_format((float) $lj->amount, 2) }}</span>
                                                @if($lj->ga_name)
                                                    <span class="small text-muted">Layout doer: {{ $lj->ga_name }}</span>
                                                @endif
                                            </div>
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                @if($lj->sale_id)
                                                    <a href="{{ route('sales.prototype.show', $lj->sale_id) }}"
                                                       class="badge bg-primary text-decoration-none"
                                                       title="May naka-link na sale — click para buksan"
                                                       target="_blank" rel="noopener">
                                                        <i class="fas fa-link"></i> Linked: {{ $lj->sale_number ?: ('Sale #' . $lj->sale_id) }}
                                                    </a>
                                                @else
                                                    <span class="badge bg-light text-muted" title="Wala pang naka-link na sale sa layout job na ito">
                                                        <i class="fas fa-unlink"></i> Walang linked sale
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="small mt-1">
                                                @if($lj->account_name)
                                                    <span class="badge bg-light text-dark me-1">
                                                        <i class="fas fa-user"></i> {{ $lj->account_name }}
                                                    </span>
                                                @endif
                                                @if($lj->payment_reference)
                                                    <span class="badge bg-light text-dark me-1">
                                                        <i class="fas fa-hashtag"></i> {{ $lj->payment_reference }}
                                                    </span>
                                                @endif
                                                @if(!empty($lj->payment_date))
                                                    <span class="badge bg-light text-dark me-1" title="Petsa ng bayad ni client">
                                                        <i class="fas fa-calendar-day"></i> Bayad: {{ \Carbon\Carbon::parse($lj->payment_date)->format('M d, Y') }}
                                                    </span>
                                                @endif
                                                @if(!empty($lj->dup_matches))
                                                    @if(!empty($lj->dup_verified_count))
                                                        <span class="badge bg-danger me-1" title="May katulad nang reference # na NABERIFY na sa ibang sale">
                                                            <i class="fas fa-exclamation-triangle"></i> Duplicate ref (verified)
                                                        </span>
                                                    @endif
                                                    @if(!empty($lj->dup_pending_count))
                                                        <span class="badge bg-warning text-dark me-1" title="May katulad na reference # sa isa pang PENDING pa lang na payment (hindi pa verified)">
                                                            <i class="fas fa-exclamation-triangle"></i> Duplicate ref (pending)
                                                        </span>
                                                    @endif
                                                @endif
                                                <span class="badge bg-light text-dark me-1">
                                                    <i class="fas fa-clock"></i> {{ \Carbon\Carbon::parse($lj->created_at)->format('M d, g:i A') }}
                                                </span>
                                            </div>
                                            @if($lj->payment_screenshot_path)
                                                <div class="mt-2">
                                                    <img src="{{ asset('storage/' . $lj->payment_screenshot_path) }}" alt="Payment screenshot"
                                                         onclick="window.openScreenshot('{{ asset('storage/' . $lj->payment_screenshot_path) }}')"
                                                         style="max-height: 80px; max-width: 120px; border-radius: 6px; cursor: zoom-in; border: 1px solid #dee2e6; object-fit: cover;"
                                                         title="Click to view payment screenshot">
                                                </div>
                                            @endif
                                        </div>
                                        <div class="text-end" style="min-width: 100px;">
                                            <button class="btn btn-sm btn-success w-100 mb-1" onclick="verifyLayoutPay({{ $lj->id }}, 'verify')" title="Verify Layout Payment">
                                                <i class="fas fa-check"></i> Verify
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger w-100" onclick="verifyLayoutPay({{ $lj->id }}, 'reject')" title="Reject Layout Payment">
                                                <i class="fas fa-times"></i> Reject
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Pending Rejections (awaiting second verifier) -->
            <div class="card shadow-sm mt-3">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-user-shield text-danger me-2"></i> Pending Rejection Approval</h5>
                    <span class="badge bg-danger rounded-pill">{{ $pendingRejections->count() }}</span>
                </div>
                <div class="card-body p-0">
                    @if($pendingRejections->isEmpty())
                        <div class="text-center py-4 text-muted">
                            <small>No rejections awaiting a second verifier.</small>
                        </div>
                    @else
                        <div class="list-group list-group-flush">
                            @foreach($pendingRejections as $pr)
                                @php $pvPRDate = $pr->payment_date ?? null; @endphp
                                <div class="list-group-item payment-card reject_pending"
                                     data-pdate="{{ $pvPRDate ? \Carbon\Carbon::parse($pvPRDate)->format('Y-m-d') : '' }}"
                                     data-search="{{ strtolower(trim(($pr->customer_name ?? '').' '.($pr->sales_number ?? '').' '.($pr->reference_number ?? '').' '.($pr->account_name ?? ''))) }}">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1 me-3">
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <a href="{{ route('sales.prototype.show', $pr->sale_id) }}" class="fw-semibold text-decoration-none">
                                                    {{ $pr->customer_name ?? 'Sale #'.$pr->sale_id }}
                                                </a>
                                                <span class="badge bg-danger status-badge">Rejection Pending</span>
                                            </div>
                                            <div class="small text-muted">
                                                {{ $pr->sales_number ?? '' }} · ₱{{ number_format($pr->amount ?? $pr->deposit_paid ?? 0, 2) }} · {{ ucfirst(str_replace('_', ' ', $pr->payment_source ?? '')) }}
                                            </div>
                                            @if($pr->payment_method)
                                                <div class="small text-muted">Method: {{ ucfirst(str_replace('_', ' ', $pr->payment_method)) }}</div>
                                            @endif
                                            @if($pr->reference_number)
                                                <div class="small text-muted">Ref: {{ $pr->reference_number }}</div>
                                            @endif
                                            @if($pr->payment_date)
                                                <div class="small text-muted">Date: {{ \Carbon\Carbon::parse($pr->payment_date)->format('M d, Y') }}</div>
                                            @endif
                                            @if($pr->payment_screenshot_path)
                                                <div class="mt-2">
                                                    <img src="{{ $pr->payment_screenshot_path }}" alt="Payment screenshot"
                                                         onclick="window.openScreenshot('{{ $pr->payment_screenshot_path }}')"
                                                         style="max-height: 90px; max-width: 140px; border-radius: 6px; cursor: zoom-in; border: 1px solid #dee2e6; object-fit: cover;"
                                                         title="Click to view payment screenshot">
                                                </div>
                                            @endif
                                            <div class="small mt-1">
                                                <i class="fas fa-user-clock text-danger me-1"></i>
                                                Requested by <strong>{{ $pr->requester_name ?? 'Unknown' }}</strong>
                                                @if($pr->reject_requested_at)
                                                    · {{ \Carbon\Carbon::parse($pr->reject_requested_at)->format('M d, g:i A') }}
                                                @endif
                                            </div>
                                            @php
                                                // Hanapin ang reject log na pinaka-malapit sa reject_requested_at
                                                // ng pending na ito (max 5 min) — para tama ang dahilan kahit
                                                // dalawang beses na-reject ang parehong sale.
                                                $pvReason = null;
                                                $pvCands = $pvRejectReasons[$pr->sale_id] ?? [];
                                                // (2026-12-04, Andrew) Ang dahilan ng NAG-REJECT (reject_requested)
                                                // lang ang pinipili — hindi ang remark ng nag-confirm.
                                                $pvCands = array_values(array_filter($pvCands, function ($c) {
                                                    return ($c['action'] ?? '') === 'reject_requested';
                                                }));
                                                if ($pr->reject_requested_at && !empty($pvCands)) {
                                                    $pvTarget = \Carbon\Carbon::parse($pr->reject_requested_at);
                                                    $pvBest = null; $pvBestDiff = 6;
                                                    foreach ($pvCands as $c) {
                                                        if (!$c['at']) continue;
                                                        $d = abs($c['at']->diffInMinutes($pvTarget));
                                                        if ($d <= $pvBestDiff) { $pvBestDiff = $d; $pvBest = $c; }
                                                    }
                                                    $pvReason = $pvBest;
                                                } elseif (!$pr->reject_requested_at) {
                                                    $pvReason = $pvRejectReasonsFlat[$pr->sale_id] ?? null;
                                                }
                                                $pvScopeMatch = (bool) $pvReason;
                                            @endphp
                                            @if($pvScopeMatch)
                                                <div class="small mt-2 p-2 rounded" style="background:#fdecea; border-left:3px solid #dc3545;">
                                                    <strong class="text-danger"><i class="fas fa-ban me-1"></i>Dahilan ng pag-reject:</strong>
                                                    <div class="mt-1" style="white-space:pre-wrap;">{{ $pvReason['remarks'] }}</div>
                                                    <div class="text-muted mt-1" style="font-size:.72rem;">
                                                        — {{ $pvReason['by'] }}@if($pvReason['at']) · {{ \Carbon\Carbon::parse($pvReason['at'])->format('M d, g:i A') }}@endif
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="text-end" style="min-width: 120px;">
                                            <button class="btn btn-sm btn-outline-danger w-100 mb-1"
                                                    onclick="openConfirmRejectModal({{ json_encode([
                                                        'payment_id' => $pr->payment_id ?? null,
                                                        'sale_id' => $pr->sale_id,
                                                        'sales_number' => $pr->sales_number ?? '',
                                                        'customer_name' => $pr->customer_name ?? '',
                                                        'requester_name' => $pr->requester_name ?? '',
                                                    ]) }})"
                                                    title="Confirm Rejection (second verifier)">
                                                <i class="fas fa-check-double"></i> Confirm Reject
                                            </button>
                                            @if($pr->reject_requested_by == auth()->id())
                                                <button class="btn btn-sm btn-outline-secondary w-100"
                                                        onclick="cancelReject({{ $pr->payment_id ?? 'null' }}, {{ $pr->sale_id }})"
                                                        title="Cancel your rejection request">
                                                    <i class="fas fa-undo"></i> Cancel Request
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Pending Edit Approval (change ref/amount/date, second verifier) -->
            <div class="card shadow-sm mt-3">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-pen-alt text-info me-2"></i> Pending Edit Approval</h5>
                    <span class="badge bg-info rounded-pill">{{ $pendingEdits->count() }}</span>
                </div>
                <div class="card-body p-0">
                    @if($pendingEdits->isEmpty())
                        <div class="text-center py-4 text-muted">
                            <small>No edits awaiting a second verifier.</small>
                        </div>
                    @else
                        <div class="list-group list-group-flush">
                            @foreach($pendingEdits as $pe)
                                @php $pvPEDate = $pe->payment_date ?? $pe->pending_payment_date ?? null; @endphp
                                <div class="list-group-item payment-card edit_pending"
                                     data-pdate="{{ $pvPEDate ? \Carbon\Carbon::parse($pvPEDate)->format('Y-m-d') : '' }}"
                                     data-search="{{ strtolower(trim(($pe->customer_name ?? '').' '.($pe->sales_number ?? '').' '.($pe->reference_number ?? '').' '.($pe->pending_reference_number ?? '').' '.($pe->account_name ?? ''))) }}">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1 me-3">
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <a href="{{ route('sales.prototype.show', $pe->sale_id) }}" class="fw-semibold text-decoration-none">
                                                    {{ $pe->customer_name ?? 'Sale #'.$pe->sale_id }}
                                                </a>
                                                <span class="badge bg-info status-badge">Edit Pending</span>
                                            </div>
                                            <div class="small text-muted">
                                                {{ $pe->sales_number ?? '' }} · ₱{{ number_format($pe->amount ?? $pe->deposit_paid ?? 0, 2) }} · {{ ucfirst(str_replace('_', ' ', $pe->payment_source ?? '')) }}
                                            </div>
                                            @if($pe->reference_number)
                                                <div class="small text-muted">Ref: {{ $pe->reference_number }}</div>
                                            @endif
                                            <div class="small mt-1 border-start border-info ps-2">
                                                @if($pe->pending_reference_number)
                                                    <div class="text-muted">Ref: <span class="text-decoration-line-through">{{ $pe->reference_number ?: '—' }}</span> → <strong class="text-info">{{ $pe->pending_reference_number }}</strong></div>
                                                @endif
                                                @if($pe->pending_payment_date)
                                                    <div class="text-muted">Date: <span class="text-decoration-line-through">{{ optional(\Carbon\Carbon::parse($pe->payment_date))->format('M d, Y') ?: '—' }}</span> → <strong class="text-info">{{ \Carbon\Carbon::parse($pe->pending_payment_date)->format('M d, Y') }}</strong></div>
                                                @endif
                                                @if($pe->pending_amount !== null)
                                                    <div class="text-muted">Amount: <span class="text-decoration-line-through">₱{{ number_format((float) $pe->amount ?? $pe->deposit_paid, 2) }}</span> → <strong class="text-info">₱{{ number_format((float) $pe->pending_amount, 2) }}</strong></div>
                                                @endif
                                            </div>
                                            @if(!empty($pe->dup_matches))
                                                <div class="small mt-1">
                                                    @if(!empty($pe->dup_verified_count))
                                                        <span class="badge bg-danger me-1" title="Ang bagong reference # ay may katulad nang NABERIFY na sa ibang sale.">
                                                            <i class="fas fa-exclamation-triangle"></i> Duplicate ref (verified)
                                                        </span>
                                                    @endif
                                                    @if(!empty($pe->dup_pending_count))
                                                        <span class="badge bg-warning text-dark me-1" title="Ang bagong reference # ay may katulad sa isa pang PENDING pa lang (hindi pa verified).">
                                                            <i class="fas fa-exclamation-triangle"></i> Duplicate ref (pending)
                                                        </span>
                                                    @endif
                                                </div>
                                            @endif
                                            @if($pe->payment_screenshot_path)
                                                <div class="mt-2">
                                                    <img src="{{ $pe->payment_screenshot_path }}" alt="Payment screenshot"
                                                         onclick="window.openScreenshot('{{ $pe->payment_screenshot_path }}')"
                                                         style="max-height: 90px; max-width: 140px; border-radius: 6px; cursor: zoom-in; border: 1px solid #dee2e6; object-fit: cover;"
                                                         title="Click to view payment screenshot">
                                                </div>
                                            @endif
                                            <div class="small mt-1">
                                                <i class="fas fa-user-clock text-info me-1"></i>
                                                Requested by <strong>{{ $pe->requester_name ?? 'Unknown' }}</strong>
                                                @if($pe->edit_requested_at)
                                                    · {{ \Carbon\Carbon::parse($pe->edit_requested_at)->format('M d, g:i A') }}
                                                @endif
                                            </div>
                                            @php $pvPEHist = $pvEditConfirmHistory[$pe->sale_id] ?? null; @endphp
                                            @if($pvPEHist)
                                                <div class="small mt-1 p-2 rounded" style="background:#e7f6fb;border-left:3px solid #0dcaf0;">
                                                    <i class="fas fa-check-double text-info me-1"></i>
                                                    Na-confirm na ni <strong>{{ $pvPEHist['by'] }}</strong>
                                                    @if($pvPEHist['at'])
                                                        · {{ \Carbon\Carbon::parse($pvPEHist['at'])->format('M d, g:i A') }}
                                                    @endif
                                                    @if($pvPEHist['new'])
                                                        <div class="text-muted mt-1">Nabago: <strong style="color:#055160;">{{ $pvPEHist['new'] }}</strong>
                                                            @if($pvPEHist['old'])
                                                                <span class="ms-1">(dati: <span class="text-decoration-line-through">{{ $pvPEHist['old'] }}</span>)</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                    @if(!empty($pvPEHist['remarks']))
                                                        <div class="text-muted fst-italic">"{{ \Illuminate\Support\Str::limit($pvPEHist['remarks'], 140) }}"</div>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                        <div class="text-end" style="min-width: 120px;">
                                            <button class="btn btn-sm btn-outline-info w-100 mb-1"
                                                    onclick="openConfirmEditModal({{ json_encode([
                                                        'payment_id' => $pe->payment_id ?? null,
                                                        'sale_id' => $pe->sale_id,
                                                        'sales_number' => $pe->sales_number ?? '',
                                                        'customer_name' => $pe->customer_name ?? '',
                                                        'requester_name' => $pe->requester_name ?? '',
                                                    ]) }})"
                                                    title="Confirm Edit (second verifier)">
                                                <i class="fas fa-check-double"></i> Confirm Edit
                                            </button>
                                            @if($pe->edit_requested_by == auth()->id())
                                                <button class="btn btn-sm btn-outline-secondary w-100"
                                                        onclick="cancelEdit({{ $pe->payment_id ?? 'null' }}, {{ $pe->sale_id }})"
                                                        title="Cancel your edit request">
                                                    <i class="fas fa-undo"></i> Cancel Request
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Verified Payments (recent) -->
            <div class="card shadow-sm mt-3">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-check-circle text-success me-2"></i> Recently Verified</h5>
                    <span class="badge bg-success rounded-pill">{{ $verifiedPayments->count() }}</span>
                </div>
                <div class="card-body p-0">
                    @if($verifiedPayments->isEmpty())
                        <div class="text-center py-4 text-muted">
                            <small>No verified payments yet.</small>
                        </div>
                    @else
                        <div class="list-group list-group-flush">
                            @foreach($verifiedPayments as $payment)
                                @php
                                    $statusLabel = match($payment->payment_status) {
                                        'verified' => 'Verified',
                                        'down_payment_verified' => 'Down Payment',
                                        'additional_payment_verified' => 'Additional Payment',
                                        'full_payment_verified' => 'Full Payment',
                                        default => $payment->payment_status,
                                    };
                                    $statusClass = match($payment->payment_status) {
                                        'verified' => 'success',
                                        'down_payment_verified' => 'info',
                                        'additional_payment_verified' => 'primary',
                                        'full_payment_verified' => 'success',
                                        default => 'secondary',
                                    };
                                @endphp
                                @php $pvVDate = $payment->payment_date ?? null; @endphp
                                <div class="list-group-item payment-card {{ $payment->payment_status }}"
                                     data-pdate="{{ $pvVDate ? \Carbon\Carbon::parse($pvVDate)->format('Y-m-d') : '' }}"
                                     data-search="{{ strtolower(trim(($payment->customer_name ?? '').' '.($payment->sales_number ?? '').' '.($payment->reference_number ?? '').' '.($payment->account_name ?? ''))) }}">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1 me-3">
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <a href="{{ route('sales.prototype.show', $payment->prototype_sale_id) }}" class="fw-semibold text-decoration-none">
                                                    {{ $payment->customer_name ?? 'Sale #'.$payment->prototype_sale_id }}
                                                </a>
                                                <span class="badge bg-{{ $statusClass }} status-badge">{{ $statusLabel }}</span>
                                                <span class="payment-type-badge badge bg-secondary">
                                                    @if($payment->payment_type === 'down_payment') Down Payment
                                                    @elseif($payment->payment_type === 'additional') Additional
                                                    @elseif($payment->payment_type === 'full_payment') Full Payment
                                                    @else {{ $payment->payment_type }}
                                                    @endif
                                                </span>
                                            </div>
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <span class="fw-bold text-success">₱{{ number_format($payment->amount, 2) }}</span>
                                                @if($payment->total_amount)
                                                    <span class="small text-muted">of ₱{{ number_format($payment->total_amount, 2) }} total</span>
                                                @endif
                                            </div>
                                            <div class="small mt-1">
                                                @if($payment->account_name)
                                                    <span class="badge bg-light text-dark"><i class="fas fa-user"></i> {{ $payment->account_name }}</span>
                                                @endif
                                                @if($payment->reference_number)
                                                    <span class="badge bg-light text-dark"><i class="fas fa-hashtag"></i> {{ $payment->reference_number }}</span>
                                                @endif
                                            </div>
                                            @if($payment->verified_by_name)
                                                <div class="small text-muted mt-1">
                                                    <i class="fas fa-check-circle text-success"></i> Verified by {{ $payment->verified_by_name }}
                                                    @if($payment->verified_at)
                                                        on {{ \Carbon\Carbon::parse($payment->verified_at)->format('M d, g:i A') }}
                                                    @endif
                                                </div>
                                            @endif
                                            @php $pvVHist = $pvEditConfirmHistory[$payment->sale_id] ?? null; @endphp
                                            @if($pvVHist && $pvVHist['new'])
                                                <div class="small mt-1 p-2 rounded" style="background:#e7f6fb;border-left:3px solid #0dcaf0;">
                                                    <i class="fas fa-pen text-info me-1"></i>
                                                    Na-confirm na ni <strong>{{ $pvVHist['by'] }}</strong>
                                                    @if($pvVHist['at'])
                                                        · {{ \Carbon\Carbon::parse($pvVHist['at'])->format('M d, g:i A') }}
                                                    @endif
                                                    <div class="text-muted">Nabago: <strong style="color:#055160;">{{ $pvVHist['new'] }}</strong>
                                                        @if($pvVHist['old'])
                                                            <span class="ms-1">(dati: <span class="text-decoration-line-through">{{ $pvVHist['old'] }}</span>)</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endif
                                            @if(!empty($payment->last_edit_confirmer_id))
                                                <div class="small text-muted mt-1">
                                                    <span class="badge bg-info text-dark">
                                                        <i class="fas fa-pen"></i> Ni-edit
                                                    </span>
                                                    huling na-confirm ni
                                                    <strong>{{ App\Models\User::find($payment->last_edit_confirmer_id)?->display_label ?? App\Models\User::find($payment->last_edit_confirmer_id)?->name ?? 'Verifier' }}</strong>
                                                    — tingnan ang detalye sa itaas
                                                    @if($payment->updated_at)
                                                        · {{ \Carbon\Carbon::parse($payment->updated_at)->format('M d, g:i A') }}
                                                    @endif
                                                </div>
                                            @endif
                                            @if($payment->screenshot_path)
                                                <a href="#" onclick="window.openScreenshot('{{ $payment->screenshot_path }}');return false;" class="text-primary text-decoration-none small" title="View Screenshot">
                                                    <i class="fas fa-image"></i> View Screenshot
                                                </a>
                                            @endif
                                        </div>
                                        <div class="btn-group">
                                            <button class="btn btn-sm btn-outline-secondary" onclick="showTagModal({{ $payment->id }}, {{ $payment->prototype_sale_id }}, {{ $payment->payment_account_id ?? 'null' }})" title="Re-tag Account">
                                                <i class="fas fa-tag"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-info" onclick="showEditModal({{ $payment->id }}, {{ $payment->prototype_sale_id }}, {{ $payment->amount ?? 'null' }})" title="Edit Ref/Date/Amount">
                                                <i class="fas fa-pen"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Right Sidebar -->
        <div class="col-lg-4">
            <div class="verification-sidebar">
                <!-- Stats Card -->
                <div class="card shadow-sm mb-3">
                    <div class="card-body">
                        <h6 class="section-title">Today's Stats</h6>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Pending</span>
                            <span class="fw-bold text-warning">{{ $pendingPayments->count() }}</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Verified Today</span>
                            <span class="fw-bold text-success">{{ $verifiedPayments->count() }}</span>
                        </div>
                    </div>
                </div>

                <!-- Quick Audit Log -->
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-history me-1"></i> Recent Activity</h6>
                    </div>
                    <div class="card-body p-2" id="auditLogBody" style="max-height: 400px; overflow-y: auto;">
                        <div class="text-center py-4 text-muted"><small>Loading...</small></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- RE-TAG MODAL -->
<div class="modal fade" id="tagModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Re-tag Payment Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="tagForm">
                <div class="modal-body">
                    <input type="hidden" name="payment_id" id="tagPaymentId">
                    <input type="hidden" name="action" value="re_tag">
                    <div class="mb-3">
                        <label class="form-label">New Payment Account</label>
                        <select name="new_account_id" class="form-select" required>
                            <option value="">Select Account</option>
                            @foreach($accounts as $account)
                                <option value="{{ $account->id }}" data-user="{{ $account->user_id }}">
                                    {{ $account->name }} @if($account->user) ({{ $account->user->display_label }}) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remark (optional)</label>
                        <textarea name="remark" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Re-tag</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EDIT REF MODAL -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Payment Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="editForm">
                <div class="modal-body">
                    <input type="hidden" name="payment_id" id="editPaymentId">
                    <input type="hidden" name="action" value="edit_ref">
                    <div class="mb-3">
                        <label class="form-label">Reference Number</label>
                        <input type="text" name="new_reference_number" class="form-control" placeholder="Enter new reference #">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Payment Date</label>
                        <input type="date" name="new_payment_date" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount (₱)</label>
                        <input type="number" name="new_amount" id="editNewAmount" class="form-control" step="0.01" min="0" placeholder="Enter new amount">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remark (optional)</label>
                        <textarea name="remark" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- VERIFY CONFIRMATION MODAL -->
<div class="modal fade" id="verifyConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 10px 40px rgba(0,0,0,0.15);">
            <div class="modal-header border-0 pb-2" style="background: linear-gradient(135deg, #198754 0%, #146c43 100%); border-radius: 16px 16px 0 0; color: #fff;">
                <h5 class="modal-title fw-bold"><i class="fas fa-shield-alt me-2"></i>Confirm Payment Verification</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-3">
                <p class="text-muted small mb-3">Please review the payment details below before verifying. Hindi na mababago agad ito pagkatapos i-confirm.</p>
                <div class="bg-light rounded-3 p-3">
                    <div class="row mb-2">
                        <div class="col-5 text-muted small">Sale Number</div>
                        <div class="col-7 fw-semibold" id="verifySaleNumber">—</div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-5 text-muted small">Customer</div>
                        <div class="col-7 fw-semibold" id="verifyCustomer">—</div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-5 text-muted small">Payment Type</div>
                        <div class="col-7 text-capitalize" id="verifyPaymentType">—</div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-5 text-muted small">Amount</div>
                        <div class="col-7 fw-bold text-success" id="verifyAmount">—</div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-5 text-muted small">Reference #</div>
                        <div class="col-7" id="verifyReference">—</div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-5 text-muted small">Payment Date</div>
                        <div class="col-7" id="verifyPaymentDate">—</div>
                    </div>
                    <div class="row">
                        <div class="col-5 text-muted small">Account</div>
                        <div class="col-7" id="verifyAccount">—</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="verifyConfirmBtn">
                    <i class="fas fa-check-circle me-1"></i> Confirm & Verify
                </button>
            </div>
        </div>
    </div>
</div>

<!-- CONFIRM REJECTION MODAL (second verifier) -->
<div class="modal fade" id="confirmRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 10px 40px rgba(0,0,0,0.15);">
            <div class="modal-header border-0 pb-2" style="background: linear-gradient(135deg, #dc3545 0%, #a71d2a 100%); border-radius: 16px 16px 0 0; color: #fff;">
                <h5 class="modal-title fw-bold"><i class="fas fa-user-shield me-2"></i>Confirm Rejection</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-3">
                <p class="text-muted small mb-3">This rejection was requested by <strong id="crRequester">—</strong>. Ikaw ang pangalawang verifier — kailangan mong i-confirm para maging final ang rejection.</p>
                <div class="bg-light rounded-3 p-3">
                    <div class="row mb-2">
                        <div class="col-5 text-muted small">Customer</div>
                        <div class="col-7 fw-semibold" id="crCustomer">—</div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-5 text-muted small">Sale Number</div>
                        <div class="col-7" id="crSaleNumber">—</div>
                    </div>
                </div>
                <div class="mb-3 mt-3">
                    <label class="form-label">Confirmation reason <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="crReason" rows="2" placeholder="Enter your confirmation note"></textarea>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="crConfirmBtn">
                    <i class="fas fa-check-double me-1"></i> Confirm Rejection
                </button>
            </div>
        </div>
    </div>
</div>

<!-- CONFIRM EDIT MODAL (second verifier) -->
<div class="modal fade" id="confirmEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-pen-alt text-info me-2"></i> Confirm Edit</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">An edit was requested by <strong id="ceRequester">—</strong> for
                    <strong id="ceCustomer">—</strong> (<span id="ceSaleNumber">—</span>).</p>
                <p class="text-muted small">You are acting as the <strong>second verifier</strong>. Confirming will apply the requested reference/amount/date changes.</p>
                <label class="form-label">Confirmation reason <span class="text-danger">*</span></label>
                <textarea class="form-control" id="ceReason" rows="2" placeholder="Why are you confirming this edit?"></textarea>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-info" id="ceConfirmBtn">
                    <i class="fas fa-check-double me-1"></i> Confirm & Apply Edit
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
// === SCROLL PRESERVATION (Andrew 2026-11-22) ===
// Dati, bumabalik sa pinaka-itaas ang page tuwing nag-reload pagkatapos ng
// verify / reject / confirm reject / edit confirm, kaya kailangang mag-scroll
// pababa ulit. Sine-save namin ang scroll position sa sessionStorage bago
// mag-reload at ibinabalik pagkatapos. Pure UI lang — walang binabago sa data.
(function () {
    var SCROLL_KEY = 'pv_scroll_' + location.pathname;
    function restore() {
        var pos = 0;
        try {
            var raw = sessionStorage.getItem(SCROLL_KEY);
            if (!raw) return;
            sessionStorage.removeItem(SCROLL_KEY);
            pos = parseInt(raw, 10);
        } catch (e) { return; }
        if (isNaN(pos) || pos <= 0) return;

        // Ang page ay mabigat (mga larawan/table) — kaya paulit-ulit na subukan
        // hanggang sapat na ang taas ng dokumento para maabot ang posisyon.
        // Dati: isang beses lang (2 rAF) -> naunahan ang layout at bumabalik sa
        // mataas/pera-perang posisyon. (Andrew 2026-11-22)
        var tries = 0;
        var maxTries = 50;          // ~10s kabuuan
        function attempt() {
            tries++;
            var docH = Math.max(
                document.body ? document.body.scrollHeight : 0,
                document.documentElement ? document.documentElement.scrollHeight : 0
            );
            var target = Math.min(pos, Math.max(docH - window.innerHeight, 0));
            window.scrollTo(0, target);
            var ok = Math.abs((window.scrollY || 0) - target) <= 2;
            if (ok || tries >= maxTries) return;
            setTimeout(attempt, 200);
        }
        // Simulan agad, tapos ulitin pagkatapos ng DOMContentLoaded/load at kapag
        // may bagong laman na naipasok (mga image/table). Ang huling attempt ang
        // pinakamalapit na posisyon.
        attempt();
        document.addEventListener('DOMContentLoaded', function () { setTimeout(attempt, 30); });
        window.addEventListener('load', function () { setTimeout(attempt, 50); setTimeout(attempt, 400); });
    }
    if (document.readyState === 'complete' || document.readyState === 'interactive') {
        restore();
    } else {
        document.addEventListener('DOMContentLoaded', restore);
    }
    window.pvReload = function (delay) {
        setTimeout(function () {
            try { sessionStorage.setItem(SCROLL_KEY, String(window.scrollY || window.pageYOffset || 0)); } catch (e) {}
            location.reload();
        }, delay == null ? 1000 : delay);
    };
    window.addEventListener('beforeunload', function () {
        try { sessionStorage.setItem(SCROLL_KEY, String(window.scrollY || window.pageYOffset || 0)); } catch (e) {}
    });
})();
</script>
<script>
// === VERIFY / REJECT ===
function verifyPayment(paymentId, saleId, action, remark) {
    if (action === 'reject') {
        remark = prompt('Reason for rejection (required):');
        if (remark === null) return;
        remark = remark.trim();
        if (!remark) {
            showToast('error', 'Rejection reason is required — hindi ma-reject kapag walang dahilan.');
            return;
        }
    }

    var btn = event.target.closest('button');
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }

    window.axios.post('/sales/prototype/' + saleId + '/verify-payment', {
            _token: document.querySelector('meta[name="csrf-token"]').content,
            payment_id: paymentId,
            action: action,
            remark: remark || ''
        })
        .then(function(res) {
            showToast('success', res.data.message || 'Done!');
            window.pvReload(1000);
        })
        .catch(function(err) {
            var msg = err.response && err.response.data && err.response.data.error ? err.response.data.error : 'An error occurred';
            showToast('error', msg);
            if (btn) { btn.disabled = false; btn.innerHTML = action === 'verify' ? '<i class="fas fa-check"></i> Verify' : '<i class="fas fa-times"></i>'; }
        });
}

// Legacy verifySale function for old-format pages (delegates to verifyPayment)
window.verifySale = function(saleId, action) {
    verifyPayment(null, saleId, action);
};

// === VERIFY / REJECT LAYOUT JOB PAYMENT (hub connection) ===
function verifyLayoutPay(jobId, action) {
    var reason = '';
    if (action === 'reject') {
        reason = prompt('Reason for rejection (required):');
        if (reason === null) return;
        reason = reason.trim();
        if (!reason) {
            showToast('error', 'Rejection reason is required — hindi ma-reject kapag walang dahilan.');
            return;
        }
    }

    var btn = event.target.closest('button');
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }

    window.axios.post('/sales/layout-jobs/' + jobId + '/verify-payment', {
            _token: document.querySelector('meta[name="csrf-token"]').content,
            action: action,
            reason: reason
        })
        .then(function(res) {
            showToast('success', action === 'verify' ? 'Layout payment verified ✓' : 'Layout payment rejected.');
            window.pvReload(1000);
        })
        .catch(function(err) {
            var msg = err.response && err.response.data && err.response.data.error ? err.response.data.error : 'An error occurred';
            showToast('error', msg);
            if (btn) { btn.disabled = false; btn.innerHTML = action === 'verify' ? '<i class="fas fa-check"></i> Verify' : '<i class="fas fa-times"></i>'; }
        });
}

// === VERIFY CONFIRMATION MODAL ===
var pendingVerify = null;

function openVerifyModal(details) {
    pendingVerify = { paymentId: details.payment_id, saleId: details.sale_id };

    document.getElementById('verifySaleNumber').textContent = details.sales_number || '—';
    document.getElementById('verifyCustomer').textContent = details.customer_name || '—';
    document.getElementById('verifyPaymentType').textContent = (details.payment_type || '—').replace(/_/g, ' ');
    document.getElementById('verifyAmount').textContent = '₱' + parseFloat(details.amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('verifyReference').textContent = details.reference_number || '—';
    document.getElementById('verifyPaymentDate').textContent = details.payment_date || '—';
    document.getElementById('verifyAccount').textContent = details.account_name || '—';

    bootstrap.Modal.getOrCreateInstance(document.getElementById('verifyConfirmModal')).show();
}

document.getElementById('verifyConfirmBtn').addEventListener('click', function() {
    if (!pendingVerify) return;

    // Validate that all payment detail labels are filled
    var labels = {
        'Sale Number': document.getElementById('verifySaleNumber').textContent,
        'Customer': document.getElementById('verifyCustomer').textContent,
        'Amount': document.getElementById('verifyAmount').textContent,
        'Account': document.getElementById('verifyAccount').textContent
    };
    var missing = [];
    Object.keys(labels).forEach(function(k) {
        if (!labels[k] || labels[k] === '—') missing.push(k);
    });
    if (missing.length) {
        showToast('error', 'Cannot verify — missing details: ' + missing.join(', ') + '. Please complete the payment info first.');
        return;
    }

    bootstrap.Modal.getInstance(document.getElementById('verifyConfirmModal')).hide();
    verifyPayment(pendingVerify.paymentId, pendingVerify.saleId, 'verify');
});

// === RE-TAG MODAL ===
function showTagModal(paymentId, saleId, currentAccountId) {
    document.getElementById('tagPaymentId').value = paymentId;
    document.getElementById('tagModal').setAttribute('data-sale-id', saleId);
    document.querySelector('#tagForm select[name="new_account_id"]').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('tagModal')).show();
}

document.getElementById('tagForm').addEventListener('submit', function(e) {
    e.preventDefault();

    // Require an account selection before proceeding
    var accountSel = document.querySelector('#tagForm select[name="new_account_id"]');
    if (!accountSel || !accountSel.value) {
        showToast('error', 'Please select an account to re-tag to.');
        return;
    }

    var paymentId = document.getElementById('tagPaymentId').value;
    var saleId = document.getElementById('tagModal').getAttribute('data-sale-id');

    if (!saleId) {
        var card = document.querySelector('[data-payment-id="' + paymentId + '"]');
        saleId = card ? card.getAttribute('data-sale-id') : null;
    }

    if (!saleId) {
        showToast('error', 'Could not determine sale ID. Please refresh and try again.');
        return;
    }

    var btn = this.querySelector('button[type="submit"]');
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

    var formData = new FormData(this);
    formData.append('_token', document.querySelector('meta[name="csrf-token"]').content);

    window.axios.post('/sales/prototype/' + saleId + '/verify-payment', formData)
        .then(function(res) {
            bootstrap.Modal.getInstance(document.getElementById('tagModal')).hide();
            showToast('success', res.data.message || 'Re-tagged!');
            window.pvReload(1000);
        })
        .catch(function(err) {
            var msg = err.response && err.response.data && err.response.data.error ? err.response.data.error : 'An error occurred';
            showToast('error', msg);
            btn.disabled = false; btn.textContent = 'Re-tag';
        });
});

// === EDIT REF MODAL ===
function showEditModal(paymentId, saleId, currentAmount) {
    document.getElementById('editPaymentId').value = paymentId;
    document.getElementById('editModal').setAttribute('data-sale-id', saleId);
    document.getElementById('editForm').reset();
    if (currentAmount !== null && currentAmount !== undefined && currentAmount !== '') {
        document.getElementById('editNewAmount').value = currentAmount;
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('editModal')).show();
}

document.getElementById('editForm').addEventListener('submit', function(e) {
    e.preventDefault();

    // Require at least one field to have content before proceeding
    var ref = document.querySelector('#editForm input[name="new_reference_number"]');
    var date = document.querySelector('#editForm input[name="new_payment_date"]');
    var amount = document.querySelector('#editForm input[name="new_amount"]');
    if ((!ref || !ref.value.trim()) && (!date || !date.value) && (!amount || !amount.value)) {
        showToast('error', 'Please fill in at least one field (Reference #, Payment Date, or Amount).');
        return;
    }
    if (amount && amount.value && parseFloat(amount.value) <= 0) {
        showToast('error', 'Amount must be greater than 0.');
        return;
    }

    var paymentId = document.getElementById('editPaymentId').value;
    var saleId = document.getElementById('editModal').getAttribute('data-sale-id');

    if (!saleId) {
        var card = document.querySelector('[data-payment-id="' + paymentId + '"]');
        saleId = card ? card.getAttribute('data-sale-id') : null;
    }

    if (!saleId) {
        showToast('error', 'Could not determine sale ID. Please refresh and try again.');
        return;
    }

    var btn = this.querySelector('button[type="submit"]');
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

    var formData = new FormData(this);
    formData.append('_token', document.querySelector('meta[name="csrf-token"]').content);

    window.axios.post('/sales/prototype/' + saleId + '/verify-payment', formData)
        .then(function(res) {
            bootstrap.Modal.getInstance(document.getElementById('editModal')).hide();
            showToast('success', res.data.message || 'Updated!');
            window.pvReload(1000);
        })
        .catch(function(err) {
            var msg = err.response && err.response.data && err.response.data.error ? err.response.data.error : 'An error occurred';
            showToast('error', msg);
            btn.disabled = false; btn.textContent = 'Update';
        });
});

// === TOAST ===
function showToast(type, message) {
    var bg = type === 'success' ? 'bg-success' : 'bg-danger';
    var icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
    var toast = '<div class="toast align-items-center text-white ' + bg + ' border-0 show" role="alert">' +
        '<div class="d-flex"><div class="toast-body"><i class="fas ' + icon + ' me-2"></i>' + message + '</div>' +
        '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div></div>';
    var container = document.getElementById('toastContainer');
    container.insertAdjacentHTML('beforeend', toast);
    setTimeout(function() {
        var t = container.querySelector('.toast');
        if (t) t.remove();
    }, 5000);
}

// === CONFIRM REJECTION (second verifier) ===
var pendingReject = null;

function openConfirmRejectModal(details) {
    pendingReject = { paymentId: details.payment_id, saleId: details.sale_id };
    document.getElementById('crRequester').textContent = details.requester_name || 'Unknown';
    document.getElementById('crCustomer').textContent = details.customer_name || '—';
    document.getElementById('crSaleNumber').textContent = details.sales_number || '—';
    document.getElementById('crReason').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmRejectModal')).show();
}

document.getElementById('crConfirmBtn').addEventListener('click', function() {
    if (!pendingReject) return;
    var reason = document.getElementById('crReason').value.trim();
    if (!reason) {
        showToast('error', 'Confirmation reason is required.');
        return;
    }
    bootstrap.Modal.getInstance(document.getElementById('confirmRejectModal')).hide();
    confirmReject(pendingReject.paymentId, pendingReject.saleId, reason);
});

function confirmReject(paymentId, saleId, reason) {
    var btn = document.getElementById('crConfirmBtn');
    window.axios.post('/sales/prototype/' + saleId + '/verify-payment', {
            _token: document.querySelector('meta[name="csrf-token"]').content,
            payment_id: paymentId,
            action: 'confirm_reject',
            remark: reason
        })
        .then(function(res) {
            showToast('success', res.data.message || 'Rejection confirmed!');
            window.pvReload(1000);
        })
        .catch(function(err) {
            var msg = err.response && err.response.data && err.response.data.error ? err.response.data.error : 'An error occurred';
            showToast('error', msg);
        });
}

function cancelReject(paymentId, saleId) {
    if (!confirm('Cancel this rejection request?')) return;
    window.axios.post('/sales/prototype/' + saleId + '/verify-payment', {
            _token: document.querySelector('meta[name="csrf-token"]').content,
            payment_id: paymentId,
            action: 'cancel_reject',
            remark: 'Request cancelled by requester'
        })
        .then(function(res) {
            showToast('success', res.data.message || 'Rejection request cancelled!');
            window.pvReload(1000);
        })
        .catch(function(err) {
            var msg = err.response && err.response.data && err.response.data.error ? err.response.data.error : 'An error occurred';
            showToast('error', msg);
        });
}

// === CONFIRM EDIT (second verifier) ===
var pendingEdit = null;

function openConfirmEditModal(details) {
    pendingEdit = { paymentId: details.payment_id, saleId: details.sale_id };
    document.getElementById('ceRequester').textContent = details.requester_name || 'Unknown';
    document.getElementById('ceCustomer').textContent = details.customer_name || '—';
    document.getElementById('ceSaleNumber').textContent = details.sales_number || '—';
    document.getElementById('ceReason').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmEditModal')).show();
}

document.getElementById('ceConfirmBtn').addEventListener('click', function() {
    if (!pendingEdit) return;
    var reason = document.getElementById('ceReason').value.trim();
    if (!reason) {
        showToast('error', 'Confirmation reason is required.');
        return;
    }
    bootstrap.Modal.getInstance(document.getElementById('confirmEditModal')).hide();
    confirmEdit(pendingEdit.paymentId, pendingEdit.saleId, reason);
});

function confirmEdit(paymentId, saleId, reason) {
    window.axios.post('/sales/prototype/' + saleId + '/verify-payment', {
            _token: document.querySelector('meta[name="csrf-token"]').content,
            payment_id: paymentId,
            action: 'confirm_edit',
            remark: reason
        })
        .then(function(res) {
            showToast('success', res.data.message || 'Edit confirmed and applied!');
            window.pvReload(1000);
        })
        .catch(function(err) {
            var msg = err.response && err.response.data && err.response.data.error ? err.response.data.error : 'An error occurred';
            showToast('error', msg);
        });
}

function cancelEdit(paymentId, saleId) {
    if (!confirm('Cancel this edit request?')) return;
    window.axios.post('/sales/prototype/' + saleId + '/verify-payment', {
            _token: document.querySelector('meta[name="csrf-token"]').content,
            payment_id: paymentId,
            action: 'cancel_edit',
            remark: 'Request cancelled by requester'
        })
        .then(function(res) {
            showToast('success', res.data.message || 'Edit request cancelled!');
            window.pvReload(1000);
        })
        .catch(function(err) {
            var msg = err.response && err.response.data && err.response.data.error ? err.response.data.error : 'An error occurred';
            showToast('error', msg);
        });
}

// === AUDIT LOG SIDEBAR (stays the same, uses sale-level logs) ===
document.addEventListener('DOMContentLoaded', function() {
    // Load recent audit logs for the first pending payment (or recent activity)
    loadAuditLogs();
});

function loadAuditLogs() {
    window.axios.get('{{ route("sales.audit-logs") }}', { params: { limit: 20 } })
    .then(function(res) {
        var logs = res.data;
        var html = '';
        if (!logs.length) {
            html = '<div class="text-center py-4 text-muted"><small>No activity yet.</small></div>';
        }
        logs.forEach(function(log) {
            var actionBadge = '';
            if (['down_payment_verified','additional_payment_verified','full_payment_verified','verified'].includes(log.action))
                actionBadge = '<span class="badge bg-success">Verified</span>';
            else if (log.action === 'rejected')
                actionBadge = '<span class="badge bg-danger">Rejected</span>';
            else if (log.action === 're_tagged')
                actionBadge = '<span class="badge bg-secondary">Re-tagged</span>';
            else if (log.action === 'edited_ref')
                actionBadge = '<span class="badge bg-info">Edited Ref</span>';
            else
                actionBadge = '<span class="badge bg-secondary">' + log.action + '</span>';

            var details = '';
            if (log.old_value && log.new_value) {
                details = '<div class="small text-muted ms-4"><span class="text-decoration-line-through">' + log.old_value + '</span> → <strong>' + log.new_value + '</strong></div>';
            }
            if (log.remarks) {
                details += '<div class="small text-muted ms-4"><i class="fas fa-comment"></i> ' + log.remarks + '</div>';
            }
            if (log.payment_account) {
                details += '<div class="small text-muted ms-4"><i class="fas fa-user"></i> ' + log.payment_account.name + '</div>';
            }

            html += '<div class="audit-entry">' +
                '<div class="d-flex justify-content-between">' +
                '<div><strong>' + (log.user ? log.user.name : 'System') + '</strong> ' + actionBadge + '</div>' +
                '<div class="audit-time">' + new Date(log.created_at).toLocaleString() + '</div>' +
                '</div>' +
                details +
                '</div>';
        });
        document.getElementById('auditLogBody').innerHTML = html;
    })
    .catch(function(e) {
        document.getElementById('auditLogBody').innerHTML = '<div class="text-center py-4 text-danger">Failed to load audit logs.</div>';
    });
}

// === IMAGE LIGHTBOX ===
window.openScreenshot = function(src) {
    var old = document.getElementById('imageLightbox');
    if (old) old.remove();

    var overlay = document.createElement('div');
    overlay.id = 'imageLightbox';
    overlay.style.cssText = 'display:flex!important;align-items:center;justify-content:center;position:fixed;top:0;left:0;width:100%;height:100%;z-index:100000;background:rgba(0,0,0,0.85);cursor:zoom-out;';

    var closeBtn = document.createElement('button');
    closeBtn.innerHTML = '&times;';
    closeBtn.style.cssText = 'position:absolute;top:15px;right:25px;font-size:32px;color:white;background:none;border:none;cursor:pointer;z-index:100001;';
    closeBtn.onclick = function(ev) {
        ev.stopPropagation();
        var ol = document.getElementById('imageLightbox');
        if (ol) { ol.remove(); document.body.style.overflow = ''; }
    };

    var imgContainer = document.createElement('div');
    imgContainer.style.cssText = 'display:flex;align-items:center;justify-content:center;height:100%;padding:40px;';

    var img = document.createElement('img');
    img.id = 'lightboxImage';
    img.style.cssText = 'max-width:100%;max-height:90vh;object-fit:contain;border-radius:8px;';
    img.alt = '';

    imgContainer.appendChild(img);
    overlay.appendChild(closeBtn);
    overlay.appendChild(imgContainer);

    overlay.onclick = function(ev) {
        if (ev.target === overlay) {
            var ol = document.getElementById('imageLightbox');
            if (ol) { ol.remove(); document.body.style.overflow = ''; }
        }
    };

    img.src = src;
    if (img.complete) {
        document.body.appendChild(overlay);
        document.body.style.overflow = 'hidden';
    } else {
        img.onload = function() {
            document.body.appendChild(overlay);
            document.body.style.overflow = 'hidden';
        };
        img.onerror = function() {
            document.body.appendChild(overlay);
            document.body.style.overflow = 'hidden';
        };
        setTimeout(function() {
            if (!overlay.parentNode) {
                document.body.appendChild(overlay);
                document.body.style.overflow = 'hidden';
            }
        }, 5000);
    }
};

// ESC key to close
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        var ol = document.getElementById('imageLightbox');
        if (ol) { ol.remove(); document.body.style.overflow = ''; }
    }
});

// ===== Payment date / search filter (Andrew 2026-10-22) =====
// Dates = server-side (para kumpleto ang verified list, hindi lang 50).
// Search = client-side (walang reload).
(function(){
    var form = document.getElementById('pv-form');
    var fromEl = document.getElementById('pv-from');
    var toEl = document.getElementById('pv-to');
    var searchEl = document.getElementById('pv-search');
    var countEl = document.getElementById('pv-count');
    var activeEl = document.getElementById('pv-active-filter');
    if(!fromEl || !toEl) return;

    function todayStr(){ var d=new Date(); return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0'); }
    function shift(days){ var d=new Date(); d.setDate(d.getDate()+days); return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0'); }

    var submitTimer = null;
    function reloadWithDates(){
        if(!form) return;
        clearTimeout(submitTimer);
        submitTimer = setTimeout(function(){ form.submit(); }, 800);
    }

    function apply(){
        var from = fromEl.value || '';
        var to = toEl.value || '';
        var q = (searchEl.value || '').trim().toLowerCase();
        var cards = document.querySelectorAll('.payment-card');
        var shown = 0, total = 0;

        cards.forEach(function(card){
            if(!card.hasAttribute('data-search') && !card.hasAttribute('data-pdate')) return;
            total++;
            var pd = card.getAttribute('data-pdate') || '';
            var hay = card.getAttribute('data-search') || '';
            var ok = true;

            if(from || to){
                if(!pd){ ok = false; }
                else {
                    if(from && pd < from) ok = false;
                    if(to && pd > to) ok = false;
                }
            }
            if(ok && q && hay.indexOf(q) === -1){ ok = false; }

            card.style.display = ok ? '' : 'none';
            if(ok) shown++;
        });

        countEl.textContent = shown + ' / ' + total + ' record' + (total===1?'':'s') + ' na ipinapakita';

        var bits = [];
        if(from) bits.push('mula ' + from);
        if(to) bits.push('hanggang ' + to);
        if(q) bits.push('search: "' + q + '"');
        if(bits.length){
            activeEl.style.display='';
            activeEl.innerHTML = '<i class="fas fa-filter"></i> Filter: ' + bits.join(' · ') +
                ' <a href="#" id="pv-clear" class="ms-2">clear</a>';
            var clr = document.getElementById('pv-clear');
            if(clr) clr.onclick = function(ev){ ev.preventDefault(); reset(); };
        } else {
            activeEl.style.display='none'; activeEl.innerHTML='';
        }
    }

    function reset(){
        window.location.href = form ? form.getAttribute('action') : window.location.pathname;
    }

    document.querySelectorAll('.pv-quick').forEach(function(btn){
        btn.addEventListener('click', function(){
            document.querySelectorAll('.pv-quick').forEach(function(b){ b.classList.remove('active'); });
            btn.classList.add('active');
            var r = btn.getAttribute('data-range');
            fromEl.value=''; toEl.value='';
            if(r === 'today'){ fromEl.value = todayStr(); toEl.value = todayStr(); }
            else if(r === 'yesterday'){ fromEl.value = shift(-1); toEl.value = shift(-1); }
            else if(r === '7'){ fromEl.value = shift(-6); toEl.value = todayStr(); }
            else if(r === '30'){ fromEl.value = shift(-29); toEl.value = todayStr(); }
            else if(r === 'month'){ var d=new Date(); fromEl.value = new Date(d.getFullYear(), d.getMonth(), 1).toISOString().slice(0,10); toEl.value = todayStr(); }
            apply();
            reloadWithDates();
        });
    });

    ['change','input'].forEach(function(ev){
        fromEl.addEventListener(ev, function(){
            document.querySelectorAll('.pv-quick').forEach(function(b){ b.classList.remove('active'); });
            apply(); reloadWithDates();
        });
        toEl.addEventListener(ev, function(){
            document.querySelectorAll('.pv-quick').forEach(function(b){ b.classList.remove('active'); });
            apply(); reloadWithDates();
        });
    });
    searchEl.addEventListener('input', apply);

    apply();
})();
</script>
@endpush
