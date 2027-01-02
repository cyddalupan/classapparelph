<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 2027 PLAN REPORT (Andrew 2027-01-02)
 *
 * Read-only na buod ng 2026 na aktwal na numero mula sa system, katabi ng
 * 2027 targets mula sa "2027 PLAN-2.docx". Walang ine-edit, walang binabago.
 *
 * Pampubliko pero NAKA-TOKEN ang URL (walang login) para ma-share nang
 * hindi nakikita ang app.classapparelph.com path:
 *   /p/<token>
 */
class Plan2027ReportController extends Controller
{
    /** Token para sa public URL (random, hindi madaling hulaan). */
    public const TOKEN = 'c9f4e2a7b1d84c53';

    public function show(Request $request, string $token)
    {
        abort_unless(hash_equals(self::TOKEN, $token), 404);

        $data = $this->buildData();

        // (Andrew 2027-01-02) Slideshow ang default view — "pag click ko nalang kita ko".
        // /p/<token> = slideshow; /p/<token>/full = ang numero-list na bersyon.
        if ($request->query('view') === 'list') {
            return view('reports.plan-2027', $data);
        }

        return view('reports.plan-2027-slides', $data);
    }

    /**
     * Aktwal na numero ng 2026 (system data) + 2027 targets (mula sa plano).
     */
    private function buildData(): array
    {
        $base = fn () => DB::table('prototype_sales')
            ->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereYear('created_at', 2026);

        $rows = $base()->get([
            'id', 'created_at', 'total_amount', 'services',
            'customer_id', 'kanban_status', 'department_id',
        ]);

        $revenue = (float) $rows->sum('total_amount');
        $orders = $rows->count();

        // Pieces = suma ng quantity sa services JSON (kapareho ng dashboard rule)
        $pcs = 0;
        foreach ($rows as $s) {
            $items = json_decode($s->services, true) ?: [];
            foreach ($items as $it) {
                if (is_array($it)) { $pcs += (int) ($it['quantity'] ?? 0); }
            }
        }

        // Buwanang takbo (kung kailan may data)
        $byMonth = [];
        foreach ($rows as $s) {
            if (!$s->created_at) { continue; }
            $m = substr($s->created_at, 0, 7);
            $byMonth[$m]['orders'] = ($byMonth[$m]['orders'] ?? 0) + 1;
            $byMonth[$m]['revenue'] = ($byMonth[$m]['revenue'] ?? 0) + (float) $s->total_amount;
        }
        ksort($byMonth);

        // Huling 4 na buwan (Sep-Dis 2026) = basehan ng monthly pace
        $lastMonths = array_slice($byMonth, -4, 4, true);
        $monthlyAvg = $lastMonths ? array_sum(array_column($lastMonths, 'revenue')) / count($lastMonths) : 0;

        // Department breakdown
        $deptNames = [1 => 'iPrint', 2 => 'Consol', 3 => 'Cinco', 4 => 'Class', 5 => 'MTO', 6 => 'Other'];
        $byDept = [];
        foreach ($rows as $s) {
            $d = (int) $s->department_id;
            $byDept[$d]['orders'] = ($byDept[$d]['orders'] ?? 0) + 1;
            $byDept[$d]['revenue'] = ($byDept[$d]['revenue'] ?? 0) + (float) $s->total_amount;
        }
        ksort($byDept);
        $deptRows = [];
        foreach ($byDept as $d => $v) {
            $deptRows[] = [
                'name' => $deptNames[$d] ?? ('Dept ' . $d),
                'orders' => $v['orders'],
                'revenue' => $v['revenue'],
                'share' => $revenue > 0 ? round($v['revenue'] / $revenue * 100, 1) : 0,
            ];
        }

        // Customers
        $byCustomer = $rows->whereNotNull('customer_id')->groupBy('customer_id')->map->count();
        $repeatCustomers = $byCustomer->filter(fn ($c) => $c > 1)->count();

        // Delivery completion
        $done = $rows->filter(fn ($s) => in_array($s->kanban_status, ['delivered', 'completed']))->count();

        // 2027 targets mula sa plano (buwanan ang basi — tugma sa takbo ng system)
        $target2027 = 2_500_000;   // "Current revenue reference"
        $target2028 = 2_800_000;   // "2027 revenue target"
        $ambition   = 4_000_000;   // "Long-term growth ambition"

        $targets = [
            'current' => [
                'amount' => $target2027,
                'gap' => $target2027 - $monthlyAvg,
                'gap_pct' => $monthlyAvg > 0 ? round((($target2027 - $monthlyAvg) / $monthlyAvg) * 100, 1) : null,
            ],
            'target' => [
                'amount' => $target2028,
                'gap' => $target2028 - $monthlyAvg,
                'gap_pct' => $monthlyAvg > 0 ? round((($target2028 - $monthlyAvg) / $monthlyAvg) * 100, 1) : null,
            ],
            'ambition' => [
                'amount' => $ambition,
                'gap' => $ambition - $monthlyAvg,
                'gap_pct' => $monthlyAvg > 0 ? round((($ambition - $monthlyAvg) / $monthlyAvg) * 100, 1) : null,
            ],
        ];

        // Kitang-kita ang break-even: ilang order/araw ang kailangan para sa target
        $avgOrder = $orders > 0 ? $revenue / $orders : 0;
        $ordersNeeded = $avgOrder > 0 ? (int) ceil($target2028 / $avgOrder) : 0;

        return [
            'revenue' => $revenue,
            'orders' => $orders,
            'pcs' => $pcs,
            'avgOrder' => $avgOrder,
            'avgPcs' => $orders > 0 ? round($pcs / $orders, 1) : 0,
            'byMonth' => $byMonth,
            'monthlyAvg' => $monthlyAvg,
            'deptRows' => $deptRows,
            'distinctCustomers' => $byCustomer->count(),
            'repeatCustomers' => $repeatCustomers,
            'repeatRate' => $byCustomer->count() > 0 ? round($repeatCustomers / $byCustomer->count() * 100, 1) : 0,
            'doneRate' => $orders > 0 ? round($done / $orders * 100, 1) : 0,
            'targets' => $targets,
            'ordersNeeded' => $ordersNeeded,
            'ordersNeededPerDay' => round($ordersNeeded / 30, 1),
            'currentOrdersPerDay' => $orders > 0 ? round($orders / 122, 1) : 0,
        ];
    }
}
