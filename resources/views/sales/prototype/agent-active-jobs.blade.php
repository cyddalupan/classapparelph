@extends('layouts.app')

@section('title', 'My Active Jobs')

@section('content')
<div class="container-fluid py-3" style="max-width:1000px;">

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h4 class="mb-0"><i class="fas fa-list-ol me-2" style="color:#6f42c1;"></i>My Active Jobs</h4>
        <span class="badge" style="background:#eef2ff;color:#4338ca;">{{ count($rows) }} order</span>
        <div class="ms-auto d-flex gap-2">
            <a href="{{ route('sales.team.dashboard') }}" class="action-btn"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        </div>
    </div>

    <div class="alert alert-light border py-2 mb-3" style="font-size:12px;color:#475569;">
        <i class="fas fa-circle-info me-1"></i>
        Dito lang lumalabas ang mga order na hindi pa naka-DISPATCH. Stages:
        <strong>{{ implode(' · ', $stages) }}</strong>.
        Kapag naka-DISPATCH na pataas, wala na sa listahang ito.
    </div>

    <form method="GET" action="{{ route('sales.team.active-jobs') }}" class="d-flex gap-2 mb-3">
        <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search sales# o customer..." style="max-width:280px;">
        <button class="action-btn primary" type="submit"><i class="fas fa-magnifying-glass"></i> Search</button>
        @if($search !== '')
            <a href="{{ route('sales.team.active-jobs') }}" class="action-btn">Clear</a>
        @endif
        <button type="button" class="action-btn ms-auto" id="ajCopyBtn"><i class="fas fa-copy"></i> Copy as text</button>
    </form>

    <div class="card mb-3">
        <div class="card-body p-3">
            <div class="d-flex align-items-center mb-2">
                <strong style="font-size:13px;">Text format</strong>
                <span id="ajCopied" class="text-success ms-2" style="display:none;font-size:12px;">✓ Copied!</span>
            </div>
            <textarea id="ajText" class="form-control" rows="{{ max(6, min(24, count($rows) + 2)) }}" readonly
                style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px;white-space:pre;background:#f8fafc;">{{ $text }}</textarea>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <table class="table table-sm mb-0" style="font-size:13px;">
                <thead style="background:#f8fafc;">
                    <tr>
                        <th>#</th>
                        <th>SALES#</th>
                        <th>Customer</th>
                        <th>Stage</th>
                        <th class="text-end">Pcs</th>
                        <th>Due</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $i => $r)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>
                                <a href="{{ route('sales.prototype.show', $r['id']) }}" target="_blank" style="font-weight:600;">{{ $r['sales_number'] }}</a>
                            </td>
                            <td>{{ $r['customer'] ?: '—' }}</td>
                            <td><span style="font-size:11px;background:#eef2ff;color:#4338ca;border-radius:6px;padding:2px 8px;font-weight:600;">{{ $r['stage'] }}</span></td>
                            <td class="text-end">{{ $r['qty'] }}</td>
                            <td>
                                @php $dl = $r['days_left']; @endphp
                                @if($dl === null)
                                    <span class="text-muted">—</span>
                                @elseif($dl < 0)
                                    <span class="text-danger fw-semibold">{{ abs($dl) }} day(s) overdue</span>
                                @elseif($dl === 0)
                                    <span class="text-warning fw-semibold">Due today</span>
                                @else
                                    <span class="fw-semibold">{{ $dl }} day(s) due</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                Walang active job sa stages na ito.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.getElementById('ajCopyBtn')?.addEventListener('click', function () {
    var el = document.getElementById('ajText');
    if (!el) return;
    el.select();
    el.setSelectionRange(0, 999999);
    var done = function () {
        var ok = document.getElementById('ajCopied');
        if (ok) { ok.style.display = 'inline'; setTimeout(function(){ ok.style.display = 'none'; }, 1800); }
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(el.value).then(done).catch(function(){ document.execCommand('copy'); done(); });
    } else {
        document.execCommand('copy');
        done();
    }
});
</script>
@endsection
