<!DOCTYPE html>
<html lang="fil">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Production Queue — TV (offline)</title>
<style>
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #0b1120; font-family: Inter, "Segoe UI", Arial, sans-serif; color: #e2e8f0; overflow: hidden; }
    .bar { display: flex; align-items: center; gap: 12px; padding: 10px 16px 6px; font-size: 13px; }
    .bar b { color: #f8fafc; font-size: 15px; letter-spacing: .02em; }
    .bar .sp { flex: 1 1 auto; }
    .bar .meta { color: #94a3b8; font-size: 12px; }
    .prog { height: 4px; background: #1e293b; margin: 0 16px; border-radius: 999px; overflow: hidden; }
    .prog > i { display: block; height: 100%; width: 0; background: linear-gradient(90deg,#4f46e5,#0ea5e9); }
    .stage { height: calc(100vh - 62px); padding: 8px 16px 14px; }
    .slide { display: none; width: 100%; height: 100%; }
    .slide.active { display: block; }
    .grid { display: grid; gap: 10px; height: 100%; }
    .grid.c3 { grid-template-columns: repeat(3, 1fr); grid-template-rows: repeat(2, 1fr); }
    .grid.c3x3 { grid-template-columns: repeat(3, 1fr); grid-template-rows: repeat(3, 1fr); }
    .card { position: relative; background: #fff; border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; min-height: 0; box-shadow: 0 6px 18px rgba(0,0,0,.35); }
    .card.late { box-shadow: 0 0 0 4px #dc2626, 0 6px 18px rgba(0,0,0,.35); }
    .thumb { position: relative; flex: 1 1 auto; min-height: 0; background: #e2e8f0; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .thumb img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
    .nomk { color: #94a3b8; font-size: 16px; }
    .badge { position: absolute; top: 7px; left: 7px; font-size: 10px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; background: rgba(15,23,42,.85); color: #fff; border-radius: 5px; padding: 2px 8px; }
    .badge.add { background: #7c3aed; }
    .prio { position: absolute; top: 7px; right: 7px; font-size: 11px; font-weight: 800; background: #dc2626; color: #fff; border-radius: 5px; padding: 2px 9px; }
    .late { position: absolute; bottom: 7px; right: 7px; font-size: 11px; font-weight: 800; background: #dc2626; color: #fff; border-radius: 5px; padding: 3px 9px; }
    .info { flex: 0 0 auto; padding: 7px 10px 9px; background: #fff; }
    .proj { font-size: 20px; font-weight: 800; color: #0f172a; text-transform: uppercase; line-height: 1.1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .fabric { font-size: 13px; font-weight: 800; color: #0f766e; margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .fabric.none { color: #cbd5e1; }
    .line { display: flex; gap: 6px; overflow: hidden; margin-top: 4px; }
    .chip { font-size: 11px; font-weight: 700; background: #f1f5f9; color: #334155; border-radius: 999px; padding: 1px 8px; white-space: nowrap; }
    .chip.stage { background: #eef2ff; color: #4338ca; }
    .chip.due { background: #fef3c7; color: #92400e; }
    .grid.c3x3 .proj { font-size: 16px; }
    .grid.c3x3 .fabric { font-size: 12px; }
    .grid.c3x3 .chip { font-size: 10px; }
    .empty { color: #94a3b8; text-align: center; padding-top: 20vh; font-size: 18px; }
</style>
</head>
<body>
@php
    $chunks = array_chunk($cards, max(1, (int) $perSlide));
@endphp
<div class="bar">
    <b>🏭 PRODUCTION QUEUE · TV</b>
    <span class="meta">{{ $cardCount }} cards · {{ $overdueCount }} late · {{ count($chunks) }} slides · {{ $seconds }}s · generated {{ $generatedAt->format('M j, Y g:i A') }}</span>
    <span class="sp"></span>
    <span class="meta" id="cur">slide 1/{{ max(1, count($chunks)) }}</span>
    <span class="meta">[Space] pause · [←/→] lipat</span>
</div>
<div class="prog"><i id="bar"></i></div>
<div class="stage" id="stage">
@forelse($chunks as $si => $chunk)
    <div class="slide {{ $si === 0 ? 'active' : '' }}" data-slide="{{ $si }}">
        <div class="grid {{ $perSlide == 9 ? 'c3x3' : 'c3' }}">
            @foreach($chunk as $c)
                <div class="card {{ !empty($c['days_late']) ? 'late' : '' }}">
                    <div class="thumb">
                        <span class="badge {{ !empty($c['is_additional']) ? 'add' : '' }}">{{ !empty($c['is_additional']) ? 'ADDITIONAL' : $c['stage'] }}</span>
                        @if(!empty($c['priority']))<span class="prio">P{{ $c['priority'] }}</span>@endif
                        @if(!empty($c['mockup_inline']))
                            <img src="{{ $c['mockup_inline'] }}" alt="{{ $c['project'] }}">
                        @else
                            <span class="nomk">Walang mockup</span>
                        @endif
                        @if(!empty($c['days_late']))<span class="late">{{ (int) $c['days_late'] }}D LATE</span>@endif
                    </div>
                    <div class="info">
                        <div class="proj">{{ $c['project'] }}</div>
                        <div class="fabric {{ empty($c['fabric']) ? 'none' : '' }}">{{ !empty($c['fabric']) ? $c['fabric'] : 'Walang fabric' }}</div>
                        <div class="line">
                            @if(!empty($c['qty']))<span class="chip">{{ number_format($c['qty']) }} pcs</span>@endif
                            <span class="chip">{{ $c['agent'] }}</span>
                            @if(!empty($c['due']))<span class="chip due">Due {{ $c['due'] }}</span>@endif
                            <span class="chip stage">{{ $c['stage'] }}</span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@empty
    <div class="slide active"><div class="empty">Walang card na maipapakita.</div></div>
@endforelse
</div>
<script>
(function () {
    var SECONDS = {{ (int) $seconds }};
    var slides = Array.prototype.slice.call(document.querySelectorAll('.slide'));
    if (!slides.length) { return; }
    var idx = 0, paused = false, elapsed = 0, TICK = 250;
    var bar = document.getElementById('bar'), cur = document.getElementById('cur');

    function show(n) {
        idx = (n + slides.length) % slides.length;
        slides.forEach(function (s, i) { s.classList.toggle('active', i === idx); });
        elapsed = 0;
        if (bar) { bar.style.width = '0%'; }
        if (cur) { cur.textContent = 'slide ' + (idx + 1) + '/' + slides.length; }
    }
    setInterval(function () {
        if (paused) { return; }
        elapsed += TICK;
        if (bar) { bar.style.width = Math.min(100, (elapsed / (SECONDS * 1000)) * 100) + '%'; }
        if (elapsed >= SECONDS * 1000) { elapsed = 0; show(idx + 1); }
    }, TICK);
    show(0);
    document.addEventListener('keydown', function (e) {
        if (e.key === ' ') { e.preventDefault(); paused = !paused; }
        if (e.key === 'ArrowLeft') { show(idx - 1); }
        if (e.key === 'ArrowRight') { show(idx + 1); }
        if (e.key === 'f' || e.key === 'F') {
            if (document.fullscreenElement) { document.exitFullscreen(); }
            else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
        }
    });
    document.addEventListener('click', function () {
        if (document.fullscreenElement) { document.exitFullscreen(); }
        else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
    });
})();
</script>
</body>
</html>
