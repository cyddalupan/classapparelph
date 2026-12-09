@extends('layouts.app')

@section('title', 'In Production List — FOR FORMAT → QA')

@push('styles')
<style>
    .ipx-wrap { padding: 18px 22px 40px; }
    .ipx-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 6px; }
    .ipx-head h1 { font-size: 1.3rem; font-weight: 700; margin: 0; color: #0f172a; }
    .ipx-sub { color: #64748b; font-size: .85rem; margin: 2px 0 16px; }
    .ipx-back { margin-left: auto; background: #475569; color: #fff; border-radius: 8px; padding: 8px 14px; font-size: .82rem; font-weight: 600; text-decoration: none; }
    .ipx-back:hover { background: #334155; color: #fff; }
    .ipx-stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
    .ipx-stat { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 16px; min-width: 120px; }
    .ipx-stat .lbl { font-size: .66rem; letter-spacing: .04em; text-transform: uppercase; color: #94a3b8; font-weight: 700; }
    .ipx-stat .val { font-size: 1.15rem; font-weight: 700; color: #0f172a; }
    .ipx-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px 18px; margin-bottom: 16px; }
    .ipx-card h2 { font-size: .95rem; font-weight: 700; color: #0f172a; margin: 0 0 8px; }
    .ipx-card textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px; line-height: 1.55; color: #1e293b; background: #f8fafc; white-space: pre; }
    .ipx-copy { background: #0ea5e9; color: #fff; border: none; border-radius: 8px; padding: 8px 16px; font-size: .82rem; font-weight: 600; cursor: pointer; }
    .ipx-copy:hover { background: #0284c7; }
    .ipx-copied { color: #16a34a; font-size: .8rem; font-weight: 600; margin-left: 8px; display: none; }
    table.ipx-tbl { width: 100%; border-collapse: collapse; font-size: .84rem; }
    table.ipx-tbl th { background: #f8fafc; color: #475569; text-align: left; padding: 9px 12px; font-weight: 700; font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; border-bottom: 1px solid #e2e8f0; white-space: nowrap; }
    table.ipx-tbl td { padding: 8px 12px; border-bottom: 1px solid #f1f5f9; color: #1e293b; }
    table.ipx-tbl tbody tr:hover td { background: #f8fafc; }
    table.ipx-tbl td.num { text-align: right; white-space: nowrap; }
    .ipx-stage { font-size: .72rem; background: #eef2ff; color: #4338ca; border-radius: 6px; padding: 2px 8px; font-weight: 600; white-space: nowrap; }
</style>
@endpush

@section('content')
<div class="ipx-wrap">
    <div class="ipx-head">
        <h1>🏭 In Production — FOR FORMAT → QA</h1>
        <a href="{{ route('sales.prototype.list') }}" class="ipx-back">← Bumalik sa Manager List</a>
    </div>
    <div class="ipx-sub">
        Read-only. Mga order na nasa <b>FOR FORMAT, PRINTING, PRESSING, CUTTING, SEWING, QA</b> pa —
        hindi kasama ang DISPATCH pataas. Naka-sort sa <b>Priority 1 → 15</b>, tapos <b>due date</b>.
        As of {{ $generatedAt->format('M j, Y g:i A') }}.
    </div>

    <div class="ipx-stats">
        <div class="ipx-stat"><div class="lbl">Orders</div><div class="val">{{ number_format($orderCount) }}</div></div>
        <div class="ipx-stat"><div class="lbl">Kabuuang Piraso</div><div class="val">{{ number_format($totalPcs) }}</div></div>
        @foreach($stages as $st)
            @if(($perStage[$st] ?? 0) > 0)
                <div class="ipx-stat"><div class="lbl">{{ $st }}</div><div class="val">{{ number_format($perStage[$st]) }}</div></div>
            @endif
        @endforeach
    </div>

    <div class="ipx-card">
        <h2>📋 List as Text</h2>
        <textarea id="ipxText" rows="16" readonly>{{ $text }}</textarea>
        <div style="margin-top:10px;">
            <button type="button" class="ipx-copy" id="ipxCopyBtn">📄 Copy</button>
            <span class="ipx-copied" id="ipxCopied">✓ Copied!</span>
        </div>
    </div>

    @if($orderCount === 0)
        <div class="ipx-card" style="text-align:center;color:#94a3b8;">Walang order sa FOR FORMAT → QA ngayon.</div>
    @else
    <div class="ipx-card" style="padding:0;overflow:hidden;">
        <table class="ipx-tbl">
            <thead>
                <tr>
                    <th style="width:44px;">#</th>
                    <th style="width:56px;">Prio</th>
                    <th>Project</th>
                    <th class="num">Piraso</th>
                    <th>Agent</th>
                    <th>Stage</th>
                    <th>Due</th>
                    <th>SALES#</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $i => $r)
                    <tr>
                        <td class="num">{{ $i + 1 }}</td>
                        <td class="num">{{ $r['priority'] ?: '—' }}</td>
                        <td>{{ $r['project'] }}</td>
                        <td class="num">{{ number_format($r['pcs']) }}</td>
                        <td>{{ $r['agent'] }}</td>
                        <td><span class="ipx-stage">{{ $r['stage'] }}</span></td>
                        <td style="white-space:nowrap;font-size:.78rem;">
                            @if($r['due'])
                                {{ $r['due'] }}
                                @if($r['days_left'] !== null)
                                    <span style="font-weight:700;color:{{ $r['days_left'] < 0 ? '#dc2626' : ($r['days_left'] === 0 ? '#d97706' : '#16a34a') }};">
                                        ({{ $r['days_left'] < 0 ? abs($r['days_left']).'d late' : ($r['days_left'] === 0 ? 'today' : $r['days_left'].'d') }})
                                    </span>
                                @endif
                            @else
                                <span style="color:#cbd5e1;">—</span>
                            @endif
                        </td>
                        <td style="font-size:.76rem;color:#64748b;">{{ $r['number'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

<script>
(function () {
    var btn = document.getElementById('ipxCopyBtn');
    var area = document.getElementById('ipxText');
    var done = document.getElementById('ipxCopied');
    if (!btn || !area) { return; }
    btn.addEventListener('click', function () {
        var ok = function () { if (done) { done.style.display = 'inline'; setTimeout(function () { done.style.display = 'none'; }, 1500); } };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(area.value).then(ok).catch(function () { area.select(); document.execCommand('copy'); ok(); });
        } else {
            area.select(); document.execCommand('copy'); ok();
        }
    });
})();
</script>
@endsection
