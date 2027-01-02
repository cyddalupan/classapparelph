<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>2027 Plan</title>
<style>
  :root{
    --ink:#0f172a; --muted:#64748b; --line:#e2e8f0;
    --accent:#6f42c1; --good:#059669; --warn:#b45309; --blue:#0284c7; --bad:#dc2626;
  }
  *{box-sizing:border-box;margin:0;padding:0;}
  html,body{height:100%;}
  body{
    background:#0b1020; color:#e8edf7; overflow:hidden;
    font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;
  }
  .deck{position:relative;height:100vh;width:100vw;}
  .slide{
    position:absolute; inset:0; display:none;
    padding:4vh 5vw 11vh;
    flex-direction:column; justify-content:center;
    animation:fade .45s ease;
  }
  .slide.on{display:flex;}
  @keyframes fade{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
  .eyebrow{font-size:.82rem;font-weight:800;text-transform:uppercase;letter-spacing:1.6px;color:#a78bfa;margin-bottom:1.1rem;}
  h1{font-size:clamp(2rem,4.6vw,3.6rem);font-weight:800;letter-spacing:-.02em;line-height:1.06;}
  h2{font-size:clamp(1.3rem,2.4vw,2rem);font-weight:800;letter-spacing:-.01em;margin-bottom:1.4rem;}
  .lede{font-size:clamp(.95rem,1.5vw,1.2rem);color:#94a3b8;margin-top:1rem;line-height:1.5;max-width:60ch;}
  .row{display:grid;gap:clamp(.7rem,1.4vw,1.2rem);}
  .r2{grid-template-columns:repeat(2,1fr);}
  .r3{grid-template-columns:repeat(3,1fr);}
  .r4{grid-template-columns:repeat(4,1fr);}
  .tile{
    background:rgba(255,255,255,.045); border:1px solid rgba(255,255,255,.10);
    border-radius:16px; padding:clamp(.9rem,1.6vw,1.5rem);
    border-left:4px solid #64748b;
  }
  .tile.p{border-left-color:#a78bfa;}
  .tile.g{border-left-color:#34d399;}
  .tile.b{border-left-color:#38bdf8;}
  .tile.a{border-left-color:#fbbf24;}
  .t-label{font-size:clamp(.6rem,.8vw,.72rem);font-weight:800;text-transform:uppercase;letter-spacing:.9px;color:#94a3b8;}
  .t-val{font-size:clamp(1.5rem,3.4vw,2.9rem);font-weight:800;letter-spacing:-.02em;margin-top:.35rem;line-height:1.05;}
  .t-sub{font-size:clamp(.66rem,.86vw,.8rem);color:#7c8aa5;margin-top:.4rem;}
  table{width:100%;border-collapse:collapse;font-size:clamp(.75rem,1.05vw,.98rem);}
  th,td{padding:.55rem .7rem;text-align:left;border-bottom:1px solid rgba(255,255,255,.08);}
  th{font-size:.68rem;text-transform:uppercase;letter-spacing:.8px;color:#94a3b8;font-weight:800;}
  td.num,th.num{text-align:right;font-variant-numeric:tabular-nums;}
  tr:last-child td{border-bottom:none;}
  .bar{height:10px;border-radius:999px;background:rgba(255,255,255,.09);overflow:hidden;}
  .bar>span{display:block;height:100%;background:#a78bfa;}
  .pill{display:inline-block;font-size:.68rem;font-weight:800;padding:.15rem .55rem;border-radius:999px;}
  .pill.g{background:rgba(52,211,153,.16);color:#34d399;}
  .pill.a{background:rgba(251,191,36,.16);color:#fbbf24;}
  .pill.r{background:rgba(248,113,113,.16);color:#f87171;}
  .foot{font-size:clamp(.68rem,.9vw,.82rem);color:#64748b;margin-top:1.4rem;line-height:1.55;}
  .big{font-size:clamp(1.9rem,4.2vw,3.4rem);font-weight:800;letter-spacing:-.02em;}

  .hud{
    position:fixed; left:0; right:0; bottom:0; z-index:20;
    display:flex; align-items:center; gap:14px;
    padding:0 5vw 1.4vh;
  }
  .progress{flex:1;height:3px;border-radius:999px;background:rgba(255,255,255,.12);overflow:hidden;}
  .progress>span{display:block;height:100%;width:0;background:#a78bfa;transition:width .25s linear;}
  .dots{display:flex;gap:6px;}
  .dot{width:7px;height:7px;border-radius:50%;background:rgba(255,255,255,.22);cursor:pointer;}
  .dot.on{background:#a78bfa;}
  .nav{display:flex;gap:6px;}
  .nav button{
    background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);color:#cbd5e1;
    border-radius:8px;padding:.35rem .7rem;font-size:.85rem;font-weight:700;cursor:pointer;
  }
  .nav button:hover{background:rgba(255,255,255,.13);}
  .count{font-size:.72rem;color:#64748b;font-variant-numeric:tabular-nums;min-width:44px;text-align:right;}
  @media(max-width:820px){
    .r4{grid-template-columns:repeat(2,1fr);}
    .r3{grid-template-columns:1fr;}
  }
</style>
</head>
<body>
<div class="deck" id="deck">

  {{-- 1 — COVER --}}
  <section class="slide on">
    <div class="eyebrow">Consol · Class · iPrint · Cinco</div>
    <h1>2027 Plan<br>Numbers</h1>
    <div class="lede">2026 actuals mula sa system, katabi ng 2027 targets.</div>
  </section>

  {{-- 2 — 2026 ACTUALS --}}
  <section class="slide">
    <div class="eyebrow">2026 Actuals</div>
    <h2>Ang taon sa apat na numero</h2>
    <div class="row r4">
      <div class="tile p">
        <div class="t-label">Revenue</div>
        <div class="t-val">₱{{ number_format($revenue, 0) }}</div>
        <div class="t-sub">{{ number_format($orders) }} orders</div>
      </div>
      <div class="tile b">
        <div class="t-label">Total Pcs</div>
        <div class="t-val">{{ number_format($pcs) }}</div>
        <div class="t-sub">{{ number_format($avgPcs, 1) }} pcs/order</div>
      </div>
      <div class="tile g">
        <div class="t-label">Avg Order</div>
        <div class="t-val">₱{{ number_format($avgOrder, 0) }}</div>
        <div class="t-sub">per order</div>
      </div>
      <div class="tile a">
        <div class="t-label">Monthly Pace</div>
        <div class="t-val">₱{{ number_format($monthlyAvg, 0) }}</div>
        <div class="t-sub">huling 4 na buwan</div>
      </div>
    </div>
  </section>

  {{-- 3 — MONTHLY RUN-RATE --}}
  <section class="slide">
    <div class="eyebrow">Monthly Run-rate</div>
    <h2>2026 buwan-buwan</h2>
    <table>
      <thead>
        <tr><th>Buwan</th><th class="num">Orders</th><th class="num">Revenue</th><th class="num">Avg / Order</th></tr>
      </thead>
      <tbody>
        @foreach($byMonth as $m => $v)
        <tr>
          <td>{{ \Illuminate\Support\Carbon::parse($m . '-01')->format('M Y') }}</td>
          <td class="num">{{ number_format($v['orders']) }}</td>
          <td class="num">₱{{ number_format($v['revenue'], 0) }}</td>
          <td class="num">₱{{ number_format($v['revenue'] / max($v['orders'], 1), 0) }}</td>
        </tr>
        @endforeach
      </tbody>
    </table>
    <div class="foot">Nagsimula ang system data noong Sep 2026 — kaya 4 buwan ang takbo.</div>
  </section>

  {{-- 4 — TARGETS --}}
  <section class="slide">
    <div class="eyebrow">Targets</div>
    <h2>Targets vs kasalukuyang pace</h2>
    <div class="row r3">
      @foreach(['current' => ['Reference', 'a'], 'target' => ['2027 Target', 'g'], 'ambition' => ['Ambition', 'b']] as $key => $meta)
        @php $t = $targets[$key]; @endphp
        <div class="tile {{ $meta[1] }}">
          <div class="t-label">{{ $meta[0] }}</div>
          <div class="t-val">₱{{ number_format($t['amount'], 0) }}</div>
          <div class="t-sub">
            Gap: ₱{{ number_format($t['gap'], 0) }}
            @if($t['gap_pct'] !== null)
              <span class="pill {{ $t['gap_pct'] > 0 ? 'a' : 'g' }}">{{ $t['gap_pct'] > 0 ? '+' : '' }}{{ $t['gap_pct'] }}%</span>
            @endif
          </div>
        </div>
      @endforeach
    </div>
    <div class="foot">Buwanang basehan — tumutugma sa ₱1.9M–2.3M/buwan na takbo.</div>
  </section>

  {{-- 5 — WHAT IT TAKES --}}
  <section class="slide">
    <div class="eyebrow">Para sa ₱{{ number_format($targets['target']['amount'], 0) }} / buwan</div>
    <h2>Ano ang kailangan</h2>
    <div class="row r4">
      <div class="tile p">
        <div class="t-label">Orders / Buwan</div>
        <div class="t-val">{{ number_format($ordersNeeded) }}</div>
        <div class="t-sub">sa avg ₱{{ number_format($avgOrder, 0) }}</div>
      </div>
      <div class="tile g">
        <div class="t-label">Orders / Araw</div>
        <div class="t-val">{{ $ordersNeededPerDay }}</div>
        <div class="t-sub">ngayon: {{ $currentOrdersPerDay }}</div>
      </div>
      <div class="tile b">
        <div class="t-label">Revenue / Araw</div>
        <div class="t-val">₱{{ number_format($targets['target']['amount'] / 30, 0) }}</div>
        <div class="t-sub">kailangan araw-araw</div>
      </div>
      <div class="tile a">
        <div class="t-label">Gap / Buwan</div>
        <div class="t-val">₱{{ number_format($targets['target']['gap'], 0) }}</div>
        <div class="t-sub">dagdag na kailangan</div>
      </div>
    </div>
  </section>

  {{-- 6 — DEPARTMENT --}}
  <section class="slide">
    <div class="eyebrow">Department Breakdown</div>
    <h2>Saan galing ang revenue</h2>
    <table>
      <thead>
        <tr><th>Department</th><th class="num">Orders</th><th class="num">Revenue</th><th class="num">Share</th><th style="width:34%;">Bar</th></tr>
      </thead>
      <tbody>
        @foreach($deptRows as $d)
        <tr>
          <td><strong>{{ $d['name'] }}</strong></td>
          <td class="num">{{ number_format($d['orders']) }}</td>
          <td class="num">₱{{ number_format($d['revenue'], 0) }}</td>
          <td class="num">{{ $d['share'] }}%</td>
          <td><div class="bar"><span style="width:{{ min($d['share'], 100) }}%"></span></div></td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </section>

  {{-- 7 — CUSTOMERS --}}
  <section class="slide">
    <div class="eyebrow">Customers &amp; Delivery</div>
    <h2>Base at katapatan</h2>
    <div class="row r4">
      <div class="tile p">
        <div class="t-label">Customers</div>
        <div class="t-val">{{ number_format($distinctCustomers) }}</div>
        <div class="t-sub">distinct sa 2026</div>
      </div>
      <div class="tile g">
        <div class="t-label">Repeat</div>
        <div class="t-val">{{ number_format($repeatCustomers) }}</div>
        <div class="t-sub">{{ $repeatRate }}% repeat rate</div>
      </div>
      <div class="tile b">
        <div class="t-label">Completion</div>
        <div class="t-val">{{ $doneRate }}%</div>
        <div class="t-sub">delivered / completed</div>
      </div>
      <div class="tile a">
        <div class="t-label">Pcs / Order</div>
        <div class="t-val">{{ number_format($avgPcs, 1) }}</div>
        <div class="t-sub">{{ number_format($pcs) }} pcs</div>
      </div>
    </div>
  </section>

  {{-- 8 — SUMMARY --}}
  <section class="slide">
    <div class="eyebrow">Buod</div>
    <h2>Ang leverage</h2>
    <div class="big">₱{{ number_format($monthlyAvg, 0) }} <span style="color:#64748b;font-size:.5em;">→</span> ₱{{ number_format($targets['target']['amount'], 0) }}</div>
    <div class="lede">
      Kailangan ng <strong>{{ number_format($ordersNeeded) }} orders/buwan</strong>
      ({{ $ordersNeededPerDay }}/araw) sa kasalukuyang avg na ₱{{ number_format($avgOrder, 0) }}.
      Ang dalawang leverage: <strong>volume</strong> o <strong>avg order value</strong>.
    </div>
  </section>

</div>

<div class="hud">
  <div class="dots" id="dots"></div>
  <div class="progress"><span id="bar"></span></div>
  <div class="count" id="count"></div>
  <div class="nav">
    <button id="prev" title="Previous (←)">‹</button>
    <button id="pause" title="Pause / Play (Space)">❚❚</button>
    <button id="next" title="Next (→)">›</button>
  </div>
</div>

<script>
(function () {
  var SLIDE_MS = 7000;
  var slides = Array.prototype.slice.call(document.querySelectorAll('.slide'));
  var dotsWrap = document.getElementById('dots');
  var bar = document.getElementById('bar');
  var count = document.getElementById('count');
  var idx = 0, elapsed = 0, paused = false;

  slides.forEach(function (s, i) {
    var d = document.createElement('span');
    d.className = 'dot' + (i === 0 ? ' on' : '');
    d.addEventListener('click', function () { go(i); });
    dotsWrap.appendChild(d);
  });
  var dots = Array.prototype.slice.call(dotsWrap.children);

  function paint() {
    dots.forEach(function (d, i) { d.classList.toggle('on', i === idx); });
    count.textContent = (idx + 1) + ' / ' + slides.length;
  }
  function go(n) {
    idx = (n + slides.length) % slides.length;
    elapsed = 0;
    slides.forEach(function (s, i) { s.classList.toggle('on', i === idx); });
    bar.style.width = '0%';
    paint();
  }
  paint();

  setInterval(function () {
    if (paused) { return; }
    elapsed += 200;
    bar.style.width = Math.min(100, (elapsed / SLIDE_MS) * 100) + '%';
    if (elapsed >= SLIDE_MS) { go(idx + 1); }
  }, 200);

  document.getElementById('next').addEventListener('click', function () { go(idx + 1); });
  document.getElementById('prev').addEventListener('click', function () { go(idx - 1); });
  var pauseBtn = document.getElementById('pause');
  pauseBtn.addEventListener('click', function () {
    paused = !paused;
    pauseBtn.textContent = paused ? '▶' : '❚❚';
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowRight') { go(idx + 1); }
    else if (e.key === 'ArrowLeft') { go(idx - 1); }
    else if (e.key === ' ') { e.preventDefault(); pauseBtn.click(); }
    else if (e.key === 'f') { if (document.fullscreenElement) { document.exitFullscreen(); } else { document.documentElement.requestFullscreen(); } }
  });
})();
</script>
</body>
</html>
