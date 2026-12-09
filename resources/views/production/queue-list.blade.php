@extends('layouts.app')

@section('title', 'Production Queue — Mockup · Project · Fabric')

@push('styles')
<style>
    .pq-wrap { padding: 18px 22px 40px; }
    .pq-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 4px; }
    .pq-head h1 { font-size: 1.3rem; font-weight: 700; margin: 0; color: #0f172a; }
    .pq-back { margin-left: auto; background: #475569; color: #fff; border-radius: 8px; padding: 8px 14px; font-size: .82rem; font-weight: 600; text-decoration: none; }
    .pq-back:hover { background: #334155; color: #fff; }
    .pq-sub { color: #64748b; font-size: .85rem; margin: 2px 0 14px; }
    .pq-stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
    .pq-stat { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 16px; min-width: 120px; }
    .pq-stat .lbl { font-size: .66rem; letter-spacing: .04em; text-transform: uppercase; color: #94a3b8; font-weight: 700; }
    .pq-stat .val { font-size: 1.12rem; font-weight: 700; color: #0f172a; }

    .pq-tools { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
    .pq-tools input[type=text] { border: 1px solid #cbd5e1; border-radius: 8px; padding: 7px 11px; font-size: .84rem; min-width: 240px; }
    .pq-tools select { border: 1px solid #cbd5e1; border-radius: 8px; padding: 7px 10px; font-size: .84rem; }

    .pq-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(268px, 1fr)); gap: 14px; }
    .pq-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 3px rgba(15,23,42,.05); display: flex; flex-direction: column; }
    .pq-card.pq-nomock { border-style: dashed; }
    .pq-thumb { position: relative; background: #f1f5f9; height: 210px; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .pq-thumb img { width: 100%; height: 100%; object-fit: contain; cursor: zoom-in; background: #fff; }
    .pq-thumb .nomk { color: #94a3b8; font-size: .78rem; text-align: center; padding: 10px; }
    .pq-badge { position: absolute; top: 8px; left: 8px; font-size: .66rem; font-weight: 700; letter-spacing: .03em; background: rgba(15,23,42,.82); color: #fff; border-radius: 6px; padding: 3px 8px; text-transform: uppercase; }
    .pq-prio { position: absolute; top: 8px; right: 8px; font-size: .68rem; font-weight: 800; background: #dc2626; color: #fff; border-radius: 6px; padding: 3px 8px; }
    .pq-body { padding: 11px 13px 13px; }
    .pq-proj { font-size: 1.02rem; font-weight: 800; color: #0f172a; text-transform: capitalize; letter-spacing: .01em; }
    .pq-fabric { font-size: .8rem; font-weight: 700; color: #0f766e; margin-top: 3px; }
    .pq-fabric.none { color: #cbd5e1; font-weight: 600; }
    .pq-meta { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .pq-chip { font-size: .68rem; font-weight: 600; background: #f1f5f9; color: #334155; border-radius: 999px; padding: 2px 9px; }
    .pq-chip.stage { background: #eef2ff; color: #4338ca; }
    .pq-chip.due { background: #fef3c7; color: #92400e; }
    .pq-desc { font-size: .72rem; color: #94a3b8; margin-top: 7px; line-height: 1.35; }
    .pq-empty { background: #fff; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 36px; text-align: center; color: #94a3b8; }
</style>
@endpush

@section('content')
<div class="pq-wrap">
    <div class="pq-head">
        <h1>🏭 Production Queue</h1>
        <div style="display:flex;gap:8px;align-items:center;">
            <a href="{{ route('production.queue-slideshow', ['per' => 9, 'sec' => 7]) }}" class="pq-back">← Slideshow</a>
            {{-- (2026-12-03, Andrew) Slideshow-only accounts (Warehouse TV) = read-only:
                 huwag ipakita ang MP4/HTML downloads (403 naman sa kanila). --}}
            @unless(auth()->user()->isQueueSlideshowOnly())
            <a href="{{ route('production.queue-slideshow.video', ['per' => 9, 'sec' => 15]) }}" class="pq-back" style="background:#0f766e;border-color:#0f766e;color:#fff;" title="MP4 para sa TV — may pipiliin kung 5/6/9 kada slide">⬇ Download MP4</a>
            @endunless
        </div>
    </div>
    <div class="pq-sub">
        Read-only (admin lang). Mga order na nasa <b>FOR FORMAT, PRINTING, PRESSING, CUTTING, SEWING, QA</b> —
        mockup, 1-word project name, at fabric na gagamitin. As of {{ $generatedAt->format('M j, Y g:i A') }}.
    </div>

    <div class="pq-stats">
        <div class="pq-stat"><div class="lbl">Orders</div><div class="val">{{ number_format($orderCount) }}</div></div>
        <div class="pq-stat"><div class="lbl">Items</div><div class="val">{{ number_format($itemCount) }}</div></div>
        <div class="pq-stat"><div class="lbl">May Mockup</div><div class="val">{{ number_format($withMockup) }}</div></div>
    </div>

    <div class="pq-tools">
        <input type="text" id="pqSearch" placeholder="Search project / fabric / agent / sales#...">
        <select id="pqStage">
            <option value="">All stages</option>
            @foreach($stages as $st)
                <option value="{{ $st }}">{{ $st }}</option>
            @endforeach
        </select>
        <select id="pqMock">
            <option value="">Lahat ng mockup</option>
            <option value="yes">May mockup lang</option>
            <option value="no">Walang mockup lang</option>
        </select>
        <span class="text-muted" id="pqCount" style="font-size:13px;"></span>
    </div>

    @if($orderCount === 0)
        <div class="pq-empty">Walang order sa production ngayon.</div>
    @else
    <div class="pq-grid" id="pqGrid">
        @foreach($rows as $r)
            @foreach($r['items'] as $k => $it)
                <div class="pq-card {{ $it['mockup'] === '' ? 'pq-nomock' : '' }}"
                     data-search="{{ strtolower($it['project'] . ' ' . $it['fabric'] . ' ' . $r['agent'] . ' ' . $r['number'] . ' ' . $it['garment']) }}"
                     data-stage="{{ $r['stage'] }}"
                     data-mock="{{ $it['mockup'] === '' ? 'no' : 'yes' }}">
                    <div class="pq-thumb">
                        <span class="pq-badge">{{ $r['stage'] }}</span>
                        @if($r['priority'])
                            <span class="pq-prio">P{{ $r['priority'] }}</span>
                        @endif
                        @if($it['mockup'] !== '')
                            <img src="{{ $it['mockup'] }}" alt="mockup {{ $it['project'] }}" loading="lazy">
                        @else
                            <span class="nomk">Walang mockup na naka-attach</span>
                        @endif
                    </div>
                    <div class="pq-body">
                        <div class="pq-proj">{{ $it['project'] }}</div>
                        <div class="pq-fabric {{ $it['fabric'] === '' ? 'none' : '' }}">
                            {{ $it['fabric'] !== '' ? $it['fabric'] : 'Walang fabric na nakalagay' }}
                        </div>
                        <div class="pq-meta">
                            @if($it['garment'] !== '')<span class="pq-chip">{{ $it['garment'] }}</span>@endif
                            @if($it['qty'] > 0)<span class="pq-chip">{{ number_format($it['qty']) }} pcs</span>@endif
                            <span class="pq-chip">{{ $r['agent'] }}</span>
                            @if($r['due'] !== '')<span class="pq-chip due">Due {{ $r['due'] }}</span>@endif
                            <span class="pq-chip stage">{{ $r['stage'] }}</span>
                        </div>
                        @if($it['desc'] !== '' && strtoupper($it['desc']) !== strtoupper($it['garment'] . ' - ' . $it['fabric']))
                            <div class="pq-desc">{{ $it['desc'] }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        @endforeach
    </div>
    @endif
</div>

<script>
(function () {
    var grid = document.getElementById('pqGrid');
    if (!grid) { return; }
    var cards = Array.prototype.slice.call(grid.querySelectorAll('.pq-card'));
    var q = document.getElementById('pqSearch');
    var st = document.getElementById('pqStage');
    var mk = document.getElementById('pqMock');
    var cnt = document.getElementById('pqCount');

    function apply() {
        var term = (q.value || '').toLowerCase().trim();
        var stage = st.value;
        var mock = mk.value;
        var shown = 0;
        cards.forEach(function (c) {
            var ok = (!term || (c.getAttribute('data-search') || '').indexOf(term) !== -1)
                && (!stage || c.getAttribute('data-stage') === stage)
                && (!mock || c.getAttribute('data-mock') === mock);
            c.style.display = ok ? '' : 'none';
            if (ok) { shown++; }
        });
        if (cnt) { cnt.textContent = shown + ' / ' + cards.length + ' cards'; }
    }
    [q, st, mk].forEach(function (el) { if (el) { el.addEventListener('input', apply); el.addEventListener('change', apply); } });
    apply();

    // Click to zoom (read-only lightbox, walang binabago sa data)
    grid.addEventListener('click', function (e) {
        var img = e.target.closest('img');
        if (!img) { return; }
        var ov = document.createElement('div');
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.88);z-index:99999;display:flex;align-items:center;justify-content:center;cursor:zoom-out;padding:24px;';
        var big = document.createElement('img');
        big.src = img.src;
        big.style.cssText = 'max-width:96vw;max-height:92vh;background:#fff;border-radius:10px;';
        ov.appendChild(big);
        ov.addEventListener('click', function () { ov.remove(); });
        document.body.appendChild(ov);
    });
})();
</script>
@endsection
