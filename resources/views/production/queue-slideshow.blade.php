@extends('layouts.app')

@section('title', 'Production Queue — TV Slideshow')

@push('styles')
<style>
    html, body { background: #0b1120 !important; }
    /* (2026-11-30) TV mode: alisin ang page padding ng layout para eksaktong kasya
       sa 1920x1080 — walang scroll. Ito lang ang page na ito ang apektado. */
    .content-area { padding: 0 !important; overflow: hidden !important; }
    .page-content { padding: 0 !important; background: transparent !important; border: 0 !important; box-shadow: none !important; border-radius: 0 !important; }
    .top-header { display: none !important; }
    .qs-wrap { padding: 8px 12px 10px; }

    .qs-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; color: #e2e8f0; }
    .qs-bar h1 { font-size: 1rem; font-weight: 700; margin: 0; color: #f8fafc; letter-spacing: .02em; }
    .qs-bar .sep { flex: 1 1 auto; }
    .qs-bar a, .qs-bar button { border: 1px solid #334155; background: #1e293b; color: #e2e8f0; border-radius: 7px; padding: 5px 11px; font-size: .74rem; font-weight: 600; text-decoration: none; cursor: pointer; }
    .qs-bar a:hover, .qs-bar button:hover { background: #334155; color: #fff; }
    .qs-bar .on { background: #4f46e5; border-color: #4f46e5; color: #fff; }
    .qs-bar .dl { background: #0f766e; border-color: #0f766e; color: #fff; }
    .qs-bar .live { color: #94a3b8; font-size: .72rem; }
    /* (2026-11-30, Andrew) Kapag na-hide ang sidebar, ang ☰ sa layout ay kasama sa
       nakatagong top-header — kaya nawawalan ng paraan para ibalik. Bigyan ng sariling
       toggle sa TV bar na ito. Read-only lang, hindi ginagalaw ang layout. */
    .qs-bar .qs-side { background: #1e293b; }

    .qs-stage { height: calc(100vh - 66px); display: flex; align-items: stretch; }
    .qs-slide { display: none; width: 100%; height: 100%; }
    .qs-slide.active { display: block; animation: qsIn .55s cubic-bezier(.22,.68,.35,1) both; }
    @keyframes qsIn {
        from { opacity: 0; transform: translate3d(0, 18px, 0) scale(.985); filter: blur(6px); }
        to   { opacity: 1; transform: translate3d(0, 0, 0) scale(1); filter: blur(0); }
    }

    .qs-grid { display: grid; gap: 10px; height: 100%; }
    .qs-grid.cols-3 { grid-template-columns: repeat(3, 1fr); grid-template-rows: repeat(2, 1fr); }
    .qs-grid.cols-3x3 { grid-template-columns: repeat(3, 1fr); grid-template-rows: repeat(3, 1fr); }

    /* (2026-11-30, Andrew) Premium TV look, v3. Text-first layout: 2 malaking
       linya lang (NAME + FABRIC), tapos isang maliit na meta line. */
    .qs-stage { perspective: 1600px; }

    .qs-card {
        position: relative; border-radius: 18px; overflow: hidden; min-height: 0;
        display: flex; flex-direction: column;
        background: linear-gradient(160deg,#ffffff 0%,#f1f5f9 100%);
        box-shadow: 0 18px 40px rgba(0,0,0,.55), 0 2px 0 rgba(255,255,255,.25) inset;
        transform-origin: 50% 100%;
        transition: transform .5s cubic-bezier(.22,.68,.35,1), box-shadow .4s ease, opacity .45s ease;
    }
    /* glass highlight sa taas ng card */
    .qs-card:after {
        content: ""; position: absolute; left: 0; right: 0; top: 0; height: 46%;
        background: linear-gradient(180deg, rgba(255,255,255,.55), rgba(255,255,255,0));
        pointer-events: none;
    }
    .qs-slide.active .qs-card { animation: qsCardIn .7s cubic-bezier(.19,1,.22,1) both; }
    .qs-slide.active .qs-card:nth-child(1) { animation-delay: .00s; }
    .qs-slide.active .qs-card:nth-child(2) { animation-delay: .07s; }
    .qs-slide.active .qs-card:nth-child(3) { animation-delay: .14s; }
    .qs-slide.active .qs-card:nth-child(4) { animation-delay: .21s; }
    .qs-slide.active .qs-card:nth-child(5) { animation-delay: .28s; }
    .qs-slide.active .qs-card:nth-child(6) { animation-delay: .35s; }
    .qs-slide.active .qs-card:nth-child(7) { animation-delay: .42s; }
    .qs-slide.active .qs-card:nth-child(8) { animation-delay: .49s; }
    .qs-slide.active .qs-card:nth-child(9) { animation-delay: .56s; }
    @keyframes qsCardIn {
        0%   { opacity: 0; transform: translate3d(0, 42px, 0) rotateX(10deg) scale(.9); }
        60%  { opacity: 1; }
        100% { opacity: 1; transform: translate3d(0, 0, 0) rotateX(0) scale(1); }
    }
    .qs-slide.leaving .qs-card { opacity: 0; transform: translate3d(0,-14px,0) scale(.95); }

    .qs-card.late {
        box-shadow: 0 0 0 4px #dc2626, 0 0 34px rgba(220,38,38,.6), 0 18px 40px rgba(0,0,0,.55);
        animation: qsLateGlow 2.4s ease-in-out infinite;
    }
    @keyframes qsLateGlow {
        0%,100% { box-shadow: 0 0 0 4px #dc2626, 0 0 26px rgba(220,38,38,.45), 0 18px 40px rgba(0,0,0,.55); }
        50%     { box-shadow: 0 0 0 4px #ef4444, 0 0 46px rgba(239,68,68,.85), 0 18px 40px rgba(0,0,0,.55); }
    }

    .qs-thumb { position: relative; flex: 1 1 auto; min-height: 0; background: #e8eef6; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .qs-thumb img { width: 100%; height: 100%; object-fit: contain; background: #fff; animation: qsKen 14s ease-out forwards; }
    @keyframes qsKen { from { transform: scale(1); } to { transform: scale(1.07); } }
    .qs-thumb .nomk { color: #94a3b8; font-size: 1.15rem; font-weight: 800; text-align: center; padding: 8px; }

    .qs-badge { position: absolute; z-index: 3; top: 10px; left: 10px; font-size: .84rem; font-weight: 900; letter-spacing: .07em; text-transform: uppercase; background: rgba(15,23,42,.93); color: #fff; border-radius: 8px; padding: 5px 12px; box-shadow: 0 4px 14px rgba(0,0,0,.4); }
    .qs-badge.add { background: linear-gradient(135deg,#7c3aed,#c026d3); }
    .qs-prio { position: absolute; z-index: 3; top: 10px; right: 10px; font-size: .92rem; font-weight: 900; background: linear-gradient(135deg,#dc2626,#f97316); color: #fff; border-radius: 8px; padding: 5px 13px; box-shadow: 0 4px 14px rgba(220,38,38,.55); }
    .qs-late { position: absolute; z-index: 3; bottom: 10px; right: 10px; font-size: .9rem; font-weight: 900; background: linear-gradient(135deg,#b91c1c,#ef4444); color: #fff; border-radius: 8px; padding: 5px 13px; box-shadow: 0 4px 16px rgba(220,38,38,.7); animation: qsPulse 1.9s ease-in-out infinite; }
    @keyframes qsPulse { 0%,100% { transform: scale(1); } 50% { transform: scale(1.08); } }

    /* ---------- TEXT: 2 linya lang ang malaki ---------- */
    .qs-info { flex: 0 0 auto; padding: 10px 16px 12px; background: #fff; border-top: 4px solid #e2e8f0; display: flex; flex-direction: column; }
    .qs-card.late .qs-info { border-top-color: #dc2626; }
    .qs-proj {
        /* (2026-11-30) Kapag mahaba ang pangalan ("Nktiea - Reprocess"), kusang liliit
           para hindi maputol — sinukat sa 1920x1080, walang clipping. */
        font-size: clamp(1.35rem, 2.45vw, 2.9rem); font-weight: 900; color: #0b1120; text-transform: uppercase;
        letter-spacing: -.015em; line-height: 1.02; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        /* Ang pangalan ay laging buo — ang FABRIC ang pumuputol kapag sobra. */
        flex: 0 0 auto;
    }
    .qs-fabric {
        font-size: 1.85rem; font-weight: 900; color: #0f766e; margin-top: 3px;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        flex: 1 1 auto; min-width: 0;
    }
    .qs-fabric.none { color: #cbd5e1; }
    /* isang meta line na lang (qty · agent · due · stage) */
    .qs-meta {
        display: flex; align-items: center; gap: 10px; margin-top: 7px;
        font-size: 1.24rem; font-weight: 800; color: #475569;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .qs-meta .dot { color: #cbd5e1; font-weight: 900; }
    .qs-meta .late-txt { color: #dc2626; font-weight: 900; }

    /* 9 kada slide — bahagyang maliit pero malaki pa rin */
    .qs-grid.cols-3x3 .qs-proj { font-size: clamp(1.15rem, 1.92vw, 2.2rem); }
    .qs-grid.cols-3x3 .qs-fabric { font-size: 1.46rem; }
    .qs-grid.cols-3x3 .qs-meta { font-size: 1.04rem; gap: 7px; margin-top: 5px; }
    .qs-grid.cols-3x3 .qs-badge { font-size: .8rem; padding: 4px 9px; }
    .qs-grid.cols-3x3 .qs-late, .qs-grid.cols-3x3 .qs-prio { font-size: .78rem; padding: 4px 10px; }

    /* (2026-12-03, Andrew) Admin NOTE — huling slide sa TV, malaki at madaling basahin. */
    .qs-note-box {
        height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center;
        background: radial-gradient(circle at 50% 0%, #1e3a8a 0%, #0b1120 62%);
        border: 3px solid #6366f1; border-radius: 22px; padding: 28px 5vw; text-align: center;
        box-shadow: 0 0 60px rgba(99,102,241,.35) inset;
    }
    .qs-note-hi { font-size: clamp(1.2rem, 2.1vh, 2rem); font-weight: 900; letter-spacing: .22em; color: #a5b4fc; text-transform: uppercase; margin-bottom: 22px; }
    /* (2026-12-03, Andrew) Mas malaki ang note text — madaling basahin mula sa layo.
       Ang clamp() ang nag-aadjust depende sa haba/kasya, kaya hindi lumalabas sa screen. */
    .qs-note-txt {
        font-size: clamp(2.6rem, 7.4vh, 7.2rem); font-weight: 900; color: #f8fafc;
        line-height: 1.12; max-width: 34ch; letter-spacing: -.01em;
        text-shadow: 0 6px 34px rgba(0,0,0,.55);
    }
    /* Mahabang note — bababa lang nang kaunti para hindi lumabas sa TV. */
    .qs-note-txt.long { font-size: clamp(2.1rem, 5.4vh, 5.2rem); max-width: 40ch; }
    .qs-note-txt.xlong { font-size: clamp(1.7rem, 4.2vh, 4rem); max-width: 48ch; }
    .qs-note-bar { display: flex; align-items: center; gap: 8px; }
    .qs-note-modal textarea {
        width: 100%; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 12px;
        font-size: .9rem; font-family: inherit; resize: vertical; color: #0f172a;
    }

    .qs-progress { height: 5px; background: #1e293b; border-radius: 999px; overflow: hidden; margin-top: 6px; }
    .qs-progress > i { display: block; height: 100%; width: 0; background: linear-gradient(90deg,#4f46e5,#0ea5e9,#22d3ee); box-shadow: 0 0 12px rgba(34,211,238,.8); transition: width .25s linear; }
</style>
@endpush

@section('content')
<div class="qs-wrap">
    <div class="qs-bar">
        <button type="button" class="qs-side" id="qsSide" title="Ipakita / itago ang sidebar (Alt+S)">☰ Sidebar</button>
        <h1 style="font-size:1.32rem;letter-spacing:.06em;background:linear-gradient(90deg,#e0e7ff,#a5b4fc);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;">🏭 PRODUCTION QUEUE</h1>
        <span class="live" id="qsLive">{{ $cardCount }} cards · {{ $overdueCount }} late · {{ \count($slides) }} slides · {{ $seconds }}s</span>
        <span id="qsClock" class="live" style="font-weight:800;color:#e2e8f0;"></span>
        <span class="sep"></span>
        <a href="{{ route('production.queue-slideshow', ['per'=>6,'sec'=>$seconds]) }}" class="{{ $perSlide === 6 ? 'on' : '' }}">6 / slide</a>
        <a href="{{ route('production.queue-slideshow', ['per'=>9,'sec'=>$seconds]) }}" class="{{ $perSlide === 9 ? 'on' : '' }}">9 / slide</a>
        <button type="button" id="qsPause">⏸ Pause</button>
        <button type="button" id="qsPrev">◀ Prev</button>
        <button type="button" id="qsNext">Next ▶</button>
        {{-- (2026-12-02, Andrew) Ang Warehouse TV account ay slideshow viewer lang. --}}
        @php
            $qsUser = auth()->user();
            // Slideshow-only kapag kasama sa config at hindi siya admin/may list access.
            $qsSlideshowOnly = $qsUser && method_exists($qsUser, 'isQueueSlideshowOnly')
                && $qsUser->isQueueSlideshowOnly();
        @endphp
        {{-- (2026-12-03, Andrew) Warehouse account: read-only Queue List pa rin ang kailangan,
             kaya ang Queue List link ay PARA SA LAHAT; MP4 download lang ang tinatago. --}}
        <a href="{{ route('production.queue-list') }}" class="qs-listlink">📋 Queue List</a>
        @unless($qsSlideshowOnly)
        <button type="button" id="qsDl" class="dl" title="I-download ang MP4 video — i-save sa USB at i-play sa TV">⬇ Download MP4</button>
        @endunless
        @if($qsUser && method_exists($qsUser, 'isAdmin') && $qsUser->isAdmin())
        {{-- (2026-12-03, Andrew) Admin note — lalabas bilang huling slide sa TV. --}}
        <button type="button" id="qsNoteBtn" title="Magsulat ng note para sa slideshow">📝 Note</button>
        @endif
        <a href="javascript:void(0)" id="qsFull">⛶ Fullscreen</a>
    </div>

    <div class="qs-progress"><i id="qsBar"></i></div>

    <div class="qs-stage" id="qsStage">
        @forelse($slides as $si => $slide)
            <div class="qs-slide {{ $si === 0 ? 'active' : '' }}" data-slide="{{ $si }}">
                <div class="qs-grid {{ $perSlide === 9 ? 'cols-3x3' : 'cols-3' }}">
                    @foreach($slide as $c)
                        <div class="qs-card {{ !empty($c['days_late']) ? 'late' : '' }}">
                            <div class="qs-thumb">
                                <span class="qs-badge {{ !empty($c['is_additional']) ? 'add' : '' }}">{{ !empty($c['is_additional']) ? 'ADDITIONAL' : $c['stage'] }}</span>
                                @if($c['priority'])
                                    <span class="qs-prio">P{{ $c['priority'] }}</span>
                                @endif
                                @if(!empty($c['mockup']))
                                    <img src="{{ $c['mockup'] }}" alt="{{ $c['project'] }}">
                                @else
                                    <span class="nomk">Walang mockup</span>
                                @endif
                                @if(!empty($c['days_late']))
                                    <span class="qs-late">{{ (int) $c['days_late'] }}D LATE</span>
                                @endif
                            </div>
                            <div class="qs-info">
                                <div class="qs-proj">{{ $c['project'] }}</div>
                                <div class="qs-fabric {{ empty($c['fabric']) ? 'none' : '' }}">{{ !empty($c['fabric']) ? $c['fabric'] : 'Walang fabric' }}</div>
                                <div class="qs-meta">
                                    @if(!empty($c['qty']))<span>{{ number_format($c['qty']) }} pcs</span><span class="dot">·</span>@endif
                                    @if(!empty($c['agent']))<span>{{ $c['agent'] }}</span><span class="dot">·</span>@endif
                                    @if(!empty($c['due']))<span>Due {{ $c['due'] }}</span><span class="dot">·</span>@endif
                                    <span>{{ $c['stage'] }}</span>
                                    @if(!empty($c['days_late']))<span class="late-txt">· {{ (int) $c['days_late'] }}d late</span>@endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="qs-slide active">
                <div style="color:#94a3b8;text-align:center;padding-top:20vh;font-size:1.1rem;">Walang card na maipapakita.</div>
            </div>
        @endforelse

        {{-- (2026-12-03, Andrew) Admin NOTE — huling slide. Kasya sa 5/6/9 layout,
             hindi humahalo sa card sorting at hindi binabago ang card count. --}}
        @foreach($queueNotes as $ni => $noteTxt)
        <div class="qs-slide qs-note-slide" data-note="1">
            <div class="qs-note-box">
                <div class="qs-note-hi">📝 Note sa Production @if(count($queueNotes) > 1)<span style="opacity:.7;font-weight:700;">· {{ $ni + 1 }}/{{ count($queueNotes) }}</span>@endif</div>
                @php
                    // (2026-12-03, Andrew) Igalang ang blankong linya (Enter) ng admin —
                    // huwag pagdikitin ang mga linya. I-collapse lang ang EXTRA spaces.
                    $__nt = trim(strip_tags($noteTxt));
                    $__nt = preg_replace('/[ \t]+/u', ' ', $__nt);
                    $__nt = preg_replace('/\n{3,}/u', "\n\n", $__nt);
                    $__nl = mb_strlen(preg_replace('/\s+/', ' ', $__nt));
                @endphp
                <div class="qs-note-txt {{ $__nl > 120 ? 'long' : '' }} {{ $__nl > 200 ? 'xlong' : '' }}">{!! nl2br(e(\Illuminate\Support\Str::limit($__nt, 260))) !!}</div>
            </div>
        </div>
        @endforeach
    </div>
</div>

{{-- (2026-11-30, Andrew) Bago mag-download, pipili muna: 5 o 9 kada slide. --}}
<div id="qsDlModal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,.88);z-index:99998;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:14px;padding:22px 24px;max-width:420px;width:92%;box-shadow:0 20px 50px rgba(0,0,0,.5);">
        <div style="font-size:1.05rem;font-weight:800;color:#0f172a;margin-bottom:4px;">⬇ Download na MP4 para sa TV</div>
        <div style="font-size:.8rem;color:#64748b;margin-bottom:14px;">Ilan ang gustong makita kada slide?</div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <a id="qsDl5" href="#" style="flex:1 1 40%;text-align:center;background:#4f46e5;color:#fff;border-radius:9px;padding:14px 10px;font-weight:800;text-decoration:none;">5 kada slide</a>
            <a id="qsDl9" href="#" style="flex:1 1 40%;text-align:center;background:#7c3aed;color:#fff;border-radius:9px;padding:14px 10px;font-weight:800;text-decoration:none;">9 kada slide</a>
        </div>
        <div style="display:flex;gap:10px;margin-top:10px;">
            <a id="qsDl6" href="#" style="flex:1 1 auto;text-align:center;background:#0f766e;color:#fff;border-radius:9px;padding:9px 10px;font-size:.82rem;font-weight:700;text-decoration:none;">6 kada slide (kapareho ng screen)</a>
        </div>
        <div style="font-size:.72rem;color:#94a3b8;margin-top:12px;">~20-40 segundos ang paggawa. Hugutin muna ang popup para makita ang download.</div>
        <div style="text-align:right;margin-top:10px;">
            <button type="button" id="qsDlCancel" style="background:#e2e8f0;border:0;border-radius:8px;padding:8px 16px;font-weight:700;color:#334155;cursor:pointer;font-size:.82rem;">Close</button>
        </div>
    </div>
</div>

@if($qsUser && method_exists($qsUser, 'isAdmin') && $qsUser->isAdmin())
{{-- (2026-12-03, Andrew) Note editor — admin only. Lalabas sa TV bilang huling slide. --}}
<div id="qsNoteModal" class="qs-note-modal" style="display:none;position:fixed;inset:0;background:rgba(2,6,23,.88);z-index:99999;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:14px;padding:22px 24px;max-width:520px;width:94%;box-shadow:0 20px 50px rgba(0,0,0,.5);">
        <div style="font-size:1.05rem;font-weight:800;color:#0f172a;margin-bottom:4px;">📝 Notes para sa TV Slideshow</div>
        <div style="font-size:.8rem;color:#64748b;margin-bottom:12px;">Hanggang <b>5 notes</b>. Isa-isa silang slide sa dulo ng slideshow.</div>

        {{-- Listahan ng umiiral na notes: pwede i-edit o burahin isa-isa. --}}
        <div id="qsNoteList" style="margin-bottom:12px;">
            @forelse($queueNoteRows as $nr)
            <div class="qs-note-row" data-id="{{ $nr['id'] }}" data-body="{{ $nr['body'] }}"
                 style="display:flex;gap:8px;align-items:flex-start;border:1px solid #e2e8f0;border-radius:9px;padding:8px 10px;margin-bottom:6px;">
                <div style="flex:1;font-size:.82rem;color:#0f172a;line-height:1.35;word-break:break-word;">{{ $nr['body'] }}</div>
                <button type="button" class="qs-note-edit" style="background:#eef2ff;border:0;border-radius:7px;padding:5px 9px;font-size:.72rem;font-weight:800;color:#4338ca;cursor:pointer;">✏️ Edit</button>
                <button type="button" class="qs-note-del" style="background:#fee2e2;border:0;border-radius:7px;padding:5px 9px;font-size:.72rem;font-weight:800;color:#b91c1c;cursor:pointer;">🗑 Delete</button>
            </div>
            @empty
            <div id="qsNoteEmpty" style="font-size:.8rem;color:#94a3b8;">Wala pang note.</div>
            @endforelse
        </div>

        <div style="font-size:.78rem;font-weight:800;color:#334155;margin-bottom:5px;" id="qsNoteFormTitle">➕ Bagong note</div>
        <input type="hidden" id="qsNoteId" value="">
        <textarea id="qsNoteText" rows="3" maxlength="600" placeholder="Hal. Bukas 7AM ang delivery ng POLYDEX — i-prioritize ang CUTTING."></textarea>
        <div id="qsNoteMsg" style="font-size:.78rem;margin-top:8px;min-height:18px;"></div>
        <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px;">
            <button type="button" id="qsNoteCancel" style="background:#e2e8f0;border:0;border-radius:8px;padding:9px 16px;font-weight:700;color:#334155;cursor:pointer;font-size:.84rem;">Close</button>
            <button type="button" id="qsNoteSave" style="background:#4f46e5;border:0;border-radius:8px;padding:9px 18px;font-weight:800;color:#fff;cursor:pointer;font-size:.84rem;">Save note</button>
        </div>
    </div>
</div>
@endif

<script>
(function () {
    var SLIDE_SECONDS = {{ (int) $seconds }};
    var slides = Array.prototype.slice.call(document.querySelectorAll('.qs-slide'));
    if (!slides.length) { return; }
    var idx = 0, paused = false, elapsed = 0, TICK = 250;
    var bar = document.getElementById('qsBar');
    var btnPause = document.getElementById('qsPause');
    var live = document.getElementById('qsLive');
    var baseLive = live ? live.textContent : '';

    var leavingTimer = null;
    function show(n) {
        var prevIdx = idx;
        idx = (n + slides.length) % slides.length;
        if (prevIdx !== idx && slides[prevIdx]) {
            // (2026-11-30) Fade-out muna bago lumipat — mas malambot sa mata sa TV.
            slides[prevIdx].classList.add('leaving');
            if (leavingTimer) { clearTimeout(leavingTimer); }
            leavingTimer = setTimeout(function () {
                slides.forEach(function (s, i) {
                    s.classList.toggle('active', i === idx);
                    s.classList.remove('leaving');
                });
            }, 260);
        } else {
            slides.forEach(function (s, i) { s.classList.toggle('active', i === idx); });
        }
        elapsed = 0;
        if (bar) { bar.style.width = '0%'; }
        if (live) { live.textContent = baseLive + ' · slide ' + (idx + 1) + '/' + slides.length; }

        // (2026-12-03, Andrew) Tapos na ang buong loop (balik sa unang slide) at may
        // nagbago habang tumatakbo — ngayon lang mag-reload para hindi mabitin ang TV.
        if (pendingReload && idx === 0 && !noteModalOpen && window.QS_LOOP_SEEN) {
            location.reload();
        }
        window.QS_LOOP_SEEN = true;
    }

    // Orasan — para alam agad ng nasa production kung anong oras na.
    var clock = document.getElementById('qsClock');
    function tickClock() {
        if (!clock) { return; }
        var d = new Date();
        var h = d.getHours(), ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12; if (h === 0) { h = 12; }
        var m = ('0' + d.getMinutes()).slice(-2);
        clock.textContent = h + ':' + m + ' ' + ampm;
    }
    tickClock();
    setInterval(tickClock, 15000);

    setInterval(function () {
        if (paused) { return; }
        elapsed += TICK;
        if (bar) { bar.style.width = Math.min(100, (elapsed / (SLIDE_SECONDS * 1000)) * 100) + '%'; }
        if (elapsed >= SLIDE_SECONDS * 1000) { elapsed = 0; show(idx + 1); }
    }, TICK);

    slides.forEach(function (s) {
        s.querySelectorAll('img').forEach(function (i) { var p = new Image(); p.src = i.src; });
    });
    show(0);

    if (btnPause) {
        btnPause.addEventListener('click', function () {
            paused = !paused;
            btnPause.textContent = paused ? '▶ Play' : '⏸ Pause';
        });
    }
    var prev = document.getElementById('qsPrev');
    var next = document.getElementById('qsNext');
    if (prev) { prev.addEventListener('click', function () { show(idx - 1); }); }
    if (next) { next.addEventListener('click', function () { show(idx + 1); }); }

    var fs = document.getElementById('qsFull');
    if (fs) {
        fs.addEventListener('click', function () {
            if (document.fullscreenElement) { document.exitFullscreen(); }
            else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
        });
    }

    // (2026-11-30, Andrew) LIVE: bawat 60s, i-check kung nagbago ang production tagging /
    // priority / due. Kung meron, i-reload lang ang sarili para bagong data agad.
    // (2026-12-03, Andrew) Mula 60s -> 15s: mabilis mahuli ang bagong tagging/priority/note.
    var REFRESH_MS = 15000;
    var reloading = false;
    var noteModalOpen = false;
    var pendingReload = false;
    var pendingReloadSig = null;
    function liveSync() {
        // Nakakaistorbo kung magre-reload habang nagta-type ng note.
        if (reloading || noteModalOpen) { return; }
        fetch('{{ route('production.queue-slideshow.data', ['per' => $perSlide, 'sec' => $seconds]) }}',
              { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d || !d.sig) { return; }
                if (window.QS_SIG && d.sig !== window.QS_SIG) {
                    // (2026-12-03, Andrew) Huwag mag-reload sa gitna ng slide. I-save
                    // lang ang bagong sig, at ang pag-reload ay gagawin sa LOOP BOUNDARY
                    // (pagkatapos ng huling slide bago bumalik sa una).
                    pendingReloadSig = d.sig;
                    pendingReload = true;
                }
            })
            .catch(function () {});
    }
    window.QS_SIG = '{{ $slidesSig ?? '' }}';
    setInterval(liveSync, REFRESH_MS);
    // Kapag binalik ang focus sa TV tab, i-check agad (malamang matagal nang nakatago).
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { liveSync(); }
    });

    // (2026-12-03, Andrew) Admin NOTES (hanggang 5) — idagdag, i-edit, o burahin.
    // Isa-isa silang slide sa dulo ng slideshow; auto-refresh ang TV after save.
    (function () {
        var openBtn = document.getElementById('qsNoteBtn');
        var modal = document.getElementById('qsNoteModal');
        var ta = document.getElementById('qsNoteText');
        var saveBtn = document.getElementById('qsNoteSave');
        var cancelBtn = document.getElementById('qsNoteCancel');
        var msg = document.getElementById('qsNoteMsg');
        var idField = document.getElementById('qsNoteId');
        var formTitle = document.getElementById('qsNoteFormTitle');
        var list = document.getElementById('qsNoteList');
        if (!openBtn || !modal || !ta || !saveBtn) { return; }

        var CSRF = '{{ csrf_token() }}';
        var POST_URL = '{{ route('production.queue-slideshow.note') }}';

        function setForm(id, body) {
            if (idField) { idField.value = id ? String(id) : ''; }
            ta.value = body || '';
            if (formTitle) {
                formTitle.textContent = id ? '\u270f\ufe0f I-edit ang note' : '\u2795 Bagong note';
                formTitle.style.color = id ? '#4338ca' : '#334155';
            }
            if (msg) { msg.textContent = ''; }
        }

        function showModal(on) {
            noteModalOpen = on;
            modal.style.display = on ? 'flex' : 'none';
            if (on) { paused = true; if (btnPause) { btnPause.textContent = '\u25b6 Play'; } }
        }

        function post(payload, done) {
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving...';
            fetch(POST_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload)
            }).then(function (r) { return r.json(); })
              .then(function (d) {
                  saveBtn.disabled = false;
                  saveBtn.textContent = 'Save note';
                  if (d && d.ok) {
                      if (msg) { msg.style.color = '#16a34a'; msg.textContent = d.message; }
                      if (done) { done(d); }
                      setTimeout(function () { location.reload(); }, 800);
                  } else {
                      if (msg) { msg.style.color = '#dc2626'; msg.textContent = (d && d.message) ? d.message : 'Hindi na-save.'; }
                  }
              })
              .catch(function () {
                  saveBtn.disabled = false;
                  saveBtn.textContent = 'Save note';
                  if (msg) { msg.style.color = '#dc2626'; msg.textContent = 'May error sa pag-save. Subukan ulit.'; }
              });
        }

        openBtn.addEventListener('click', function () {
            setForm(null, '');
            showModal(true);
            ta.focus();
        });
        if (cancelBtn) { cancelBtn.addEventListener('click', function () { showModal(false); }); }

        saveBtn.addEventListener('click', function () {
            var body = ta.value.trim();
            var id = idField ? parseInt(idField.value, 10) || 0 : 0;
            if (!id && !body) { if (msg) { msg.style.color = '#dc2626'; msg.textContent = 'Blangko ang note.'; } return; }
            post({ body: body, note_id: id });
        });

        if (list) {
            list.addEventListener('click', function (e) {
                var row = e.target.closest ? e.target.closest('.qs-note-row') : null;
                if (!row) { return; }
                var id = parseInt(row.getAttribute('data-id'), 10) || 0;
                var body = row.getAttribute('data-body') || '';

                if (e.target.classList.contains('qs-note-edit')) {
                    setForm(id, body);
                    ta.focus();
                    return;
                }
                if (e.target.classList.contains('qs-note-del')) {
                    if (!window.confirm('Burahin ito sa slideshow?\n\n' + body)) { return; }
                    post({ body: '', note_id: id }, null);
                }
            });
        }
    })();

    // (2026-12-03, Andrew) Huwag agawin ang space/arrow keys kung nagta-type sa
    // input, textarea, o contenteditable (hal. ang Note box). Nakakaistorbo kasi:
    // imbes na space ang mailagay, nagpi-pause ang slideshow.
    function qsTypingInField(e) {
        var t = e.target;
        if (!t || !t.tagName) { return false; }
        var tag = t.tagName.toUpperCase();
        return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || t.isContentEditable === true;
    }

    document.addEventListener('keydown', function (e) {
        if (qsTypingInField(e)) { return; }
        if (e.key === ' ') { e.preventDefault(); if (btnPause) { btnPause.click(); } }
        if (e.key === 'ArrowLeft') { show(idx - 1); }
        if (e.key === 'ArrowRight') { show(idx + 1); }
    });

    // Sidebar toggle — gamitin ang sariling toggleSidebar() ng layout para pareho
    // ang localStorage state at hindi magulo ang ibang page.
    var qsSide = document.getElementById('qsSide');
    if (qsSide) {
        qsSide.addEventListener('click', function () {
            if (typeof toggleSidebar === 'function') {
                toggleSidebar();
            } else {
                var sb = document.getElementById('sidebar');
                var mc = document.getElementById('mainContent');
                if (sb) { sb.classList.toggle('collapsed'); }
                if (mc) { mc.classList.toggle('expanded'); }
                if (sb) { localStorage.setItem('sidebarCollapsed', sb.classList.contains('collapsed')); }
            }
        });
    }
    document.addEventListener('keydown', function (e) {
        if (e.altKey && (e.key === 's' || e.key === 'S')) {
            e.preventDefault();
            if (typeof toggleSidebar === 'function') { toggleSidebar(); }
        }
    });

    // Download MP4 — pipili muna ng 5, 6, o 9 kada slide (read-only download).
    var dlBtn = document.getElementById('qsDl');
    var dlModal = document.getElementById('qsDlModal');
    var base = '{{ route('production.queue-slideshow.video', ['per' => 0, 'sec' => $seconds]) }}';
    function dlUrl(per) {
        // `sec` ay kasama na sa route() — huwag nang idagdag para walang doble.
        return base.replace(/per=0/, 'per=' + per);
    }
    if (dlBtn && dlModal) {
        dlBtn.addEventListener('click', function () {
            [[5, 'qsDl5'], [6, 'qsDl6'], [9, 'qsDl9']].forEach(function (pair) {
                var el = document.getElementById(pair[1]);
                if (el) { el.setAttribute('href', dlUrl(pair[0])); }
            });
            dlModal.style.display = 'flex';
            if (typeof paused !== 'undefined') { paused = true; }
            if (btnPause) { btnPause.textContent = '▶ Play'; }
        });
        var cancel = document.getElementById('qsDlCancel');
        if (cancel) {
            cancel.addEventListener('click', function () { dlModal.style.display = 'none'; });
        }
        dlModal.addEventListener('click', function (e) {
            if (e.target === dlModal) { dlModal.style.display = 'none'; }
        });
    }
})();
</script>
@endsection
