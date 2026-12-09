@php
    // Extract sublimation items only
    $sublimationItems = [];
    $hasRoster = false;
    $allRosters = [];
    foreach ($services as $si => $item) {
        if (isset($item['sublimationForm'])) {
            $sf = $item['sublimationForm'];
            // (2026-11-26) Garment items na dumaan sa Reprocess ay may sublimationForm
            // na sizes lang ang laman (string pa minsan) at walang roster/specs.
            // Dati ito ay nag-500 sa "foreach() argument must be of type array|object".
            if (!is_array($sf)) { continue; }
            foreach (['roster', 'sizes', 'parts'] as $__k) {
                if (isset($sf[$__k]) && !is_array($sf[$__k])) { $sf[$__k] = []; }
            }
            $sf['_itemIndex'] = $si;
            $sf['_itemName'] = $item['name'] ?? ('Product #' . (count($sublimationItems) + 1));
            $sublimationItems[] = $sf;
            if (!empty($sf['roster']) && is_array($sf['roster'])) {
                $hasRoster = true;
                $allRosters = array_merge($allRosters, $sf['roster']);
            }
        }
    }

    // Build slip data for a given sublimation item (reproduces original format)
    function buildSlipData($sf, $sale, $allRosters) {
        // QTY: count from roster if it exists (named entries), otherwise from sizes
        // This avoids double-counting when addProduct creates both from same data
        $totalQty = 0;
        if (!empty($sf['roster'])) {
            foreach ($sf['roster'] as $r) {
                $totalQty += intval($r['qty'] ?? $r['number'] ?? 1);
            }
        } else {
            foreach ($sf['sizes'] ?? [] as $s) {
                $totalQty += intval($s['quantity'] ?? $s['qty'] ?? 0);
            }
        }

        // Support BOTH key formats: 'specifications' (old) and 'specs' (legacy JS)
        $specs = $sf['specifications'] ?? $sf['specs'] ?? [];
        // If specs is a string ("N/A"), treat as empty
        if (is_string($specs)) $specs = [];
        
        $specPartsMap = [
            'neckRibbingColor' => 'Neck Ribbing', 'neckTape' => 'Neck Tape', 'cuffs' => 'Cuffs',
            'slit' => 'Slit', 'pocket' => 'Pocket', 'collar' => 'Collar', 'neckShape' => 'Neck Shape',
            'cutType' => 'Cut Type', 'inner' => 'Inner', 'buttonColor' => 'Button',
            'zipperColor' => 'Zipper', 'innerStr' => 'Inner String', 'jersey' => 'Jersey',
            'defaultDesign' => 'Design', 'armsleeve' => 'Arm Sleeve', 'shoulder' => 'Shoulder',
            'sizeLabel' => 'Size Label'
        ];

        // Support BOTH formats: garment[name] (nested) AND garmentType (legacy JS)
        $garmentName = $sf['garment']['name'] ?? $sf['garmentType'] ?? '';
        // Support BOTH formats: fabric[name] (nested) AND fabric string (legacy JS)
        $fabricName = $sf['fabric']['name'] ?? (is_string($sf['fabric'] ?? null) ? $sf['fabric'] : '');
        $partsAdded = $sf['parts'] ?? [];

        // Build part rows from specs (using specPartsMap label mapping)
        $partRows = [];
        if ($garmentName) $partRows[] = ['part' => 'Garment', 'detail' => $garmentName];
        foreach ($specPartsMap as $key => $label) {
            // Check lowercase key first (preferred), then case-insensitive fallback
            $val = $specs[$key] ?? '';
            if (!$val) {
                foreach ($specs as $sk => $sv) {
                    if (strtolower($sk) === $key && $sv) {
                        $val = $sv;
                        break;
                    }
                }
            }
            if ($val) $partRows[] = ['part' => $label, 'detail' => $val];
        }
        if (!empty($partsAdded)) {
            $partDetails = implode(', ', array_map(function($p) { return $p['name'] ?? ''; }, $partsAdded));
            if ($partDetails) $partRows[] = ['part' => 'Parts Added', 'detail' => $partDetails];
        }

        $splitMid = (int)ceil(count($partRows) / 2);
        $leftParts = array_slice($partRows, 0, $splitMid);
        $rightParts = array_slice($partRows, $splitMid);

        // Mockup: support mockupUrl (normalized), mockup (old), sale->mockup_images
        $mockupUrl = '';
        if (!empty($sf['mockupUrl'])) {
            $mockupUrl = $sf['mockupUrl'];
        } elseif (!empty($sf['mockup'])) {
            $mockupUrl = $sf['mockup'];
        } else {
            $mockups = is_string($sale->mockup_images) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
            if (!empty($mockups[0]['url'])) $mockupUrl = $mockups[0]['url'];
            elseif (!empty($mockups[0])) $mockupUrl = $mockups[0];
        }

        // Roster: if sf['roster'] is empty, rebuild it from sizes.
        // (A) named entries — per-person roster (NAME / NUMBER / SIZE / QTY)
        // (B) entries with a `columns` array — Excel import na walang NAME kundi
        //     POSITION (hal. org positions). Dati, hindi ito nabuo kaya SIZE/QTY
        //     lang ang lumalabas sa production slip (sale 678 bug, 2026-11-19).
        $roster = $sf['roster'] ?? [];
        if (empty($roster)) {
            $sizes = $sf['sizes'] ?? [];
            foreach ($sizes as $s) {
                $hasCols = !empty($s['columns']) && is_array($s['columns']);
                $posVal = '';
                if ($hasCols) {
                    foreach ($s['columns'] as $c) {
                        if (is_array($c) && isset($c[0]) && strtoupper(trim((string) $c[0])) === 'POSITION') {
                            $posVal = (string) ($c[1] ?? '');
                            break;
                        }
                    }
                }
                if (!empty($s['name']) || $hasCols) {
                    $roster[] = [
                        'name' => $s['name'] ?? $posVal,
                        'size' => $s['size'] ?? '',
                        'number' => $s['qty'] ?? $s['quantity'] ?? 1,
                        'columns' => $hasCols ? $s['columns'] : [],
                    ];
                }
            }
        }

        // Detect Excel column headers from first roster entry with columns array
        $excelHeaders = [];
        if (!empty($roster) && !empty($roster[0]['columns']) && is_array($roster[0]['columns'])) {
            foreach ($roster[0]['columns'] as $col) {
                if (is_array($col) && count($col) >= 2) {
                    $excelHeaders[] = $col[0];
                }
            }
        }

        return [
            'totalQty' => $totalQty,
            'specs' => $specs,
            'garmentName' => $garmentName,
            'fabricName' => $fabricName,
            'leftParts' => $leftParts,
            'rightParts' => $rightParts,
            'mockupUrl' => $mockupUrl,
            'notes' => $sf['notes'] ?? '',
            'sizes' => $sf['sizes'] ?? [],
            'roster' => $roster,
            'excelHeaders' => $excelHeaders,
            '_itemName' => $sf['_itemName'] ?? '',
        ];
    }

    function formatDDMMYYYY($dateStr) {
        if (!$dateStr) return '';
        try { return \Carbon\Carbon::parse($dateStr)->format('d/m/Y'); } catch (\Exception $e) { return $dateStr; }
    }

    // Build data for all items
    $slipDataList = [];
    foreach ($sublimationItems as $idx => $sf) {
        $slipDataList[] = buildSlipData($sf, $sale, $allRosters);
    }

    // ── GARMENT items (iPrint / Consol) ───────────────────────────────
    // Walang sublimationForm ang garment items — kaya dati "No sublimation
    // products found." ang buong Print Slip. Buuin mula sa printing /
    // sizesWithNames / subItems, kaparehong layout.
    foreach ($services as $si => $gItem) {
        if (!is_array($gItem) || isset($gItem['sublimationForm'])) continue;
        $gProductType = (string) ($gItem['productType'] ?? '');
        if (!in_array($gProductType, ['garment', 'print_only'], true)) continue;
        $gPrintOnly = ($gProductType === 'print_only');

        $gPrinting = is_array($gItem['printing'] ?? null) ? $gItem['printing'] : [];
        $gNames = is_array($gItem['sizesWithNames'] ?? null) ? $gItem['sizesWithNames'] : [];
        $gSubs = is_array($gItem['subItems'] ?? null) ? $gItem['subItems'] : [];
        $gDetails = is_array($gItem['sizeDetails'] ?? null) ? $gItem['sizeDetails'] : [];

        $gPartRows = [];
        $gProducts = [];
        $gFabric = '';
        foreach ($gSubs as $gs) {
            if (!is_array($gs)) continue;
            $gNm = trim((string) ($gs['name'] ?? $gs['shortName'] ?? ''));
            $gQ = intval($gs['quantity'] ?? $gs['qty'] ?? 0);
            $gDesc = array_values(array_filter([
                $gs['brand'] ?? '', $gs['color'] ?? '', $gs['size'] ?? '',
            ], fn ($v) => trim((string) $v) !== ''));
            $gLabel = $gNm !== '' ? $gNm : implode(' / ', $gDesc);
            if ($gLabel !== '') $gProducts[] = $gLabel . ($gQ > 0 ? ' ×' . $gQ : '');
            if ($gFabric === '' && !empty($gs['material'])) $gFabric = trim((string) $gs['material']);
        }
        if (!empty($gProducts)) $gPartRows[] = ['part' => 'Products', 'detail' => implode(', ', $gProducts)];
        $gPrintType = trim((string) ($gPrinting['printType'] ?? ''));
        if ($gPrintType !== '') $gPartRows[] = ['part' => 'Print Type', 'detail' => $gPrintType];
        if (!empty($gPrinting['printSizes']) && is_array($gPrinting['printSizes'])) {
            $gPartRows[] = ['part' => 'Print Sizes', 'detail' => implode(', ', array_map('strval', $gPrinting['printSizes']))];
        }
        // Print-only: customer supplies the garment — no garment SKU/size table
        if ($gPrintOnly) {
            $gPrintQty = intval($gPrinting['printQty'] ?? 0) ?: intval($gItem['quantity'] ?? 0);
            if ($gPrintQty > 0) $gPartRows[] = ['part' => 'Print Qty', 'detail' => (string) $gPrintQty];
            $gPartRows[] = ['part' => 'Order Type', 'detail' => 'PRINT ONLY (customer\'s own garment)'];
        }
        if (!empty($gPrinting['isSpecialPrice'])) {
            $gReason = trim((string) ($gPrinting['specialPriceReason'] ?? ''));
            $gPartRows[] = ['part' => 'Special Price', 'detail' => $gReason !== '' ? $gReason : 'Yes'];
        }

        $gRoster = [];
        foreach ($gNames as $gr) {
            if (!is_array($gr)) continue;
            $gRoster[] = [
                'name' => (string) ($gr['name'] ?? ''),
                'size' => (string) ($gr['size'] ?? ''),
                'number' => $gr['number'] ?? ($gr['qty'] ?? ''),
                'qty' => intval($gr['qty'] ?? $gr['number'] ?? 1),
            ];
        }

        $gSizes = [];
        if ($gPrintOnly) {
            // no garment sizes — printing only
            $gSizes = [];
        } elseif (empty($gRoster)) {
            foreach ($gDetails as $gd) {
                $gQty = intval($gd['qty'] ?? $gd['quantity'] ?? 0);
                if ($gQty <= 0) continue;
                $gSizes[] = ['size' => (string) ($gd['size'] ?? ''), 'quantity' => $gQty, 'qty' => $gQty];
            }
            if (empty($gSizes)) {
                $gAgg = [];
                foreach ($gSubs as $gs2) {
                    if (!is_array($gs2)) continue;
                    $gSz = trim((string) ($gs2['size'] ?? ''));
                    $gQ2 = intval($gs2['quantity'] ?? $gs2['qty'] ?? 0);
                    if ($gQ2 <= 0) continue;
                    if (!isset($gAgg[$gSz])) $gAgg[$gSz] = 0;
                    $gAgg[$gSz] += $gQ2;
                }
                foreach ($gAgg as $gSz => $gQ2) {
                    $gSizes[] = ['size' => (string) $gSz, 'quantity' => $gQ2, 'qty' => $gQ2];
                }
            }
        }

        $gTotalQty = intval($gItem['quantity'] ?? 0);
        if ($gTotalQty === 0) {
            foreach ($gRoster as $gr2) { $gTotalQty += intval($gr2['qty'] ?? 1); }
            if ($gTotalQty === 0) {
                foreach ($gSizes as $gz) { $gTotalQty += intval($gz['quantity'] ?? 0); }
            }
        }

        $gMockup = $gItem['mockupUrl'] ?? $gItem['mockup'] ?? '';
        if (is_array($gMockup)) $gMockup = $gMockup['url'] ?? ($gMockup['dataUrl'] ?? '');
        if (is_string($gMockup) && $gMockup !== '' && $gMockup[0] === '/') $gMockup = asset(ltrim($gMockup, '/'));
        if (!$gMockup) {
            $saleMockups = is_string($sale->mockup_images) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
            if (!empty($saleMockups[0]['url'])) $gMockup = $saleMockups[0]['url'];
            elseif (!empty($saleMockups[0])) $gMockup = $saleMockups[0];
        }

        $gSplit = (int) ceil(count($gPartRows) / 2);

        $slipDataList[] = [
            'totalQty' => $gTotalQty,
            'specs' => [],
            'garmentName' => (string) ($gItem['project_name'] ?? '') ?: (string) ($gItem['name'] ?? ''),
            'fabricName' => $gFabric,
            'leftParts' => array_slice($gPartRows, 0, $gSplit),
            'rightParts' => array_slice($gPartRows, $gSplit),
            'mockupUrl' => $gMockup,
            'notes' => (string) ($gItem['notes'] ?? ''),
            'sizes' => $gSizes,
            'roster' => $gRoster,
            'excelHeaders' => [],
            '_itemName' => (string) ($gItem['name'] ?? ''),
        ];
    }

    $customerName = $sale->customer_name ?? '';
    $salesNumber = $sale->sales_number ?? '';
    $salesAgent = $sale->sales_agent_name ?? '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Print Order Slip — {{ $salesNumber }}</title>
<style>
    /* Page-break rules live OUTSIDE @media print because DomPDF ignores
       rules inside the media query — without this, all items squeeze onto
       one page and mockups get cut off. Each item = one full page. */
    @page { size: A4 landscape; margin: 12mm 15mm; }
    .print-slip-item { position: static; width: 100%; max-width: 277mm; page-break-inside: avoid; }
    @media print {
        .no-print { display: none !important; }
        /* Browser print (non-PDF): force ALL items visible — the product
           selector only shows item 0 on screen, but printing must include
           every item, each starting on its own page. */
        .print-slip-item { display: block !important; }
        .print-slip-item + .print-slip-item { page-break-before: always; }
    }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 20px; font-family: 'Courier New', monospace; }
    .print-slip { font-family: 'Courier New', monospace; font-size: 10pt; color: #000; width: 100%; }
    .print-slip table { border-collapse: collapse; width: 100%; table-layout: fixed; }
    .print-slip table.inner-table { table-layout: auto; }
    .print-slip .no-border td, .print-slip .no-border th { border: none; }
    .print-slip .section-title { background: #000; color: #fff; padding: 3px 6px; font-weight: bold; font-size: 10pt; text-align: center; letter-spacing: 1px; }
    .print-slip .info-table td, .print-slip .info-table th { border: 1px solid #000; padding: 2px 4px; }
    .print-slip .info-table .label { font-weight: bold; width: 30%; background: #f0f0f0; }
    .print-slip .roster-table th, .print-slip .roster-table td { border: 1px solid #bbb; }
    .print-slip .roster-table th { background: #e0e0e0; font-weight: bold; text-align: center; }
    .print-slip .roster-table td { text-align: center; }
    /* Empty filler rows extend the grid below data rows (DomPDF-safe) */
    .print-slip .roster-table tr.roster-filler td { height: 12px; font-size: 6pt; line-height: 6pt; padding: 0; border: 1px solid #bbb; }
    .print-slip .parts-table td { padding: 1px 4px; }
    .print-slip .mockup-box { border: 1px dotted #999; min-height: 100px; display: flex; align-items: center; justify-content: center; }
    .print-slip .mockup-box img { max-width: 100%; max-height: 400px; object-fit: contain; }
    .product-selector { text-align: center; margin-bottom: 12px; }
    .product-selector button { padding: 4px 12px; margin: 0 2px; cursor: pointer; border: 1px solid #999; background: #fff; }
    .product-selector button.active { background: #000; color: #fff; border-color: #000; }
</style>
</head>
@php
    // In PDF mode (DomPDF runs no JS), show ALL items stacked — the
    // product-selector/showProduct tab UI is only for browser preview.
    $pdfMode = $pdfMode ?? false;
@endphp
<body>
@if(!$pdfMode && count($slipDataList) > 1)
    <div class="product-selector no-print">
        @foreach($slipDataList as $sdIdx => $sd)
            @php
                $btnLabel = $sd['garmentName'] ?: $sd['_itemName'];
            @endphp
            <button data-idx="{{ $sdIdx }}" class="{{ $sdIdx === 0 ? 'active' : '' }}" onclick="showProduct({{ $sdIdx }})">
                {{ $btnLabel }}
            </button>
        @endforeach
        <span style="margin-left:8px;font-size:9pt;color:#999;">(Items auto-print each on a new page)</span>
    </div>
@endif
@forelse($slipDataList as $sdIdx => $sd)
    @php
        $hasExcelHeaders = !empty($sd['excelHeaders']);
        $excelHeaders = $sd['excelHeaders'] ?? [];
    @endphp
    <div class="print-slip-item" style="{{ $pdfMode ? ($sdIdx > 0 ? 'page-break-before: always;' : '') : 'display: ' . ($sdIdx === 0 ? 'block' : 'none') }}">
        <div class="print-slip">
            <div style="display:flex;justify-content:space-between;align-items:flex-end;border-bottom:2px solid #000;padding-bottom:3px;">
                <div style="font-size:12pt;font-weight:bold;">{{ $sd['garmentName'] ?: $sd['_itemName'] }}</div>
                <div style="font-size:9pt;">Sales #: <strong>{{ $salesNumber }}</strong> | Date: <strong>{{ formatDDMMYYYY($sale->created_at) }}</strong></div>
            </div>

            <table style="width:100%;"><tr><!-- 2‑col: info left, parts right -->
                <td style="width:33%;vertical-align:top;padding-right:6px;" class="no-border">
                    <div class="section-title">INFORMATION</div>
                    <table class="info-table" style="margin-top:2px;">
                        <tr><td class="label">Customer</td><td>{{ $customerName }}</td></tr>
                        <tr><td class="label">Sales Agent</td><td>{{ $salesAgent }}</td></tr>
                        @if($sd['garmentName'])
                        <tr><td class="label">Garment</td><td>{{ $sd['garmentName'] }}</td></tr>
                        @endif
                        @if($sd['fabricName'])
                        <tr><td class="label">Fabric</td><td>{{ $sd['fabricName'] }}</td></tr>
                        @endif
                        <tr><td class="label">Total Qty</td><td>{{ $sd['totalQty'] }}</td></tr>
                    </table>
                </td>
                <td style="width:67%;vertical-align:top;padding-left:6px;" class="no-border">
                    @if(!empty($sd['leftParts']) || !empty($sd['rightParts']))
                    <div class="section-title">CUSTOMER FORM SPECIFICATIONS</div>
                    <table class="inner-table" style="width:100%;"><tr>
                        <td style="width:50%;vertical-align:top;">
                            <table class="parts-table" style="width:100%;">
                                @foreach($sd['leftParts'] as $p)
                                <tr><td style="font-weight:bold;">{{ $p['part'] }}</td><td>{{ $p['detail'] }}</td></tr>
                                @endforeach
                            </table>
                        </td>
                        <td style="width:50%;vertical-align:top;">
                            <table class="parts-table" style="width:100%;">
                                @foreach($sd['rightParts'] as $p)
                                <tr><td style="font-weight:bold;">{{ $p['part'] }}</td><td>{{ $p['detail'] }}</td></tr>
                                @endforeach
                            </table>
                        </td>
                    </tr></table>
                    @endif
                </td>
            </tr></table>

            <table style="width:100%;"><tr><!-- 2‑col: mockup left, roster right -->
                <td style="width:30%;vertical-align:top" class="no-border">
                    <div class="section-title">MOCK UP</div>
                    <div class="mockup-box">
                        @if($sd['mockupUrl'])
                            <img src="{{ $sd['mockupUrl'] }}" alt="mockup" onerror="this.style.display='none';this.parentElement.innerHTML='<span>MOCK UP HERE</span>'">
                        @else
                            <span>MOCK UP HERE</span>
                        @endif
                    </div>
                </td>
                <td style="width:70%;vertical-align:top" class="no-border">
                    <div class="section-title">NAME LIST</div>
                    @if(!empty($sd['roster']))
                        <table class="roster-table">
                            @if($hasExcelHeaders)
                                <thead><tr><th>#</th>
                                    @foreach($excelHeaders as $hdr)
                                        <th>{{ $hdr }}</th>
                                    @endforeach
                                    <th>GA</th><th>QA1</th><th>QA2</th>
                                </tr></thead>
                                <tbody>
                                    @foreach($sd['roster'] as $rIdx => $rosterItem)
                                    <tr>
                                        <td>{{ $rIdx + 1 }}</td>
                                        @php
                                            $cols = $rosterItem['columns'] ?? [];
                                        @endphp
                                        @if(!empty($cols) && is_array($cols))
                                            @foreach($cols as $col)
                                                <td>{{ is_array($col) && count($col) >= 2 ? $col[1] : '' }}</td>
                                            @endforeach
                                        @else
                                            <td>{{ $rosterItem['name'] ?? '' }}</td>
                                            <td>{{ $rosterItem['number'] ?? '' }}</td>
                                            <td>{{ $rosterItem['size'] ?? '' }}</td>
                                            <td>{{ $rosterItem['qty'] ?? '1' }}</td>
                                        @endif
                                        <td></td><td></td><td></td>
                                    </tr>
                                    @endforeach
                                    @php
                                        $fillRows = max(0, min(8, 12 - count($sd['roster'])));
                                        $fillCols = 1 + count($excelHeaders) + 3;
                                    @endphp
                                    @for($fi = 0; $fi < $fillRows; $fi++)
                                    <tr class="roster-filler">@for($ci = 0; $ci < $fillCols; $ci++)<td>&nbsp;</td>@endfor</tr>
                                    @endfor
                                </tbody>
                            @else
                                <thead><tr><th>#</th><th>NAME</th><th>NUMBER</th><th>SIZE</th><th>QTY</th><th>GA</th><th>QA1</th><th>QA2</th></tr></thead>
                                <tbody>
                                    @foreach($sd['roster'] as $rIdx => $rosterItem)
                                    <tr>
                                        <td>{{ $rIdx + 1 }}</td>
                                        <td>{{ $rosterItem['name'] ?? '' }}</td>
                                        <td>{{ $rosterItem['number'] ?? '' }}</td>
                                        <td>{{ $rosterItem['size'] ?? '' }}</td>
                                        <td>{{ $rosterItem['qty'] ?? '1' }}</td>
                                        <td></td><td></td><td></td>
                                    </tr>
                                    @endforeach
                                    @php
                                        $fillRows = max(0, min(8, 12 - count($sd['roster'])));
                                    @endphp
                                    @for($fi = 0; $fi < $fillRows; $fi++)
                                    <tr class="roster-filler">@for($ci = 0; $ci < 8; $ci++)<td>&nbsp;</td>@endfor</tr>
                                    @endfor
                                </tbody>
                            @endif
                        </table>
                    @else
                        <table class="roster-table">
                            <thead><tr><th>Size</th><th>Quantity</th><th>GA</th><th>QA1</th><th>QA2</th></tr></thead>
                            <tbody>
                                @php $sizes = $sd['sizes'] ?? []; @endphp
                                @foreach($sizes as $s)
                                <tr>
                                    <td>{{ $s['size'] ?? '' }}</td>
                                    <td>{{ $s['quantity'] ?? $s['qty'] ?? 0 }}</td>
                                    <td></td><td></td><td></td>
                                </tr>
                                @endforeach
                                @if(empty($sizes))
                                <tr><td colspan="5" style="text-align:center;">—</td></tr>
                                @endif
                                @php
                                    $fillRows = count($sizes) > 0 ? max(0, min(8, 12 - count($sizes))) : 0;
                                @endphp
                                @for($fi = 0; $fi < $fillRows; $fi++)
                                <tr class="roster-filler">@for($ci = 0; $ci < 5; $ci++)<td>&nbsp;</td>@endfor</tr>
                                @endfor
                            </tbody>
                        </table>
                    @endif
                </td>
            </tr></table>

            @if($sd['notes'])
                <div style="margin-top:4px;font-size:9pt;text-align:right;border-top:1px solid #000;padding-top:2px;">Note: {{ $sd['notes'] }}</div>
            @endif
        </div>
    </div>
    @empty
    <div class="print-slip">
        <p>No sublimation products found.</p>
    </div>
    @endforelse

<script>
    var currentIdx = 0;
    function showProduct(idx) {
        document.querySelectorAll('.print-slip-item').forEach(function(el, i) {
            el.style.display = i === idx ? 'block' : 'none';
        });
        document.querySelectorAll('.product-selector button').forEach(function(btn) {
            var btnIdx = parseInt(btn.dataset.idx);
            btn.classList.toggle('active', btnIdx === idx);
        });
        currentIdx = idx;
    }
</script>
</body>
</html>
