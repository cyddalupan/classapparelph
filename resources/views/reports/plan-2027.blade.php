<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>2027 Plan — Metrics</title>
<style>
  :root{
    --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --bg:#f6f8fb;
    --accent:#6f42c1; --good:#059669; --warn:#b45309; --bad:#dc2626; --blue:#0284c7;
  }
  *{box-sizing:border-box;}
  body{margin:0;background:var(--bg);color:var(--ink);
       font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;}
  .wrap{max-width:1120px;margin:0 auto;padding:28px 20px 60px;}
  header.top{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:22px;}
  h1{font-size:1.5rem;margin:0;font-weight:800;letter-spacing:-.01em;}
  .sub{color:var(--muted);font-size:.8rem;margin-top:4px;}
  .tag{font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.6px;
       color:var(--accent);background:#f3effb;border:1px solid #e2d9f3;border-radius:999px;padding:3px 10px;}
  h2{font-size:.78rem;text-transform:uppercase;letter-spacing:.7px;color:var(--muted);
     margin:26px 0 10px;font-weight:800;}
  .grid{display:grid;gap:12px;}
  .g4{grid-template-columns:repeat(auto-fit,minmax(200px,1fr));}
  .g3{grid-template-columns:repeat(auto-fit,minmax(260px,1fr));}
  .card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px 16px;
        box-shadow:0 1px 3px rgba(15,23,42,.05);}
  .kpi-label{font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:var(--muted);}
  .kpi-val{font-size:1.55rem;font-weight:800;letter-spacing:-.02em;margin-top:4px;line-height:1.15;}
  .kpi-sub{font-size:.72rem;color:#94a3b8;margin-top:4px;}
  .kpi-card.accent{border-left:4px solid var(--accent);}
  .kpi-card.green{border-left:4px solid var(--good);}
  .kpi-card.blue{border-left:4px solid var(--blue);}
  .kpi-card.amber{border-left:4px solid var(--warn);}
  table{width:100%;border-collapse:collapse;font-size:.82rem;background:#fff;
        border:1px solid var(--line);border-radius:12px;overflow:hidden;}
  th,td{padding:9px 12px;text-align:left;border-bottom:1px solid #eef2f7;}
  th{background:#f8fafc;font-size:.68rem;text-transform:uppercase;letter-spacing:.5px;color:var(--muted);font-weight:800;}
  td.num,th.num{text-align:right;font-variant-numeric:tabular-nums;}
  tr:last-child td{border-bottom:none;}
  .bar{height:8px;background:#eef2f7;border-radius:999px;overflow:hidden;}
  .bar > span{display:block;height:100%;background:var(--accent);}
  .pill{display:inline-block;font-size:.68rem;font-weight:800;padding:2px 8px;border-radius:999px;}
  .pill.g{background:#e6f4ea;color:var(--good);}
  .pill.a{background:#fff3cd;color:#856404;}
  .pill.r{background:#fde8e8;color:var(--bad);}
  .note{font-size:.76rem;color:var(--muted);margin-top:10px;line-height:1.5;}
  .two{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
  @media(max-width:760px){.two{grid-template-columns:1fr;}}
</style>
</head>
<body>
<div class="wrap">

  <header class="top">
    <div>
      <h1>2027 Plan — Numbers</h1>
      <div class="sub">Consol · Class · iPrint · Cinco — base sa aktwal na system data (2026) at targets mula sa 2027 plan.</div>
    </div>
    <span class="tag">Read-only</span>
  </header>

  <h2>2026 Actuals</h2>
  <div class="grid g4">
    <div class="card kpi-card accent">
      <div class="kpi-label">Revenue 2026</div>
      <div class="kpi-val">₱{{ number_format($revenue, 0) }}</div>
      <div class="kpi-sub">{{ number_format($orders) }} orders</div>
    </div>
    <div class="card kpi-card blue">
      <div class="kpi-label">Total Pcs</div>
      <div class="kpi-val">{{ number_format($pcs) }}</div>
      <div class="kpi-sub">{{ number_format($avgPcs, 1) }} pcs/order</div>
    </div>
    <div class="card kpi-card green">
      <div class="kpi-label">Avg Order Value</div>
      <div class="kpi-val">₱{{ number_format($avgOrder, 0) }}</div>
      <div class="kpi-sub">per order</div>
    </div>
    <div class="card kpi-card amber">
      <div class="kpi-label">Monthly Pace</div>
      <div class="kpi-val">₱{{ number_format($monthlyAvg, 0) }}</div>
      <div class="kpi-sub">avg ng huling 4 na buwan</div>
    </div>
  </div>

  <h2>Monthly Run-rate (2026)</h2>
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
  <div class="note">
    Tala: nagsimula ang system data noong Sep 2026 (migration), kaya 4 buwan lang ang takbo dito.
    Ang monthly pace (₱{{ number_format($monthlyAvg, 0) }}) ang basehan ng gap sa ibaba.
    <br>
    <strong>Palagay:</strong> ang “2.5M → 2.8M → 4M” sa plano ay <em>buwanang</em> revenue —
    ito ang tumutugma sa takbo ng system (₱1.9M–2.3M / buwan). Sabihin kung taunan,
    at iba ang basehan.
  </div>

  <h2>2027 Targets vs Actual Pace</h2>
  <div class="grid g3">
    @foreach(['current' => ['Current reference', 'amber'], 'target' => ['2027 target', 'green'], 'ambition' => ['Long-term ambition', 'blue']] as $key => $meta)
      @php $t = $targets[$key]; @endphp
      <div class="card kpi-card {{ $meta[1] }}">
        <div class="kpi-label">{{ $meta[0] }}</div>
        <div class="kpi-val">₱{{ number_format($t['amount'], 0) }}</div>
        <div class="kpi-sub">
          Gap sa pace: ₱{{ number_format($t['gap'], 0) }}
          @if($t['gap_pct'] !== null)
            <span class="pill {{ $t['gap_pct'] > 0 ? 'a' : 'g' }}">{{ $t['gap_pct'] > 0 ? '+' : '' }}{{ $t['gap_pct'] }}%</span>
          @endif
        </div>
      </div>
    @endforeach
  </div>

  <h2>Ano ang Kailangan para sa 2027 Target (₱{{ number_format($targets['target']['amount'], 0) }} / buwan)</h2>
  <div class="grid g4">
    <div class="card">
      <div class="kpi-label">Orders / Buwan</div>
      <div class="kpi-val">{{ number_format($ordersNeeded) }}</div>
      <div class="kpi-sub">sa avg ₱{{ number_format($avgOrder, 0) }} / order</div>
    </div>
    <div class="card">
      <div class="kpi-label">Orders / Araw</div>
      <div class="kpi-val">{{ $ordersNeededPerDay }}</div>
      <div class="kpi-sub">kasalukuyan: {{ $currentOrdersPerDay }} / araw</div>
    </div>
    <div class="card">
      <div class="kpi-label">Revenue / Araw</div>
      <div class="kpi-val">₱{{ number_format($targets['target']['amount'] / 30, 0) }}</div>
      <div class="kpi-sub">kailangan bawat araw</div>
    </div>
    <div class="card">
      <div class="kpi-label">Gap sa Pace</div>
      <div class="kpi-val {{ $targets['target']['gap'] > 0 ? 'pill r' : '' }}" style="font-size:1.15rem;">
        ₱{{ number_format($targets['target']['gap'], 0) }}
      </div>
      <div class="kpi-sub">dagdag bawat buwan</div>
    </div>
  </div>

  <h2>Department Breakdown (2026)</h2>
  <table>
    <thead>
      <tr><th>Department</th><th class="num">Orders</th><th class="num">Revenue</th><th class="num">Share</th><th style="width:38%;">Bar</th></tr>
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

  <h2>Customer &amp; Delivery</h2>
  <div class="grid g4">
    <div class="card">
      <div class="kpi-label">Customers</div>
      <div class="kpi-val">{{ number_format($distinctCustomers) }}</div>
      <div class="kpi-sub">distinct sa 2026</div>
    </div>
    <div class="card">
      <div class="kpi-label">Repeat Customers</div>
      <div class="kpi-val">{{ number_format($repeatCustomers) }}</div>
      <div class="kpi-sub">{{ $repeatRate }}% repeat rate</div>
    </div>
    <div class="card">
      <div class="kpi-label">Delivery Completion</div>
      <div class="kpi-val">{{ $doneRate }}%</div>
      <div class="kpi-sub">delivered / completed</div>
    </div>
    <div class="card">
      <div class="kpi-label">Avg Pcs / Order</div>
      <div class="kpi-val">{{ number_format($avgPcs, 1) }}</div>
      <div class="kpi-sub">{{ number_format($pcs) }} pcs total</div>
    </div>
  </div>

  <div class="note" style="margin-top:26px;">
    Buod: ang 2026 take-rate ay ₱{{ number_format($monthlyAvg, 0) }} / buwan. Para umabot sa
    ₱{{ number_format($targets['target']['amount'], 0) }} / buwan, kailangan ng
    {{ number_format($ordersNeeded) }} orders bawat buwan ({{ $ordersNeededPerDay }} / araw) sa
    kasalukuyang avg order value na ₱{{ number_format($avgOrder, 0) }}. O kaya, taasan ang avg order
    value o dagdagan ang volume — ang dalawang iyon ang leverage.
  </div>

</div>
</body>
</html>
