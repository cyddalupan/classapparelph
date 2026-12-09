@extends('layouts.app')

@section('title', 'Collection Rules — Settings (DRAFT)')

@push('styles')
<style>
    .cr-wrap { padding: 18px 22px 60px; max-width: 1180px; }
    .cr-head { display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:4px; }
    .cr-head h1 { font-size:1.35rem; font-weight:700; margin:0; color:#0f172a; }
    .cr-sub { color:#64748b; font-size:.85rem; margin:2px 0 16px; }
    .cr-draft { background:#fff7ed; border:1px solid #fdba74; color:#9a3412; border-radius:8px;
        padding:10px 14px; font-size:.84rem; margin-bottom:16px; }
    .cr-draft b { color:#7c2d12; }

    .cr-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px; margin-bottom:14px; }
    .cr-card h2 { font-size:.78rem; letter-spacing:.05em; text-transform:uppercase; color:#64748b;
        font-weight:800; margin:0 0 10px; }
    .cr-row { display:flex; gap:18px; flex-wrap:wrap; }
    .cr-field { display:flex; flex-direction:column; gap:4px; min-width:150px; }
    .cr-field label { font-size:.72rem; font-weight:700; color:#475569; }
    .cr-field input, .cr-field select { border:1px solid #cbd5e1; border-radius:7px; padding:6px 9px;
        font-size:.85rem; color:#0f172a; background:#fff; }
    .cr-field input[type=number] { width:110px; }
    .cr-hint { font-size:.7rem; color:#94a3b8; }

    .cr-toggle { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:9px;
        border:1px solid #e2e8f0; background:#f8fafc; margin-bottom:10px; }
    .cr-toggle .t { font-weight:700; font-size:.88rem; color:#0f172a; }
    .cr-toggle .d { font-size:.75rem; color:#64748b; }
    .cr-toggle input { width:18px; height:18px; }

    table.cr-tbl { width:100%; border-collapse:collapse; font-size:.82rem; }
    table.cr-tbl th { background:#f8fafc; color:#475569; text-align:left; padding:8px 10px;
        font-size:.7rem; text-transform:uppercase; letter-spacing:.03em; border-bottom:1px solid #e2e8f0; white-space:nowrap; }
    table.cr-tbl td { padding:7px 10px; border-bottom:1px solid #f1f5f9; vertical-align:middle; }
    table.cr-tbl td.num { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }

    .cr-pill { display:inline-block; font-size:.7rem; font-weight:800; padding:2px 8px;
        border-radius:20px; border:1px solid transparent; white-space:nowrap; }
    .cr-pill.ok { background:#f1f5f9; color:#475569; border-color:#e2e8f0; }
    .cr-pill.watch { background:#fef3c7; color:#92400e; border-color:#fde68a; }
    .cr-pill.breach { background:#fee2e2; color:#991b1b; border-color:#fecaca; }

    .cr-stats { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:14px; }
    .cr-stat { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:9px 14px; min-width:130px; }
    .cr-stat .l { font-size:.66rem; text-transform:uppercase; letter-spacing:.04em; color:#94a3b8; font-weight:800; }
    .cr-stat .v { font-size:1.05rem; font-weight:800; color:#0f172a; }

    .cr-buckets { display:flex; gap:8px; flex-wrap:wrap; }
    .cr-bucket { flex:1; min-width:96px; background:#f8fafc; border:1px solid #e2e8f0;
        border-radius:9px; padding:8px 10px; text-align:center; }
    .cr-bucket .d { font-size:.68rem; font-weight:800; color:#64748b; text-transform:uppercase; }
    .cr-bucket .n { font-size:1.15rem; font-weight:800; color:#0f172a; }

    .cr-save { position:sticky; bottom:0; background:#fff; border-top:1px solid #e2e8f0;
        padding:12px 0; display:flex; gap:10px; align-items:center; }
    .cr-save button { background:#0d9488; color:#fff; border:none; border-radius:8px;
        padding:9px 18px; font-weight:700; font-size:.86rem; cursor:pointer; }
    .cr-save button:hover { background:#0f766e; }
    .cr-saved { color:#15803d; font-weight:700; font-size:.82rem; }
</style>
@endpush

@section('content')
<div class="cr-wrap">
    <div class="cr-head">
        <h1>Collection Rules</h1>
    </div>
    <div class="cr-sub">Automatic na pagsingil ng DISPATCH / UNPAID orders — settings at preview.</div>

    <div class="cr-draft">
        <b>DRAFT — hindi pa tumatakbo.</b> Nababago mo ang rules at nakikita ang preview,
        pero <b>walang notification na ipinapadala at walang lock</b> kahit i-ON ang switch.
        Kailangan pa ng scheduler (wala pang <code>schedule:run</code> ang app na ito) at
        ng final na approval mo bago ito maging automatic.
    </div>

    @if($saved)
        <div class="cr-card" style="border-color:#86efac;background:#f0fdf4;">
            <b style="color:#15803d;">Na-save.</b> Naka-record na ang settings — preview lang ang gumalaw.
        </div>
    @endif

    @php $settings = $snapshot['settings']; $totals = $snapshot['totals']; @endphp

    <div class="cr-stats">
        <div class="cr-stat"><div class="l">Orders (may balanse)</div><div class="v">{{ $totals['orders'] ?? 0 }}</div></div>
        <div class="cr-stat"><div class="l">Agents</div><div class="v">{{ $totals['agents'] ?? 0 }}</div></div>
        <div class="cr-stat"><div class="l">Kabuuang unpaid</div><div class="v">₱{{ number_format((float) ($totals['due'] ?? 0), 2) }}</div></div>
        <div class="cr-stat"><div class="l">Unpaid na 14+ araw</div><div class="v">₱{{ number_format((float) ($totals['due_14plus'] ?? 0), 2) }}</div></div>
        <div class="cr-stat"><div class="l">Lalabag</div><div class="v" style="color:#b91c1c;">{{ $totals['breach'] ?? 0 }}</div></div>
        <div class="cr-stat"><div class="l">Panoorin</div><div class="v" style="color:#b45309;">{{ $totals['watch'] ?? 0 }}</div></div>
    </div>

    <div class="cr-card">
        <h2>Distribution ng tagal</h2>
        <div class="cr-buckets">
            @foreach(['0-6' => '0-6 araw', '7-13' => '7-13 araw', '14-20' => '14-20 araw', '21-29' => '21-29 araw', '30+' => '30+ araw'] as $k => $lbl)
                <div class="cr-bucket">
                    <div class="d">{{ $lbl }}</div>
                    <div class="n">{{ $snapshot['buckets'][$k] ?? 0 }}</div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Naka-id para hindi makuha ng querySelector ang logout form ng layout. --}}
    <form id="crSettingsForm" method="POST" action="{{ route('sales.prototype.collection-rules') }}">
        @csrf

        <div class="cr-card">
            <h2>Activation</h2>
            <label class="cr-toggle">
                <input type="checkbox" name="is_active" value="1" {{ !empty($settings['is_active']) ? 'checked' : '' }}>
                <span>
                    <span class="t">I-activate ang rules</span><br>
                    <span class="d">Kapag naka-OFF, walang gagawin ang system kahit anong threshold.</span>
                </span>
            </label>
            <label class="cr-toggle">
                <input type="checkbox" name="dry_run" value="1" {{ !empty($settings['dry_run']) ? 'checked' : '' }}>
                <span>
                    <span class="t">Dry-run mode</span><br>
                    <span class="d">Ipakita lang ang listahan — walang reminder na ipapadala, walang lock.</span>
                </span>
            </label>
        </div>

        <div class="cr-card">
            <h2>Notification (bell button)</h2>
            <div class="cr-row">
                <div class="cr-field">
                    <label>Unang reminder pagkalipas ng (araw)</label>
                    <input type="number" name="notify_after_days" min="1" max="120"
                           value="{{ (int) $settings['notify_after_days'] }}">
                    <span class="cr-hint">Default 7 — ika-7 araw mula nang ma-tag na DISPATCH/UNPAID.</span>
                </div>
                <div class="cr-field">
                    <label>Ulitin kada (araw)</label>
                    <input type="number" name="notify_repeat_days" min="1" max="120"
                           value="{{ (int) $settings['notify_repeat_days'] }}">
                    <span class="cr-hint">Default 7 — lingguhan pagkatapos ng una.</span>
                </div>
                <div class="cr-field">
                    <label>Oras ng padala</label>
                    <select name="notify_hour">
                        @for($h = 0; $h < 24; $h++)
                            <option value="{{ $h }}" {{ (int) $settings['notify_hour'] === $h ? 'selected' : '' }}>
                                {{ sprintf('%02d:00', $h) }}
                            </option>
                        @endfor
                    </select>
                    <span class="cr-hint">Pipiliin pa kung PH time o server time.</span>
                </div>
            </div>
        </div>

        <div class="cr-card">
            <h2>Batas (hierarchy)</h2>
            <div class="cr-row" style="margin-bottom:12px;">
                <div class="cr-field" style="min-width:320px;">
                    <label>Basehan ng pagbilang</label>
                    <select name="basis">
                        @foreach($modes as $key => $label)
                            <option value="{{ $key }}" {{ $settings['basis'] === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="cr-field" style="min-width:260px;">
                    <label>Kapag lumabag</label>
                    <select name="enforcement">
                        <option value="warn" {{ $settings['enforcement'] === 'warn' ? 'selected' : '' }}>Warn lang (notify)</option>
                        <option value="block" {{ $settings['enforcement'] === 'block' ? 'selected' : '' }}>Block (pigilan ang bagong sale)</option>
                    </select>
                </div>
            </div>

            <table class="cr-tbl" id="crThresholds">
                <thead>
                    <tr>
                        <th>Araw</th>
                        <th>Porsyento ng base</th>
                        <th>Fixed na halaga (₱)</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($settings['thresholds'] as $t)
                        <tr>
                            <td><input type="number" class="cr-t-day" min="1" value="{{ (int) ($t['day'] ?? 0) }}" style="width:80px;"></td>
                            <td><input type="number" class="cr-t-pct" min="0" max="100" value="{{ (int) ($t['percent'] ?? 0) }}" style="width:80px;"></td>
                            <td><input type="number" class="cr-t-amt" min="0" step="0.01" value="{{ (int) ($t['amount'] ?? 0) }}" style="width:130px;"></td>
                            <td><button type="button" onclick="this.closest('tr').remove(); crSync();" style="border:none;background:none;color:#dc2626;font-weight:700;cursor:pointer;">✕</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button type="button" onclick="crAdd()" style="margin-top:8px;border:1px dashed #94a3b8;background:#fff;border-radius:7px;padding:6px 12px;font-size:.8rem;font-weight:600;cursor:pointer;">+ Dagdag na antas</button>
            <input type="hidden" name="thresholds_json" id="crThresholdsJson">
            <div class="cr-hint" style="margin-top:6px;">Ang mas mataas na `araw` ay mas mataas na antas. Kung maraming antas ang naabot, ang pinakamalaki ang gagamitin.</div>
        </div>

        <div class="cr-card">
            <h2>Dry-run preview — per agent ({{ count($snapshot['agents']) }})</h2>
            <table class="cr-tbl">
                <thead>
                    <tr>
                        <th>Agent</th>
                        <th class="num">Orders</th>
                        <th class="num">Kabuuang sale</th>
                        <th class="num">Unpaid</th>
                        <th class="num">Unpaid 14+</th>
                        <th>Antas</th>
                        <th class="num">Kailangang bayaran</th>
                        <th class="num">Kulang</th>
                        <th>Kalagayan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($snapshot['agents'] as $a)
                        <tr>
                            <td>{{ $a['agent'] }}</td>
                            <td class="num">{{ $a['orders'] }}</td>
                            <td class="num">₱{{ number_format((float) $a['total'], 2) }}</td>
                            <td class="num">₱{{ number_format((float) $a['due'], 2) }}</td>
                            <td class="num">₱{{ number_format((float) ($a['due14'] ?? 0), 2) }}</td>
                            <td>
                                @if($a['level'])
                                    {{ (int) $a['level']['day'] }}d / {{ (int) $a['level']['percent'] }}%
                                @else
                                    <span style="color:#94a3b8;">—</span>
                                @endif
                            </td>
                            <td class="num">₱{{ number_format((float) ($a['required'] ?? 0), 2) }}</td>
                            <td class="num" style="color:{{ ($a['gap'] ?? 0) > 0 ? '#b91c1c' : '#16a34a' }};">
                                ₱{{ number_format((float) ($a['gap'] ?? 0), 2) }}
                            </td>
                            <td>
                                <span class="cr-pill {{ $a['status'] ?? 'ok' }}">
                                    {{ ($a['status'] ?? 'ok') === 'breach' ? 'Lalabag' : ((($a['status'] ?? 'ok') === 'watch') ? 'Panoorin' : 'OK') }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" style="color:#94a3b8;">Walang DISPATCH/UNPAID na may balanse.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="cr-save">
            <button type="submit">I-save ang settings</button>
            <span class="cr-hint">Walang ipapadala — settings lang ang binabago.</span>
        </div>
    </form>
</div>

<script>
function crSync() {
    var rows = document.querySelectorAll('#crThresholds tbody tr');
    var out = [];
    rows.forEach(function (tr) {
        var day = tr.querySelector('.cr-t-day');
        if (!day) return;
        out.push({
            day: parseInt(day.value || '0', 10),
            percent: parseInt(tr.querySelector('.cr-t-pct').value || '0', 10),
            amount: parseFloat(tr.querySelector('.cr-t-amt').value || '0')
        });
    });
    document.getElementById('crThresholdsJson').value = JSON.stringify(out);
}
function crAdd() {
    var tb = document.querySelector('#crThresholds tbody');
    var tr = document.createElement('tr');
    tr.innerHTML = '<td><input type="number" class="cr-t-day" min="1" value="30" style="width:80px;"></td>'
        + '<td><input type="number" class="cr-t-pct" min="0" max="100" value="100" style="width:80px;"></td>'
        + '<td><input type="number" class="cr-t-amt" min="0" step="0.01" value="0" style="width:130px;"></td>'
        + '<td><button type="button" onclick="this.closest(\'tr\').remove(); crSync();" style="border:none;background:none;color:#dc2626;font-weight:700;cursor:pointer;">✕</button></td>';
    tb.appendChild(tr);
    crSync();
}
document.addEventListener('DOMContentLoaded', function () {
    crSync();
    document.querySelectorAll('#crThresholds input').forEach(function (el) {
        el.addEventListener('input', crSync);
    });
    // Importante: piliin lang ang form ng page na ito — may logout form din ang layout.
    var f = document.getElementById('crSettingsForm');
    if (f) f.addEventListener('submit', crSync);
});
</script>
@endsection
