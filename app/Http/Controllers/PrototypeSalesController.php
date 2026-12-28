<?php

namespace App\Http\Controllers;

use App\Services\ImageOptimizer;
use Illuminate\Http\Request;

class PrototypeSalesController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('sales.prototype.index');
    }

    /**
     * BOARD MEMBER page (2026-09-30, Andrew).
     * Read-only overview ng LAHAT ng sales mula sa lahat ng department, sama-sama,
     * na may filter (department / payment state / search). Ipinapakita ang pending
     * at hindi pa bayad: magkano pa ang sisingilin (receivable) per project.
     * Additive lang — walang binabago sa existing flow. Board Member title only.
     */
    public function board(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->isBoardMember()) {
            abort(403, 'Board Member access only.');
        }

        $departments = \DB::table('sales_departments')->orderBy('id')->get();

        // Scope: ACTUAL sales lang — pareho ng Production Dashboard. Hindi kasama ang
        // draft at cancelled (hindi pumasok bilang totoong sales; Andrew 2026-09-30).
        $baseStatuses = ['confirmed', 'in_production', 'pending', 'completed'];
        $query = \App\Models\PrototypeSale::with(['payments', 'completedRefunds', 'salesAgent'])
            ->whereIn('status', $baseStatuses);

        if ($request->filled('department')) {
            $query->where('department_id', $request->department);
        }
        if ($request->filled('agent')) {
            $query->where('sales_agent_name', $request->agent);
        }
        if ($request->filled('stage')) {
            $query->where('production_stage', $request->stage);
        }
        if ($request->filled('q')) {
            $q = $request->q;
            $query->where(function ($w) use ($q) {
                $w->where('sales_number', 'like', "%{$q}%")
                  ->orWhere('customer_name', 'like', "%{$q}%")
                  ->orWhere('sales_agent_name', 'like', "%{$q}%");
            });
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        // Archive filter: DEFAULT = ALL (active + archived) — board page ito (report/
        // meeting view), dapat kumpleto ang totals at hindi bumababa pag na-archive
        // ang isang sale (Andrew 2026-09-30; kapareho ng Production Dashboard rule).
        $archiveFilter = $request->input('archived', 'all');
        if ($archiveFilter === 'archived') {
            $query->whereNotNull('archived_at');
        } elseif ($archiveFilter === 'active') {
            $query->whereNull('archived_at');
        } else {
            $archiveFilter = 'all';
            // walang constraint — kasama lahat (active + archived)
        }

        // Column visibility (server-side, dropdown; default = hide Paid).
        $showPaid = $request->input('cols') === 'all';

        $sales = $query->orderBy('created_at', 'desc')->get();

        // Dropdown options (buong scope, hindi naka-filter, para stable ang listahan).
        $agentOptions = \App\Models\PrototypeSale::whereIn('status', $baseStatuses)
            ->whereNotNull('sales_agent_name')->where('sales_agent_name', '!=', '')
            ->distinct()->orderBy('sales_agent_name')->pluck('sales_agent_name');
        $stageOptions = \App\Models\PrototypeSale::whereIn('status', $baseStatuses)
            ->whereNotNull('production_stage')->where('production_stage', '!=', '')
            ->distinct()->orderBy('production_stage')->pluck('production_stage');

        $rows = [];
        $deptStats = [];
        $stateStats = ['paid' => 0, 'partial' => 0, 'unpaid' => 0];
        $totals = ['count' => 0, 'sales' => 0.0, 'collected' => 0.0, 'receivable' => 0.0];

        // Kanban status → production stage label (fallback kapag walang production_stage).
        $statusToStage = [
            'new'                => 'HOLD',
            'sample_approval'    => 'FOR SAMPLE',
            'design'             => 'FOR FORMAT',
            'production'         => 'PRESSING',
            'quality_check'      => 'QA',
            'ready_for_delivery' => 'DISPATCH',
            'delivered'          => 'UNPAID',
            'completed'          => 'DONE',
        ];

        // Aging: unang pag-tag sa DISPATCH/UNPAID (mula production_stage_logs).
        // Ipapakita lang kapag may natitirang balance pa.
        $dispatchAt = [];
        $saleIds = $sales->pluck('id')->all();
        if (!empty($saleIds) && \Illuminate\Support\Facades\Schema::hasTable('production_stage_logs')) {
            $logs = \DB::table('production_stage_logs')
                ->whereIn('prototype_sale_id', $saleIds)
                ->whereIn('to_stage', ['DISPATCH', 'UNPAID'])
                ->selectRaw('prototype_sale_id, MIN(created_at) as first_at')
                ->groupBy('prototype_sale_id')
                ->get();
            foreach ($logs as $l) {
                $dispatchAt[$l->prototype_sale_id] = $l->first_at;
            }
        }

        // Pending payments na kailangan pa i-verify (naka-scope sa filtered sales).
        $pendingVerify = ['count' => 0, 'amount' => 0.0];
        if (!empty($saleIds)) {
            $pv = \DB::table('prototype_payments')
                ->whereIn('prototype_sale_id', $saleIds)
                ->where('payment_status', 'pending')
                ->selectRaw('COUNT(*) as c, COALESCE(SUM(amount), 0) as amt')
                ->first();
            $pendingVerify = ['count' => (int) ($pv->c ?? 0), 'amount' => (float) ($pv->amt ?? 0)];
        }

        foreach ($sales as $sale) {
            $total = (float) $sale->total_amount;
            $netPaid = (float) $sale->net_paid;                 // verified payments - completed refunds
            $balance = (float) $sale->balance_due_computed;     // total - netPaid - review_settled

            if ($balance <= 0 && $netPaid > 0) {
                $state = 'paid';
            } elseif ($netPaid > 0) {
                $state = 'partial';
            } else {
                $state = 'unpaid';
            }

            $deptId = (int) ($sale->department_id ?? 0);
            $deptName = $sale->department_name ?: '—';

            if (!isset($deptStats[$deptId])) {
                $deptStats[$deptId] = ['id' => $deptId, 'name' => $deptName, 'count' => 0, 'sales' => 0.0, 'collected' => 0.0, 'receivable' => 0.0];
            }
            $deptStats[$deptId]['count']++;
            $deptStats[$deptId]['sales'] += $total;
            $deptStats[$deptId]['collected'] += $netPaid;
            $deptStats[$deptId]['receivable'] += $balance;

            $stateStats[$state]++;

            $totals['count']++;
            $totals['sales'] += $total;
            $totals['collected'] += $netPaid;
            $totals['receivable'] += $balance;

            // Ilang araw nang hindi pa bayad pagkatapos ma-tag as DISPATCH/UNPAID.
            $daysUnpaid = null;
            if ($balance > 0) {
                $tagAt = $dispatchAt[$sale->id] ?? null;
                if (!$tagAt && in_array($sale->production_stage, ['DISPATCH', 'UNPAID'], true)) {
                    $tagAt = $sale->updated_at; // estimate kung wala pang log (bago Sep 19)
                }
                if ($tagAt) {
                    $daysUnpaid = (int) floor((time() - strtotime((string) $tagAt)) / 86400);
                    if ($daysUnpaid < 0) {
                        $daysUnpaid = 0;
                    }
                }
            }

            $rows[] = [
                'id' => $sale->id,
                'sales_number' => $sale->sales_number,
                'customer' => $sale->customer_name,
                'customer_first' => trim(explode(' ', trim((string) $sale->customer_name))[0] ?? ''),
                'agent' => $sale->sales_agent_name,
                'agent_user' => $sale->salesAgent,
                'department' => $deptName,
                'stage' => (string) ($sale->production_stage ?: ($statusToStage[$sale->kanban_status ?? 'new'] ?? 'HOLD')),
                'department_id' => $deptId,
                'created_at' => $sale->created_at,
                'total' => $total,
                'paid' => $netPaid,
                'balance' => $balance,
                'days_unpaid' => $daysUnpaid,
                'state' => $state,
                'status' => $sale->status,
                'kanban_status' => $sale->kanban_status,
                'payment_status' => $sale->payment_status,
                'archived' => !empty($sale->archived_at),
            ];
        }

        // Post-compute na filter (payment state).
        if ($request->filled('payment_state') && in_array($request->payment_state, ['paid', 'partial', 'unpaid'], true)) {
            $want = $request->payment_state;
            $rows = array_values(array_filter($rows, fn($r) => $r['state'] === $want));
            $totals = ['count' => 0, 'sales' => 0.0, 'collected' => 0.0, 'receivable' => 0.0];
            foreach ($rows as $r) {
                $totals['count']++;
                $totals['sales'] += $r['total'];
                $totals['collected'] += $r['paid'];
                $totals['receivable'] += $r['balance'];
            }
        }

        // Pinakamalaking balanse muna (kung ano ang dapat singilin).
        usort($rows, fn($a, $b) => $b['balance'] <=> $a['balance']);

        // Last notification info per sale (payment reminder cooldown display) — Andrew 2026-11-13.
        // Kapareho ng Manager List logic, para pantay ang bell sa dalawang page.
        // Additive lang: walang binabago sa existing rows/totals.
        $lastNotifs = collect();
        $saleIdsForNotifs = array_column($rows, 'id');
        if (!empty($saleIdsForNotifs)) {
            $lastNotifs = \App\Models\SaleNotification::whereIn('sale_id', $saleIdsForNotifs)
                ->orderBy('created_at', 'desc')
                ->get()
                ->groupBy('sale_id')
                ->map(function ($group) {
                    return $group->groupBy('type')->map(function ($typeGroup) {
                        $latest = $typeGroup->first();
                        return [
                            'last_at' => $latest->created_at,
                            'reminder_count' => $typeGroup->max('reminder_count'),
                        ];
                    });
                });
        }
        // Bell visible sa manager-level at admin/COO lang (kapareho ng Manager List gate).
        $canNotifyAgent = $user && ($user->isManager() || $user->isCoo());

        return view('sales.prototype.board', compact('departments', 'rows', 'totals', 'deptStats', 'stateStats', 'user', 'pendingVerify', 'agentOptions', 'stageOptions', 'showPaid', 'archiveFilter', 'lastNotifs', 'canNotifyAgent'));
    }

    /**
     * Board Member → Damage Report tab (view-only).
     * Hiwalay sa sales: data mula sa `damage_reports`, walang epekto sa sales totals.
     */
    public function boardDamage(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->isBoardMember()) {
            abort(403, 'Board Member access only.');
        }

        $query = \App\Models\DamageReport::with(['shop', 'sale', 'reporter', 'reviewer'])
            ->orderByDesc('created_at');

        if ($request->filled('dmg_status') && $request->dmg_status !== 'all') {
            $query->where('status', $request->dmg_status);
        }
        if ($request->filled('dmg_severity')) {
            $query->where('severity', $request->dmg_severity);
        }
        if ($request->filled('dmg_shop')) {
            $query->where('shop_id', $request->dmg_shop);
        }
        if ($request->filled('dmg_date_from')) {
            $query->whereDate('created_at', '>=', $request->dmg_date_from);
        }
        if ($request->filled('dmg_date_to')) {
            $query->whereDate('created_at', '<=', $request->dmg_date_to);
        }
        if ($request->filled('dmg_q')) {
            $q = $request->dmg_q;
            $query->where(function ($w) use ($q) {
                $w->where('report_no', 'like', "%{$q}%")
                  ->orWhere('description', 'like', "%{$q}%");
            });
        }

        $reports = $query->paginate(20)->withQueryString();

        // Summary stats (buong dataset, hindi naka-filter).
        $allReports = \App\Models\DamageReport::query();
        $dmgTotals = [
            'count' => (clone $allReports)->count(),
            'open' => (clone $allReports)->whereIn('status', \App\Models\DamageReport::OPEN_STATUSES)->count(),
            'resolved' => (clone $allReports)->where('status', 'resolved')->count(),
            'dismissed' => (clone $allReports)->where('status', 'dismissed')->count(),
            'amount' => (float) (clone $allReports)->sum('damage_amount'),
            'points' => (int) (clone $allReports)->sum('points'),
        ];
        $shops = \App\Models\SalesDepartment::where('is_active', true)->orderBy('name')->get();

        return view('sales.prototype.board-damage', compact('reports', 'dmgTotals', 'shops', 'user'));
    }

    /**
     * Board Member → Damage Report detail (view-only).
     */
    public function boardDamageShow(\App\Models\DamageReport $report)
    {
        $user = auth()->user();
        if (!$user || !$user->isBoardMember()) {
            abort(403, 'Board Member access only.');
        }

        $report->load(['shop', 'sale', 'reporter', 'reviewer', 'accountableUsers.user', 'comments.user']);

        return view('sales.prototype.board-damage-show', compact('report', 'user'));
    }

    /**
     * Board Member → Layout Job List tab.
     * Parehong logic + itsura ng "Layout Job List All" (LayoutJobController@all),
     * pero nasa loob ng Board Member (may board tabs). Board members (admin/coo/cpo/cmo)
     * ay reviewers din — parehong actions ang kaya nilang gawin.
     */
    public function boardLayoutJobs(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->isBoardMember()) {
            abort(403, 'Board Member access only.');
        }


        $view = app(\App\Http\Controllers\LayoutJobController::class)->all($request);

        return $view->with('boardTabs', true)->with('boardTabActive', 'layout-jobs');
    }

    /**
     * Board Member → Special Price tab.
     * LIST + HISTORY lang (view-only para sa board members).
     * Si admin (CEO) lang ang may "Mark as checked" button dito —
     * ang ibang board member ay makikita lang ang status at ang history
     * kung sino/kailan nag-check.
     */
    public function boardSpecialPrice(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->isBoardMember()) {
            abort(403, 'Board Member access only.');
        }

        $q = trim($request->get('q', ''));

        $query = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->whereNull('archived_at')
            ->where(function ($sub) {
                $sub->whereRaw("services LIKE '%hasSpecialPrice%'")
                    ->orWhereRaw("services LIKE '%isSpecialPrice%'")
                    ->orWhereRaw("services LIKE '%specialPriceReason%'");
            })
            ->when($user->isClassScoped(), function ($query) {
                $query->where('department_id', 4);
            })
            ->when(filled($q), function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('sales_number', 'like', '%' . $q . '%')
                        ->orWhere('customer_name', 'like', '%' . $q . '%');
                });
            })
            ->orderByDesc('created_at');

        $sales = $query->paginate(100)->withQueryString();
        $lines = $this->buildSpecialPriceLines($sales);

        $mapped = $lines->pluck('sale.id')->unique()->flip();
        $unmapped = $sales->filter(function ($s) use ($mapped) {
            if ($mapped->has($s->id)) {
                return false;
            }
            $svc = is_string($s->services) ? json_decode($s->services, true) : ($s->services ?? []);
            return $this->hasTruthySpecialFlag($svc);
        });

        $departmentLabels = [1 => 'iPrint', 2 => 'Consol', 3 => 'Cinco', 4 => 'Class', 5 => 'MTO', 6 => 'Other'];

        // History ng checks — sino at kailan. (View-only para sa board members.)
        $reviewRows = \DB::table('prototype_special_price_reviews')
            ->whereNotNull('reviewed_at')
            ->orderByDesc('reviewed_at')
            ->take(120)
            ->get();
        $reviewerIds = $reviewRows->pluck('reviewed_by')->unique()->filter()->values();
        $reviewerNames = \App\Models\User::whereIn('id', $reviewerIds)->get()->pluck('display_label', 'id');

        // I-resolve ang item/kind ng bawat checked line gamit ang sale services nito.
        $reviewedSaleIds = $reviewRows->pluck('sale_id')->unique()->values();
        $reviewedSales = \App\Models\PrototypeSale::whereIn('id', $reviewedSaleIds)->get()->keyBy('id');
        $revLineMap = $this->buildSpecialPriceLines($reviewedSales->values())
            ->keyBy(fn ($l) => $l['sale']->id . '|' . $l['lineKey']);

        $history = $reviewRows->map(function ($r) use ($revLineMap, $reviewerNames) {
            $line = $revLineMap->get($r->sale_id . '|' . $r->line_key);
            return [
                'sale' => $line ? $line['sale'] : null,
                'item' => $line ? $line['itemName'] : '—',
                'kind' => $line ? $line['kind'] : '—',
                'by'   => $reviewerNames[$r->reviewed_by] ?? ('User #' . $r->reviewed_by),
                'at'   => \Carbon\Carbon::parse($r->reviewed_at)->format('M d, Y g:i A'),
            ];
        });

        // Board members (maliban sa admin/CEO) = view-only.
        $canCheck = $user->isAdmin();

        return view('sales.prototype.board-special-price', compact(
            'sales', 'lines', 'unmapped', 'q', 'departmentLabels', 'history', 'canCheck'
        ));
    }

    /**
     * Board Member → Close Out Review tab.
     * LIST lang — clickable (makikita ang sale), pero WALANG pwedeng gawin:
     * view-only, walang "Mark as Reviewed" / actions. Para makita ng board
     * members ang close-out history (accepted + reviewed).
     */
    public function boardCloseoutReview(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->isBoardMember()) {
            abort(403, 'Board Member access only.');
        }

        $filter = trim((string) $request->get('filter', 'all')); // pending | reviewed | all
        $q = trim((string) $request->get('q', ''));

        $query = \DB::table('payment_review_requests')
            ->join('prototype_sales', 'payment_review_requests.prototype_sale_id', '=', 'prototype_sales.id')
            ->leftJoin('users as requester', 'payment_review_requests.requested_by', '=', 'requester.id')
            ->leftJoin('users as accountant', 'payment_review_requests.accountant_id', '=', 'accountant.id')
            ->leftJoin('users as reviewer', 'payment_review_requests.reviewed_by', '=', 'reviewer.id')
            ->select(
                'payment_review_requests.*',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.department_id',
                'prototype_sales.total_amount',
                'requester.name as requested_by_name',
                'accountant.name as accountant_name',
                'reviewer.name as reviewed_by_name'
            );

        if ($user->isClassScoped()) {
            $query->where('prototype_sales.department_id', 4);
        }
        if ($filter === 'pending') {
            $query->where('payment_review_requests.status', 'accepted');
        } elseif ($filter === 'reviewed') {
            $query->where('payment_review_requests.status', 'reviewed');
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($sub) use ($like) {
                $sub->where('prototype_sales.sales_number', 'like', $like)
                    ->orWhere('prototype_sales.customer_name', 'like', $like);
            });
        }

        $reviews = $query->orderByDesc('payment_review_requests.updated_at')->paginate(100)->withQueryString();

        // Counts para sa filter chips (scope-aware).
        $countBase = \DB::table('payment_review_requests')
            ->join('prototype_sales', 'payment_review_requests.prototype_sale_id', '=', 'prototype_sales.id');
        if ($user->isClassScoped()) {
            $countBase->where('prototype_sales.department_id', 4);
        }
        $pendingReviewCount = (clone $countBase)->where('payment_review_requests.status', 'accepted')->count();
        $archivedReviewCount = (clone $countBase)->where('payment_review_requests.status', 'reviewed')->count();
        $allCount = (clone $countBase)->count();

        $departmentLabels = [1 => 'iPrint', 2 => 'Consol', 3 => 'Cinco', 4 => 'Class', 5 => 'MTO', 6 => 'Other'];

        return view('sales.prototype.board-closeout-review', compact(
            'reviews', 'filter', 'q', 'pendingReviewCount', 'archivedReviewCount', 'allCount', 'departmentLabels'
        ));
    }

    /**
     * Show cart-based order creation form.
     */
    public function cartCreate()
    {
        return view('sales.prototype.cart-create');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $departments = \DB::table('sales_departments')->where('is_active', true)->get();
        $marketplaceOptions = \App\Models\Customer::getMarketplaceOptions();
        $paymentAccounts = \App\Models\PaymentAccount::where('is_active', true)->get();
        return view('sales.prototype.create', compact('departments', 'marketplaceOptions', 'paymentAccounts'));
    }

    /**
     * Compute effective pcs for a list of sale items (JERSEY UP AND DOWN counts 2x).
     * Mirrors the calendar JS getProjectGarmentTotals logic.
     */
    private function computeEffectivePcsFromItems($items)
    {
        $group1 = ['TSHIRT ROUNDNECK', 'TSHIRT VNECK', 'JERSEY UP'];
        $group2 = ['JERSEY UP AND DOWN'];
        $g1 = 0; $g2 = 0; $g3 = 0;
        foreach ($items as $it) {
            $g = strtoupper(trim($it['sublimationForm']['garment']['name'] ?? ''));
            $qty = (int)($it['quantity'] ?? $it['qty'] ?? 1) ?: 1;
            if (in_array($g, $group1)) $g1 += $qty;
            elseif (in_array($g, $group2)) $g2 += $qty;
            else $g3 += $qty;
        }
        return $g1 + ($g2 * 2) + $g3;
    }

    /**
     * Split plan for a sale with split_start_date..split_end_date set:
     * returns date (Y-m-d) => ['g1','g2','g3','qty','eff'] where each garment
     * group's total is divided as evenly as possible across the dates in the
     * range (remainder goes to the earliest dates, e.g. 250 over 3 days →
     * 84/83/83). Empty array when the sale is not split.
     */
    private function getSplitChunkMap($sale)
    {
        $map = [];
        if (!$sale->split_start_date || !$sale->split_end_date) return $map;
        $start = \Carbon\Carbon::parse($sale->split_start_date);
        $end = \Carbon\Carbon::parse($sale->split_end_date);
        if ($end->lt($start)) return $map;
        $n = (int) $start->diffInDays($end) + 1;
        if ($n < 1 || $n > 120) return $map;
        $group1 = ['TSHIRT ROUNDNECK', 'TSHIRT VNECK', 'JERSEY UP'];
        $group2 = ['JERSEY UP AND DOWN'];
        $g1 = 0; $g2 = 0; $g3 = 0;
        foreach (($sale->services ?? []) as $it) {
            $g = strtoupper(trim($it['sublimationForm']['garment']['name'] ?? ''));
            $qty = (int)($it['quantity'] ?? $it['qty'] ?? 1) ?: 1;
            if (in_array($g, $group1)) $g1 += $qty;
            elseif (in_array($g, $group2)) $g2 += $qty;
            else $g3 += $qty;
        }
        $split = function ($Q) use ($n) {
            if ($Q <= 0) return array_fill(0, $n, 0);
            $base = intdiv($Q, $n);
            $rem = $Q % $n;
            $out = [];
            for ($i = 0; $i < $n; $i++) $out[] = $base + ($i < $rem ? 1 : 0);
            return $out;
        };
        $a1 = $split($g1); $a2 = $split($g2); $a3 = $split($g3);
        for ($i = 0; $i < $n; $i++) {
            $date = $start->copy()->addDays($i)->format('Y-m-d');
            $q1 = $a1[$i]; $q2 = $a2[$i]; $q3 = $a3[$i];
            $map[$date] = ['g1' => $q1, 'g2' => $q2, 'g3' => $q3, 'qty' => $q1 + $q2 + $q3, 'eff' => $q1 + ($q2 * 2) + $q3];
        }
        return $map;
    }

    /**
     * Effective pcs this split sale contributes on a specific date (0 when the
     * date is outside its split range).
     */
    private function getSplitDayEffectivePcs($sale, $dateStr)
    {
        $map = $this->getSplitChunkMap($sale);
        return isset($map[$dateStr]) ? (int) $map[$dateStr]['eff'] : 0;
    }

    /**
     * Get the current effective pcs load for a given date (Class department only).
     * Only counts active sales (pending/confirmed/in_production/completed) — pending_approval excluded until approved.
     */
    private function getClassDayLoad($date)
    {
        if (!$date) return 0;
        $dateStr = date('Y-m-d', strtotime($date));
        $sales = \App\Models\PrototypeSale::where('department_name', 'Class')
            ->whereIn('status', ['pending', 'confirmed', 'in_production', 'completed'])
            ->whereNull('archived_at')
            ->where(function ($q) use ($dateStr) {
                // FIX (2026-10-08): ONE effective needed date per sale —
                //   rescheduled_date ?? estimated_completion_date ?? created_at
                // Dati kasing OR lahat ng tatlo, kaya ang sale ay binibilang sa
                // MARAMING araw (e.g. created Oct 8 + needed Oct 13 → counted on BOTH).
                // Ngayon: kung may rescheduled_date, iyon lang; kung wala, estimated;
                // ang created_at ay LAST-RESORT fallback lang kapag pareho silang wala.
                $q->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date, created_at)) = ?', [$dateStr])
                  // Split sales: count them on EVERY date inside their split range
                  ->orWhere(function ($q2) use ($dateStr) {
                      $q2->whereNotNull('split_start_date')
                         ->whereNotNull('split_end_date')
                         ->whereDate('split_start_date', '<=', $dateStr)
                         ->whereDate('split_end_date', '>=', $dateStr);
                  });
            })
            ->get();
        $total = 0;
        foreach ($sales as $s) {
            if ($s->split_start_date && $s->split_end_date) {
                // Split sale: contributes only its share for dates inside the split range
                // (0 when this date is outside the range → hindi na sasakupin ang original date ng buo)
                $total += $this->getSplitDayEffectivePcs($s, $dateStr);
            } else {
                $total += $this->computeEffectivePcsFromItems($s->services ?? []);
            }
        }
        return $total;
    }

    /**
     * AJAX endpoint: day load check for the create modal (Class capacity = 180 effective pcs).
     */
    public function dayLoad(Request $request)
    {
        $date = $request->date;

        // Dept-aware (Andrew 2026-11-08): ang 180/day capacity, closed dates at overload ay
        // CLASS lang. Walang limit ang iPrint / Consol — kahit ilan ang ilagay nila.
        $deptReq = strtolower(trim((string) $request->dept));
        $isClassDept = ($deptReq === '' || in_array($deptReq, ['class', '4', 'cutting', 'sewing'], true));
        if (!$isClassDept) {
            return response()->json([
                'date' => $date,
                'limit' => null,
                'effective' => 0,
                'overloaded' => false,
                'closed' => false,
                'reason' => null,
                'apply_capacity' => false,
                'message' => null,
            ]);
        }

        $limit = 180;
        $effective = $this->getClassDayLoad($date);
        // Class closed-date switch (Prod Manager / CEO / COO) — additive flag so the
        // create-page modals can show "Please contact your manager first" and block save.
        $closed = \App\Models\ClassBlockedDate::isDateClosed($date);
        $closedInfo = $closed ? \App\Models\ClassBlockedDate::closedDateInfo($date) : null;
        $reason = $closedInfo && $closedInfo->reason ? trim((string) $closedInfo->reason) : null;
        return response()->json([
            'date' => $date,
            'limit' => $limit,
            'effective' => $effective,
            'overloaded' => $effective > $limit,
            'closed' => $closed,
            'reason' => $reason,
            'message' => $closed ? 'Sarado ang petsang ito. Please contact your manager first.' : null,
        ]);
    }

    /**
     * JSON list of CLOSED Class dates between ?from=&to= (default: this month →\n     * next month). Read-only, used by the Calendar and the create-page modals.
     */
    public function blockedDates(Request $request)
    {
        $deptId = \App\Models\ClassBlockedDate::CLASS_DEPT_ID;
        $from = $request->query('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->query('to') ?: now()->addMonth()->endOfMonth()->toDateString();

        foreach (['from' => $from, 'to' => $to] as $k => $v) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v)) {
                return response()->json(['error' => 'Invalid date.'], 422);
            }
        }

        return response()->json([
            'department_id' => $deptId,
            'from' => $from,
            'to' => $to,
            'closed_dates' => \App\Models\ClassBlockedDate::closedDatesBetween($from, $to, $deptId),
        ]);
    }

    /**
     * Toggle a Class date OPEN/CLOSED. Only the Class Prod Manager, CEO (admin),
     * and COO may call this. Closing blocks NEW Class sales for that date;
     * existing sales (incl. pending_approval) are never touched.
     */
    public function toggleBlockedDate(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only the Prod Manager, CEO, and COO can change the calendar switch.'], 403);
        }

        $date = trim((string) $request->input('date'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return response()->json(['success' => false, 'message' => 'Invalid date.'], 422);
        }
        $deptId = \App\Models\ClassBlockedDate::CLASS_DEPT_ID;

        $row = \App\Models\ClassBlockedDate::firstOrNew([
            'department_id' => $deptId,
            'date' => $date,
        ]);

        // Explicit target when provided (open/close); otherwise flip the current state.
        $requested = $request->input('closed');
        if ($requested === null) {
            $newState = !($row->exists && $row->is_closed);
        } else {
            $newState = filter_var($requested, FILTER_VALIDATE_BOOLEAN);
        }

        $row->is_closed = $newState;
        if ($request->filled('reason')) {
            $row->reason = mb_substr(trim((string) $request->input('reason')), 0, 255);
        }
        if (!$row->exists) {
            $row->created_by = $user->id;
        }
        $row->updated_by = $user->id;
        $row->save();

        // When reopening, keep the row (is_closed = false) for an audit trail.
        return response()->json([
            'success' => true,
            'date' => $date,
            'closed' => $newState,
            'message' => $newState
                ? 'Isinara ang ' . \Carbon\Carbon::parse($date)->format('M d, Y') . ' — hindi na makakapag-create ng bagong Class sale sa petsang ito.'
                : 'Binukas muli ang ' . \Carbon\Carbon::parse($date)->format('M d, Y') . ' — pwede nang mag-create ng Class sale.',
        ]);
    }

    /**
     * Approve an overloaded Class sale: moves pending_approval → pending
     * (it now counts toward the day load and appears in kanban/calendar).
     */
    public function approveOverload(string $id)
    {
        $user = auth()->user();
        if (!$user || (!$user->isManager() && !$user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only managers can approve overloaded sales.'], 403);
        }
        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale || $sale->status !== 'pending_approval') {
            return response()->json(['success' => false, 'message' => 'This sale is not pending approval.']);
        }
        // Capture the requester BEFORE clearing the fields (approval_requested_by is reset below)
        $requesterId = $sale->approval_requested_by ?: ($sale->sales_agent_id ?? null);
        $sale->status = 'pending';
        $sale->approval_requested_at = null;
        $sale->approval_requested_by = null;
        $sale->save();

        // Notify the requester (agent) that their overloaded sale was approved
        if ($requesterId && (int) $requesterId !== (int) $user->id) {
            \App\Models\SaleNotification::create([
                'sale_id' => $sale->id,
                'from_user_id' => $user->id,
                'to_user_id' => $requesterId,
                'type' => 'approval',
                'title' => 'Sale Approved ✅',
                'message' => 'Na-approve na ang sale ' . ($sale->sales_number ?? ('#' . $sale->id)) . ' — kasama na sa day load.',
            ]);
        }

        return response()->json(['success' => true, 'message' => 'Sale approved — it now counts toward the day load.']);
    }

    /**
     * Dedicated page: lahat ng pending_approval sales (Class overload) — managers/COO only.
     */
    public function pendingApprovalsPage()
    {
        $user = auth()->user();
        if (!$user || (!$user->isManager() && !$user->isCoo())) {
            abort(403, 'Only managers can view pending approvals.');
        }
        $pendingApprovals = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->where('status', 'pending_approval')
            ->whereNull('archived_at')
            ->orderBy('created_at', 'desc')
            ->get();

        // Needed-date context (Andrew 2026-09-12): ipakita KUNG KAILAN (effective due) kailangan
        // bawat pending sale + ang Class day-load sa petsang iyon, para kitang-kita agad ng manager
        // kung gaano ka-over at hindi na kailangang silipin muna manually ang Calendar.
        $capacity = 180;
        $dayLoads = [];
        foreach ($pendingApprovals as $pa) {
            $need = $pa->rescheduled_date ?: $pa->estimated_completion_date;
            if ($need) {
                $key = date('Y-m-d', strtotime($need));
                if (!array_key_exists($key, $dayLoads)) {
                    $dayLoads[$key] = $this->getClassDayLoad($key);
                }
            }
        }

        return view('sales.prototype.pending-approvals', compact('pendingApprovals', 'capacity', 'dayLoads'));
    }

    /**
     * Reject an overloaded Class sale: pending_approval → cancelled (does NOT count toward capacity).
     */
    public function rejectOverload(string $id)
    {
        $user = auth()->user();
        if (!$user || (!$user->isManager() && !$user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only managers can reject overloaded sales.'], 403);
        }
        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale || $sale->status !== 'pending_approval') {
            return response()->json(['success' => false, 'message' => 'This sale is not pending approval.']);
        }
        $sale->status = 'cancelled';
        $sale->approval_requested_at = null;
        $sale->approval_requested_by = null;
        $sale->save();
        return response()->json(['success' => true, 'message' => 'Sale rejected and cancelled.']);
    }

    /**
     * Rejected & Cancelled review page — manager/COO only (Andrew 2026-09-15).
     * Long-term solution: isang lugar para i-review at i-restore ang mga terminal-state items:
     *   • Cancelled sales (Class overload rejects) → capacity-aware restore
     *   • Rejected change/reprocess requests → balik sa pending approval queue
     *   • Rejected add-on requests → balik sa pending approval queue
     * Purely additive: walang binabago sa existing approve/reject flows.
     */
    public function rejectedCancelledPage()
    {
        $user = auth()->user();
        if (!$user || (!$user->isManager() && !$user->isCoo())) {
            abort(403, 'Only managers can view rejected & cancelled items.');
        }

        $cancelledSales = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->where('status', 'cancelled')
            ->whereNull('archived_at')
            ->orderBy('updated_at', 'desc')
            ->get();

        // Kapasidad context para makita agad kung kakasya kapag ni-restore.
        $capacity = 180;
        $dayLoads = [];
        $saleEff = [];
        foreach ($cancelledSales as $s) {
            $svc = is_string($s->services) ? json_decode($s->services, true) : ($s->services ?? []);
            $saleEff[$s->id] = $this->computeEffectivePcsFromItems($svc);
            $need = $s->rescheduled_date ?: $s->estimated_completion_date;
            if ($need) {
                $key = date('Y-m-d', strtotime($need));
                if (!array_key_exists($key, $dayLoads)) {
                    $dayLoads[$key] = $this->getClassDayLoad($key);
                }
            }
        }

        $rejectedChanges = \DB::table('prototype_sale_changes')
            ->join('prototype_sales', 'prototype_sale_changes.sale_id', '=', 'prototype_sales.id')
            ->leftJoin('users', 'prototype_sale_changes.submitted_by', '=', 'users.id')
            ->where('prototype_sale_changes.status', 'rejected')
            ->orderBy('prototype_sale_changes.updated_at', 'desc')
            ->select(
                'prototype_sale_changes.id as change_id',
                'prototype_sale_changes.sale_id',
                'prototype_sale_changes.type',
                'prototype_sale_changes.change_summary',
                'prototype_sale_changes.total_before',
                'prototype_sale_changes.total_after',
                'prototype_sale_changes.rejection_reason',
                'prototype_sale_changes.rejected_at',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.status as sale_status',
                'users.name as submitted_by_name'
            )
            ->get();

        $rejectedAddons = \DB::table('sale_addon_requests')
            ->join('prototype_sales', 'sale_addon_requests.sale_id', '=', 'prototype_sales.id')
            ->where('sale_addon_requests.status', 'rejected')
            ->orderBy('sale_addon_requests.updated_at', 'desc')
            ->select(
                'sale_addon_requests.id as addon_id',
                'sale_addon_requests.sale_id',
                'sale_addon_requests.requested_items',
                'sale_addon_requests.reason',
                'sale_addon_requests.requested_by',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.status as sale_status'
            )
            ->get();

        return view('sales.prototype.rejected-cancelled', compact(
            'cancelledSales',
            'rejectedChanges',
            'rejectedAddons',
            'capacity',
            'dayLoads',
            'saleEff'
        ));
    }

    /**
     * Restore a cancelled (overload-rejected) sale. Capacity-aware:
     *   • kung kakasya na ngayon (day load + eff pcs <= limit) → 'pending'
     *   • kung over pa rin → 'pending_approval' (balik sa approval queue)
     */
    public function restoreCancelledSale(string $id)
    {
        $user = auth()->user();
        if (!$user || (!$user->isManager() && !$user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only managers can restore cancelled sales.'], 403);
        }
        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale || $sale->status !== 'cancelled') {
            return response()->json(['success' => false, 'message' => 'This sale is not cancelled.']);
        }

        // Capacity re-check para sa effective due date ng sale.
        // getClassDayLoad counts only active statuses → hindi kasama ang cancelled sale na ito.
        $capacity = 180;
        $need = $sale->rescheduled_date ?: $sale->estimated_completion_date ?: $sale->created_at;
        $needKey = $need ? date('Y-m-d', strtotime($need)) : null;
        $svc = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
        $eff = $this->computeEffectivePcsFromItems($svc);
        $load = $needKey ? $this->getClassDayLoad($needKey) : 0;
        $projected = $load + $eff;

        $fits = $projected <= $capacity;
        $target = $fits ? 'pending' : 'pending_approval';

        $sale->status = $target;
        if ($target === 'pending_approval') {
            $sale->approval_requested_at = now();
            $sale->approval_requested_by = $sale->sales_agent_id;
        } else {
            $sale->approval_requested_at = null;
            $sale->approval_requested_by = null;
        }
        $sale->save();

        // Audit log
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'action' => 'sale_restored',
            'description' => 'Cancelled sale restored → ' . $target
                . ($fits
                    ? ' (kasya sa day load ' . $load . '/' . $capacity . ')'
                    : ' (over capacity pa: ' . $projected . '/' . $capacity . ')'),
            'details' => json_encode([
                'from' => 'cancelled',
                'to' => $target,
                'day_load' => $load,
                'eff_pcs' => $eff,
                'capacity' => $capacity,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Notify the agent
        $agentId = $sale->sales_agent_id;
        if ($agentId && (int) $agentId !== (int) $user->id) {
            \App\Models\SaleNotification::create([
                'sale_id' => $sale->id,
                'from_user_id' => $user->id,
                'to_user_id' => $agentId,
                'type' => 'approval',
                'title' => 'Cancelled Sale Restored ✅',
                'message' => 'Na-restore na ang sale ' . ($sale->sales_number ?? ('#' . $sale->id))
                    . ($fits ? ' — active na ulit.' : ' — balik sa Pending Approval (over capacity pa).'),
            ]);
        }

        $msg = $fits
            ? 'Na-restore ang sale — active na ulit (kasya sa day load ' . $load . '/' . $capacity . ').'
            : 'Na-restore ang sale — balik sa Pending Approval (over capacity pa: ' . $projected . '/' . $capacity . ').';

        return response()->json(['success' => true, 'message' => $msg, 'target' => $target]);
    }

    /**
     * Restore a rejected change/reprocess request → balik sa 'pending'.
     * Hindi dinudublika ang merge/total logic ng approveChange() — babalik lang
     * ang request sa normal manager approval queue at iyon pa rin ang gagamitin.
     */
    public function restoreChange(string $changeId)
    {
        $user = auth()->user();
        if (!$user || !$user->isManager()) {
            return response()->json(['success' => false, 'message' => 'Only managers can restore change requests.'], 403);
        }
        $change = \DB::table('prototype_sale_changes')->find($changeId);
        if (!$change) {
            return response()->json(['success' => false, 'message' => 'Change request not found.'], 404);
        }
        if ($change->status !== 'rejected') {
            return response()->json(['success' => false, 'message' => 'This change request is not rejected (status: ' . $change->status . ').']);
        }

        $sale = \DB::table('prototype_sales')->find($change->sale_id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }
        if ($sale->status === 'cancelled') {
            return response()->json(['success' => false, 'message' => 'Hindi ma-restore: cancelled ang sale. I-restore muna ang sale.'], 409);
        }
        if ($user->isProdManager() && (int) $sale->department_id !== 4) {
            abort(403, 'Unauthorized access.');
        }

        \DB::table('prototype_sale_changes')
            ->where('id', $changeId)
            ->update([
                'status' => 'pending',
                'rejection_reason' => null,
                'rejected_at' => null,
                'updated_at' => now(),
            ]);

        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $change->sale_id,
            'user_id' => $user->id,
            'action' => 'change_restored',
            'description' => 'Rejected change request restored to pending approval.',
            'details' => json_encode([
                'change_id' => $changeId,
                'type' => $change->type ?? 'addition',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (!empty($change->submitted_by) && (int) $change->submitted_by !== (int) $user->id) {
            \App\Models\SaleNotification::create([
                'sale_id' => $change->sale_id,
                'from_user_id' => $user->id,
                'to_user_id' => $change->submitted_by,
                'type' => 'approval',
                'title' => 'Rejected Request Restored ✅',
                'message' => 'Na-restore sa pending approval ang na-reject na request sa sale '
                    . ($sale->sales_number ?? ('#' . $sale->id)) . '.',
            ]);
        }

        return response()->json(['success' => true, 'message' => 'Na-restore ang request — balik sa pending approval queue.']);
    }

    /**
     * Store a newly created resource in storage.
     */
            public function store(Request $request)
    {
        // Validate customer data
        // Naka-wrap para ma-log ang failure (diagnostics) habang HINDI binabago
        // ang behaviour: re-thrown ang ValidationException kaya normale pa rin
        // ang redirect pabalik na may error bag. (Andrew 2026-09-23)
        try {
            $request->validate([
                'customer_name' => 'required|string|max:255',
                'customer_phone' => 'required|string|max:20',
                'customer_email' => 'nullable|email',
                'marketplace' => 'nullable|string',
                'payment_note' => 'nullable|string|max:500',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Log::warning('prototype_sales.store validation failed', [
                'user_id' => auth()->id(),
                'errors' => $e->errors(),
                'input_keys' => array_keys($request->except('_token')),
            ]);
            throw $e;
        }
        
        // Use existing customer_id if provided and still valid; otherwise fall back to phone lookup/create
        // (stale customer_id from Smart Customer Detection must not block sale creation)
        // IMPORTANT: placeholder phones ("N/A") must NEVER auto-link a sale to an existing
        // customer via phone match — the UNIQUE phone column glued unrelated buyers onto
        // one record (MAAM FAITHFUL bug). An explicit customer_id is only trusted when the
        // selected customer's name matches the submitted name (genuine repeat purchase).
        $customer = null;
        $phoneIsPlaceholder = \App\Models\Customer::isPlaceholderPhone($request->customer_phone);
        $submittedName = trim((string) $request->customer_name);
        if ($request->customer_id) {
            $candidate = \App\Models\Customer::find($request->customer_id);
            if ($candidate && strcasecmp(trim((string) $candidate->name), $submittedName) === 0) {
                $customer = $candidate;
            }
        }
        // Real phone: look up / create by phone (unchanged behaviour for real numbers).
        if (!$customer && !$phoneIsPlaceholder) {
            $customer = \App\Models\Customer::firstOrCreate(
                ['phone' => $request->customer_phone],
                [
                    'name' => $request->customer_name,
                    'email' => $request->customer_email,
                    'marketplace' => $request->marketplace,
                    'location' => $request->customer_address,
                    'company' => $request->customer_company,
                    'created_by' => auth()->id(),
                ]
            );
        }
        // Placeholder phone: reuse the CURRENT USER's own placeholder customer with the
        // exact same name; otherwise create a FRESH unique record (never reuse "N/A").
        if (!$customer) {
            $normalized = mb_strtolower($submittedName);
            $customer = \App\Models\Customer::where('created_by', auth()->id())
                ->whereRaw('LOWER(TRIM(name)) = ?', [$normalized])
                ->get()
                ->first(function ($c) {
                    return \App\Models\Customer::isPlaceholderPhone($c->phone);
                });
            if (!$customer) {
                $customer = \App\Models\Customer::create([
                    'name' => $request->customer_name,
                    'phone' => \App\Models\Customer::uniquePlaceholderPhone(),
                    'email' => $request->customer_email,
                    'marketplace' => $request->marketplace,
                    'location' => $request->customer_address,
                    'company' => $request->customer_company,
                    'created_by' => auth()->id(),
                    'customer_tier' => \App\Models\Customer::TIER_BRONZE,
                    'total_orders' => 0,
                    'total_spent' => 0,
                    'average_order_value' => 0,
                ]);
            }
        }
        
        // If customer already exists, update their info if provided
        if (!$phoneIsPlaceholder && $customer->wasRecentlyCreated === false) {
            $updates = [];
            if ($request->customer_email && !$customer->email) {
                $updates['email'] = $request->customer_email;
            }
            if ($request->marketplace && !$customer->marketplace) {
                $updates['marketplace'] = $request->marketplace;
            }
            if ($request->customer_address && !$customer->location) {
                $updates['location'] = $request->customer_address;
            }
            if ($request->customer_company && !$customer->company) {
                $updates['company'] = $request->customer_company;
            }
            if (!empty($updates)) {
                $customer->update($updates);
            }
        }
        
        // Handle payment screenshot upload
        $paymentScreenshotPath = null;
        if ($request->hasFile('payment_screenshot')) {
            $file = $request->file('payment_screenshot');
            $filename = 'payment_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $filePath = ImageOptimizer::storeAs($file, 'uploads/payments', $filename, 'public');
            $paymentScreenshotPath = '/storage/' . $filePath;
        }
        
        // Parse items and group by department
        $itemsJson = $request->items_json;
        $allItems = [];
        if ($itemsJson) {
            $allItems = json_decode($itemsJson, true) ?: [];
        }
        
        // GUARD (2026-10-22, Andrew): huwag payagan ang sale na walang item.
        // Dati: kapag empty ang cart, bumabagsak sa `$deptGroups['iprint'] = []` sa ibaba
        // -> gumagawa ng ghost sale sa iPrint Dept na 0.00 ang total
        // (nangyari sa #236-239 at #425).
        if (empty($allItems)) {
            \Log::warning('prototype_sales.store blocked: no items', [
                'user_id' => auth()->id(),
                'customer' => $request->customer_name,
            ]);

            return back()->withInput()->withErrors([
                'items' => 'Walang item ang sale na ito. Magdagdag ng kahit isang product bago i-save — walang na-create na sale.',
            ]);
        }

        // Group items by department
        $deptGroups = [];
        foreach ($allItems as $item) {
            $dept = $item['department'] ?? 'iprint';
            if (!isset($deptGroups[$dept])) {
                $deptGroups[$dept] = [];
            }
            $deptGroups[$dept][] = $item;
        }
        
        // Safety net lang ito (dati ito ang dahilan ng ghost iPrint sales).
        // Hindi na ito maaabot dahil sa guard sa itaas, pero huwag nang i-default sa iPrint.
        if (empty($deptGroups)) {
            return back()->withInput()->withErrors([
                'items' => 'Walang item ang sale na ito. Magdagdag ng kahit isang product bago i-save.',
            ]);
        }
        
        // Calculate overall totals
        $overallSubtotal = $request->subtotal ?: 0;
        $overallTax = $request->tax ?: 0;
        $overallTotal = $request->total_amount ?: 0;
        $overallDeposit = $request->deposit_paid ?: 0;

        // (2026-12-04, Andrew) SERVER-SIDE CAP: hindi puwedeng lumampas ang bayad
        // sa grand total. Halimbawa grand total 10,000, bayad 10,020 -> itatama
        // sa 10,000. Clamp lang (hindi reject) para hindi masira ang existing
        // flows, at 0 ang floor. Kung 0 ang total (PO / walang items), skip.
        $capTotal = (float) $overallTotal;
        $capDeposit = (float) $overallDeposit;
        if ($capTotal > 0 && $capDeposit > $capTotal + 0.005) {
            \Log::warning('prototype_sales.store payment clamped to grand total', [
                'user_id' => auth()->id(),
                'grand_total' => $capTotal,
                'submitted_deposit' => $capDeposit,
            ]);
            $overallDeposit = round($capTotal, 2);
            $request->merge(['deposit_paid' => $overallDeposit]);
            $capDeposit = $overallDeposit;
        }
        $effectiveDepositCap = $capTotal > 0 ? $capTotal : null;
        
        // PO (purchase order) handling: no payment now, only PO reference + PO form photo
        $isPo = ($request->payment_type === 'po');
        $poReference = $isPo ? ($request->po_reference ?: null) : null;
        
        // Generate base sales number
        $baseUid = strtoupper(uniqid());
        $isMultiDept = count($deptGroups) > 1;
        
        // Generate a group_id to link multi-department sales
        $group_id = $isMultiDept ? \Illuminate\Support\Str::uuid()->toString() : null;
        $firstSaleId = null;
        $saleIds = [];
        $pendingApprovalCount = 0;
        
        // Department code to id mapping
        $deptCache = [];
        $deptIndex = 0;
        $deptCount = count($deptGroups);
        $accumulatedDeposit = 0;
        $accumulatedTax = 0;

        // MANUAL PAYMENT SEPARATION (Andrew, 2026-11-06): ang UI sa create form ay
        // nagpapadala ng `dept_deposits[dept_code] => amount`. Kung may binigay,
        // iyon ang gamitin. Kung wala, auto-split na WALANG BUTAL — naka-round
        // pababa sa multiples of 50, at ang huling department ang kukuha ng
        // natitira (hal. 2500/3000, down 1500 -> iPrint 650, Class 850).
        $manualDeptDeposits = [];
        $deptDepositInput = $request->input('dept_deposits');
        if ($isMultiDept && is_array($deptDepositInput)) {
            foreach ($deptDepositInput as $mdCode => $mdAmt) {
                if (!is_numeric($mdAmt)) continue;
                $manualDeptDeposits[$mdCode] = max(0, round((float) $mdAmt, 2));
            }
            // Kung sobra sa overall deposit, huwag gamitin ang manual values.
            if (array_sum($manualDeptDeposits) - (float) $overallDeposit > 0.01) {
                $manualDeptDeposits = [];
            }
        }

        // (2026-12-04, Andrew) Per-department cap: ang bayad sa isang department
        // ay hindi puwedeng lumampas sa total ng department na iyon. Halimbawa
        // iPrint 4,000 at Class 6,000, tapos 5,000 ang nailagay sa iPrint —
        // ibabalik sa 4,000 bago pa man ma-save, at ang natitira ay hindi
        // basta nawawala: ibinabalik sa nangangailangan (see below).
        if ($isMultiDept) {
            foreach ($manualDeptDeposits as $mdCode => $mdAmt) {
                $mdTotal = 0;
                if (isset($deptGroups[$mdCode])) {
                    foreach ($deptGroups[$mdCode] as $mdItem) {
                        $mdBase = $mdItem['totalPrice'] ?? $mdItem['unitPrice'] ?? $mdItem['price'] ?? 0;
                        $mdPrint = (($mdItem['productType'] ?? '') === 'print_only') ? 0 : ($mdItem['printing']['printSubtotal'] ?? 0);
                        $mdTotal += $mdBase + $mdPrint;
                    }
                }
                if ($mdTotal > 0 && $mdAmt > $mdTotal) {
                    \Log::warning('prototype_sales.store dept deposit clamped', [
                        'user_id' => auth()->id(), 'dept' => $mdCode,
                        'submitted' => $mdAmt, 'dept_total' => $mdTotal,
                    ]);
                    $manualDeptDeposits[$mdCode] = round($mdTotal, 2);
                }
            }
        }
        
        foreach ($deptGroups as $deptCode => $items) {
            $deptIndex++;
            
            // Get department record
            if (!isset($deptCache[$deptCode])) {
                $deptCache[$deptCode] = \DB::table('sales_departments')->where('code', $deptCode)->first();
            }
            $department = $deptCache[$deptCode];
            if (!$department) {
                $department = \DB::table('sales_departments')->where('code', 'iprint')->first();
            }
            
            // Calculate this department's subtotal from its items
            $deptItemTotal = 0;
            foreach ($items as $item) {
                $itemBase = $item['totalPrice'] ?? $item['unitPrice'] ?? $item['price'] ?? 0;
                // print_only: totalPrice IS the print subtotal — huwag doblehin
                $printSub = (($item['productType'] ?? '') === 'print_only') ? 0 : ($item['printing']['printSubtotal'] ?? 0);
                $deptItemTotal += $itemBase + $printSub;
            }
            
            // Calculate proportion of overall totals
            $isOnlyDept = !$isMultiDept;
            if ($isOnlyDept) {
                // Single department: use submitted totals directly
                $deptSubtotal = $overallSubtotal;
                $deptTax = $overallTax;
                $deptTotal = $overallTotal;
                $deptDeposit = $overallDeposit;
                // (2026-12-04, Andrew) Parehong cap sa single-dept path.
                if ($deptTotal > 0 && $deptDeposit > $deptTotal) {
                    $deptDeposit = $deptTotal;
                }
            } else {
                // Multiple departments: use actual item prices as ground truth
                // Calculate total of ALL items across all departments (including print costs)
                $totalItemSum = 0;
                foreach ($deptGroups as $dg) {
                    foreach ($dg as $dItem) {
                        $dItemBase = $dItem['totalPrice'] ?? $dItem['unitPrice'] ?? $dItem['price'] ?? 0;
                        $dPrintSub = (($dItem['productType'] ?? '') === 'print_only') ? 0 : ($dItem['printing']['printSubtotal'] ?? 0);
                        $totalItemSum += $dItemBase + $dPrintSub;
                    }
                }
                $deptSubtotal = $deptItemTotal;
                $deptTotal = $deptItemTotal;
                // Proportionally split deposit and tax based on item share
                $proportion = $totalItemSum > 0 ? ($deptItemTotal / $totalItemSum) : (1 / $deptCount);

                if (isset($manualDeptDeposits[$deptCode])) {
                    // Manual separation mula sa UI
                    $deptDeposit = $manualDeptDeposits[$deptCode];
                    $deptTax = round($overallTax * $proportion, 2);
                } elseif ($deptIndex == $deptCount) {
                    // Last department: take remainder to ensure exact match
                    $deptDeposit = round($overallDeposit - $accumulatedDeposit, 2);
                    $deptTax = round($overallTax - $accumulatedTax, 2);
                } else {
                    // Walang butal: floor sa nearest 50 (hal. 681.82 -> 650)
                    $deptDeposit = floor(($overallDeposit * $proportion) / 50) * 50;
                    $deptTax = round($overallTax * $proportion, 2);
                }
                // Cap deposit to department total to prevent negative balance
                if ($deptDeposit > $deptTotal) {
                    $deptDeposit = $deptTotal;
                }
            }
            $accumulatedDeposit += $deptDeposit;
            $accumulatedTax += $deptTax;
            
            $balanceDue = $deptTotal - $deptDeposit;
            
            // Generate sales number: base for single, base-1/base-2 for multi
            if ($isOnlyDept) {
                $salesNumber = 'SALE-' . date('Ymd') . '-' . $baseUid;
            } else {
                $salesNumber = 'SALE-' . date('Ymd') . '-' . $baseUid . '-' . $deptIndex;
            }
            
            // Get the earliest date_needed from this department's items, fall back to form date
            $deptDateNeeded = $request->estimated_completion_date;
            foreach ($items as $item) {
                if (!empty($item['date_needed'])) {
                    if (empty($deptDateNeeded) || $item['date_needed'] < $deptDateNeeded) {
                        $deptDateNeeded = $item['date_needed'];
                    }
                }
            }

            // Build services JSON (only this department's items)
            $deptServicesJson = json_encode($items);

            // Class closed-date gate (Prod Manager / CEO / COO switch): block NEW Class
            // sales whose needed date is CLOSED. Existing sales are untouched.
            if ($deptCode === 'class' && $deptDateNeeded && \App\Models\ClassBlockedDate::isDateClosed($deptDateNeeded)) {
                $closedRow = \App\Models\ClassBlockedDate::closedDateInfo($deptDateNeeded);
                $closedMsg = 'Sarado ang ' . \Carbon\Carbon::parse($deptDateNeeded)->format('M d, Y') . ' — please contact your manager first.';
                if ($closedRow && $closedRow->reason && trim((string) $closedRow->reason) !== '') {
                    $closedMsg .= ' Reason: ' . trim((string) $closedRow->reason);
                }
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $closedMsg], 422);
                }
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'estimated_completion_date' => $closedMsg,
                ]);
            }

            // Phase 3: Class capacity check — if this Class sale pushes the day over 180
            // effective pcs, it goes to pending_approval instead of pending (not counted
            // toward capacity until a manager approves it).
            $saleStatus = 'pending';
            $approvalRequestedAt = null;
            $approvalRequestedBy = null;
            if ($deptCode === 'class' && $deptDateNeeded) {
                $newEff = $this->computeEffectivePcsFromItems($items);
                $existingLoad = $this->getClassDayLoad($deptDateNeeded);
                if (($existingLoad + $newEff) > 180) {
                    $saleStatus = 'pending_approval';
                    $approvalRequestedAt = now();
                    $approvalRequestedBy = auth()->id();
                    $pendingApprovalCount++;
                }
            }
            
            // Store overall totals for multi-department sales
            // Use actual item sum (not form values) for subtotal/total to ensure math checks out
            $totalItemSumAll = $totalItemSum ?? $deptItemTotal;
            $deptOverallSubtotal = $isMultiDept ? $totalItemSumAll : null;
            $deptOverallTotal = $isMultiDept ? $totalItemSumAll : null;
            $deptOverallDeposit = $isMultiDept ? $overallDeposit : null;
            $deptOverallTax = $isMultiDept ? $overallTax : null;
            
            // Create sale record
            $saleId = \DB::table('prototype_sales')->insertGetId([
                'sales_number' => $salesNumber,
                'customer_id' => $customer->id,
                'customer_name' => $request->customer_name,
                'customer_email' => $request->customer_email,
                'customer_phone' => $request->customer_phone,
                'customer_address' => $request->customer_address,
                'sales_agent_id' => auth()->id(),
                'sales_agent_name' => auth()->user()->name,
                'department_id' => $department->id,
                'department_name' => $department->name,
                'services' => $deptServicesJson,
                'subtotal' => $deptSubtotal,
                'tax' => $deptTax,
                'total_amount' => $deptTotal,
                'deposit_paid' => $deptDeposit,
                'balance_due' => $balanceDue,
                'payment_method' => $isPo ? 'po' : ($request->payment_method ?: 'cash'),
                'payment_owner' => $request->payment_owner ?: ($request->payment_account_id ? \App\Models\PaymentAccount::find($request->payment_account_id)?->name : 'company'),
                'payment_account_id' => $isPo ? null : ($request->payment_account_id ?: null),
                'payment_date' => $isPo ? null : ($request->payment_date ?: null),
                'reference_number' => $isPo ? null : ($request->reference_number ?: null),
                'po_reference' => $poReference,
                'payment_status' => $isPo ? 'po' : 'pending',
                'payment_screenshot_path' => $paymentScreenshotPath,
                'customer_notes' => $request->customer_notes,
                'internal_notes' => $request->internal_notes,
                'estimated_completion_date' => $deptDateNeeded,
                'kanban_status' => 'new',
                'status' => $saleStatus,
                'approval_requested_at' => $approvalRequestedAt,
                'approval_requested_by' => $approvalRequestedBy,
                'group_id' => $group_id,
                'overall_subtotal' => $deptOverallSubtotal,
                'overall_total_amount' => $deptOverallTotal,
                'overall_deposit_paid' => $deptOverallDeposit,
                'overall_tax' => $deptOverallTax,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            
            if ($firstSaleId === null) $firstSaleId = $saleId;
            $saleIds[] = $saleId;

            // Create a prototype_payments record for the initial deposit
            // so every payment (initial + additional/full) has its own record
            if ((float) $deptDeposit > 0) {
                try {
                    \App\Models\PrototypePayment::create([
                        'prototype_sale_id' => $saleId,
                        'payment_type' => ((float) $deptDeposit >= (float) $deptTotal) ? 'full_payment' : 'down_payment',
                        'amount' => $deptDeposit,
                        'payment_method' => $request->payment_method ?: 'cash',
                        'payment_account_id' => $request->payment_account_id ?: null,
                        'reference_number' => $request->reference_number ?: null,
                        'screenshot_path' => $paymentScreenshotPath,
                        'payment_status' => 'pending',
                        'payment_date' => $request->payment_date ?: null,
                        'notes' => $request->filled('payment_note') ? trim((string) $request->payment_note) : 'Initial deposit',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (\Exception $e) {
                    \Log::error('Failed to create initial deposit payment record: ' . $e->getMessage());
                }
            }

            // Track sold items for this department
            try {
                $trackedItems = [];
                foreach ($items as $soldItem) {
                    $masterItemId = null;
                    $sku = null;
                    $itemName = $soldItem['name'] ?? 'Unknown';
                    
                    if (isset($soldItem['productId'])) {
                        $priceRecord = \DB::table('printing_prices')->find($soldItem['productId']);
                        if ($priceRecord && $priceRecord->master_item_id) {
                            $masterItemId = $priceRecord->master_item_id;
                            $masterItem = \DB::table('master_items')->find($masterItemId);
                            if ($masterItem) {
                                $sku = $masterItem->sku;
                            }
                        }
                    }
                    
                    if (!$masterItemId) {
                        $matched = \App\Models\MasterItem::where('name', 'LIKE', '%' . substr($itemName, 0, 30) . '%')
                            ->whereNull('deleted_at')
                            ->first();
                        if ($matched) {
                            $masterItemId = $matched->id;
                            $sku = $matched->sku;
                        }
                    }
                    
                    $trackedItems[] = [
                        'sale_id' => $saleId,
                        'master_item_id' => $masterItemId,
                        'item_name' => $itemName,
                        'sku' => $sku,
                        'quantity' => $soldItem['quantity'] ?? 1,
                        'unit_price' => $soldItem['unitPrice'] ?? $soldItem['totalPrice'] ?? 0,
                        'department_id' => $department->id,
                        'department_name' => $department->name,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                
                if (!empty($trackedItems)) {
                    \DB::table('sale_tracked_items')->insert($trackedItems);
                }
            } catch (\Exception $e) {
                \Log::error('Failed to track sale items: ' . $e->getMessage());
            }
            
            // Create KANBAN item
            $itemsCount = count($items);
            \DB::table('sales_kanban_items')->insert([
                'sale_id' => $saleId,
                'department_id' => $department->id,
                'title' => 'New Sale: ' . $request->customer_name,
                'description' => 'Services: ' . $itemsCount . ' items | Total: ₱' . number_format($deptTotal, 2),
                'status' => 'todo',
                'assigned_to' => null,
                'position' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            
            // Save mockup image from sublimation form
            foreach ($items as $item) {
                if (isset($item['sublimationForm']['mockup']) && !empty($item['sublimationForm']['mockup'])) {
                    $mockupImages = [[
                        'name' => ($item['sublimationForm']['projectName'] ?? 'mockup') . '-mockup.png',
                        'url' => $item['sublimationForm']['mockup'],
                        'type' => 'sublimation',
                        'is_main' => true,
                    ]];
                    \DB::table('prototype_sales')->where('id', $saleId)->update(['mockup_images' => json_encode($mockupImages)]);
                    break;
                }
                // Garment Printing modal mockup (single image)
                if (!empty($item['mockup']['dataUrl'])) {
                    $mockupImages = [[
                        'name' => ($item['project_name'] ?? 'mockup') . '-mockup.png',
                        'url' => $item['mockup']['dataUrl'],
                        'type' => 'garment',
                        'is_main' => true,
                    ]];
                    \DB::table('prototype_sales')->where('id', $saleId)->update(['mockup_images' => json_encode($mockupImages)]);
                    break;
                }
            }

            // Keep base64 mockups out of the DB (services + mockup_images).
            $this->externalizeSaleMockups($saleId);
        }
        
        // Update customer LTV stats (once per transaction)
        $customer->total_orders += 1;
        $customer->total_spent += $overallSubtotal;
        $customer->notes = $request->customer_notes ?: $customer->notes;
        $customer->average_order_value = $customer->total_spent / $customer->total_orders;
        
        if (!$customer->first_order_date) {
            $customer->first_order_date = now();
        }
        $customer->last_order_date = now();
        
        $customer->updateTier();
        $customer->save();
        
        // Build success message
        $deptNames = [];
        foreach ($deptGroups as $dc => $di) {
            $deptNames[] = ucfirst($dc);
        }
        
        if ($isMultiDept) {
            $successMsg = count($deptGroups) . ' sales created (' . implode(', ', $deptNames) . ') — each added to their respective department Kanban board.';
        } else {
            $successMsg = 'Sale saved! It has been added to the Kanban board.';
        }

        if ($pendingApprovalCount > 0) {
            $successMsg .= ' ⏳ Class capacity exceeded — ' . $pendingApprovalCount . ' sale(s) are pending manager approval and will not count toward the day load until approved.';
        }

        return redirect()->route('sales.prototype.create')
            ->with('success', $successMsg);
    }
public function details(Request $request, string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }
        
        $services = json_decode($sale->services, true) ?: [];
        
        // Build HTML for modal (production-focused: items, mockups, refs, print details, notes, comments)
        $html = '';
        
        // --- Design References: Mockup, File Photo, Approved Color (front and center for production) ---
        $mockups = json_decode($sale->mockup_images, true) ?: [];
        $designImgs = is_string($sale->design_images) ? (json_decode($sale->design_images, true) ?: []) : ($sale->design_images ?: []);
        
        $imgSections = [];
        $mockList = [];
        foreach ($mockups as $m) {

        // Class Production Manager: Class department only
        if (auth()->user() && auth()->user()->isClassScoped() && (int) $sale->department_id !== 4) {
            return response()->json(['error' => 'Unauthorized access.'], 403);
        }
            $url = is_string($m) ? $m : ($m['url'] ?? '');
            if ($url) $mockList[] = ['url' => $url, 'label' => '🎨 Mockup'];
        }
        if ($mockList) $imgSections[] = $mockList;
        
        $fileList = [];
        foreach ($designImgs as $d) {
            if (($d['type'] ?? '') === 'file_screenshot') $fileList[] = ['url' => $d['url'] ?? '', 'label' => '📄 File Photo'];
        }
        if ($fileList) $imgSections[] = $fileList;
        
        $colorList = [];
        // iPrint (1) & Consol (2): design ang pinapa-approve, hindi color (Andrew 2026-11-08).
        $__designDept = in_array((int) ($sale->department_id ?? 0), [1, 2], true);
        $__colorRefLabel = $__designDept ? '🖼️ Approved Design' : '🎯 Approved Color';
        foreach ($designImgs as $d) {
            if (($d['type'] ?? '') === 'sample_color') $colorList[] = ['url' => $d['url'] ?? '', 'label' => $__colorRefLabel];
        }
        if ($colorList) $imgSections[] = $colorList;
        
        if ($imgSections) {
            $html .= '<div class="sale-detail-section">';
            $html .= '<h6><i class="fas fa-images me-2"></i>Design References</h6>';
            $html .= '<div class="d-flex flex-wrap">';
            foreach ($imgSections as $sec) {
                foreach ($sec as $img) {
                    $html .= '<div class="me-3 mb-2 text-center" style="width:110px;">';
                    $html .= '<img src="' . e($img['url']) . '" style="width:110px;height:110px;object-fit:cover;border-radius:6px;cursor:pointer;border:1px solid #dee2e6;" onclick="window.openLightbox(\'' . e($img['url']) . '\')" onerror="this.style.display=\'none\';">';
                    $html .= '<div class="small text-muted mt-1">' . e($img['label']) . '</div>';
                    $html .= '</div>';
                }
            }
            $html .= '</div></div>';
        }
        
        // --- Notes ---
        if ($sale->customer_notes || $sale->internal_notes) {
            $html .= '<div class="sale-detail-section">';
            $html .= '<h6><i class="fas fa-sticky-note me-2"></i>Notes</h6>';
            if ($sale->customer_notes) {
                $html .= '<div class="mb-1"><span class="text-muted small">Customer Notes:</span><br>' . nl2br(e($sale->customer_notes)) . '</div>';
            }
            if ($sale->internal_notes) {
                $html .= '<div><span class="text-muted small">Internal Notes:</span><br>' . nl2br(e($sale->internal_notes)) . '</div>';
            }
            $html .= '</div>';
        }
        
        // --- Items (from services JSON) ---
        if (!empty($services)) {
            $html .= '<div class="sale-detail-section">';
            $html .= '<h6><i class="fas fa-box me-2"></i>Order Items (' . count($services) . ')</h6>';
            
            foreach ($services as $idx => $item) {
                $itemName = $item['name'] ?? $item['product_name'] ?? 'Item #' . ($idx + 1);
                $itemSpec = \App\Models\PrototypeSale::itemSpecSummary($item);
                $itemQty = $item['quantity'] ?? $item['qty'] ?? 0;
                $itemNotes = $item['notes'] ?? '';
                $subItems = $item['subItems'] ?? [];
                $printing = $item['printing'] ?? null;
                $refImages = $item['referenceImages'] ?? [];
                
                $html .= '<div class="item-card">';
                $html .= '<div class="d-flex justify-content-between align-items-start mb-2">';
                $html .= '<div><strong>' . e($itemSpec) . '</strong>';
                if ($item['department'] ?? null) {
                    $html .= ' <span class="badge bg-secondary">' . e($item['department']) . '</span>';
                }
                if ($itemQty > 0) {
                    $html .= ' <span class="badge bg-primary">×' . $itemQty . '</span>';
                }
                if ($itemSpec !== $itemName && $itemName) {
                    $html .= '<div class="small text-muted">' . e($itemName) . '</div>';
                }
                $html .= '</div>';
                $html .= '</div>';
                
                // Sub-items: brand, size, color, qty
                if (!empty($subItems)) {
                    $html .= '<div class="mb-2">';
                    foreach ($subItems as $si) {
                        $brand = $si['brand'] ?? $si['product_brand'] ?? '';
                        $size = $si['size'] ?? $si['type'] ?? $si['product_size'] ?? '';
                        $color = $si['color'] ?? $si['product_color'] ?? '';
                        $qty = $si['qty'] ?? $si['quantity'] ?? 1;
                        
                        $html .= '<span class="subitem-row">';
                        $parts = [];
                        if ($brand) $parts[] = e($brand);
                        if ($size) $parts[] = e($size);
                        if ($color) $parts[] = e($color);
                        $parts[] = '×' . $qty;
                        $html .= implode(' • ', $parts);
                        $html .= '</span>';
                    }
                    $html .= '</div>';
                }
                
                // Print details
                if ($printing) {
                    $html .= '<div class="print-detail">';
                    $html .= '<div class="fw-semibold small mb-1">🖨️ Print Details</div>';
                    if ($printing['printType'] ?? null) {
                        $html .= '<div><span class="text-muted">Type:</span> ' . e($printing['printType']) . '</div>';
                    }
                    if (!empty($printing['printSizes'] ?? [])) {
                        $sizes = is_array($printing['printSizes']) ? implode(', ', $printing['printSizes']) : $printing['printSizes'];
                        $html .= '<div><span class="text-muted">Sizes:</span> ' . e($sizes) . '</div>';
                    }
                    $html .= '<div><span class="text-muted">Qty:</span> ' . ($printing['printQty'] ?? 'N/A') . '</div>';
                    if ($printing['isSpecialPrice'] ?? false) {
                        $html .= '<div class="text-warning">⭐ Special Price: ' . e($printing['specialReason'] ?? '') . '</div>';
                    }
                    $html .= '</div>';
                }
                
                // Item notes
                if ($itemNotes) {
                    $html .= '<div class="mt-2 small"><span class="text-muted">📝 Notes:</span> ' . nl2br(e($itemNotes)) . '</div>';
                }
                
                // Reference images
                if (!empty($refImages)) {
                    $html .= '<div class="mt-2">';
                    $html .= '<div class="small text-muted mb-1">🖼️ Reference Images (' . count($refImages) . ')</div>';
                    $html .= '<div class="d-flex flex-wrap">';
                    foreach ($refImages as $rimg) {
                        $src = $rimg['dataUrl'] ?? $rimg['url'] ?? $rimg['src'] ?? '';
                        if ($src) {
                            $html .= '<img src="' . e($src) . '" class="ref-image" style="cursor:pointer;" alt="' . e($rimg['name'] ?? 'Image') . '">';
                        }
                    }
                    $html .= '</div></div>';
                }
                
                $html .= '</div>'; // item-card
            }
            
            $html .= '</div>'; // section
        }
        
        // --- Comments (production-relevant) ---
        $comments = \DB::table('prototype_sale_comments')
            ->leftJoin('users', 'prototype_sale_comments.user_id', '=', 'users.id')
            ->select('prototype_sale_comments.*', 'users.name as user_name', 'users.position as user_position')
            ->where('prototype_sale_comments.sale_id', $id)
            ->orderBy('prototype_sale_comments.created_at', 'desc')
            ->get();
        if ($comments->isNotEmpty()) {
            $html .= '<div class="sale-detail-section">';
            $html .= '<h6><i class="fas fa-comments me-2"></i>Comments (' . $comments->count() . ')</h6>';
            foreach ($comments as $c) {
                $userLabel = $c->user_name;
                $firstName = $c->user_name ? trim(explode(' ', $c->user_name)[0]) : '';
                if ($firstName) {
                    $userLabel = $firstName . ($c->user_position ? ' - ' . $c->user_position : '');
                }
                $html .= '<div class="item-card" style="padding:8px 12px;margin-bottom:6px;">';
                $html .= '<div class="d-flex justify-content-between">';
                $html .= '<strong class="small">' . e($userLabel ?? 'User #' . $c->user_id) . '</strong>';
                $html .= '<small class="text-muted">' . \Carbon\Carbon::parse($c->created_at)->format('M d, g:i A') . '</small>';
                $html .= '</div>';
                $html .= '<div class="small mt-1">' . nl2br(e($c->comment)) . '</div>';
                $html .= '</div>';
            }
            $html .= '</div>';
        }
        
        // Extract first service name for addon modals
        $firstServiceName = '';
        if (is_array($services) && count($services) > 0) {
            $first = $services[0];
            $firstServiceName = $first['name'] ?? $first['projectName'] ?? $first['project_name'] ?? '';
        }
        
        // Modal title: product type + agent (consistent with calendar card), fallback to customer name
        $productLabel = '';
        foreach ($services as $svc) {
            if (is_array($svc)) {
                $sf = $svc['sublimationForm'] ?? null;
                if (is_array($sf)) {
                    $garment = $sf['garment'] ?? null;
                    if (is_array($garment) && !empty($garment['name'])) {
                        $productLabel = trim($garment['name']);
                        break;
                    }
                    if (!empty($sf['description'])) {
                        $productLabel = trim(explode(' - ', $sf['description'])[0]);
                        break;
                    }
                }
            }
        }
        $agentShort = $sale->sales_agent_name ? trim(explode(' ', trim($sale->sales_agent_name))[0]) : '';
        $modalTitle = $productLabel ? $productLabel . ($agentShort ? ' - ' . $agentShort : '') : ('Sale: ' . $sale->customer_name);
        
        $deptCode = $this->departmentCodeForSale($sale);
        return response()->json([
            'html' => $html,
            'title' => $modalTitle . ' (#' . $sale->sales_number . ')',
            'can_addon' => !in_array($sale->kanban_status, ['delivered', 'completed']),
            'firstServiceName' => $firstServiceName,
            'department_code' => $deptCode,
            'customer_name' => $sale->customer_name,
            'sales_number' => $sale->sales_number
        ]);
    }

                public function show(string $id)
    {
        $sale = \App\Models\PrototypeSale::with('salesAgent')->find($id);
        if (!$sale) {
            abort(404);
        }
        // Class Production Manager: Class department only
        if (auth()->user() && auth()->user()->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Unauthorized access.');
        }
        // Attach department fields (view expects department_name/department_code)
        $department = \App\Models\SalesDepartment::find($sale->department_id);
        $sale->department_name = $department->name ?? null;
        $sale->department_code = $department->code ?? null;
        
        $services = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
        $kanbanItem = \DB::table('sales_kanban_items')->where('sale_id', $id)->first();
        
        // Check if this sale is part of a group (multi-department transaction)
        $relatedSales = collect();
        $overallGroupTotal = null;
        $overallGroupSubtotal = null;
        $overallGroupDeposit = null;
        $overallGroupBalance = null;
        
        if ($sale->group_id) {
            $relatedSales = \DB::table('prototype_sales')
                ->leftJoin('sales_departments', 'prototype_sales.department_id', '=', 'sales_departments.id')
                ->select('prototype_sales.*', 'sales_departments.name as department_name', 'sales_departments.code as department_code')
                ->where('prototype_sales.group_id', $sale->group_id)
                ->where('prototype_sales.id', '!=', $id)
                ->get();
            
            // Calculate overall group totals from sale's stored values
            $overallGroupSubtotal = $sale->overall_subtotal;
            $overallGroupTotal = $sale->overall_total_amount;
            $overallGroupDeposit = $sale->overall_deposit_paid;
            
            // Fallback: calculate from group if stored values are null
            if (is_null($overallGroupTotal)) {
                $allInGroup = \DB::table('prototype_sales')
                    ->where('group_id', $sale->group_id)
                    ->get();
                $overallGroupSubtotal = $allInGroup->sum('subtotal');
                $overallGroupTotal = $allInGroup->sum('total_amount');
                $overallGroupDeposit = $allInGroup->sum('deposit_paid');
            }
            
            $overallGroupBalance = $overallGroupTotal - $overallGroupDeposit;
        }
        
        // Compute progress percentage from kanban_status
        $kanbanProgressMap = [
            'new' => 0,
            'sample_approval' => 8,
            'design' => 15,
            'production' => 50,
            'quality_check' => 70,
            'ready_for_delivery' => 85,
            'delivered' => 95,
            'completed' => 100,
        ];
        $progressPercent = $kanbanProgressMap[$sale->kanban_status] ?? 0;
        
        // Fetch pending changes, audit logs, and comments for this sale
        // I-sort sa PHP (hindi SQL) — may malalaking mockup JSON rows; iwas MySQL error 1038.
        $pendingChanges = \DB::table('prototype_sale_changes')
            ->where('sale_id', $id)
            ->where('status', 'pending')
            ->get()
            ->sortByDesc('created_at')
            ->values();

        // (2026-12-11, Andrew) Kapag may approval rights ang user (manager / iPrint
        // Manager), ipakita rin ang mga KAKA-APPROVE LANG (48h) para hindi magmukhang
        // nawala bigla ang request. Read-only display; wala sa pending counts.
        $recentApprovedChanges = collect();
        if ($currentUser ?? false) {
            // $currentUser ay itinakda mamaya sa method — gumamit ng auth() dito.
        }
        if (auth()->check() && auth()->user()->canApproveChangesFor($sale)) {
            $recentApprovedChanges = \DB::table('prototype_sale_changes')
                ->where('sale_id', $id)
                ->where('status', 'approved')
                ->where('approved_at', '>=', now()->subHours(48))
                ->get()
                ->sortByDesc('approved_at')
                ->values();
        }
        $currentUser = auth()->user();
        $isManager = $currentUser && $currentUser->isManager();
        // (2026-12-05, Andrew) Approve/Reject buttons din para sa iPrint Manager
        // (Leslie #64) — iPrint na benta lang ang nakikita niya.
        $canApproveChanges = $currentUser && $currentUser->canApproveChangesFor($sale);
        // GA role: simplified read-only view (no phone, payments, order items, audit history)
        // Trimmer/QA (Andrew 2026-10-21): parehong restricted view — walang Add Product,
        // Reprocess Order, Payment, Balance, Payment History. Visibility lang sa production.
        $isGa = $currentUser && ($currentUser->isGa() || $currentUser->isTrimmerQa());
        // Sales agents can view the production slip but cannot modify it (checklist, GA/QA boxes, comments)
        // Andrew 2026-11-13: CPO/CMO din — full kanban, pero read-only ang Production/Freebie slip checkboxes at comments.
        $canEditProdSlip = $currentUser && !$currentUser->isSalesAgent() && !$currentUser->isKanbanReadOnlySlip();
        // (2026-11-26, Andrew) Si AJ Lastima (CMO) ay pwedeng mag-tick ng GA lang —
        // QA1/QA2 at comments ay read-only pa rin.
        $canTickGaSlip = $currentUser && $currentUser->canTickGaSlip();
        // COO can give production feedback too (but is NOT a manager otherwise)
        // Andrew 2026-11-13: Dept managers (iPrint / Consol) din — manager na rin ang account,
        // hindi lang sales agent. Naka-scope sa sariling department (check sa baba).
        $canGiveFeedback = $currentUser && ($isManager || $currentUser->isCoo() || $currentUser->isQa() || $currentUser->isDeptManager());
        // Dept-scoped managers: feedback lang sa sale ng sariling department.
        if ($canGiveFeedback && $currentUser->isDeptManager() && !$currentUser->isAdmin() && !$currentUser->isCoo() && !$currentUser->isQa() && !$isManager) {
            $__fbDept = $currentUser->scopedDepartmentId();
            if ($__fbDept && (int) $sale->department_id !== (int) $__fbDept) {
                $canGiveFeedback = false;
            }
        }
        
        // Tagging Timeline (time tagged + gaano katagal per stage) — Manager / CEO / COO only.
        // Read-only, additive; hindi ito tumatakbo para sa ibang roles para wala naming extra query.
        $canSeeTagging = $currentUser && ($currentUser->isManager() || $currentUser->isCoo());
        $stageTimeline = $canSeeTagging
            ? \App\Services\SaleStageTaggingService::forSale((int) $id)
            : [];

        // Production check counts (ilan na ang na-check na GA / QA1 / QA2 checkbox sa slip).
        // Read-only, additive — isang query lang para sa sale na ito.
        $prodCheckCounts = \App\Services\ProductionCheckCountService::forSale((int) $id);

        // Determine if editing is allowed (not delivered/completed)
        $canEdit = !in_array($sale->kanban_status, ['delivered', 'completed', 'cancelled']);

        // Reprocess lock: once the order is tagged FOR FORMAT or any later
        // production stage, regular users lose reprocess access. Only
        // CEO (admin), Class Manager (prod_manager) and COO can override.
        // (Andrew 2026-11-13: idinagdag ang FOR FORMAT sa lock.)
        $startedStages = ['FOR FORMAT', 'PRINTING', 'PRESSING', 'CUTTING', 'SEWING', 'QA', 'DISPATCH', 'UNPAID', 'DONE'];
        $productionStarted = in_array($sale->production_stage ?? '', $startedStages, true);
        // (2026-12-05, Andrew) Idinagdag ang iPrint Manager (Leslie #64) — iPrint na
        // benta lang (naka-scope sa sariling department ang bawat page).
        $canOverrideReprocess = $currentUser && ($currentUser->isAdmin() || $currentUser->isProdManager() || $currentUser->isCoo() || $currentUser->isIprintManager());

        // SUBCON (Andrew 2026-10-08): Prod Manager / CEO / COO only. Kapag naka-tag,
        // LOCKED ang production status hangga't hindi i-undo ang Subcon.
        $canSubcon = $currentUser && ($currentUser->isAdmin() || $currentUser->isProdManager() || $currentUser->isCoo());
        $subconLocked = ($sale->production_stage ?? '') === 'SUBCON';
        $subconLog = null; $subconByName = null;
        if ($subconLocked) {
            $subconLog = \App\Models\ProductionStageLog::where('prototype_sale_id', $id)->where('to_stage', 'SUBCON')->orderByDesc('id')->first();
            if ($subconLog && $subconLog->changed_by) {
                $subconByName = optional(\App\Models\User::find($subconLog->changed_by))->name;
            }
        }

        // REPLACEMENT (Andrew 2026-10-26): normal sale muna si USER, tapos
        // ili-link niya sa sale page (sa ilalim ng Subcon) ang SALES NUMBER +
        // DAMAGE REPORT NO. Si CEO/admin lang ang nag-a-approve. Pag approved,
        // naka-flag ang sale as replacement at ZERO ang lahat ng amounts.
        $canRequestReplacement = $currentUser && !$isGa;
        $replacementStatus = $sale->replacement_status ?? 'none';
        $replacementSaleLink = $sale->replacement_sale_id
            ? \DB::table('prototype_sales')->where('id', $sale->replacement_sale_id)->first(['id', 'sales_number'])
            : null;
        $replacementDamageLink = $sale->replacement_damage_report_id
            ? \DB::table('damage_reports')->where('id', $sale->replacement_damage_report_id)->first(['id', 'report_no'])
            : null;
        $replacementApprovedBy = $sale->replacement_approved_by
            ? optional(\App\Models\User::find($sale->replacement_approved_by))->name
            : null;
        
        // Fetch refund data for this sale
        $refunds = \DB::table('prototype_refunds')
            ->where('prototype_sale_id', $id)
            ->orderBy('created_at', 'desc')
            ->get();
        $activeRefund = $refunds->whereIn('refund_status', ['pending', 'accepted'])->first();
        
        // Completed refunds for display (to show total refunded + proof)
        $completedRefunds = $refunds->where('refund_status', 'completed');
        $totalRefunded = $completedRefunds->sum('refund_amount');
        
        // Fetch refund audit logs for this sale
        $refundLogs = \DB::table('prototype_sale_audit_logs')
            ->where('sale_id', $id)
            ->where('action', 'like', 'refund_%')
            ->join('users', 'prototype_sale_audit_logs.user_id', '=', 'users.id')
            ->select('prototype_sale_audit_logs.*', 'users.name as user_name', 'users.position as user_position')
            ->orderBy('created_at', 'desc')
            ->get();
        
        // Fetch individual payments for this sale
        $payments = \App\Models\PrototypePayment::where('prototype_sale_id', $id)
            ->orderBy('created_at', 'desc')
            ->get();
        $sale->setRelation('payments', $payments);

        // Single source of truth: computed from model accessors (payments minus completed refunds)
        $totalPaid = $sale->total_paid;
        $totalRefunded = $sale->total_refunded;
        $netPaid = $sale->net_paid;
        $balanceDue = $sale->balance_due_computed;

        // Overpayment only exists when CONFIRMED (verified) money exceeds the total.
        // Override the stored column: pending/reject_pending payments are not confirmed
        // money yet, so no refund offer should appear until the payment is verified.
        $overpayment = max($netPaid - (float) ($sale->total_amount ?? 0), 0);
        $sale->overpayment = $overpayment;

        // Production feedback for this sale (visible to manager + assigned agent)
        $productionFeedbacks = \App\Models\ProductionFeedback::with(['fromUser', 'toUser'])
            ->where('sale_id', $id)
            ->orderBy('created_at', 'desc')
            ->get();

        // Recipients available for manager/COO to direct feedback to (dropdown in the Give Feedback modal)
        // Artists + Admin (C.E.O.) + COO + CPO can be tagged; the sale's own agent always receives feedback.
        $artists = \App\Models\User::whereIn('role', ['artist', 'admin', 'coo', 'cpo', 'cmo'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Damage reports linked to this sale
        $damageReports = \App\Models\DamageReport::with(['shop', 'reporter', 'accountableUsers.user'])
            ->where('sale_id', $id)
            ->orderByDesc('created_at')
            ->get();

        // Linked paid layout jobs — Andrew 2026-09-29: kasama na ang layout fee sa balance.
        //  - Hindi pa bayad (pending) → idinadagdag sa total.
        //  - Bayad na (verified) → hiwalay na payment (binabawas sa balance), nasa history pa rin.
        // Hindi ginagalaw ang stored total_amount/balance_due — display + Pay Balance lang.
        $linkedLayoutJobs = \App\Models\LayoutJob::with(['paymentAccount', 'gaUser'])
            ->where('sale_id', $id)
            ->where('type', 'paid')
            ->orderBy('created_at', 'desc')
            ->get();
        $layoutTotal = (float) $linkedLayoutJobs->where('payment_status', '!=', 'rejected')->sum('amount');
        $layoutPaidTotal = (float) $linkedLayoutJobs->where('payment_status', 'verified')->sum('amount');
        $layoutFeeTotal = $layoutPaidTotal; // backward-compat alias (Linked Layout Fee summary)
        $grandTotalWithLayout = (float) ($sale->total_amount ?? 0) + $layoutTotal;
        $collectedWithLayout = (float) $netPaid + $layoutPaidTotal;
        $reviewSettled = (float) ($sale->review_settled_amount ?? 0);
        $balanceDueWithLayout = max($grandTotalWithLayout - $collectedWithLayout - $reviewSettled, 0);

        // REPLACEMENT APPROVED (Andrew 2026-10-26): i-zero rin ang Payment card
        // (Total Amount / Total Paid / Balance Due) at i-disable ang Pay Balance.
        $isApprovedReplacement = ($sale->replacement_status ?? 'none') === 'approved';
        if ($isApprovedReplacement) {
            $totalPaid = 0;
            $totalRefunded = 0;
            $netPaid = 0;
            $balanceDue = 0;
            $overpayment = 0;
            $layoutTotal = 0;
            $layoutPaidTotal = 0;
            $layoutFeeTotal = 0;
            $grandTotalWithLayout = 0;
            $collectedWithLayout = 0;
            $balanceDueWithLayout = 0;
            $reviewSettled = 0;
            // I-zero rin ang model attributes para sa ibang parte ng page.
            $sale->total_amount = 0;
            $sale->deposit_paid = 0;
            $sale->balance_due = 0;
            $sale->subtotal = 0;
            $sale->tax = 0;
            $sale->overpayment = 0;
            $sale->overall_total_amount = 0;
        }

        // Payment review requests (balance close-out) for this sale — history sa baba:
        // requested → accepted/rejected (Accountant) → reviewed (CEO/COO), sino + anong oras.
        $paymentReviews = \DB::table('payment_review_requests')
            ->join('users as requester', 'payment_review_requests.requested_by', '=', 'requester.id')
            ->leftJoin('users as accountant', 'payment_review_requests.accountant_id', '=', 'accountant.id')
            ->leftJoin('users as reviewer', 'payment_review_requests.reviewed_by', '=', 'reviewer.id')
            ->select(
                'payment_review_requests.*',
                'requester.name as requested_by_name',
                'accountant.name as accountant_name',
                'reviewer.name as reviewed_by_name'
            )
            ->where('payment_review_requests.prototype_sale_id', $id)
            ->orderByDesc('payment_review_requests.created_at')
            ->get();

        // May open/active request ba (requested or accepted)? If yes, hide ang "For Review Payment" button
        // (may nakabinbing close-out na — hintayin munang ma-process). Accepted pa lang = nasa CEO/COO queue.
        $activeReviewRequest = $paymentReviews->first(fn($r) => in_array($r->status, ['requested', 'accepted']));

        // 🚩 May pending verification pa ba? (hindi pa verified/confirmed na payment)
        // Habang may ganito, hindi muna dapat ma-click ang "For Review Payment".
        $hasPendingVerification = $payments->contains(function ($p) {
            return in_array($p->payment_status, [null, '', 'pending'], true);
        });
        // Initial deposit na wala pang prototype_payments row (sale-level pa lang) → pending pa rin.
        if (!$hasPendingVerification && $payments->isEmpty() && (float) ($sale->deposit_paid ?? 0) > 0
            && in_array($sale->payment_status, [null, '', 'pending'], true)) {
            $hasPendingVerification = true;
        }

        // Tag buttons (Andrew 2026-10-25): File Screenshot → FOR SAMPLE, Approved Sample Color → FOR FORMAT.
        // Server-side ang rules; dito lang i-compute para ma-disable/ma-hide ang button + tooltip reason.
        $tagForSample = $this->productionTagState($sale, $currentUser, 'FOR SAMPLE');
        $tagForFormat = $this->productionTagState($sale, $currentUser, 'FOR FORMAT');
        $canUseProdTags = $this->canUseProdTagButtons($currentUser);

        return view('sales.prototype.show', compact(
            'sale', 'services', 'kanbanItem', 'relatedSales',
            'overallGroupSubtotal', 'overallGroupTotal', 'overallGroupDeposit', 'overallGroupBalance',
            'progressPercent', 'isManager', 'isGa', 'canGiveFeedback', 'canEdit', 'canEditProdSlip', 'canTickGaSlip',
            'canApproveChanges',
            'currentUser',
            'productionStarted', 'canOverrideReprocess',
            'canSubcon', 'subconLocked', 'subconLog', 'subconByName',
            'pendingChanges', 'recentApprovedChanges',
            'canRequestReplacement', 'replacementStatus', 'replacementSaleLink',
            'replacementDamageLink', 'replacementApprovedBy',
            'refunds', 'activeRefund', 'refundLogs', 'completedRefunds', 'totalRefunded',
            'payments', 'totalPaid', 'netPaid', 'balanceDue',
            'productionFeedbacks', 'artists', 'damageReports',
            'linkedLayoutJobs', 'layoutFeeTotal', 'layoutTotal', 'layoutPaidTotal',
            'grandTotalWithLayout', 'balanceDueWithLayout', 'collectedWithLayout',
            'paymentReviews', 'activeReviewRequest',
            'hasPendingVerification', 'isApprovedReplacement',
            'canSeeTagging', 'stageTimeline',
            'prodCheckCounts',
            'tagForSample', 'tagForFormat', 'canUseProdTags'
        ));
    }

    /**
     * Show the edit items page for adding/removing/changing items.
     */
    public function editItems(string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            abort(404);
        }
        
        // Only allow editing if not delivered/completed/cancelled
        if (in_array($sale->kanban_status, ['delivered', 'completed', 'cancelled'])) {
            return redirect()->route('sales.prototype.show', $id)
                ->with('error', 'Cannot edit completed or cancelled orders.');
        }
        
        // Check if there's already a pending change
        $hasPending = \DB::table('prototype_sale_changes')
            ->where('sale_id', $id)
            ->where('status', 'pending')
            ->exists();
        if ($hasPending) {
            return redirect()->route('sales.prototype.show', $id)
                ->with('error', 'There is already a pending change request awaiting approval.');
        }
        
        // Decode services
        $raw = $sale->services;
        $services = json_decode($raw, true);
        if (is_string($services)) {
            $services = json_decode($services, true);
        }
        if (!is_array($services)) {
            $services = [];
        }
        
        $products = \DB::table('products')->orderBy('name')->get();
        
        return view('sales.prototype.edit-items', compact('sale', 'services', 'products'));
    }

    /**
     * Submit a change request (pending manager approval).
     */
    public function submitChange(Request $request, string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }
        
        if (in_array($sale->kanban_status, ['delivered', 'completed', 'cancelled'])) {
            return response()->json(['success' => false, 'message' => 'Cannot modify a completed or cancelled order.']);
        }
        
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.']);
        }
        
        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.name' => 'required|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unitPrice' => 'required|numeric|min:0',
        ]);
        
        // Decode current services as baseline
        $servicesBefore = json_decode($sale->services, true);
        if (is_string($servicesBefore)) {
            $servicesBefore = json_decode($servicesBefore, true);
        }
        if (!is_array($servicesBefore)) {
            $servicesBefore = [];
        }
        
        // Build the new services array from request
        $servicesAfter = [];
        foreach ($request->items as $item) {
            $servicesAfter[] = [
                'id' => $item['id'] ?? (round(microtime(true) * 1000)),
                'name' => $item['name'],
                'quantity' => (int) $item['quantity'],
                'unitPrice' => (float) $item['unitPrice'],
                'totalPrice' => (int) $item['quantity'] * (float) $item['unitPrice'],
                'department' => $item['department'] ?? $sale->department_name,
                'notes' => $item['notes'] ?? '',
                'productType' => $item['productType'] ?? 'cutting',
            ];
        }
        
        // Calculate totals
        $totalBefore = $sale->total_amount;
        $totalAfter = array_sum(array_column($servicesAfter, 'totalPrice'));
        
        // Generate summary of changes
        $summary = $this->generateChangeSummary($servicesBefore, $servicesAfter);
        
        // Save the pending change
        [$__sbJson, $__saJson] = $this->encodeChangeServices($servicesBefore, $servicesAfter, (int) $id);
        $changeId = \DB::table('prototype_sale_changes')->insertGetId([
            'sale_id' => $id,
            'services_before' => $__sbJson,
            'services_after' => $__saJson,
            'total_before' => $totalBefore,
            'total_after' => $totalAfter,
            'deposit_before' => $sale->deposit_paid,
            'deposit_after' => $sale->deposit_paid, // deposit doesn't change until refund/additional payment
            'change_summary' => $summary,
            'status' => 'pending',
            'submitted_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        
        // Log the audit trail
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $id,
            'user_id' => $user->id,
            'action' => 'change_submitted',
            'description' => $summary,
            'details' => json_encode([
                'change_id' => $changeId,
                'total_before' => $totalBefore,
                'total_after' => $totalAfter,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'Change request submitted for approval.',
            'change_id' => $changeId,
        ]);
    }

    /**
     * Approve a pending change request.
     */
    /**
     * (2026-12-11, Andrew) Kapag iPrint Manager (Leslie #64) ang nag-request ng
     * Add Product / Reprocess sa sale ng sariling department (iPrint), awtomatikong
     * aprubado na agad — siya na rin ang approver ng dept na iyon, kaya walang
     * saysay kung siya pa ang maghihintay ng pending.
     *
     * Read-only na desisyon; ang mismong writes ay ginagawa ng approveChange()
     * na parehong daan ng manual approval, kaya walang naidagdag na bagong logic
     * sa services/totals/mockup/checklist.
     */
    private function autoApproveForDeptManager($changeId, $sale): void
    {
        $user = auth()->user();
        if (!$user || !$changeId || !$sale) {
            return;
        }
        if (!$user->isIprintManager()) {
            return;
        }
        try {
            $change = \DB::table('prototype_sale_changes')->find($changeId);
            if (!$change || $change->status !== 'pending') {
                return;
            }
            // Sariling dept lang, at kaparehong gate ng approval.
            if (!$user->canApproveChangesFor($sale)) {
                return;
            }
            $req = new \Illuminate\Http\Request();
            $req->setUserResolver(fn () => $user);
            $this->approveChange($req, (string) $changeId);
        } catch (\Throwable $e) {
            // Huwag isawalang-bahala ang request: mananatiling pending para
            // ma-approve manually kung may problema.
            \Log::warning('autoApproveForDeptManager failed: ' . $e->getMessage());
        }
    }

    public function approveChange(Request $request, string $changeId)
    {
        $change = \DB::table('prototype_sale_changes')->find($changeId);
        if (!$change) {
            return response()->json(['success' => false, 'message' => 'Change request not found.'], 404);
        }
        
        $user = auth()->user();
        // (2026-12-05, Andrew) iPrint Manager (Leslie #64) can approve Reprocess
        // and Add Product requests — scoped to iPrint sales only.
        $__approveSale = \DB::table('prototype_sales')->find($change->sale_id);
        if (!$user || !$user->canApproveChangesFor($__approveSale)) {
            return response()->json(['success' => false, 'message' => 'Only managers can approve changes.']);
        }
        
        if ($change->status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'This change request has already been ' . $change->status . '.']);
        }
        
        $servicesAfter = json_decode($change->services_after, true);
        if (!is_array($servicesAfter)) {
            $servicesAfter = [];
        }

        $changeType = $change->type ?? 'addition';
        $isReprocess = $changeType === 'reprocess';

        // ADDITIONS MERGE — they must NOT replace the whole services list.
        // Approving an addition layers its new line(s) on top of the sale's
        // CURRENT services. Otherwise a later approval of an older pending
        // request overwrites additions that were already approved in between
        // (sale #45 bug: stale x2 approval wiped the earlier-approved x4).
        if ($changeType === 'addition') {
            $saleRow = \DB::table('prototype_sales')->find($change->sale_id);
            $currentServices = $saleRow ? json_decode($saleRow->services ?? '[]', true) : [];
            if (!is_array($currentServices)) {
                $currentServices = [];
            }
            $servicesBefore = json_decode($change->services_before ?? '[]', true);
            if (!is_array($servicesBefore)) {
                $servicesBefore = [];
            }
            $beforeIds = array_column($servicesBefore, 'id');
            $currentIds = array_column($currentServices, 'id');

            foreach ($servicesAfter as $item) {
                $itemId = $item['id'] ?? null;
                $isNewLine = !in_array($itemId, $beforeIds);
                if (!$isNewLine) {
                    // Edited an existing line: apply the change onto the matching
                    // line already present in the sale (same id), if it exists.
                    if ($itemId !== null) {
                        foreach ($currentServices as $k => $cur) {
                            if (($cur['id'] ?? null) === $itemId) {
                                $currentServices[$k] = $item;
                            }
                        }
                    }
                    continue;
                }
                // Brand-new line: renumber if the id is already taken in the sale
                // (concurrent pending requests can compute the same next-id).
                if (in_array($itemId, $currentIds)) {
                    $existingIds = array_column($currentServices, 'id');
                    $nextId = $existingIds ? (max($existingIds) + 1) : (($itemId ?? 0) + 1);
                    while (in_array($nextId, $existingIds)) {
                        $nextId++;
                    }
                    $item['id'] = $nextId;
                }
                $currentServices[] = $item;
                $currentIds = array_column($currentServices, 'id');
            }
            $servicesAfter = $currentServices;
        }

        // Calculate new totals.
        // BUG FIX (Andrew 2026-11-12): dating `array_column($servicesAfter,'totalPrice')` lang —
        // hindi kasama ang printing (printing.printSubtotal), kaya bumababa ang total
        // pag ina-approve (5150 -> 2220). Pareho na ngayon sa addProduct/reprocess.
        $__svcTotalApprove = function ($svc) {
            if (!is_array($svc)) { return 0; }
            $base = floatval($svc['totalPrice'] ?? $svc['unitPrice'] ?? 0);
            $print = (($svc['productType'] ?? '') === 'print_only')
                ? 0
                : floatval($svc['printing']['printSubtotal'] ?? 0);
            return $base + $print;
        };
        $subtotal = $servicesAfter ? array_sum(array_map($__svcTotalApprove, $servicesAfter)) : 0;
        $totalAmount = $subtotal; // no 12% tax per Andrew's rule
        
        // Compute NET paid: VERIFIED payments only minus completed refunds.
        // (Pending/reject_pending/rejected payments are NOT confirmed money —
        //  they must not create phantom overpayments or refund offers.)
        $payments = \App\Models\PrototypePayment::where('prototype_sale_id', $change->sale_id)
            ->get(['payment_status', 'amount']);
        if ($payments->isNotEmpty()) {
            $totalPaid = (float) $payments->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])->sum('amount');
        } else {
            // Legacy fallback: no payment records at all — use deposit_after as-is.
            $totalPaid = (float) ($change->deposit_after ?? 0);
        }
        $totalRefunded = \App\Models\PrototypeRefund::where('prototype_sale_id', $change->sale_id)
            ->where('refund_status', 'completed')
            ->sum('refund_amount');
        $netPaid = max($totalPaid - $totalRefunded, 0);
        
        // Detect overpayment for reprocess
        $rawBalance = $totalAmount - $netPaid;
        $hasOverpayment = $rawBalance < 0;
        $balanceDue = max($rawBalance, 0); // Don't show negative balance
        $overpaymentAmount = $hasOverpayment ? abs($rawBalance) : 0;
        
        // Update the sale's services and recalculate prices
        $updateData = [
            'services' => json_encode($servicesAfter),
            'subtotal' => $subtotal,
            'total_amount' => $totalAmount,
            'balance_due' => $balanceDue,
            'overpayment' => $overpaymentAmount, // always set: 0 when no overpayment
            'updated_at' => now(),
        ];
        if ($hasOverpayment) {
            $updateData['balance_due'] = 0; // zero out balance, overpayment tracked separately
        }

        // Reprocess: write back the new Date Needed from the item JSON to the
        // sale-level date fields. Otherwise the manager order list / My Sales due
        // badges keep computing from the OLD estimated_completion_date.
        if ($isReprocess && !empty($servicesAfter[0]['sublimationForm']['dateNeeded'])) {
            try {
                $newDate = \Carbon\Carbon::parse($servicesAfter[0]['sublimationForm']['dateNeeded'])->format('Y-m-d');
                $updateData['estimated_completion_date'] = $newDate;
            } catch (\Exception $e) {
                // leave dates untouched if unparseable
            }
        }

        \DB::table('prototype_sales')
            ->where('id', $change->sale_id)
            ->update($updateData);
        
        // Update mockup_images when reprocess is approved
        if ($isReprocess && !empty($servicesAfter)) {
            $firstItem = $servicesAfter[0];
            if (isset($firstItem['sublimationForm']['mockup']) && !empty($firstItem['sublimationForm']['mockup'])) {
                $mockupImages = [[
                    'name' => ($firstItem['sublimationForm']['projectName'] ?? 'mockup') . '-mockup.png',
                    'url' => $firstItem['sublimationForm']['mockup'],
                    'type' => 'sublimation',
                    'is_main' => true,
                ]];
                \DB::table('prototype_sales')
                    ->where('id', $change->sale_id)
                    ->update(['mockup_images' => json_encode($mockupImages)]);
            }
        }

        // Keep base64 mockups out of the DB (services + mockup_images).
        $this->externalizeSaleMockups($change->sale_id);

        // Reprocess replaces the product entirely — drop any stale production
        // checklist so it regenerates with the correct sizes/quantities
        if ($isReprocess) {
            \DB::table('production_checklists')->where('sale_id', $change->sale_id)->delete();
        }

        // Mark change as approved
        \DB::table('prototype_sale_changes')
            ->where('id', $changeId)
            ->update([
                'status' => 'approved',
                'approved_by' => $user->id,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
        
        // Build audit description
        $desc = 'Change request approved. New total: ₱' . number_format($totalAmount, 2);
        if ($isReprocess) {
            $desc = 'Reprocess approved. New total: ₱' . number_format($totalAmount, 2);
            if ($hasOverpayment) {
                $desc .= ' — Overpayment of ₱' . number_format($overpaymentAmount, 2) . ' detected. Manager may request refund.';
            }
        }
        
        // Audit log
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $change->sale_id,
            'user_id' => $user->id,
            'action' => $isReprocess ? 'reprocess_approved' : 'change_approved',
            'description' => $desc,
            'details' => json_encode([
                'change_id' => $changeId,
                'type' => $change->type ?? 'addition',
                'total_before' => $change->total_before,
                'total_after' => $totalAmount,
                'overpayment' => $hasOverpayment ? $overpaymentAmount : 0,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        
        // Notify the requester (agent) that their change/reprocess request was approved
        if (!empty($change->submitted_by) && (int) $change->submitted_by !== (int) $user->id) {
            \App\Models\SaleNotification::create([
                'sale_id' => $change->sale_id,
                'from_user_id' => $user->id,
                'to_user_id' => $change->submitted_by,
                'type' => 'approval',
                'title' => $isReprocess ? 'Reprocess Approved ✅' : 'Change Approved ✅',
                'message' => 'Na-approve na ng manager ang iyong request. ' . $desc,
            ]);
        }

        return response()->json(['success' => true, 'message' => $desc]);
    }

    /**
     * Reject a pending change request.
     */
    public function rejectChange(Request $request, string $changeId)
    {
        $change = \DB::table('prototype_sale_changes')->find($changeId);
        if (!$change) {
            return response()->json(['success' => false, 'message' => 'Change request not found.'], 404);
        }
        
        $user = auth()->user();
        // (2026-12-05, Andrew) Katulad ng approve: iPrint Manager, iPrint sales lang.
        $__rejectSale = \DB::table('prototype_sales')->find($change->sale_id);
        if (!$user || !$user->canApproveChangesFor($__rejectSale)) {
            return response()->json(['success' => false, 'message' => 'Only managers can reject changes.']);
        }
        
        if ($change->status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'This change request has already been ' . $change->status . '.']);
        }
        
        $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ]);
        
        \DB::table('prototype_sale_changes')
            ->where('id', $changeId)
            ->update([
                'status' => 'rejected',
                'approved_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $request->reason,
                'updated_at' => now(),
            ]);
        
        // Audit log
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $change->sale_id,
            'user_id' => $user->id,
            'action' => 'change_rejected',
            'description' => 'Change rejected. Reason: ' . $request->reason,
            'details' => json_encode([
                'change_id' => $changeId,
                'reason' => $request->reason,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        
        return response()->json(['success' => true, 'message' => 'Change request rejected.']);
    }

    /**
     * Add a manager comment to a sale.
     */
    public function addComment(Request $request, string $id)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Please log in to add comments.']);
        }

        // Andrew 2026-11-13: CPO/CMO — read-only. Walang commenting.
        if ($user->isKanbanReadOnlySlip()) {
            return response()->json(['success' => false, 'message' => 'Read-only access. Hindi pwedeng mag-comment.'], 403);
        }
        
        $request->validate([
            'comment' => 'required|string|max:1000',
        ]);
        
        $commentId = \DB::table('prototype_sale_comments')->insertGetId([
            'sale_id' => $id,
            'user_id' => $user->id,
            'comment' => $request->comment,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        
        // Audit log
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $id,
            'user_id' => $user->id,
            'action' => 'comment_added',
            'description' => ($user->name ?? 'User') . ' added a comment: ' . substr($request->comment, 0, 100) . (strlen($request->comment) > 100 ? '...' : ''),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        
        if ($request->ajax()) {
            return response()->json(['success' => true, 'comment_id' => $commentId]);
        }
        
        return redirect()->back()->with('success', 'Comment added.');
    }

    /**
     * Manager gives production feedback to the sale's sales agent.
     * Creates a notification so the agent sees it in My Sales.
     */
    public function storeProductionFeedback(Request $request, string $id)
    {
        $user = auth()->user();
        // Andrew 2026-11-13: kasama na ang dept managers (iPrint / Consol) — sariling dept lang.
        if (!$user || !($user->isManager() || $user->isCoo() || $user->isQa() || $user->isDeptManager())) {
            return response()->json(['success' => false, 'message' => 'Only managers, the COO, and QA can give production feedback.']);
        }

        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            abort(404);
        }

        // Prod manager is Class-only
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }

        // Dept manager (iPrint / Consol): sariling department lang.
        if ($user && $user->isDeptManager() && !$user->isAdmin() && !$user->isCoo() && !$user->isQa() && !$user->isManager()) {
            $__fbDept = $user->scopedDepartmentId();
            if ($__fbDept && (int) $sale->department_id !== (int) $__fbDept) {
                abort(403, 'Sariling department lang ang pwedeng bigyan ng feedback.');
            }
        }

        if (!$sale->sales_agent_id) {
            return response()->json(['success' => false, 'message' => 'This sale has no assigned sales agent.']);
        }

        $request->validate([
            'category' => 'required|in:' . implode(',', array_keys(\App\Models\ProductionFeedback::CATEGORIES)),
            'message' => 'required|string|max:2000',
            'to_user_id' => 'nullable|integer|exists:users,id',
        ]);

        // Sales agent ALWAYS receives the feedback.
        $agentId = (int) $sale->sales_agent_id;

        // Optional artist to also involve (CC) — a copy goes to them too.
        $artistId = null;
        $artist = null;
        if ($request->filled('to_user_id') && (int) $request->input('to_user_id') !== $agentId) {
            $artist = \App\Models\User::find($request->input('to_user_id'));
            if (!$artist || !in_array($artist->role, ['artist', 'admin', 'coo'])) {
                return response()->json(['success' => false, 'message' => 'Selected recipient is invalid.']);
            }
            $artistId = $artist->id;
        }

        // 1) ONE feedback record for this action — primary recipient is the agent.
        //    The tagged artist (if any) is stored as involved_user_id, so BOTH see
        //    the same single feedback entry (no more duplicate records).
        $feedback = \App\Models\ProductionFeedback::create([
            'sale_id' => $id,
            'from_user_id' => $user->id,
            'to_user_id' => $agentId,
            'involved_user_id' => $artistId,
            'category' => $request->category,
            'message' => $request->message,
            'status' => 'open',
        ]);

        // Notification for the sales agent (always)
        \App\Models\SaleNotification::create([
            'sale_id' => $id,
            'from_user_id' => $user->id,
            'to_user_id' => $agentId,
            'type' => 'production_feedback',
            'title' => 'Production Feedback',
            'message' => 'You received production feedback: ' . (\App\Models\ProductionFeedback::CATEGORIES[$request->category] ?? $request->category) . ' — ' . substr($request->message, 0, 120) . (strlen($request->message) > 120 ? '...' : ''),
        ]);

        // Notification for the involved artist too (if selected)
        if ($artistId) {
            \App\Models\SaleNotification::create([
                'sale_id' => $id,
                'from_user_id' => $user->id,
                'to_user_id' => $artistId,
                'type' => 'production_feedback',
                'title' => 'Production Feedback',
                'message' => 'You received production feedback: ' . (\App\Models\ProductionFeedback::CATEGORIES[$request->category] ?? $request->category) . ' — ' . substr($request->message, 0, 120) . (strlen($request->message) > 120 ? '...' : ''),
            ]);
        }

        // Audit log — mentions both recipients when an artist is involved
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $id,
            'user_id' => $user->id,
            'action' => 'production_feedback_added',
            'description' => 'Manager gave production feedback to ' . ($sale->sales_agent_name ?? 'agent') . ($artist ? ' and artist ' . $artist->name : '') . ': ' . substr($request->message, 0, 100),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => true, 'feedback_id' => $feedback->id]);
        }
        return redirect()->back()->with('success', 'Production feedback sent.');
    }

    /**
     * Sales agent updates the status of production feedback (acknowledge / resolve).
     */
    public function updateProductionFeedback(Request $request, string $feedbackId)
    {
        $user = auth()->user();
        $feedback = \App\Models\ProductionFeedback::findOrFail($feedbackId);

        $isManager = $user && ($user->isManager() || $user->isCoo());
        $isTargetAgent = $user && ($feedback->to_user_id === $user->id || $feedback->involved_user_id === $user->id);
        if (!$isManager && !$isTargetAgent) {
            return response()->json(['success' => false, 'message' => 'You cannot update this feedback.']);
        }

        $request->validate([
            'status' => 'required|in:open,acknowledged,resolved',
            'acknowledgement' => 'nullable|string|max:2000',
        ]);

        $status = $request->status;

        // Only managers / COO can RESOLVE; recipients can only acknowledge.
        if ($status === 'resolved' && !$isManager) {
            return response()->json(['success' => false, 'message' => 'Only managers and the COO can resolve production feedback.']);
        }

        // Only the recipient (or involved user) can acknowledge.
        if ($status === 'acknowledged' && !$isTargetAgent) {
            return response()->json(['success' => false, 'message' => 'Only the recipient can acknowledge this feedback.']);
        }

        // Must be acknowledged BEFORE it can be resolved.
        if ($status === 'resolved' && $feedback->status !== 'acknowledged') {
            return response()->json(['success' => false, 'message' => 'The recipient must acknowledge the feedback before it can be resolved.']);
        }

        // Acknowledgement note required when the recipient acknowledges.
        if ($status === 'acknowledged') {
            $ack = trim((string) $request->input('acknowledgement', ''));
            if ($ack === '') {
                return response()->json(['success' => false, 'message' => 'Please leave an acknowledgement note.']);
            }
            $feedback->acknowledgement = $ack;
        }

        $feedback->status = $status;
        $feedback->acknowledged_at = $status === 'acknowledged' || $status === 'resolved' ? now() : null;
        $feedback->resolved_at = $status === 'resolved' ? now() : null;
        $feedback->save();

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => true]);
        }
        return redirect()->back()->with('success', 'Feedback updated.');
    }

    /**
     * Manager's view: all production feedback given across all sales agents.
     */
    public function productionFeedbackList(Request $request)
    {
        $user = auth()->user();
        $isManager = $user && (in_array($user->role, ['admin', 'manager']) || $user->isClassScoped());
        $isArtist = $user && !$isManager && $user->isArtist();
        $isAgent = $user && !$isManager && ($user->isSalesAgent() || $user->isSalesRepresentative() || $user->isArtist() || $user->isCoo() || $user->isCpo() || $user->isCmo() || ($user->isGa() && !$user->isExternalGa()));
        if (!$isManager && !$isAgent) {
            abort(403);
        }

        // Class Production Manager: Class department feedback only
        $isProdManager = $user && $user->isClassScoped();

        // COO: manager order list entry (no scope param) → sees ALL feedback like a manager.
        // My Sales entry (?scope=mine) → only feedback addressed to him or created by him.
        $ownOnly = $user && $user->isCoo() && $request->query('scope') === 'mine';
        $canViewAll = $isManager || ($user && $user->isCoo() && !$ownOnly);

        $query = \App\Models\ProductionFeedback::with(['sale', 'fromUser', 'toUser']);
        if ($isProdManager) {
            $query->whereHas('sale', function ($q) {
                $q->where('department_id', 4);
            });
        }

        // Non-managers see only their own feedback: addressed to them, or (for COO) created by them.
        // Involved/tagged users (e.g. Artists) also see the same single feedback entry.
        if (!$canViewAll) {
            if ($user->isCoo()) {
                $query->where(function ($q) use ($user) {
                    $q->where('to_user_id', $user->id)->orWhere('from_user_id', $user->id);
                });
            } else {
                $query->where(function ($q) use ($user) {
                    $q->where('to_user_id', $user->id)->orWhere('involved_user_id', $user->id);
                });
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('agent_id') && $canViewAll) {
            $query->where('to_user_id', $request->agent_id);
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        $feedbacks = $query->orderBy('created_at', 'desc')->paginate(25)->withQueryString();

        $agents = \App\Models\User::whereIn('role', ['sales_agent', 'sales_representative', 'artist', 'admin', 'coo', 'cpo', 'cmo'])->orderBy('name')->get();

        // Who may RESOLVE: managers and the COO only (recipients can only acknowledge).
        $canResolve = $user && ($user->isManager() || $user->isCoo());

        // Status counts must match what THIS user actually sees (agents: own only, managers: + agent filter)
        $countQuery = \App\Models\ProductionFeedback::query();
        if ($isProdManager) {
            $countQuery->whereHas('sale', function ($q) {
                $q->where('department_id', 4);
            });
        }
        if (!$canViewAll) {
            if ($user->isCoo()) {
                $countQuery->where(function ($q) use ($user) {
                    $q->where('to_user_id', $user->id)->orWhere('from_user_id', $user->id);
                });
            } else {
                $countQuery->where(function ($q) use ($user) {
                    $q->where('to_user_id', $user->id)->orWhere('involved_user_id', $user->id);
                });
            }
        } elseif ($request->filled('agent_id')) {
            $countQuery->where('to_user_id', $request->agent_id);
        }
        if ($request->filled('category')) {
            $countQuery->where('category', $request->category);
        }
        $statusCounts = $countQuery->selectRaw('status, count(*) as total')
            ->groupBy('status')->pluck('total', 'status')->toArray();

        // ---- Per-agent stats (manager / CEO / COO view only) ----
        // Aggregate feedback per recipient so managers can see at a glance
        // which sales agents/artists get the most feedback and how fast they
        // close it (resolve rate). Honours the same scope + category filter.
        $agentStats = collect();
        $agentStatsTotals = ['agents' => 0, 'total' => 0, 'open' => 0, 'acknowledged' => 0, 'resolved' => 0, 'resolve_rate' => 0];
        if ($canViewAll) {
            $statQuery = \App\Models\ProductionFeedback::query()
                ->selectRaw("to_user_id,
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_count,
                    SUM(CASE WHEN status = 'acknowledged' THEN 1 ELSE 0 END) as acknowledged_count,
                    SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved_count")
                ->whereNotNull('to_user_id')
                ->groupBy('to_user_id');
            if ($isProdManager) {
                $statQuery->whereHas('sale', function ($q) {
                    $q->where('department_id', 4);
                });
            }
            if ($request->filled('category')) {
                $statQuery->where('category', $request->category);
            }

            $rows = $statQuery->get()->keyBy('to_user_id');
            $agentUsers = \App\Models\User::whereIn('id', $rows->keys()->all())->get()->keyBy('id');

            $agentStats = $rows->map(function ($r) use ($agentUsers) {
                $u = $agentUsers->get($r->to_user_id);
                $total = (int) $r->total;
                $resolved = (int) $r->resolved_count;
                return (object) [
                    'user_id' => (int) $r->to_user_id,
                    'name' => $u ? $u->display_label : ('User #' . $r->to_user_id),
                    'avatar' => $u ? $u->avatar_url : null,
                    'role' => $u ? $u->role : null,
                    'total' => $total,
                    'open' => (int) $r->open_count,
                    'acknowledged' => (int) $r->acknowledged_count,
                    'resolved' => $resolved,
                    'resolve_rate' => $total > 0 ? (int) round(($resolved / $total) * 100) : 0,
                ];
            })->sortByDesc('total')->values();

            $agentStatsTotals = [
                'agents' => $agentStats->count(),
                'total' => (int) $agentStats->sum('total'),
                'open' => (int) $agentStats->sum('open'),
                'acknowledged' => (int) $agentStats->sum('acknowledged'),
                'resolved' => (int) $agentStats->sum('resolved'),
            ];
            $agentStatsTotals['resolve_rate'] = $agentStatsTotals['total'] > 0
                ? (int) round(($agentStatsTotals['resolved'] / $agentStatsTotals['total']) * 100)
                : 0;
        }

        return view('sales.prototype.production-feedback-list', compact('feedbacks', 'agents', 'statusCounts', 'agentStats', 'agentStatsTotals', 'isManager', 'isArtist', 'canViewAll', 'ownOnly', 'canResolve'));
    }

    /**
     * Dedicated Production Feedback DASHBOARD — graphical stats for managers /
     * CEO / COO: status split, most common feedback categories, per-agent
     * leaderboard, trend, average resolution time, at pinakamatagal nang
     * bukas na feedback.
     */
    public function productionFeedbackDashboard(Request $request)
    {
        $user = auth()->user();
        $isManager = $user && (in_array($user->role, ['admin', 'manager']) || $user->isClassScoped());
        $canViewAll = $isManager || ($user && $user->isCoo());
        if (!$canViewAll) {
            abort(403);
        }
        $isProdManager = $user && $user->isClassScoped();

        // Period filter: 7 / 30 / 90 / all (0). Default 30 days.
        $days = (int) $request->query('days', 30);
        if (!in_array($days, [7, 30, 90, 0], true)) {
            $days = 30;
        }

        $allQuery = \App\Models\ProductionFeedback::with(['sale', 'toUser']);
        if ($isProdManager) {
            $allQuery->whereHas('sale', function ($q) {
                $q->where('department_id', 4);
            });
        }
        $all = $allQuery->get();

        // Agent filter (Andrew 2026-12-26): i-filter sa recipient (to_user_id) ang buong dashboard.
        // Default = lahat (walang filter) para hindi magbago ang hitsura/datos ng dashboard.
        $agentFilter = $request->query('agent');
        $agentFilter = ($agentFilter === null || $agentFilter === '') ? null : (int) $agentFilter;
        if ($agentFilter !== null && $agentFilter <= 0) {
            $agentFilter = null;
        }
        // Mga agent na pwedeng piliin: mga recipient na may feedback (scoped) + lahat ng sales/artist/ga users.
        $agentOptions = $all->whereNotNull('to_user_id')
            ->map(fn ($f) => $f->toUser)
            ->filter()
            ->unique('id')
            ->sortBy('display_label')
            ->values();

        if ($agentFilter !== null) {
            $all = $all->where('to_user_id', $agentFilter)->values();
        }

        $from = $days > 0 ? now()->subDays($days - 1)->startOfDay() : null;

        // Feedback inside the selected window (all rows when $days === 0)
        $rows = $from ? $all->filter(fn ($f) => $f->created_at && $f->created_at->gte($from)) : $all;

        $total = $rows->count();
        $open = $rows->where('status', 'open')->count();
        $acknowledged = $rows->where('status', 'acknowledged')->count();
        $resolved = $rows->where('status', 'resolved')->count();
        $resolveRate = $total > 0 ? (int) round(($resolved / $total) * 100) : 0;

        // Most common feedback category ("most na issue")
        $categoryBreakdown = collect(\App\Models\ProductionFeedback::CATEGORIES)
            ->map(fn ($label, $key) => (object) [
                'key' => $key,
                'label' => $label,
                'total' => $rows->where('category', $key)->count(),
            ])
            ->sortByDesc('total')
            ->values();
        $topCategory = $categoryBreakdown->first();

        // Per-agent (recipient) leaderboard
        $agentStats = $rows->whereNotNull('to_user_id')
            ->groupBy('to_user_id')
            ->map(function ($group, $uid) {
                $u = $group->first()->toUser;
                $t = $group->count();
                $r = $group->where('status', 'resolved')->count();
                return (object) [
                    'user_id' => (int) $uid,
                    'name' => $u ? $u->display_label : ('User #' . $uid),
                    'avatar' => $u ? $u->avatar_url : null,
                    'total' => $t,
                    'open' => $group->where('status', 'open')->count(),
                    'acknowledged' => $group->where('status', 'acknowledged')->count(),
                    'resolved' => $r,
                    'resolve_rate' => $t > 0 ? (int) round(($r / $t) * 100) : 0,
                ];
            })
            ->sortByDesc('total')->values();

        // Trend — daily buckets over the window (or last 14 days when all-time)
        $trendDays = $days > 0 ? $days : 14;
        $trendStart = now()->subDays($trendDays - 1)->startOfDay();
        $trend = collect();
        for ($i = 0; $i < $trendDays; $i++) {
            $d = $trendStart->copy()->addDays($i);
            $key = $d->format('Y-m-d');
            $trend->push((object) [
                'label' => $d->format('M j'),
                'created' => $all->filter(fn ($f) => $f->created_at && $f->created_at->format('Y-m-d') === $key)->count(),
                'resolved' => $all->filter(fn ($f) => $f->resolved_at && $f->resolved_at->format('Y-m-d') === $key)->count(),
            ]);
        }

        // Average resolution time (hours) for resolved feedback in window
        $resolvedRows = $rows->filter(fn ($f) => $f->resolved_at && $f->created_at);
        $avgResolveHours = $resolvedRows->count() > 0
            ? round($resolvedRows->avg(fn ($f) => $f->created_at->diffInMinutes($f->resolved_at)) / 60, 1)
            : null;

        // Longest-waiting open feedback (all-time, scoped)
        $oldestOpen = $all->where('status', 'open')->sortBy('created_at')->take(5)->values();

        // Recent feedback
        $recent = $rows->sortByDesc('created_at')->take(8)->values();

        return view('sales.prototype.production-feedback-dashboard', compact(
            'days', 'total', 'open', 'acknowledged', 'resolved', 'resolveRate',
            'categoryBreakdown', 'topCategory', 'agentStats', 'trend',
            'avgResolveHours', 'oldestOpen', 'recent', 'isProdManager',
            'agentFilter', 'agentOptions'
        ));
    }

    /**
     * Re-notify (🔔 bell) the feedback recipient(s) when they ignore / never
     * acknowledge a production feedback. Only managers, the CEO/COO may send it.
     *
     * Mirrors the notifyAgent() cooldown + escalation pattern:
     *   1st reminder  → normal notification
     *   2nd+ reminder → auto-escalates to URGENT so the agent dashboard surfaces
     *                   it in the forced-response queue (addresses "hindi nila
     *                   pinapansin ang production feedback").
     */
    public function renotifyFeedback(Request $request, string $feedbackId)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only managers, the CEO, and the COO can send a reminder.'], 403);
        }

        $feedback = \App\Models\ProductionFeedback::with(['sale', 'toUser'])->find($feedbackId);
        if (!$feedback) {
            return response()->json(['success' => false, 'message' => 'Feedback not found.'], 404);
        }

        // Class Production Manager: Class department only (same scope as the list).
        if ($user->isClassScoped() && $feedback->sale && (int) $feedback->sale->department_id !== 4) {
            return response()->json(['success' => false, 'message' => 'Class department only.'], 403);
        }

        if ($feedback->status === 'resolved') {
            return response()->json(['success' => false, 'message' => 'Resolved na ang feedback — hindi na kailangan ng reminder.']);
        }

        // Recipients: the primary recipient (sales agent) + any tagged/involved user.
        $recipientIds = array_values(array_unique(array_filter([
            (int) $feedback->to_user_id,
            (int) $feedback->involved_user_id,
        ])));
        if (empty($recipientIds)) {
            return response()->json(['success' => false, 'message' => 'Walang recipient ang feedback na ito.']);
        }

        $saleId = $feedback->sale_id;
        $categoryLabel = \App\Models\ProductionFeedback::CATEGORIES[$feedback->category] ?? $feedback->category;
        $customer = $feedback->sale->customer_name ?? 'customer';
        $fromName = $user->display_label ?? 'Manager';

        $sent = 0;
        $cooldownLeft = null;

        foreach ($recipientIds as $toId) {
            // Cooldown check (non-urgent only): last reminder for this sale+recipient within 24h blocks it.
            $lastReminder = \App\Models\SaleNotification::where('sale_id', $saleId)
                ->where('to_user_id', $toId)
                ->where('type', 'production_feedback_reminder')
                ->orderBy('created_at', 'desc')
                ->first();

            if ($lastReminder) {
                $minutesSince = (int) $lastReminder->created_at->diffInMinutes(now());
                if ($minutesSince < 1440) {
                    $remainingMin = 1440 - $minutesSince;
                    $remainingText = $remainingMin < 60 ? $remainingMin . ' min' : round($remainingMin / 60) . 'h';
                    $cooldownLeft = $remainingText;
                    continue;
                }
            }

            // Reminder count for this sale+recipient (reminders only, not the original feedback).
            $reminderCount = \App\Models\SaleNotification::where('sale_id', $saleId)
                ->where('to_user_id', $toId)
                ->where('type', 'production_feedback_reminder')
                ->count() + 1;

            // 2nd+ reminder auto-escalates to URGENT (forced-response queue).
            $isUrgent = $reminderCount >= 2;

            $baseMessage = "Paalala: may production feedback ({$categoryLabel}) para sa order ni {$customer} na hindi pa na-a-acknowledge. Paki-buksan at i-acknowledge na po.";

            if ($isUrgent) {
                $title = "🚨 URGENT ({$reminderCount} reminder): Production Feedback";
                $message = '⚠️ URGENT — ' . $baseMessage;
            } else {
                $title = '🔔 Reminder: Production Feedback';
                $message = $baseMessage;
            }

            \App\Models\SaleNotification::create([
                'sale_id' => $saleId,
                'from_user_id' => $user->id,
                'to_user_id' => $toId,
                'type' => 'production_feedback_reminder',
                'is_urgent' => $isUrgent,
                'reminder_count' => $reminderCount,
                'title' => $title,
                'message' => $message,
            ]);

            $sent++;
        }

        if ($sent === 0) {
            return response()->json([
                'success' => false,
                'cooldown' => true,
                'message' => "Na-remind na ang recipient. Pwede ulit i-notify pagkatapos ng {$cooldownLeft}.",
            ]);
        }

        // Audit log — one entry per reminder action.
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $saleId,
            'user_id' => $user->id,
            'action' => 'production_feedback_reminder',
            'description' => 'Sent a production feedback reminder to ' . $sent . ' recipient(s) for feedback #' . $feedback->id . ' (' . $categoryLabel . ').',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => $sent === 1 ? 'Na-notify ulit ang recipient. 🔔' : "Na-notify ulit ang {$sent} recipients. 🔔",
        ]);
    }

    /**
     * Agent responds to an urgent notification (2nd reminder+).
     * The reason is posted to the sale's Comments section so the notifier can see it.
     */
    public function respondUrgent(Request $request, string $id)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Please log in first.'], 401);
        }

        $request->validate([
            'response' => 'required|string|max:1000',
        ]);

        $notif = \App\Models\SaleNotification::where('id', $id)
            ->where('to_user_id', $user->id)
            ->where('is_urgent', true)
            ->first();

        if (!$notif) {
            return response()->json(['success' => false, 'message' => 'Notification not found.']);
        }

        // Ang "time_request" ay HINDI dapat sagutin ng free text — kailangang mag-SET ng
        // totoong needed date/time (nagse-set ng needed_by) para lumabas sa Set Time List.
        // Ginagamit dito ang Set Needed Time form sa Action Required page. (Andrew 2026-10-06)
        if ($notif->type === 'time_request') {
            return response()->json([
                'success' => false,
                'message' => 'Ito ay time request — paki-set ang NEEDED DATE at ORAS (may reason) gamit ang Set Needed Time form, hindi free-text reason.',
            ]);
        }

        if ($notif->response) {
            return response()->json(['success' => false, 'message' => 'You already responded to this notification.']);
        }

        $comment = trim($request->response);

        // Post to the sale's Comments section (visible to everyone)
        $commentId = \DB::table('prototype_sale_comments')->insertGetId([
            'sale_id' => $notif->sale_id,
            'user_id' => $user->id,
            'comment' => '[Response to urgent notification] ' . $comment,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Mark notification as responded + read
        $notif->update([
            'response' => $comment,
            'responded_at' => now(),
            'is_read' => true,
            'read_at' => now(),
        ]);

        // Audit log
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $notif->sale_id,
            'user_id' => $user->id,
            'action' => 'comment_added',
            'description' => 'Agent responded to urgent notification: ' . substr($comment, 0, 100) . (strlen($comment) > 100 ? '...' : ''),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'comment_id' => $commentId,
            'message' => 'Response posted to the sale comments.',
        ]);
    }

    /**
     * Get audit history for a sale (AJAX).
     */
    public function auditHistory(string $id)
    {
        $logs = \DB::table('prototype_sale_audit_logs')
            ->where('sale_id', $id)
            ->join('users', 'prototype_sale_audit_logs.user_id', '=', 'users.id')
            ->select(
                'prototype_sale_audit_logs.*',
                'users.name as user_name',
                'users.position as user_position'
            )
            ->orderBy('created_at', 'desc')
            ->get();
        
        return response()->json(['logs' => $logs]);
    }

    /**
     * Full sale comments (untunkated) para sa Comments section ng sale page.
     * Dating ang section na ito ay bumabasa sa audit log na naka-substr(100) → "putol".
     * Andrew 2026-09-29.
     */
    public function saleComments(string $id)
    {
        $comments = \DB::table('prototype_sale_comments')
            ->leftJoin('users', 'prototype_sale_comments.user_id', '=', 'users.id')
            ->where('prototype_sale_comments.sale_id', $id)
            ->orderByDesc('prototype_sale_comments.created_at')
            ->get([
                'prototype_sale_comments.id',
                'prototype_sale_comments.comment',
                'prototype_sale_comments.created_at',
                'users.name as user_name',
                'users.position as user_position',
            ]);

        return response()->json(['comments' => $comments]);
    }

    /**
     * Generate a human-readable summary of changes between two service arrays.
     */
    private function generateChangeSummary(array $before, array $after): string
    {
        $parts = [];
        
        // Find items that were removed
        $beforeIds = array_column($before, 'id');
        $afterIds = array_column($after, 'id');
        
        foreach ($before as $bItem) {
            if (!in_array($bItem['id'] ?? null, $afterIds)) {
                $parts[] = 'Removed: ' . ($bItem['name'] ?? 'Unknown item');
            }
        }
        
        foreach ($after as $aItem) {
            $bid = $aItem['id'] ?? null;
            if ($bid && in_array($bid, $beforeIds)) {
                // Find the before item
                $bItem = null;
                foreach ($before as $bi) {
                    if (($bi['id'] ?? null) === $bid) {
                        $bItem = $bi;
                        break;
                    }
                }
                if ($bItem) {
                    $changes = [];
                    if (($bItem['quantity'] ?? 0) !== ($aItem['quantity'] ?? 0)) {
                        $changes[] = 'qty ' . ($bItem['quantity'] ?? 0) . '→' . ($aItem['quantity'] ?? 0);
                    }
                    if (($bItem['unitPrice'] ?? 0) !== ($aItem['unitPrice'] ?? 0)) {
                        $changes[] = 'price ₱' . number_format($bItem['unitPrice'] ?? 0, 2) . '→₱' . number_format($aItem['unitPrice'] ?? 0, 2);
                    }
                    if (!empty($changes)) {
                        $parts[] = 'Modified ' . ($aItem['name'] ?? 'Unknown') . ': ' . implode(', ', $changes);
                    }
                }
            } else {
                // New item
                $parts[] = 'Added: ' . ($aItem['name'] ?? 'Unknown item') . ' x' . ($aItem['quantity'] ?? 1) . ' (₱' . number_format($aItem['totalPrice'] ?? 0, 2) . ')';
            }
        }
        
        return empty($parts) ? 'No changes detected' : implode('; ', $parts);
    }

    /**
     * Resolve a sale's department CODE (iprint/consol/class/cinco) from its
     * department_id. prototype_sales has no department_code column, so items
     * added via add-product/reprocess used to fall back to "class".
     */
    private function departmentCodeForSale($sale): string
    {
        if (!$sale) return 'class';
        $code = null;
        if (!empty($sale->department_id)) {
            $code = \DB::table('sales_departments')->where('id', $sale->department_id)->value('code');
        }
        if (!$code && !empty($sale->department_name)) {
            $code = \DB::table('sales_departments')->where('name', $sale->department_name)->value('code');
        }
        return $code ?: 'class';
    }

    /**
     * Shop label para sa Pending Payment list (Andrew 2026-11-26).
     *
     * Ang "Shop / Department" sa garment form (iPrint / Consol) ay naka-save
     * bilang department ng sale, kaya iyon ang primary source. Fallback sa
     * department_name. Read-only: walang binabago sa data.
     */
    /**
     * Project name ng sale (Andrew 2026-11-26) — una sa services[].project_name,
     * tapos sa sublimationForm.projectName. Kapag marami (additional orders),
     * pinagsasama. Read-only.
     */
    /**
     * (2026-12-02, Andrew) Kabuuang piraso ng isang sale — kinukuha sa services
     * (quantity o totalQty). Read-only, number lang ang ipapakita sa listahan.
     */
    private function piecesForSale($sale): int
    {
        if (!$sale) {
            return 0;
        }
        $services = $sale->services ?? null;
        if (is_string($services)) {
            $services = json_decode($services, true);
        }
        if (!is_array($services)) {
            return 0;
        }
        $sum = 0;
        foreach ($services as $it) {
            if (!is_array($it)) {
                continue;
            }
            $q = $it['quantity'] ?? ($it['totalQty'] ?? ($it['sublimationForm']['quantity'] ?? 0));
            $sum += (int) $q;
        }
        return $sum;
    }

    private function projectLabelForSale($sale): string
    {
        if (!$sale) return '';
        $services = $sale->services ?? null;
        if (is_string($services)) { $services = json_decode($services, true); }
        if (!is_array($services)) return '';
        $names = [];
        foreach ($services as $it) {
            if (!is_array($it)) continue;
            $p = trim((string) ($it['project_name'] ?? ($it['sublimationForm']['projectName'] ?? '')));
            if ($p !== '' && !in_array($p, $names, true)) $names[] = $p;
        }
        return implode(' · ', $names);
    }

    private function shopLabelForSale($sale): string
    {
        if (!$sale) return '—';
        $name = null;
        if (!empty($sale->department_id)) {
            $name = \DB::table('sales_departments')->where('id', $sale->department_id)->value('name');
        }
        if (!$name && !empty($sale->department_name)) {
            $name = $sale->department_name;
        }
        if (!$name) {
            $code = $this->departmentCodeForSale($sale);
            $name = $code ? ucfirst($code) : '—';
        }
        return $name ?: '—';
    }

    /**
     * Save a base64 data-URL image to public/<subdir> and return the public URL.
     * Returns the original value if it is not a data URL (already a path/URL).
     */
    private function saveDataUrlImage(string $dataUrl, string $baseName, string $subdir): string
    {
        if (!preg_match('/^data:image\/(\w+);base64,/', $dataUrl, $m)) {
            return $dataUrl;
        }
        $ext = $m[1] === 'jpeg' ? 'jpg' : $m[1];
        $decoded = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1));
        if ($decoded === false) return '';
        try {
            $opt = ImageOptimizer::optimizeBinary($decoded);
            if ($opt !== null) { [$ext, $decoded] = $opt; }
        } catch (\Throwable $e) { /* keep original bytes */ }
        $dir = public_path($subdir);
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $filename = $baseName . '.' . $ext;
        file_put_contents($dir . '/' . $filename, $decoded);
        return asset($subdir . '/' . $filename);
    }

    /**
     * Production-slip payload para sa GARMENT item (iPrint / Consol).
     * Walang sublimationForm ang garment items — nasa printing / sizesWithNames
     * / subItems ang detalye. Tinatawag ito ng getProductionChecklist().
     */
    private function buildGarmentSlip(array $item, int $index): array
    {
        $printing = is_array($item['printing'] ?? null) ? $item['printing'] : [];
        $sizesWithNames = is_array($item['sizesWithNames'] ?? null) ? $item['sizesWithNames'] : [];
        $subItems = is_array($item['subItems'] ?? null) ? $item['subItems'] : [];
        $sizeDetails = is_array($item['sizeDetails'] ?? null) ? $item['sizeDetails'] : [];

        $partRows = [];
        $productNames = [];
        $fabric = '';
        foreach ($subItems as $si) {
            if (!is_array($si)) continue;
            $nm = trim((string) ($si['name'] ?? $si['shortName'] ?? ''));
            $q = intval($si['quantity'] ?? $si['qty'] ?? 0);
            $desc = array_values(array_filter([
                $si['brand'] ?? '', $si['color'] ?? '', $si['size'] ?? '',
            ], fn ($v) => trim((string) $v) !== ''));
            $label = $nm !== '' ? $nm : implode(' / ', $desc);
            if ($label !== '') {
                $productNames[] = $label . ($q > 0 ? ' ×' . $q : '');
            }
            if ($fabric === '' && !empty($si['material'])) {
                $fabric = trim((string) $si['material']);
            }
        }
        if (!empty($productNames)) {
            $partRows[] = ['part' => 'Products', 'detail' => implode(', ', $productNames)];
        }
        $printType = trim((string) ($printing['printType'] ?? ''));
        if ($printType !== '') {
            $partRows[] = ['part' => 'Print Type', 'detail' => $printType];
        }
        $pSizes = $printing['printSizes'] ?? [];
        if (is_array($pSizes) && !empty($pSizes)) {
            $partRows[] = ['part' => 'Print Sizes', 'detail' => implode(', ', array_map('strval', $pSizes))];
        }
        if (($item['productType'] ?? '') === 'print_only') {
            $partRows[] = ['part' => 'Order Type', 'detail' => "PRINT ONLY (customer's own garment)"];
            $pq = intval($printing['printQty'] ?? 0) ?: intval($item['quantity'] ?? 0);
            if ($pq > 0) {
                $partRows[] = ['part' => 'Print Qty', 'detail' => (string) $pq];
            }
        }
        if (!empty($printing['isSpecialPrice'])) {
            $reason = trim((string) ($printing['specialPriceReason'] ?? ''));
            $partRows[] = ['part' => 'Special Price', 'detail' => $reason !== '' ? $reason : 'Yes'];
        }

        // Roster — "Sizes with name"
        $rosters = [];
        foreach ($sizesWithNames as $r) {
            if (!is_array($r)) continue;
            $q = intval($r['qty'] ?? $r['number'] ?? 0);
            $rosters[] = [
                'name' => trim((string) ($r['name'] ?? '')),
                'size' => trim((string) ($r['size'] ?? '')),
                'number' => $r['number'] ?? $q,
                'qty' => $q > 0 ? $q : 1,
            ];
        }

        // Sizes — kapag walang roster, galing sa sizeDetails; kung wala rin,
        // i-aggregate ang subItems per size (para may laman ang NAME LIST/sizes).
        $sizes = [];
        if (empty($rosters)) {
            foreach ($sizeDetails as $sd) {
                if (!is_array($sd)) continue;
                $q = intval($sd['qty'] ?? $sd['quantity'] ?? 0);
                if ($q <= 0) continue;
                $sizes[] = ['size' => (string) ($sd['size'] ?? ''), 'quantity' => $q, 'qty' => $q];
            }
            if (empty($sizes)) {
                $agg = [];
                foreach ($subItems as $si2) {
                    if (!is_array($si2)) continue;
                    $sz = trim((string) ($si2['size'] ?? ''));
                    $q = intval($si2['quantity'] ?? $si2['qty'] ?? 0);
                    if ($q <= 0) continue;
                    if (!isset($agg[$sz])) $agg[$sz] = 0;
                    $agg[$sz] += $q;
                }
                foreach ($agg as $sz => $q) {
                    $sizes[] = ['size' => (string) $sz, 'quantity' => $q, 'qty' => $q];
                }
            }
        }

        $totalQty = intval($item['quantity'] ?? $item['totalQty'] ?? 0);
        if ($totalQty === 0) {
            foreach ($rosters as $r) { $totalQty += intval($r['qty'] ?? 1); }
            if ($totalQty === 0) {
                foreach ($sizes as $sz) { $totalQty += intval($sz['quantity'] ?? 0); }
            }
        }

        $mockup = $item['mockupUrl'] ?? $item['mockup'] ?? null;
        if (is_array($mockup)) {
            // Garment items store mockup as {name, dataUrl} — dataUrl ay public path
            $mockup = $mockup['url'] ?? ($mockup['dataUrl'] ?? null);
        }
        $mockupUrl = is_string($mockup) ? $mockup : null;
        if ($mockupUrl && str_starts_with($mockupUrl, '/')) {
            $mockupUrl = asset(ltrim($mockupUrl, '/'));
        }

        return [
            'product' => $index,
            'itemId' => $item['id'] ?? null,
            'itemName' => $item['name'] ?? ('Product #' . ($index + 1)),
            'projectName' => (string) ($item['project_name'] ?? ''),
            'description' => (string) ($item['notes'] ?? ''),
            'fabric' => $fabric,
            'designer' => '',
            'totalQty' => $totalQty,
            'dateNeeded' => (string) ($item['date_needed'] ?? ''),
            'knitted' => $this->knittedLabels($item['sublimationForm']['specifications'] ?? []),
            'partRows' => $partRows,
            'allRosters' => $rosters,
            'sizes' => $sizes,
            'hasRoster' => !empty($rosters),
            'mockupUrl' => $mockupUrl,
        ];
    }

    /**
     * (2026-12-09, Andrew) KNITTED CUFFS / KNITTED COLLAR detection para sa
     * production slip at additional slip. Read-only: binabasa lang ang
     * sublimationForm.specifications, walang isinusulat.
     */
    private function knittedLabels($specs): array
    {
        if (!is_array($specs)) {
            return [];
        }
        $out = [];
        foreach (['cuffs' => 'KNITTED CUFFS', 'collar' => 'KNITTED COLLAR'] as $key => $label) {
            $val = strtoupper(trim((string) ($specs[$key] ?? '')));
            if ($val !== '' && str_contains($val, 'KNITTED')) {
                $out[] = $label;
            }
        }
        return $out;
    }

    public function addProduct(Request $request, string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        // QA / Sales Agent: sariling benta lang — huwag gagalaw sa benta ng iba
        $currentUser = $request->user();
        if ($currentUser && $currentUser->isQa() && (int) $sale->sales_agent_id !== (int) $currentUser->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: you can only manage your own sales.'], 403);
        }

        // Check if already in completed/delivered
        if (in_array($sale->kanban_status, ['delivered', 'completed', 'cancelled'])) {
            return response()->json(['success' => false, 'message' => 'Cannot add product to a completed or cancelled order.']);
        }

        // Support both old format (product_name/sizes/unit_price) and new fullsublimation format
        $productName = $request->input('product_name', $request->input('name', ''));
        $rawSizes = $request->input('sizes', []);
        if (empty($rawSizes) && $request->has('sublimationForm.sizes')) {
            $rawSizes = $request->input('sublimationForm.sizes', []);
        }
        // Garment add-on form sends sizes under sizesWithNames (name/size/qty).
        if (empty($rawSizes) && $request->has('sizesWithNames')) {
            $rawSizes = $request->input('sizesWithNames', []);
        }
        $unitPrice = $request->input('unit_price', $request->input('unitPrice', 0));
        $sublimationForm = $request->input('sublimationForm', null);
        $productType = $request->input('productType', 'cutting');
        // prototype_sales stores department_id/department_name only — resolve the
        // code so add-on items inherit the REAL shop (iPrint/Consol), not class.
        $saleDeptCode = $this->departmentCodeForSale($sale);

        if (!auth()->check()) {
            return response()->json(['success' => false, 'message' => 'You must be logged in to add products.'], 401);
        }

        if (empty($productName)) {
            return response()->json(['success' => false, 'message' => 'Product name is required.'], 400);
        }

        // Build size details from sizes array (supports {size, qty} and {name, size, qty})
        $sizeDetails = [];
        foreach ($rawSizes as $sd) {
            $qty = intval($sd['qty'] ?? 1);
            if ($qty <= 0) continue;
            $entry = [
                'size' => $sd['size'] ?? 'M',
                'qty' => $qty,
                'quantity' => $qty, // normalized: both keys so views never show 0
            ];
            if (!empty($sd['name'])) {
                $entry['name'] = $sd['name'];
            }
            $sizeDetails[] = $entry;
        }

        // ── GARMENT: walang roster? kunin ang sizes/qty sa subItems ──────
        // Ang garment form (Create Sale / Add Product / Reprocess) ay may
        // product rows (subItems) at/o "Sizes with name" (sizesWithNames).
        // Kung walang roster rows, i-derive ang sizeDetails sa subItems para
        // hindi tumama sa "At least one size/quantity is required".
        if (empty($sizeDetails) && $productType === 'garment') {
            foreach ((array) $request->input('subItems', []) as $si) {
                $q = intval($si['quantity'] ?? $si['qty'] ?? 0);
                if ($q <= 0) continue;
                $entry = [
                    'size' => $si['size'] ?? 'M',
                    'qty' => $q,
                    'quantity' => $q,
                ];
                $label = trim((string) ($si['shortName'] ?? $si['name'] ?? ''));
                if ($label !== '') $entry['name'] = $label;
                $sizeDetails[] = $entry;
            }
        }

        if (empty($sizeDetails) && $productType !== 'print_only') {
            return response()->json(['success' => false, 'message' => 'At least one size/quantity is required.'], 400);
        }

        $totalQty = array_sum(array_column($sizeDetails, 'qty'));
        $unitPrice = floatval($unitPrice);
        // Prefer the client's per-size total (already includes per-size markups
        // like 5XL +₱30). Falls back to flat qty × unit price if absent.
        // (Pricing bug, sale #245: mixed-size orders were charged the max size
        //  markup on every piece because this was computed flat.)
        $submittedTotal = floatval($request->input('total_price', $request->input('totalPrice', 0)));
        $itemTotal = $submittedTotal > 0 ? $submittedTotal : ($totalQty * $unitPrice);

        // Parse current services
        $servicesBefore = json_decode($sale->services ?? '[]', true);
        if (!is_array($servicesBefore)) $servicesBefore = [];

        // Generate a unique item ID. Also reserve IDs already introduced by
        // OTHER change requests for this sale (pending OR approved) so two
        // concurrent pending requests that both compute from the same services
        // snapshot cannot produce the SAME id (item-ID collision bug, sale #277).
        $reservedIds = $this->reservedItemIds($id);
        $maxId = 0;
        foreach ($servicesBefore as $s) {
            if (isset($s['id']) && is_numeric($s['id']) && $s['id'] > $maxId) $maxId = $s['id'];
        }
        foreach ($reservedIds as $rid) {
            if ($rid > $maxId) $maxId = $rid;
        }
        $newId = $maxId + 1;
        while (isset($reservedIds[$newId])) { $newId++; }

        // Build size display string
        $sizeLines = [];
        foreach ($sizeDetails as $sd) {
            $label = !empty($sd['name']) ? $sd['name'] . ' (' . $sd['size'] . ')' : $sd['size'] . ': ' . $sd['qty'];
            $sizeLines[] = $label;
        }

        // Build item with full sublimation data if provided
        $item = [
            'id' => $newId,
            'name' => $productName,
            'productType' => in_array($productType, ['fullsublimation', 'garment', 'print_only'], true) ? $productType : 'cutting',
            'quantity' => $totalQty,
            'unitPrice' => $unitPrice,
            'totalPrice' => $itemTotal,
            'department' => $saleDeptCode,
            'sizeDetails' => $sizeDetails,
        ];

        // (2026-12-15, Andrew) LONG-TERM FIX — additional order fields.
        // Ang form ay nagpapadala ng date_needed / project_name / notes PERO
        // hindi sila isinusulat sa item (kaya blangko sa Additional Production
        // Slip ang DATE NEEDED / DESCRIPTION — sale 1032). Ito ang root cause.
        // Ang sublimation (Class) ay nasa `sublimationForm` — doon ang
        // dateNeeded/description, kaya i-mirror din sa item-level para pareho
        // ang pagbasa sa additional slip.
        $__sfIn = is_array($request->input('sublimationForm')) ? $request->input('sublimationForm') : [];
        $__dateNeeded = trim((string) $request->input(
            'date_needed',
            $request->input('dateNeeded', $__sfIn['dateNeeded'] ?? '')
        ));
        if ($__dateNeeded !== '') {
            $item['date_needed'] = $__dateNeeded;
        }
        $__projName = trim((string) ($request->input('project_name') ?: ($__sfIn['projectName'] ?? '')));
        if ($__projName !== '') {
            $item['project_name'] = $__projName;
        }
        $__notes = trim((string) ($request->input('notes') ?: ($request->input('description') ?: ($__sfIn['description'] ?? ''))));
        if ($__notes !== '') {
            $item['notes'] = $__notes;
        }

        // ── GARMENT item (iPrint / Consol) ────────────────────────────────
        // Keep printing options + roster + project name. Garment items have no
        // sublimationForm, so the mockup is stored on the item itself.
        if (in_array($productType, ['garment', 'print_only'], true)) {
            $item['printing'] = $request->input('printing', []);
            // print_only: customer supplies the garment — walang garment rows/roster
            if ($productType === 'garment') {
                $item['sizesWithNames'] = $request->input('sizesWithNames', []);
                $item['subItems'] = $request->input('subItems', []);
            }
            if ($request->filled('project_name')) {
                $item['project_name'] = $request->input('project_name');
            }
            $gMockup = $request->input('mockup', '');
            if (is_string($gMockup) && $gMockup !== '') {
                $saved = $this->saveDataUrlImage($gMockup, 'mockup_' . $id . '_' . $newId . '_' . time(), 'uploads/mockups');
                $item['mockupUrl'] = $saved;
                $item['mockup'] = $saved;
            }
        }

        if ($sublimationForm && is_array($sublimationForm)) {
            // NORMALIZE: Convert JS key names to view-expected key names
            $normalized = $sublimationForm;

            // garmentType + garmentId → garment: {name, id}
            if (!isset($normalized['garment']) && !empty($normalized['garmentType'])) {
                $normalized['garment'] = [
                    'name' => $normalized['garmentType'],
                    'id' => $normalized['garmentId'] ?? '',
                ];
            }
            unset($normalized['garmentType'], $normalized['garmentId']);

            // specs → specifications
            if (!isset($normalized['specifications']) && isset($normalized['specs'])) {
                $normalized['specifications'] = $normalized['specs'];
            }
            unset($normalized['specs']);

            // fabric (string) + fabricId → fabric: {name, id}
            if (!isset($normalized['fabric']) || is_string($normalized['fabric'])) {
                $fabricStr = (isset($normalized['fabric']) && is_string($normalized['fabric'])) ? $normalized['fabric'] : '';
                $normalized['fabric'] = [
                    'name' => $fabricStr,
                    'id' => $normalized['fabricId'] ?? '',
                ];
            }
            unset($normalized['fabricId']);

            // Convert roster-mode sizes into dedicated roster array
            $hasNamedSizes = false;
            if (!empty($normalized['sizes'])) {
                foreach ($normalized['sizes'] as $s) {
                    if (!empty($s['name'])) { $hasNamedSizes = true; break; }
                }
            }
            if ($hasNamedSizes && empty($normalized['roster'])) {
                $normalized['roster'] = [];
                foreach ($normalized['sizes'] as $s) {
                    $entry = [
                        'name' => $s['name'] ?? '',
                        'size' => $s['size'] ?? '',
                        'number' => $s['number'] ?? 1,
                        'qty' => $s['qty'] ?? 1,
                    ];
                    // Preserve Excel columns for print slip / name list rendering
                    if (!empty($s['columns'])) {
                        $entry['columns'] = $s['columns'];
                    }
                    $normalized['roster'][] = $entry;
                }
                // Keep sizes but also set roster for view
            }

            // Ensure mockupUrl is also accessible as 'mockup'
            if (!empty($normalized['mockupUrl'])) {
                $normalized['mockup'] = $normalized['mockupUrl'];
            }

            // Strip helper/extra keys that are not part of the expected format
            unset($normalized['unitPrice'], $normalized['totalQty'], $normalized['totalPrice']);
            unset($normalized['rosterMode'], $normalized['mockupData'], $normalized['mockupDataStripped']);

            // Normalize size entries: ensure BOTH 'qty' and 'quantity' keys exist
            // (forms/views may read either key — prevents "SMALL ×0" display bugs)
            if (!empty($normalized['sizes']) && is_array($normalized['sizes'])) {
                foreach ($normalized['sizes'] as $_i => $_sz) {
                    if (is_array($_sz)) {
                        $_q = $_sz['qty'] ?? $_sz['quantity'] ?? null;
                        if ($_q !== null) {
                            $normalized['sizes'][$_i]['qty'] = (int) $_q;
                            $normalized['sizes'][$_i]['quantity'] = (int) $_q;
                        }
                    }
                }
            }

            // Store the normalized sublimation form data
            $item['sublimationForm'] = $normalized;
            // Set sizes display string
            if (empty($item['sublimationForm']['sizes'])) {
                $item['sublimationForm']['sizes'] = implode(', ', $sizeLines);
            }
            // Handle special price
            if (!empty($sublimationForm['specialPrice'])) {
                $item['sublimationForm']['hasSpecialPrice'] = true;
            }
        } else {
            // Fallback: minimal sublimation form for backward compat
            $item['sublimationForm'] = [
                'sizes' => implode(', ', $sizeLines),
            ];
        }

        // Handle mockup image: convert base64 data URL to file and store URL
        // (base64 can be 40MB+ which breaks JSON storage)
        if (!empty($item['sublimationForm']['mockupData'])) {
            $mockupData = $item['sublimationForm']['mockupData'];
            // Check if it's a base64 data URL
            if (is_string($mockupData) && preg_match('/^data:image\/(\w+);base64,/', $mockupData, $matches)) {
                $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
                $base64 = substr($mockupData, strpos($mockupData, ',') + 1);
                $decoded = base64_decode($base64);
                if ($decoded !== false) {
                    $opt = ImageOptimizer::optimizeBinary($decoded);
                    if ($opt !== null) { [$ext, $decoded] = $opt; }
                    $filename = 'mockup_' . $id . '_' . $newId . '_' . time() . '.' . $ext;
                    $subdir = 'uploads/mockups';
                    $dir = public_path($subdir);
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0755, true);
                    }
                    $filepath = $dir . '/' . $filename;
                    file_put_contents($filepath, $decoded);
                    // Store URL instead of base64 data
                    $item['sublimationForm']['mockupUrl'] = asset($subdir . '/' . $filename);
                    $item['sublimationForm']['mockupDataStripped'] = true;
                    unset($item['sublimationForm']['mockupData']);
                } else {
                    // Could not decode; strip to avoid large JSON
                    $item['sublimationForm']['mockupDataStripped'] = true;
                    unset($item['sublimationForm']['mockupData']);
                }
            } else {
                // Not base64 (already a URL or other format) — keep as-is
                $item['sublimationForm']['mockupUrl'] = $mockupData;
                unset($item['sublimationForm']['mockupData']);
            }
        }

        // Build services_after: current services + the new item
        $servicesAfter = $servicesBefore;
        $servicesAfter[] = $item;

        // Calculate totals
        $totalBefore = $sale->total_amount;
        // Item total para sa change totals — dapat kasama ang PRINTING (printSubtotal),
        // hindi lang ang totalPrice. Kung hindi, bumababa ang total pag nagdagdag ng item
        // (Andrew 2026-11-12: 5150 -> 2220 kahit nag-add). print_only: totalPrice na ang print.
        $__svcTotal = function ($svc) {
            $base = floatval($svc['totalPrice'] ?? $svc['unitPrice'] ?? 0);
            $print = (($svc['productType'] ?? '') === 'print_only') ? 0 : floatval($svc['printing']['printSubtotal'] ?? 0);
            return $base + $print;
        };
        $totalAfter = array_sum(array_map($__svcTotal, $servicesAfter));
        $totalBefore = max($totalBefore, array_sum(array_map($__svcTotal, $servicesBefore)));

        // Generate summary
        // Summary: isama ang printing para tugma sa total na idadagdag (hindi lang garment price)
        $__printAdd = (($item['productType'] ?? '') === 'print_only') ? 0 : floatval($item['printing']['printSubtotal'] ?? 0);
        $__summaryTotal = $itemTotal + $__printAdd;
        $summary = 'Added: ' . $productName . ' x' . $totalQty . ' (₱' . number_format($__summaryTotal, 2) . ')'
            . ($__printAdd > 0 ? ' — kasama ₱' . number_format($__printAdd, 2) . ' printing' : '');

        // Save as pending change request (like submitChange)
        $user = auth()->user();
        [$__sbJson, $__saJson] = $this->encodeChangeServices($servicesBefore, $servicesAfter, (int) $id);
        $changeId = \DB::table('prototype_sale_changes')->insertGetId([
            'sale_id' => $id,
            'services_before' => $__sbJson,
            'services_after' => $__saJson,
            'total_before' => $totalBefore,
            'total_after' => $totalAfter,
            'deposit_before' => $sale->deposit_paid ?? 0,
            'deposit_after' => $sale->deposit_paid ?? 0,
            'change_summary' => $summary,
            'status' => 'pending',
            'submitted_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Audit log
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $id,
            'user_id' => $user->id,
            'action' => 'add_product_pending',
            'description' => $summary . ' — awaiting manager approval',
            'details' => json_encode([
                'change_id' => $changeId,
                'total_before' => $totalBefore,
                'total_after' => $totalAfter,
            ]),
            'created_at' => now(),
        ]);

        // (2026-12-11, Andrew) iPrint Manager sa sariling dept: auto-approve agad.
        $this->autoApproveForDeptManager($changeId, \App\Models\PrototypeSale::find($id));
        $__autoOk = \DB::table('prototype_sale_changes')->where('id', $changeId)->value('status') === 'approved';

        return response()->json([
            'success' => true,
            'message' => $__autoOk
                ? 'Product added and approved.'
                : 'Product added! Waiting for Manager approval.',
            'auto_approved' => $__autoOk,
            'change_id' => $changeId,
        ]);
    }

    /**
     * Reprocess Order: Replace all services with new item(s).
     * Creates a pending change request (type=reprocess) for manager approval.
     */
    public function reprocessOrder(Request $request, string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        if (in_array($sale->kanban_status, ['delivered', 'completed', 'cancelled'])) {
            return response()->json(['success' => false, 'message' => 'Cannot reprocess a completed or cancelled order.']);
        }

        $pendingReprocess = \DB::table('prototype_sale_changes')
            ->where('sale_id', $id)
            ->where('type', 'reprocess')
            ->where('status', 'pending')
            ->count();
        if ($pendingReprocess > 0) {
            return response()->json(['success' => false, 'message' => 'There is already a pending reprocess request. Please wait for the current one to be resolved.']);
        }

        $servicesBefore = json_decode($sale->services ?? '[]', true);
        if (!is_array($servicesBefore)) $servicesBefore = [];

        $productName = $request->input('product_name', $request->input('name', ''));
        $rawSizes = $request->input('sizes', []);
        if (empty($rawSizes) && $request->has('sublimationForm.sizes')) {
            $rawSizes = $request->input('sublimationForm.sizes', []);
        }
        // Garment reprocess form sends sizes under sizesWithNames.
        if (empty($rawSizes) && $request->has('sizesWithNames')) {
            $rawSizes = $request->input('sizesWithNames', []);
        }
        $unitPrice = $request->input('unit_price', $request->input('unitPrice', 0));
        $sublimationForm = $request->input('sublimationForm', null);
        $productType = $request->input('productType', 'cutting');
        $saleDeptCode = $this->departmentCodeForSale($sale);

        if (!auth()->check()) {
            return response()->json(['success' => false, 'message' => 'You must be logged in to reprocess orders.'], 401);
        }

        // PRODUCTION-STARTED LOCK: once the order is tagged FOR FORMAT (or any
        // later production stage), regular users can no longer reprocess it.
        // Only CEO (admin), Class Manager (prod_manager) and COO may override.
        // Any wasted output from the started run is tracked via Damage Reports
        // (manual flow — not auto-created here, to keep that system untouched).
        // (Andrew 2026-11-13: idinagdag ang FOR FORMAT sa lock.)
        $user = auth()->user();
        $startedStages = ['FOR FORMAT', 'PRINTING', 'PRESSING', 'CUTTING', 'SEWING', 'QA', 'DISPATCH', 'UNPAID', 'DONE'];
        $productionStarted = in_array($sale->production_stage ?? '', $startedStages, true);
        $canOverride = $user && ($user->isAdmin() || $user->isProdManager() || $user->isCoo() || $user->isIprintManager());
        if ($productionStarted && !$canOverride) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot reprocess — order is already tagged ' . $sale->production_stage . ' (production started). Only CEO / Class Manager / COO / iPrint Manager (iPrint orders) can reprocess at this point. If work was already done, report it via a Damage Report instead.',
            ], 403);
        }

        if (empty($productName)) {
            return response()->json(['success' => false, 'message' => 'Product name is required.'], 400);
        }

        $sizeDetails = [];
        foreach ($rawSizes as $sd) {
            $qty = intval($sd['qty'] ?? 1);
            if ($qty <= 0) continue;
            $entry = ['size' => $sd['size'] ?? 'M', 'qty' => $qty, 'quantity' => $qty]; // normalized: both keys so views never show 0
            if (!empty($sd['name'])) $entry['name'] = $sd['name'];
            $sizeDetails[] = $entry;
        }

        // ── GARMENT: walang roster? kunin ang sizes/qty sa subItems ──────
        // Ang garment form (Create Sale / Add Product / Reprocess) ay may
        // product rows (subItems) at/o "Sizes with name" (sizesWithNames).
        // Kung walang roster rows, i-derive ang sizeDetails sa subItems para
        // hindi tumama sa "At least one size/quantity is required".
        if (empty($sizeDetails) && $productType === 'garment') {
            foreach ((array) $request->input('subItems', []) as $si) {
                $q = intval($si['quantity'] ?? $si['qty'] ?? 0);
                if ($q <= 0) continue;
                $entry = [
                    'size' => $si['size'] ?? 'M',
                    'qty' => $q,
                    'quantity' => $q,
                ];
                $label = trim((string) ($si['shortName'] ?? $si['name'] ?? ''));
                if ($label !== '') $entry['name'] = $label;
                $sizeDetails[] = $entry;
            }
        }

        if (empty($sizeDetails) && $productType !== 'print_only') {
            return response()->json(['success' => false, 'message' => 'At least one size/quantity is required.'], 400);
        }

        $totalQty = array_sum(array_column($sizeDetails, 'qty'));
        $unitPrice = floatval($unitPrice);
        // Prefer the client's per-size total (already includes per-size markups
        // like 5XL +₱30). Falls back to flat qty × unit price if absent.
        // (Pricing bug, sale #245: mixed-size orders were charged the max size
        //  markup on every piece because this was computed flat.)
        $submittedTotal = floatval($request->input('total_price', $request->input('totalPrice', 0)));
        $itemTotal = $submittedTotal > 0 ? $submittedTotal : ($totalQty * $unitPrice);

        // Generate a unique item ID. Also reserve IDs already introduced by
        // OTHER change requests for this sale (pending OR approved) so a
        // concurrent pending addition cannot collide with this reprocess item
        // (item-ID collision bug, sale #277).
        $reservedIds = $this->reservedItemIds($id);
        $maxId = 0;
        foreach ($servicesBefore as $s) {
            if (isset($s['id']) && is_numeric($s['id']) && $s['id'] > $maxId) $maxId = $s['id'];
        }
        foreach ($reservedIds as $rid) {
            if ($rid > $maxId) $maxId = $rid;
        }
        $newId = $maxId + 1;
        while (isset($reservedIds[$newId])) { $newId++; }

        $sizeLines = [];
        foreach ($sizeDetails as $sd) {
            $label = !empty($sd['name']) ? $sd['name'] . ' (' . $sd['size'] . ')' : $sd['size'] . ': ' . $sd['qty'];
            $sizeLines[] = $label;
        }

        $item = [
            'id' => $newId,
            'name' => $productName,
            'productType' => in_array($productType, ['fullsublimation', 'garment', 'print_only'], true) ? $productType : 'cutting',
            'quantity' => $totalQty,
            'unitPrice' => $unitPrice,
            'totalPrice' => $itemTotal,
            'department' => $saleDeptCode,
            'sizeDetails' => $sizeDetails,
        ];

        // (2026-12-15, Andrew) LONG-TERM FIX — pareho sa addProduct(): i-save ang
        // date_needed / project_name / notes sa reprocess item. Dati blangko rin
        // sila pagkatapos ng reprocess approval.
        $__rSfIn = is_array($sublimationForm) ? $sublimationForm : [];
        $__rDate = trim((string) $request->input(
            'date_needed',
            $request->input('dateNeeded', $__rSfIn['dateNeeded'] ?? '')
        ));
        if ($__rDate !== '') {
            $item['date_needed'] = $__rDate;
        }
        $__rProj = trim((string) ($request->input('project_name') ?: ($__rSfIn['projectName'] ?? '')));
        if ($__rProj !== '') {
            $item['project_name'] = $__rProj;
        }
        $__rNotes = trim((string) ($request->input('notes') ?: ($request->input('description') ?: ($__rSfIn['description'] ?? ''))));
        if ($__rNotes !== '') {
            $item['notes'] = $__rNotes;
        }

        // ── GARMENT reprocess item (iPrint / Consol) ──────────────────────
        if (in_array($productType, ['garment', 'print_only'], true)) {
            $item['printing'] = $request->input('printing', []);
            // print_only: customer supplies the garment — walang garment rows/roster
            if ($productType === 'garment') {
                $item['sizesWithNames'] = $request->input('sizesWithNames', []);
                $item['subItems'] = $request->input('subItems', []);
            }
            if ($request->filled('project_name')) {
                $item['project_name'] = $request->input('project_name');
            }
            $gMockup = $request->input('mockup', '');
            if (is_string($gMockup) && $gMockup !== '') {
                $saved = $this->saveDataUrlImage($gMockup, 'mockup_' . $id . '_' . $newId . '_' . time(), 'uploads/mockups');
                $item['mockupUrl'] = $saved;
                $item['mockup'] = $saved;
            }
        }

        if ($sublimationForm && is_array($sublimationForm)) {
            $normalized = $sublimationForm;
            if (!isset($normalized['garment']) && !empty($normalized['garmentType'])) {
                $normalized['garment'] = ['name' => $normalized['garmentType'], 'id' => $normalized['garmentId'] ?? ''];
            }
            unset($normalized['garmentType'], $normalized['garmentId']);
            if (!isset($normalized['specifications']) && isset($normalized['specs'])) $normalized['specifications'] = $normalized['specs'];
            unset($normalized['specs']);
            if (!isset($normalized['fabric']) || is_string($normalized['fabric'])) {
                $fabricStr = (isset($normalized['fabric']) && is_string($normalized['fabric'])) ? $normalized['fabric'] : '';
                $normalized['fabric'] = ['name' => $fabricStr, 'id' => $normalized['fabricId'] ?? ''];
            }
            unset($normalized['fabricId']);

            $hasNamedSizes = false;
            if (!empty($normalized['sizes'])) {
                foreach ($normalized['sizes'] as $s) { if (!empty($s['name'])) { $hasNamedSizes = true; break; } }
            }
            if ($hasNamedSizes && empty($normalized['roster'])) {
                $normalized['roster'] = [];
                foreach ($normalized['sizes'] as $s) {
                    $entry = ['name' => $s['name'] ?? '', 'size' => $s['size'] ?? '', 'number' => $s['number'] ?? 1, 'qty' => $s['qty'] ?? 1];
                    if (!empty($s['columns'])) $entry['columns'] = $s['columns'];
                    $normalized['roster'][] = $entry;
                }
            }
            if (!empty($normalized['mockupUrl'])) $normalized['mockup'] = $normalized['mockupUrl'];
            unset($normalized['unitPrice'], $normalized['totalQty'], $normalized['totalPrice']);
            unset($normalized['rosterMode'], $normalized['mockupData'], $normalized['mockupDataStripped']);

            // Normalize size entries: ensure BOTH 'qty' and 'quantity' keys exist
            // (forms/views may read either key — prevents "SMALL ×0" display bugs)
            if (!empty($normalized['sizes']) && is_array($normalized['sizes'])) {
                foreach ($normalized['sizes'] as $_i => $_sz) {
                    if (is_array($_sz)) {
                        $_q = $_sz['qty'] ?? $_sz['quantity'] ?? null;
                        if ($_q !== null) {
                            $normalized['sizes'][$_i]['qty'] = (int) $_q;
                            $normalized['sizes'][$_i]['quantity'] = (int) $_q;
                        }
                    }
                }
            }

            $item['sublimationForm'] = $normalized;
            if (empty($item['sublimationForm']['sizes'])) $item['sublimationForm']['sizes'] = implode(', ', $sizeLines);
            if (!empty($sublimationForm['specialPrice'])) $item['sublimationForm']['hasSpecialPrice'] = true;

            // Handle mockup image
            if (!empty($item['sublimationForm']['mockupData'])) {
                $mockupData = $item['sublimationForm']['mockupData'];
                if (is_string($mockupData) && preg_match('/^data:image\/(\w+);base64,/', $mockupData, $matches)) {
                    $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
                    $base64 = substr($mockupData, strpos($mockupData, ',') + 1);
                    $decoded = base64_decode($base64);
                    if ($decoded !== false) {
                        $opt = ImageOptimizer::optimizeBinary($decoded);
                        if ($opt !== null) { [$ext, $decoded] = $opt; }
                        $filename = 'mockup_' . $id . '_' . $newId . '_' . time() . '.' . $ext;
                        $subdir = 'uploads/mockups';
                        $dir = public_path($subdir);
                        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
                        file_put_contents($dir . '/' . $filename, $decoded);
                        $item['sublimationForm']['mockupUrl'] = asset($subdir . '/' . $filename);
                        $item['sublimationForm']['mockupDataStripped'] = true;
                        unset($item['sublimationForm']['mockupData']);
                    } else {
                        $item['sublimationForm']['mockupDataStripped'] = true;
                        unset($item['sublimationForm']['mockupData']);
                    }
                } else {
                    $item['sublimationForm']['mockupUrl'] = $mockupData;
                    unset($item['sublimationForm']['mockupData']);
                }
            }
        } else {
            $item['sublimationForm'] = ['sizes' => implode(', ', $sizeLines)];
        }

        // services_after = just the new item (replaces old services completely)
        $servicesAfter = [$item];

        $totalBefore = $sale->total_amount;
        // Item total para sa change totals — dapat kasama ang PRINTING (printSubtotal),
        // hindi lang ang totalPrice. Kung hindi, bumababa ang total pag nagdagdag ng item
        // (Andrew 2026-11-12: 5150 -> 2220 kahit nag-add). print_only: totalPrice na ang print.
        $__svcTotal = function ($svc) {
            $base = floatval($svc['totalPrice'] ?? $svc['unitPrice'] ?? 0);
            $print = (($svc['productType'] ?? '') === 'print_only') ? 0 : floatval($svc['printing']['printSubtotal'] ?? 0);
            return $base + $print;
        };
        $totalAfter = array_sum(array_map($__svcTotal, $servicesAfter));

        $summary = 'Reprocess: ' . $productName . ' x' . $totalQty . ' (₱' . number_format($itemTotal, 2) . ') — old total: ₱' . number_format($totalBefore, 2);

        $user = auth()->user();
        [$__sbJson, $__saJson] = $this->encodeChangeServices($servicesBefore, $servicesAfter, (int) $id);
        $changeId = \DB::table('prototype_sale_changes')->insertGetId([
            'sale_id' => $id,
            'services_before' => $__sbJson,
            'services_after' => $__saJson,
            'total_before' => $totalBefore,
            'total_after' => $totalAfter,
            'deposit_before' => $sale->deposit_paid ?? 0,
            'deposit_after' => $sale->deposit_paid ?? 0,
            'change_summary' => $summary,
            'status' => 'pending',
            'type' => 'reprocess',
            'submitted_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $id,
            'user_id' => $user->id,
            'action' => 'reprocess_pending',
            'description' => $summary . ' — awaiting manager approval',
            'details' => json_encode(['change_id' => $changeId, 'total_before' => $totalBefore, 'total_after' => $totalAfter]),
            'created_at' => now(),
        ]);

        // (2026-12-11, Andrew) iPrint Manager sa sariling dept: auto-approve agad.
        $this->autoApproveForDeptManager($changeId, \App\Models\PrototypeSale::find($id));
        $__autoOk2 = \DB::table('prototype_sale_changes')->where('id', $changeId)->value('status') === 'approved';

        return response()->json([
            'success' => true,
            'message' => $__autoOk2
                ? 'Reprocess approved and applied.'
                : 'Reprocess submitted! Waiting for Manager approval. Old services will be replaced upon approval.',
            'auto_approved' => $__autoOk2,
            'change_id' => $changeId,
        ]);
    }

public function printSlip(string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            abort(404);
        }
        
                // Class Production Manager: only Class department sales (department_id = 4)
        $user = auth()->user();
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }
$services = json_decode($sale->services, true);
        if (!is_array($services)) {
            $services = [];
        }
        
        return view('sales.prototype.print-slip', compact('sale', 'services'));
    }

    /**
     * Generate and download print slip as PDF.
     */
    /**
     * Normalize/compress a base64-encoded mockup image for PDF embedding.
     * - Converts WebP (and other non-JPEG/PNG formats) to JPEG so DomPDF renders them.
     * - Rescales large images to max 800px and saves as JPEG 70% quality.
     */
    private function compressMockupImage(string $dataUrl): string
    {
        if (!str_starts_with($dataUrl, 'data:image/')) {
            return $dataUrl; // not a data URL, keep as-is
        }
        
        // Extract base64 data
        if (!preg_match('#^data:image/(\w+);base64,(.+)$#', $dataUrl, $m)) {
            return $dataUrl;
        }
        $ext = strtolower($m[1]);
        $base64 = $m[2];
        $rawData = base64_decode($base64, true);
        if ($rawData === false || strlen($rawData) < 50000) {
            // Tiny/invalid image: if it's WebP, still try to convert (DomPDF can't render WebP)
            if ($ext === 'webp') {
                $img = @imagecreatefromstring($rawData ?: '');
                if ($img) {
                    ob_start();
                    imagejpeg($img, null, 80);
                    $jpg = ob_get_clean();
                    imagedestroy($img);
                    if ($jpg) {
                        return 'data:image/jpeg;base64,' . base64_encode($jpg);
                    }
                }
            }
            return $dataUrl;
        }

        // Always convert WebP to JPEG regardless of size (DomPDF WebP support is unreliable)
        if ($ext === 'webp') {
            $img = @imagecreatefromstring($rawData);
            if ($img) {
                ob_start();
                imagejpeg($img, null, 80);
                $jpg = ob_get_clean();
                imagedestroy($img);
                if ($jpg) {
                    return 'data:image/jpeg;base64,' . base64_encode($jpg);
                }
            }
            return $dataUrl;
        }
        
        // Only compress other images larger than 500KB
        if (strlen($rawData) < 512000) {
            return $dataUrl;
        }
        
        // Create GD image from source
        $img = @imagecreatefromstring($rawData);
        if (!$img) {
            return $dataUrl;
        }
        
        $origW = imagesx($img);
        $origH = imagesy($img);
        $maxDim = 800;
        
        // Resize only if larger than maxDim
        if ($origW <= $maxDim && $origH <= $maxDim) {
            imagedestroy($img);
            return $dataUrl;
        }
        
        $ratio = min($maxDim / $origW, $maxDim / $origH);
        $newW = (int)round($origW * $ratio);
        $newH = (int)round($origH * $ratio);
        
        $resized = imagecreatetruecolor($newW, $newH);
        // Preserve transparency for PNG
        if ($ext === 'png') {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
        }
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
        imagedestroy($img);
        
        ob_start();
        imagejpeg($resized, null, 70);
        $compressed = ob_get_clean();
        imagedestroy($resized);
        
        return 'data:image/jpeg;base64,' . base64_encode($compressed);
    }

    /**
     * Safety net: if a sale's services/mockup_images still hold inline base64
     * mockups (legacy posts, raw DB writes), move them to storage files and
     * store the /storage/... URL instead. Idempotent + fully wrapped so it can
     * never break the calling request.
     */
    private function externalizeSaleMockups($saleId): void
    {
        try {
            $row = \DB::table('prototype_sales')
                ->select('id', 'services', 'mockup_images')
                ->find($saleId);
            if (!$row) {
                return;
            }

            $update = [];
            [$svc, $ch1] = \App\Support\MockupStorage::externalizeJson($row->services, (int) $saleId, 'services');
            if ($ch1) {
                $update['services'] = $svc;
            }
            [$mks, $ch2] = \App\Support\MockupStorage::externalizeJson($row->mockup_images, (int) $saleId, 'mockup_images');
            if ($ch2) {
                $update['mockup_images'] = $mks;
            }

            if (!empty($update)) {
                \DB::table('prototype_sales')->where('id', $saleId)->update($update);
            }
        } catch (\Throwable $e) {
            \Log::warning('externalizeSaleMockups failed for sale ' . $saleId . ': ' . $e->getMessage());
        }
    }

    public function printSlipPdf(string $id, Request $request)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            abort(404);
        }
        
                // Class Production Manager: only Class department sales (department_id = 4)
        $user = auth()->user();
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }
$services = json_decode($sale->services, true);
        if (!is_array($services)) {
            $services = [];
        }
        
        // Filter by selected item indices (comma-separated, e.g. ?items=0,1)
        $selectedItems = $request->query('items');
        if ($selectedItems !== null) {
            $indices = array_map('intval', explode(',', $selectedItems));
            $filtered = [];
            foreach ($indices as $idx) {
                if (isset($services[$idx])) {
                    $filtered[] = $services[$idx];
                }
            }
            if (!empty($filtered)) {
                $services = $filtered;
            }
        }
        
        // Mockups for the PDF must be inline data URIs: DomPDF runs with
        // isRemoteEnabled = false, so /storage/... URLs would render broken.
        // Resolve stored files back to data URIs, then compress.
        foreach ($services as &$svc) {
            if (isset($svc['sublimationForm']) && is_array($svc['sublimationForm'])) {
                $sf = &$svc['sublimationForm'];
                if (!empty($sf['mockupUrl'])) {
                    $sf['mockupUrl'] = $this->compressMockupImage(\App\Support\MockupStorage::toPdfSrc($sf['mockupUrl']));
                }
                if (!empty($sf['mockup'])) {
                    $sf['mockup'] = $this->compressMockupImage(\App\Support\MockupStorage::toPdfSrc($sf['mockup']));
                }
                unset($sf);
            }

            // GARMENT item (iPrint/Consol): mockup nasa item mismo, hindi sa
            // sublimationForm. DomPDF has isRemoteEnabled=false, kaya kailangan
            // i-inline as data URI kung hindi putol na image sa PDF.
            if (in_array(($svc['productType'] ?? ''), ['garment', 'print_only'], true)) {
                // Mockup shape: {name, dataUrl: "/storage/..."} o plain URL/path.
                $rawMk = $svc['mockupUrl'] ?? $svc['mockup'] ?? null;
                $mkPath = null;
                if (is_array($rawMk)) {
                    $mkPath = $rawMk['dataUrl'] ?? $rawMk['url'] ?? $rawMk['path'] ?? null;
                } elseif (is_string($rawMk)) {
                    $mkPath = $rawMk;
                }
                if (is_string($mkPath) && $mkPath !== '') {
                    $svc['mockupUrl'] = $this->compressMockupImage(\App\Support\MockupStorage::toPdfSrc($mkPath));
                }
                unset($svc['mockup']);
            }
        }
        unset($svc);
        
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('sales.prototype.print-slip', compact('sale', 'services') + ['pdfMode' => true]);
        $pdf->setPaper('A4', 'landscape');
        
        $itemLabel = count($services) === 1 ? \Illuminate\Support\Str::slug(end($services)['name'] ?? 'item') : '';
        $filename = $sale->sales_number . ($itemLabel ? '-' . $itemLabel : '') . '-print-slip.pdf';
        return $pdf->download($filename);
    }

    /**
     * Get or auto-generate production checklist for a sale.
     */
    public function getProductionChecklist(string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

                // Class Production Manager: only Class department sales (department_id = 4)
        $user = auth()->user();
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }
        $services = json_decode($sale->services, true) ?: [];

        // Determine which items are "additional" (added later via Add Product / change requests).
        // Those belong on the Additional Production Slip; the MAIN slip shows original add-to-cart items only.
        $allChanges = \DB::table('prototype_sale_changes')
            ->where('sale_id', $id)
            ->get()
            ->sortBy('created_at')
            ->values();

        $originalItemIds = [];
        $reprocessedItemIds = [];
        if ($allChanges->isNotEmpty()) {
            $firstChange = $allChanges->first();
            $firstBefore = json_decode($firstChange->services_before, true) ?: [];
            $originalItemIds = array_column($firstBefore, 'id');
            foreach ($allChanges as $c) {
                if (($c->type ?? '') === 'reprocess' && $c->status === 'approved') {
                    $after = json_decode($c->services_after, true) ?: [];
                    foreach ($after as $a) {
                        if (!empty($a['id'])) $reprocessedItemIds[] = $a['id'];
                    }
                }
            }
        }
        // Only classify items as "additional" when the sale has change history.
        // Sales with NO changes (e.g. multiple add-to-cart items at creation) have all-original items.
        $additionalIds = [];
        if ($allChanges->isNotEmpty()) {
            foreach ($services as $item) {
                $itemId = $item['id'] ?? null;
                if ($itemId && !in_array($itemId, $originalItemIds) && !in_array($itemId, $reprocessedItemIds)) {
                    $additionalIds[$itemId] = true;
                }
            }
        }

        // Build spec parts map (same as print-slip.blade.php)
        $specPartsMap = [
            'neckRibbingColor' => 'Neck Ribbing', 'neckTape' => 'Neck Tape', 'cuffs' => 'Cuffs',
            'slit' => 'Slit', 'pocket' => 'Pocket', 'collar' => 'Collar', 'neckShape' => 'Neck Shape',
            'cutType' => 'Cut Type', 'inner' => 'Inner', 'buttonColor' => 'Button',
            'zipperColor' => 'Zipper', 'innerStr' => 'Inner String', 'jersey' => 'Jersey',
            'defaultDesign' => 'Design', 'armsleeve' => 'Arm Sleeve', 'shoulder' => 'Shoulder',
            'sizeLabel' => 'Size Label'
        ];

        // Collect ALL original sublimation items (add-to-cart items) — each becomes its own slip card.
        // No more `break` after the first one.
        $slips = [];
        foreach ($services as $si => $item) {
            $itemId = $item['id'] ?? null;
            if ($itemId && isset($additionalIds[$itemId])) continue; // additional -> separate slip

            // GARMENT item (iPrint / Consol): walang sublimationForm, kaya dati
            // blanko ang buong Production Slip. Buuin mula sa printing /
            // sizesWithNames / subItems.
            if (!isset($item['sublimationForm'])) {
                if (($item['productType'] ?? '') === 'garment') {
                    $slips[] = $this->buildGarmentSlip($item, count($slips));
                }
                continue;
            }

            // (2026-11-26, sale 797) Ang GARMENT item na dumaan sa Reprocess/Add Product
            // ay may `sublimationForm` PERO sizes lang ang laman nito (walang garment,
            // specifications, parts, roster, projectName). Dati, dito ito napupunta sa
            // sublimation branch -> partRows=[], roster=[], sizes=["KRIZ (XL), KEN (XL)"]
            // bilang ISANG string entry -> BLANKO ang production slip kahit may
            // sizesWithNames / subItems / printing ang item.
            // Kapag productType=garment at WALANG tunay na spec content sa
            // sublimationForm, gamitin ang buildGarmentSlip() (printing +
            // sizesWithNames + subItems) -- parehong ginagamit ng Add-on Slip.
            if (($item['productType'] ?? '') === 'garment') {
                $__sf = is_array($item['sublimationForm'] ?? null) ? $item['sublimationForm'] : [];
                $__hasSpec = !empty($__sf['garment']['name'])
                    || !empty($__sf['specifications'])
                    || !empty($__sf['parts'])
                    || !empty($__sf['roster'])
                    || !empty($__sf['projectName']);
                if (!$__hasSpec) {
                    $__g = $this->buildGarmentSlip($item, count($slips));
                    // Kung may naka-lista naming sa sublimationForm.sizes
                    // (e.g. "KRIZ (XL), KEN (XL), FAH (XL)"), ipakita sa Description
                    // para hindi mawala ang impormasyon -- display only.
                    if (empty($__g['allRosters']) && !empty($__sf['sizes'])) {
                        $__line = is_array($__sf['sizes']) ? implode(', ', array_map('strval', $__sf['sizes'])) : (string) $__sf['sizes'];
                        if (trim($__line) !== '' && trim((string) $__g['description']) === '') {
                            $__g['description'] = $__line;
                        }
                    }
                    $slips[] = $__g;
                    continue;
                }
            }

            $sf = $item['sublimationForm'];
            // (2026-11-25) Garment/Grab orders (582, 619, 642, 745, 758) carry a STRING
            // `sizes` ("YALEX BLACK M (M), ...") instead of an array, at wala ring
            // specifications/parts. Dati ito ay nag-500 sa "foreach() argument must be
            // of type array|object" — kaya "Failed to load" ang Additional Slip.
            foreach (['roster', 'sizes', 'parts', 'specifications', 'specs'] as $__k) {
                if (isset($sf[$__k]) && !is_array($sf[$__k])) {
                    $sf[$__k] = [];
                }
            }
            $specs = $sf['specifications'] ?? [];
            $partRows = [];
            $garmentName = $sf['garment']['name'] ?? '';
            $partsAdded = $sf['parts'] ?? [];

            if ($garmentName) {
                $partRows[] = ['part' => 'Garment', 'detail' => $garmentName];
            }
            foreach ($specPartsMap as $key => $label) {
                $val = $specs[$key] ?? '';
                if ($val) {
                    $partRows[] = ['part' => $label, 'detail' => $val];
                }
            }
            if (!empty($partsAdded)) {
                $partDetails = implode(', ', array_map(function($p) { return $p['name'] ?? ''; }, $partsAdded));
                if ($partDetails) {
                    $partRows[] = ['part' => 'Parts Added', 'detail' => $partDetails];
                }
            }

            // Roster data — from this item only
            $allRosters = $sf['roster'] ?? [];
            $sizes = $sf['sizes'] ?? [];

            // Kapag walang `roster` pero may `columns` ang sizes (Excel import na
            // POSITION ang unang column at walang pangalan ng tao), buuin ang
            // roster mula sa sizes — para lumabas ang POSITION sa production slip
            // imbes na Size/Quantity lang. (sale 678, 2026-11-19)
            if (empty($allRosters)) {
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
                        $allRosters[] = [
                            'name' => $s['name'] ?? $posVal,
                            'size' => $s['size'] ?? '',
                            'number' => $s['qty'] ?? $s['quantity'] ?? 1,
                            'qty' => $s['qty'] ?? $s['quantity'] ?? 1,
                            'columns' => $hasCols ? $s['columns'] : [],
                        ];
                    }
                }
            }

            // Total QTY for THIS product only (avoids pulling in additional-order quantities)
            $totalQty = 0;
            foreach ($sizes as $s) {
                $totalQty += intval($s['quantity'] ?? $s['qty'] ?? 0);
            }
            if ($totalQty === 0) {
                foreach ($allRosters as $r) {
                    $totalQty += intval($r['qty'] ?? $r['number'] ?? 1);
                }
            }

            // Mockup for THIS product
            $mockup = $sf['mockup'] ?? null;
            $mockupUrl = $mockup ? (is_string($mockup) ? $mockup : (is_array($mockup) && !empty($mockup[0]['url']) ? $mockup[0]['url'] : null)) : null;

            $slips[] = [
                'product' => count($slips),
                'itemId' => $item['id'] ?? null,
                'itemName' => $item['name'] ?? ('Product #' . (count($slips) + 1)),
                'projectName' => $sf['projectName'] ?? '',
                'description' => $sf['description'] ?? '',
                'fabric' => $sf['fabric']['name'] ?? '',
                'designer' => $sf['designer'] ?? '',
                'totalQty' => $totalQty,
                'dateNeeded' => $sf['dateNeeded'] ?? '',
                'knitted' => $this->knittedLabels($specs ?? []),
                'partRows' => $partRows,
                'allRosters' => $allRosters,
                'sizes' => $sizes,
                'hasRoster' => !empty($allRosters),
                'mockupUrl' => $mockupUrl,
            ];
        }

        // Fallback: no sublimation items at all
        if (empty($slips)) {
            $slips[] = [
                'product' => 0,
                'itemId' => null,
                'itemName' => '',
                'projectName' => '',
                'description' => '',
                'fabric' => '',
                'designer' => '',
                'totalQty' => 0,
                'dateNeeded' => '',
                'knitted' => [],
                'partRows' => [],
                'allRosters' => [],
                'sizes' => [],
                'hasRoster' => false,
                'mockupUrl' => null,
            ];
        }

        // Customer info
        $customerName = $sale->customer_name ?? '';
        $salesNumber = $sale->sales_number ?? '';
        $salesAgent = $sale->sales_agent_name ?? '';
        $notes = $services[0]['notes'] ?? '';

        // Build checklist items for ALL products (each item tagged with its product index)
        $checklist = \App\Models\ProductionChecklist::where('sale_id', $id)->first();

        $expectedItems = [];
        foreach ($slips as $slip) {
            $p = $slip['product'];
            foreach ($slip['partRows'] as $pi) {
                $expectedItems[] = [
                    'type' => 'part',
                    'product' => $p,
                    'label' => $pi['part'] . ': ' . $pi['detail'],
                    'value' => '',
                    'status' => 'pending',
                ];
            }
            foreach ($slip['allRosters'] as $r) {
                $expectedItems[] = [
                    'type' => 'roster',
                    'product' => $p,
                    'label' => $r['name'] ?? 'Unknown',
                    'value' => ($r['size'] ?? '') . ' ×' . ($r['number'] ?? 1),
                    'status' => 'pending',
                ];
            }
            foreach ($slip['sizes'] as $s) {
                $expectedItems[] = [
                    'type' => 'size',
                    'product' => $p,
                    'label' => ($s['size'] ?? 'Size') . ' ×' . ($s['quantity'] ?? $s['qty'] ?? 0),
                    'value' => '',
                    'status' => 'pending',
                ];
            }
        }

        if (!$checklist) {
            $checklist = \App\Models\ProductionChecklist::create([
                'sale_id' => $id,
                'items' => $expectedItems,
            ]);
        } else {
            // Rebuild items from all slips while preserving existing status/GA/QA flags.
            // Matching key is type|label|product PLUS an occurrence counter, so DUPLICATE
            // labels (e.g. repeated per-piece sizes "SMALL ×1") stay distinct per row
            // instead of collapsing onto one another (which lost/moved the GA/QA ticks).
            $oldItems = is_array($checklist->items) ? $checklist->items : [];
            $merged = $this->mergeChecklistItems($expectedItems, $oldItems);
            if (json_encode($merged) !== json_encode($oldItems)) {
                $checklist->items = $merged;
                $checklist->save();
            }
        }

        // Lazy-migrate legacy sale-level ga_notes into per-product comments (first product)
        if (empty($checklist->product_comments) && !empty($checklist->ga_notes)) {
            $legacy = json_decode($checklist->ga_notes, true);
            if (is_array($legacy) && count($legacy) > 0 && isset($slips[0]['itemId']) && $slips[0]['itemId'] !== null) {
                $map = [(string) $slips[0]['itemId'] => $legacy];
                $checklist->product_comments = json_encode($map);
                $checklist->ga_notes = '';
                $checklist->save();
            }
        }

        // Build mockupImages with fallback (kept for backward compat / print slip)
        $mockupImages_final = [];
        $mockupsRaw_svc = is_string($sale->mockup_images) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
        if (!empty($mockupsRaw_svc)) {
            $mockupImages_final = $mockupsRaw_svc;
        } else {
            foreach ($slips as $slip) {
                if (!empty($slip['mockupUrl'])) {
                    $mockupImages_final = [[
                        'name' => ($slip['projectName'] ?: 'mockup') . '-mockup.png',
                        'url' => $slip['mockupUrl'],
                        'type' => 'sublimation'
                    ]];
                    break;
                }
            }
        }

        // Shared sale-level fields (attached to each slip for the frontend)
        foreach ($slips as &$slip) {
            $slip['salesNumber'] = $salesNumber;
            $slip['agent'] = $salesAgent;
            $slip['customer'] = $customerName;
            $slip['notes'] = $notes;
        }
        unset($slip);

        return response()->json([
            'checklist' => [
                'sale_id' => $checklist->sale_id,
                'id' => $checklist->id,
                'items' => $checklist->items ?? [],
                'ga_done' => $checklist->ga_done,
                'ga_done_at' => $checklist->ga_done_at ? $checklist->ga_done_at->toISOString() : null,
                'ga_notes' => $checklist->ga_notes,
                'additional_comments' => $checklist->additional_comments,
                'product_comments' => $checklist->product_comments ?? null,
                'qa1_done' => $checklist->qa1_done,
                'qa1_done_at' => $checklist->qa1_done_at ? $checklist->qa1_done_at->toISOString() : null,
                'qa1_notes' => $checklist->qa1_notes,
                'press_done' => $checklist->press_done,
                'press_done_at' => $checklist->press_done_at ? $checklist->press_done_at->toISOString() : null,
                'qa2_done' => $checklist->qa2_done,
                'qa2_done_at' => $checklist->qa2_done_at ? $checklist->qa2_done_at->toISOString() : null,
                'qa2_notes' => $checklist->qa2_notes,
            ],
            'slips' => $slips,
            // Department of this sale — frontend uses it to gate Class-only UI
            // (parts counting buttons FRT/BCK/LS/RS live on Class full sublimation only).
            'department_id' => (int) ($sale->department_id ?? 0),
            // Backward compat: first slip kept as `slip`
            'slip' => $slips[0] ?? [],
        ]);
    }

    /**
     * Save production checklist status updates.
     */
    /**
     * Get production checklist showing ALL products (not just first one).
     * Used by the "Additional Production Slip" tab on kanban.
     */
    /**
     * Merge freshly-rebuilt checklist items with previously-saved items so user ticks
     * (status / GA / QA1 / QA2) survive a rebuild. Matching key =
     * type|label|product PLUS an occurrence counter, so DUPLICATE labels (e.g. repeated
     * per-piece sizes "SMALL ×1") stay distinct per row instead of collapsing onto one
     * another (which silently lost / moved the GA-QA ticks on reload).
     */
    private function mergeChecklistItems(array $expectedItems, array $oldItems): array
    {
        $oldMap = [];
        $oldSeen = [];
        foreach ($oldItems as $oi) {
            $base = ($oi['type'] ?? '') . '|' . ($oi['label'] ?? '') . '|' . ($oi['product'] ?? 0);
            $occ = ($oldSeen[$base] ?? 0) + 1;
            $oldSeen[$base] = $occ;
            $oldMap[$base . '#' . $occ] = $oi;
        }
        $merged = [];
        $newSeen = [];
        foreach ($expectedItems as $ni) {
            $base = ($ni['type'] ?? '') . '|' . ($ni['label'] ?? '') . '|' . ($ni['product'] ?? 0);
            $occ = ($newSeen[$base] ?? 0) + 1;
            $newSeen[$base] = $occ;
            $key = $base . '#' . $occ;
            if (isset($oldMap[$key])) {
                $oi = $oldMap[$key];
                $ni['status'] = $oi['status'] ?? ($ni['status'] ?? 'pending');
                if (isset($oi['ga_done'])) $ni['ga_done'] = $oi['ga_done'];
                if (isset($oi['qa1_done'])) $ni['qa1_done'] = $oi['qa1_done'];
                if (isset($oi['qa2_done'])) $ni['qa2_done'] = $oi['qa2_done'];
                // Bilang ng tapos (QA1/QA2) — dapat hindi rin mawala sa rebuild.
                if (isset($oi['qa1_count'])) $ni['qa1_count'] = $oi['qa1_count'];
                if (isset($oi['qa2_count'])) $ni['qa2_count'] = $oi['qa2_count'];
            }
            $merged[] = $ni;
        }
        return $merged;
    }

    /**
     * Collect the ADDITIONAL products (items added after the original order via approved
     * change requests) as enriched "product cards" for the Additional Production Slip.
     */
    /**
     * Reserved item IDs for a sale: every id already present in ANY of its change
     * requests (pending or approved). Used when generating a new item id so two
     * concurrent pending requests can't pick the same id (collision bug, #277).
     */
    /**
     * I-encode ang services_before/services_after para sa prototype_sale_changes,
     * pero i-externalize muna ang anumang inline base64 mockup (Andrew 2026-12-27).
     * Dahilan: may mga row na umabot ng 25MB bawat isa -> kapag kinarga ng page
     * (kanban, /sales/team) ay na-e-exhaust ang 256MB limit -> 500.
     * Dito sa write path hinaharangan, para hindi na muling makapasok.
     *
     * @return array{0: string, 1: string}
     */
    private function encodeChangeServices($servicesBefore, $servicesAfter, int $saleId): array
    {
        $before = is_string($servicesBefore) ? $servicesBefore : json_encode($servicesBefore);
        $after  = is_string($servicesAfter)  ? $servicesAfter  : json_encode($servicesAfter);

        try {
            [$before] = \App\Support\MockupStorage::externalizeJson($before, $saleId, 'change-before');
            [$after]  = \App\Support\MockupStorage::externalizeJson($after, $saleId, 'change-after');
        } catch (\Throwable $e) {
            // Huwag ipabagsak ang change request kung bigo ang externalize.
            \Log::warning('encodeChangeServices externalize failed: ' . $e->getMessage(), ['sale_id' => $saleId]);
        }

        return [(string) $before, (string) $after];
    }

    /** Synthetic stage-filter value para sa "May Backjob" option (Andrew 2026-12-28). */
    public const STAGE_FILTER_BACKJOB = '__BACKJOB__';

    /**
     * Sale IDs na may ACTIVE backjob comment (hindi deleted, hindi pa done/verified).
     * Kaparehong rule ng $backjobStatusSaleIds sa manager list — iisang basehan.
     * Read-only; mura (ids lang ang ibinabalik).
     *
     * @return array<int>
     */
    private function activeBackjobSaleIds(bool $includeFreebie = false): array
    {
        $ids = [];
        $checklists = \App\Models\ProductionChecklist::where(function ($q) {
            $q->whereNotNull('ga_notes')->where('ga_notes', '!=', '')
              ->orWhereNotNull('additional_comments')->where('additional_comments', '!=', '')
              ->orWhereNotNull('product_comments')->where('product_comments', '!=', '');
        })->get(['sale_id', 'ga_notes', 'additional_comments', 'product_comments']);

        $hasOpen = function ($comments): bool {
            foreach ((array) $comments as $c) {
                if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) {
                    return true;
                }
            }
            return false;
        };

        foreach ($checklists as $chk) {
            $sid = (int) $chk->sale_id;
            $hit = $hasOpen(json_decode($chk->ga_notes ?? '', true) ?: []);
            if (!$hit) {
                foreach ((array) (json_decode($chk->additional_comments ?? '', true) ?: []) as $comments) {
                    if ($hasOpen($comments)) { $hit = true; break; }
                }
            }
            if (!$hit) {
                foreach ((array) (json_decode($chk->product_comments ?? '', true) ?: []) as $comments) {
                    if ($hasOpen($comments)) { $hit = true; break; }
                }
            }
            if ($hit) { $ids[$sid] = true; }
        }

        if ($includeFreebie) {
            foreach (\DB::table('freebie_slips')->where('status', 'open')->pluck('sale_id') as $fs) {
                $ids[(int) $fs] = true;
            }
        }

        return array_keys($ids);
    }

    private function reservedItemIds($saleId): array
    {
        $reserved = [];
        $rows = \DB::table('prototype_sale_changes')
            ->where('sale_id', $saleId)
            ->get(['services_after']);
        foreach ($rows as $row) {
            $items = json_decode($row->services_after ?? '[]', true) ?: [];
            foreach ($items as $it) {
                if (isset($it['id']) && is_numeric($it['id'])) {
                    $reserved[(int) $it['id']] = true;
                }
            }
        }
        return $reserved;
    }

    private function collectAdditionalProducts($allChanges, array $services): array
    {
        // Item IDs introduced by an approved REPROCESS. A reprocess replaces the
        // ENTIRE services list, so an addition sharing one of these ids has been
        // superseded and must NOT leak onto the additional slip (collision #277).
        $reprocessedItemIds = [];
        foreach ($allChanges as $c) {
            if (($c->type ?? '') === 'reprocess' && ($c->status ?? '') === 'approved') {
                $after = json_decode($c->services_after, true) ?: [];
                foreach ($after as $a) {
                    if (!empty($a['id'])) $reprocessedItemIds[] = $a['id'];
                }
            }
        }

        // Approved changes that added products (services_after longer than services_before)
        $approvedChanges = $allChanges->filter(function ($c) {
            if (($c->status ?? '') !== 'approved') return false;
            $before = json_decode($c->services_before, true) ?: [];
            $after = json_decode($c->services_after, true) ?: [];
            return count($after) > count($before);
        })->sortByDesc('created_at');

        // Collect all ADDITIONAL items (items in services_after but NOT in services_before)
        $additionalItems = [];
        foreach ($approvedChanges as $change) {
            $before = json_decode($change->services_before, true) ?: [];
            $after = json_decode($change->services_after, true) ?: [];
            $beforeIds = array_column($before, 'id');
            foreach ($after as $item) {
                $iid = $item['id'] ?? null;
                if ($iid === null || in_array($iid, $beforeIds)) continue;
                // Superseded by a reprocess that took over this id — skip.
                if (in_array($iid, $reprocessedItemIds)) continue;
                $additionalItems[] = $item;
            }
        }

        $originalItemIds = [];
        $additionalFromServices = [];
        if ($allChanges->isNotEmpty()) {
            // Item IDs from the very first services_before = original items
            $firstChange = $allChanges->first();
            $firstBefore = json_decode($firstChange->services_before, true) ?: [];
            $originalItemIds = array_column($firstBefore, 'id');

            foreach ($services as $item) {
                $itemId = $item['id'] ?? null;
                // An item is additional only if: (a) its ID wasn't original, AND (b) it didn't come from a reprocess change
                if ($itemId && !in_array($itemId, $originalItemIds) && !in_array($itemId, $reprocessedItemIds)) {
                    $additionalFromServices[] = $item;
                }
            }
        }

        // Filter: only include items that still exist in current services (reprocess removes old items)
        $currentServiceIds = array_column($services, 'id');

        // Merge: items in current services take precedence over change request data (which can become stale)
        $allAdditional = [];
        $seenIds = [];
        foreach (array_merge($additionalFromServices, $additionalItems) as $item) {
            $itemId = $item['id'] ?? 0;
            if ($itemId && !in_array($itemId, $currentServiceIds)) {
                continue;
            }
            // Never surface an item whose id was taken over by an approved reprocess.
            if ($itemId && in_array($itemId, $reprocessedItemIds)) {
                continue;
            }
            if (!isset($seenIds[$itemId])) {
                $seenIds[$itemId] = true;
                $allAdditional[] = $item;
            }
        }

        // Build enriched product response (full CUSTOMER FORM SPECIFICATIONS format)
        $specPartsMap = [
            'neckRibbingColor' => 'Neck Ribbing', 'neckTape' => 'Neck Tape', 'cuffs' => 'Cuffs',
            'slit' => 'Slit', 'pocket' => 'Pocket', 'collar' => 'Collar', 'neckShape' => 'Neck Shape',
            'cutType' => 'Cut Type', 'inner' => 'Inner', 'buttonColor' => 'Button',
            'zipperColor' => 'Zipper', 'innerStr' => 'Inner String', 'jersey' => 'Jersey',
            'defaultDesign' => 'Design', 'armsleeve' => 'Arm Sleeve', 'shoulder' => 'Shoulder',
            'sizeLabel' => 'Size Label'
        ];

        $productCards = [];
        foreach ($allAdditional as $item) {
            $itemId = $item['id'] ?? null;
            $name = $item['name'] ?? 'Unknown Product';
            $qty = $item['quantity'] ?? 0;
            $price = $item['totalPrice'] ?? 0;
            $sf = $item['sublimationForm'] ?? [];

            // ── GARMENT item (iPrint / Consol) ────────────────────────
            // Walang sublimationForm ang garment items, kaya dati blanko ang
            // card sa Additional Production Slip. Gamitin ang buildGarmentSlip().
            // (2026-12-15, Andrew) Sale 1032: may `sublimationForm` ang garment
            // item PERO `{"sizes": "..."}` lang — walang laman na mockup. Kaya
            // na-skip ang buildGarmentSlip() at NAWALA ang mockup (hasMockup=false,
            // "talagang walang mockup?" ang tanong ni Andrew). Kapag ang mockup
            // ay nasa ITEM mismo (mockup / mockupUrl) at garment/print_only,
            // gamitin pa rin ang buildGarmentSlip — doon ito kinukuha.
            $__itemHasMockup = !empty($item['mockup']) || !empty($item['mockupUrl']);
            $__isGarmentish = in_array(($item['productType'] ?? ''), ['garment', 'print_only'], true);
            // (2026-12-15, Andrew) FALLBACK para sa lumang additional orders (hal.
            // sale 1032) na walang item-level date_needed/notes: kuhanin sa
            // sublimationForm, tapos sa MAIN item (original order) — para hindi
            // blangko ang DATE NEEDED / DESCRIPTION sa Additional Production Slip.
            // Read-only, hindi nagsusulat sa DB.
            if ($__isGarmentish) {
                if (empty($item['date_needed'])) {
                    $item['date_needed'] = $sf['dateNeeded']
                        ?? ($services[0]['date_needed'] ?? '')
                        ?? '';
                }
                if (empty($item['notes'])) {
                    $item['notes'] = $sf['description']
                        ?? ($services[0]['notes'] ?? '')
                        ?? '';
                }
                if (empty($item['project_name']) && !empty($sf['projectName'])) {
                    $item['project_name'] = $sf['projectName'];
                }
            }
            $__sfBlankForGarment = empty($sf) || (array_keys($sf) === ['sizes'] && $__itemHasMockup);
            if ($__sfBlankForGarment && $__isGarmentish) {
                $g = $this->buildGarmentSlip($item, count($productCards));
                $productCards[] = [
                    'item_id' => $itemId,
                    // (2026-12-15, Andrew) PROJECT sa slip: gamitin ang project_name
                    // ng item (hal. "Additional Order - KISHA") kaysa generic na
                    // "Garment Order" — para malinaw sa production kung aling
                    // project ang additional.
                    'name' => ($g['projectName'] ?? '') !== '' ? $g['projectName'] : $g['itemName'],
                    'quantity' => $g['totalQty'],
                    'totalPrice' => $price,
                    'fabric' => $g['fabric'],
                    'sizes' => $g['sizes'],
                    'roster' => $g['allRosters'],
                    'partRows' => $g['partRows'],
                    'hasMockup' => !empty($g['mockupUrl']),
                    'mockupUrl' => $g['mockupUrl'],
                    'description' => $g['description'],
                    'designer' => '',
                    'dateNeeded' => $g['dateNeeded'],
                    'rosterMode' => $g['hasRoster'],
                    'knitted' => [],
                ];
                continue;
            }

            $mockup = $sf['mockup'] ?? $sf['mockupData'] ?? $sf['mockupUrl'] ?? null;
            $rawFabric = $sf['fabric'] ?? '';
            $fabric = is_string($rawFabric) ? $rawFabric : ($rawFabric['name'] ?? '');
            $sizes = $sf['sizes'] ?? [];

            // (2026-11-25, sale 745) Ang `sizes` ay dapat ARRAY ng ['size'=>..,'quantity'=>..].
            // May mga naunang na-save na GARMENT order (582, 619, 642, 745, 758) kung saan
            // ang `sizes` ay isang STRING ng variant labels ("YALEX BLACK M (M), ...")
            // — dito nag-crash ang foreach() sa ibaba at "Failed to load" ang slip.
            if (is_string($sizes) && trim($sizes) !== '') {
                $sizes = [[
                    'size' => trim($sizes),
                    'price' => 0,
                    'quantity' => max(1, (int) ($sf['quantity'] ?? $it['quantity'] ?? 1)),
                ]];
            } elseif (!is_array($sizes)) {
                $sizes = [];
            }
            // Alisin ang mga hindi-array na entry para hindi sumabog ang loop.
            $sizes = array_values(array_filter($sizes, 'is_array'));

            // `roster` / `parts` / `specifications` / `specs` ay dapat array din.
            // (String na roster -> isang pangalan; string na specs/parts -> walang maayos
            //  na parse, kaya ituring na blangko imbes na sumabog.)
            if (isset($sf['roster']) && !is_array($sf['roster'])) {
                $sf['roster'] = (is_string($sf['roster']) && trim($sf['roster']) !== '')
                    ? [['name' => trim($sf['roster']), 'size' => '', 'number' => 1, 'qty' => 1]]
                    : [];
            }
            foreach (['parts', 'specifications', 'specs'] as $__k) {
                if (isset($sf[$__k]) && !is_array($sf[$__k])) {
                    $sf[$__k] = [];
                }
            }

            // Build partRows from specs — check both normalized and non-normalized keys
            $partRows = [];
            $garmentType = $sf['garmentType'] ?? '';
            $garmentName = $sf['garment']['name'] ?? '';
            $gName = $garmentType ?: $garmentName;
            if ($gName) {
                $partRows[] = ['part' => 'Garment', 'detail' => $gName];
            }
            $specs = $sf['specs'] ?? $sf['specifications'] ?? [];
            // Normalize spec keys → magandang label (pareho sa MAIN slip).
            // Ang additional orders ay may hilaw na keys ('neck tape', 'button color',
            // 'armsleeve'), kaya lumalabas na pangit/duplicate ang label. (sale 638, 2026-11-22)
            $specLabelNorm = [
                'necktape' => 'Neck Tape', 'necktaperibbing' => 'Neck Tape',
                'neckribbingcolor' => 'Neck Ribbing', 'cuffs' => 'Cuffs', 'slit' => 'Slit',
                'pocket' => 'Pocket', 'collar' => 'Collar', 'neckshape' => 'Neck Shape',
                'cuttype' => 'Cut Type', 'inner' => 'Inner', 'buttoncolor' => 'Button',
                'button' => 'Button', 'zippercolor' => 'Zipper', 'innerstr' => 'Inner String',
                'jersey' => 'Jersey', 'defaultdesign' => 'Design', 'armsleeve' => 'Arm Sleeve',
                'shoulder' => 'Shoulder', 'sizelabel' => 'Size Label',
            ];
            foreach ($specs as $label => $val) {
                $v = is_string($val) ? trim($val) : '';
                if ($v === '') continue;
                $key = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $label));
                $niceLabel = $specLabelNorm[$key] ?? ucwords(str_replace('_', ' ', (string) $label));
                $partRows[] = ['part' => $niceLabel, 'detail' => $v];
            }
            $partsAdded = $sf['parts'] ?? [];
            if (!empty($partsAdded)) {
                $partDetails = implode(', ', array_map(function($p) { return $p['name'] ?? ''; }, $partsAdded));
                if ($partDetails) {
                    $partRows[] = ['part' => 'Parts Added', 'detail' => $partDetails];
                }
            }

            // Use sublimateForm.roster if available (has full Excel columns), otherwise rebuild from sizes
            $rawRoster = $sf['roster'] ?? [];
            $roster = [];
            $cleanSizes = [];
            if (!empty($rawRoster)) {
                foreach ($rawRoster as $r) {
                    $entry = [
                        'name' => $r['name'] ?? '',
                        'backNumber' => $r['backNumber'] ?? $r['number'] ?? '',
                        'size' => $r['size'] ?? '',
                        'number' => $r['number'] ?? 1,
                        'qty' => $r['qty'] ?? 1,
                    ];
                    if (!empty($r['columns'])) {
                        $entry['columns'] = $r['columns'];
                    }
                    $roster[] = $entry;
                }
            } else {
                foreach ($sizes as $s) {
                    // Kapag walang `name` pero may `columns` (Excel import na POSITION/
                    // pangalan ang unang column), buuin pa rin ang roster row —
                    // para hindi mawala ang names sa Additional Production Slip.
                    // (sale 638 bug, 2026-11-22 Andrew)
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
                        $entry = [
                            'name' => $s['name'] ?? $posVal,
                            'backNumber' => $s['backNumber'] ?? $s['bckNumber'] ?? $s['number'] ?? '',
                            'size' => $s['size'] ?? '',
                            'number' => $s['number'] ?? 1,
                            'qty' => $s['qty'] ?? $s['quantity'] ?? 1,
                        ];
                        if ($hasCols) {
                            $entry['columns'] = $s['columns'];
                        }
                        $roster[] = $entry;
                    } else {
                        $cleanSizes[] = $s;
                    }
                }
            }

            // (2026-11-22) Panatilihin ang properties ng Excel grid kapag doble ang
            // header (e.g. POSITION | POSITION): pangalan ng tao sa unang POSITION,
            // committee/position sa pangalawa. Nakadepende ito sa posisyon, hindi
            // sa header text, para hindi mag-collide.
            $columns = [];
            $positionLabelCol = -1;
            $hasExcelColsFlag = false;
            $colCount = 0;
            foreach ([$rawRoster, $sf['sizes'] ?? []] as $srcRows) {
                if (!is_array($srcRows)) { continue; }   // (2026-11-25) string sizes guard
                foreach ($srcRows as $sr) {
                    if (is_array($sr) && !empty($sr['columns']) && is_array($sr['columns'])) {
                        $hasExcelColsFlag = true;
                        $colCount = max($colCount, count($sr['columns']));
                    }
                }
                if ($hasExcelColsFlag) break;
            }
            if ($hasExcelColsFlag && $colCount > 1) {
                $nameIdx = -1;
                $posIdx = -1;
                $firstRowCols = null;
                foreach ([$rawRoster, $sf['sizes'] ?? []] as $srcRows) {
                    if (!is_array($srcRows)) { continue; }   // (2026-11-25) string sizes guard
                    foreach ($srcRows as $sr) {
                        if (is_array($sr) && !empty($sr['columns']) && is_array($sr['columns'])) { $firstRowCols = $sr['columns']; break 2; }
                    }
                }
                if ($firstRowCols) {
                    foreach ($firstRowCols as $ci => $pair) {
                        $hdr = strtoupper(trim((string) ($pair[0] ?? '')));
                        if ($hdr === 'POSITION' || $hdr === 'NAME' || $hdr === 'SURNAME' || $hdr === 'PANGALAN') {
                            if ($nameIdx < 0) { $nameIdx = $ci; }
                            elseif ($posIdx < 0) { $posIdx = $ci; }
                        }
                    }
                }
                foreach ($firstRowCols ? $firstRowCols : [] as $ci => $pair) {
                    $hdr = (string) ($pair[0] ?? ('COL ' . ($ci + 1)));
                    $css = '';
                    if ($ci === $nameIdx) $css = 'roster-name';
                    elseif ($ci === $posIdx) $css = 'roster-position';
                    $columns[] = ['header' => $hdr, 'css' => $css];
                }
                $positionLabelCol = $posIdx;
            }

            $productCards[] = [
                'item_id' => $itemId,
                'name' => $name,
                'quantity' => $qty,
                'totalPrice' => $price,
                'fabric' => $fabric,
                'sizes' => $cleanSizes,
                'roster' => $roster,
                'partRows' => $partRows,
                'hasMockup' => !empty($mockup),
                'mockupUrl' => $mockup ? (is_string($mockup) ? $mockup : (is_array($mockup) && !empty($mockup[0]['url']) ? $mockup[0]['url'] : null)) : null,
                // (2026-12-15, Andrew) Fallback sa item-level date_needed at sa notes
                // kung blangko ang sublimationForm — para hindi lumabas na walang
                // DATE NEEDED / DESCRIPTION sa Additional Production Slip.
                'description' => ($sf['description'] ?? '') ?: ($item['notes'] ?? ''),
                'designer' => $sf['designer'] ?? '',
                'dateNeeded' => ($sf['dateNeeded'] ?? '') ?: ($item['date_needed'] ?? ''),
                'knitted' => $this->knittedLabels($specs),
                'rosterMode' => $sf['rosterMode'] ?? false,
                'columns_meta' => $columns,
                'position_label_col' => $positionLabelCol,
            ];
        }

        return $productCards;
    }

    public function getAdditionalProductionChecklist(string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

        // Class Production Manager: only Class department sales (department_id = 4)
        $user = auth()->user();
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }

        $services = json_decode($sale->services, true) ?: [];
        $allChanges = \DB::table('prototype_sale_changes')
            ->where('sale_id', $id)
            ->get()
            ->sortBy('created_at')
            ->values();

        $productCards = $this->collectAdditionalProducts($allChanges, $services);

        // Build the per-row checklist items for the additional products. They live in the
        // dedicated `additional_items` JSON so they never collide with the MAIN slip rows,
        // and previously-saved GA/QA1/QA2 ticks are preserved across reloads.
        $expected = [];
        foreach ($productCards as $i => $card) {
            $pkey = 'add:' . $i;
            foreach ($card['partRows'] as $pr) {
                $expected[] = ['type' => 'part', 'product' => $pkey, 'label' => ($pr['part'] ?? '') . ': ' . ($pr['detail'] ?? ''), 'value' => '', 'status' => 'pending'];
            }
            foreach ($card['roster'] as $r) {
                $expected[] = ['type' => 'roster', 'product' => $pkey, 'label' => $r['name'] ?? 'Unknown', 'value' => ($r['size'] ?? '') . ' ×' . ($r['number'] ?? 1), 'status' => 'pending'];
            }
            foreach ($card['sizes'] as $s) {
                $expected[] = ['type' => 'size', 'product' => $pkey, 'label' => ($s['size'] ?? 'Size') . ' ×' . ($s['quantity'] ?? $s['qty'] ?? 0), 'value' => '', 'status' => 'pending'];
            }
        }

        $checklist = \App\Models\ProductionChecklist::where('sale_id', $id)->first();
        if (!$checklist) {
            $checklist = \App\Models\ProductionChecklist::create([
                'sale_id' => $id,
                'items' => [],
                'additional_items' => $expected,
            ]);
        } else {
            $old = is_array($checklist->additional_items) ? $checklist->additional_items : [];
            $merged = $this->mergeChecklistItems($expected, $old);
            if (json_encode($merged) !== json_encode($old)) {
                $checklist->additional_items = $merged;
                $checklist->save();
            }
        }
        $items = is_array($checklist->additional_items) ? $checklist->additional_items : [];

        // Map every rendered row to its global checklist index so the frontend posts the
        // correct index when a box is ticked.
        $idxByProduct = [];
        foreach ($items as $gi => $it) {
            $pkey = $it['product'] ?? '';
            $t = $it['type'] ?? '';
            $idxByProduct[$pkey][$t][] = $gi;
        }
        foreach ($productCards as $i => &$card) {
            $pkey = 'add:' . $i;
            $card['product_key'] = $pkey;
            $card['roster_item_idx'] = array_values($idxByProduct[$pkey]['roster'] ?? []);
            $card['size_item_idx'] = array_values($idxByProduct[$pkey]['size'] ?? []);
        }
        unset($card);

        $salesNumber = $sale->sales_number ?? '';
        $customerName = $sale->customer_name ?? '';
        $agentName = $sale->sales_agent_name ?? '';

        return response()->json([
            'has_additional' => count($productCards) > 0,
            'department_id' => (int) ($sale->department_id ?? 0),
            'products' => $productCards,
            'sales_number' => $salesNumber,
            'customer_name' => $customerName,
            'agent' => $agentName,
            'additional_comments' => $checklist->additional_comments ?? '{}',
            'checklist' => [
                'sale_id' => $checklist->sale_id,
                'items' => $items,
                'ga_done' => $checklist->ga_done,
                'qa1_done' => $checklist->qa1_done,
                'qa2_done' => $checklist->qa2_done,
            ],
        ]);
    }
    
    public function saveProductionChecklist(string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

        // Class Production Manager: only Class department sales (department_id = 4)
        $user = auth()->user();
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }

        // Sales agents can view the production slip but cannot modify it (checklist items, GA/QA boxes, comments)
        if ($user && $user->isSalesAgent()) {
            return response()->json(['error' => 'Sales agents cannot modify the production slip.'], 403);
        }

        // Andrew 2026-11-13: CPO/CMO — read-only.
        // (2026-11-26, Andrew) EXCEPTION: si AJ Lastima (CMO) ay kailangang makapag-tick
        // ng GA sa Production at Additional Slip. GA-only ang bubuksan — QA1/QA2 at
        // comments ay read-only pa rin para sa mga CPO/CMO.
        if ($user && $user->isKanbanReadOnlySlip() && !$user->canTickGaSlip()) {
            return response()->json(['error' => 'Read-only access. Hindi pwedeng i-check ang production slip.'], 403);
        }

        // (2026-11-24) Dati, 404 "Checklist not found" kapag wala pang checklist row —
        // kaya kapag nag-tick ang QA/GA sa slip na hindi pa na-generate, NAWAWALA
        // ang check (parang hindi nag-save). Ngayon: gumawa ng row on demand.
        $checklist = \App\Models\ProductionChecklist::firstOrCreate(
            ['sale_id' => $id],
            ['items' => [], 'additional_items' => []]
        );

        $input = request()->all();

        // GA-only accounts (CPO/CMO na may GA privilege, 2026-11-26): GA checkbox lang
        // ang tatanggapin. Bawal ang QA1/QA2, counts, at status changes.
        if ($user && $user->isKanbanReadOnlySlip() && $user->canTickGaSlip()) {
            $filtered = [];
            foreach (['ga_notes', 'ga_done'] as $k) {
                if (array_key_exists($k, $input)) {
                    $filtered[$k] = $input[$k];
                }
            }
            foreach (['items', 'additional_items'] as $bucket) {
                if (empty($input[$bucket]) || !is_array($input[$bucket])) {
                    continue;
                }
                $rows = [];
                foreach ($input[$bucket] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $keep = [];
                    if (array_key_exists('index', $row)) {
                        $keep['index'] = $row['index'];
                    }
                    if (array_key_exists('ga_done', $row)) {
                        $keep['ga_done'] = $row['ga_done'];
                    }
                    if (count($keep) > 1) {
                        $rows[] = $keep;
                    }
                }
                if (!empty($rows)) {
                    $filtered[$bucket] = $rows;
                }
            }
            $input = $filtered;
        }

        // Trimmer/QA (Gizelle, 2026-10-25 Andrew): QA2 column lang ang pwedeng i-save.
        // Ang UI ay nagpapakita ng GA / QA1 / QA2 (read-only reference), kaya dito
        // hinihiwalay: alisin lahat maliban sa qa2_done / qa2_count / qa2_notes.
        if ($user && $user->isTrimmerQa()) {
            $filtered = [];
            foreach (['qa2_done', 'qa2_notes'] as $k) {
                if (array_key_exists($k, $input)) {
                    $filtered[$k] = $input[$k];
                }
            }
            foreach (['items', 'additional_items'] as $bucket) {
                if (empty($input[$bucket]) || !is_array($input[$bucket])) {
                    continue;
                }
                $rows = [];
                foreach ($input[$bucket] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $keep = [];
                    if (array_key_exists('index', $row)) {
                        $keep['index'] = $row['index'];
                    }
                    foreach (['qa2_done', 'qa2_count'] as $k) {
                        if (array_key_exists($k, $row)) {
                            $keep[$k] = $row[$k];
                        }
                    }
                    // Walang QA2 field → huwag isama (walang dapat baguhin).
                    if (count($keep) > 1) {
                        $rows[] = $keep;
                    }
                }
                if (!empty($rows)) {
                    $filtered[$bucket] = $rows;
                }
            }
            $input = $filtered;
        }

        // Update individual item statuses
        if (isset($input['items'])) {
            $incomingItems = $input['items'];
            // Check if this is partial update (array of {index, status}) or full replacement
            if (is_array($incomingItems) && isset($incomingItems[0]['index'])) {
                // Partial update: apply status changes by index
                $currentItems = is_array($checklist->items) ? $checklist->items : [];
                foreach ($incomingItems as $update) {
                    $idx = $update['index'] ?? -1;
                    // (2026-11-24) Kung mas mataas ang index kaysa sa kasalukuyang items
                    // (hal. bagong slip row na hindi pa naka-merge), palawakin ang array
                    // para hindi tuluyang mawala ang tick nang tahimik.
                    if ($idx >= 0 && $idx >= count($currentItems)) {
                        while (count($currentItems) <= $idx) {
                            $currentItems[] = ['type' => 'size', 'product' => 0, 'label' => '', 'value' => '', 'status' => 'pending'];
                        }
                    }
                    if ($idx >= 0 && $idx < count($currentItems)) {
                        if (isset($update['status'])) {
                            $currentItems[$idx]['status'] = $update['status'];
                        }
                        if (isset($update['ga_done'])) {
                            $currentItems[$idx]['ga_done'] = filter_var($update['ga_done'], FILTER_VALIDATE_BOOLEAN);
                        }
                        if (isset($update['qa1_done'])) {
                            $currentItems[$idx]['qa1_done'] = filter_var($update['qa1_done'], FILTER_VALIDATE_BOOLEAN);
                        }
                        if (isset($update['qa2_done'])) {
                            $currentItems[$idx]['qa2_done'] = filter_var($update['qa2_done'], FILTER_VALIDATE_BOOLEAN);
                        }
                        // Bilang ng tapos (hal. QA1/QA2: 1 sa 3) — parehong items JSON, walang schema change.
                        if (isset($update['qa1_count'])) {
                            $currentItems[$idx]['qa1_count'] = max(0, (int) $update['qa1_count']);
                        }
                        if (isset($update['qa2_count'])) {
                            $currentItems[$idx]['qa2_count'] = max(0, (int) $update['qa2_count']);
                        }
                    }
                }
                $checklist->items = $currentItems;
            } else {
                // Full replacement
                $checklist->items = $incomingItems;
            }
        }

        // Additional Production Slip rows (stored separately in `additional_items`)
        if (isset($input['additional_items'])) {
            $incomingAdd = $input['additional_items'];
            if (is_array($incomingAdd) && isset($incomingAdd[0]['index'])) {
                $currentAdd = is_array($checklist->additional_items) ? $checklist->additional_items : [];
                foreach ($incomingAdd as $update) {
                    $idx = $update['index'] ?? -1;
                    if ($idx >= 0 && $idx >= count($currentAdd)) {
                        // Same guard as `items` — huwag i-drop nang tahimik ang tick.
                        break; // additional slip rows cannot be invented; skip safely
                    }
                    if ($idx >= 0 && $idx < count($currentAdd)) {
                        if (isset($update['status'])) {
                            $currentAdd[$idx]['status'] = $update['status'];
                        }
                        if (isset($update['ga_done'])) {
                            $currentAdd[$idx]['ga_done'] = filter_var($update['ga_done'], FILTER_VALIDATE_BOOLEAN);
                        }
                        if (isset($update['qa1_done'])) {
                            $currentAdd[$idx]['qa1_done'] = filter_var($update['qa1_done'], FILTER_VALIDATE_BOOLEAN);
                        }
                        if (isset($update['qa2_done'])) {
                            $currentAdd[$idx]['qa2_done'] = filter_var($update['qa2_done'], FILTER_VALIDATE_BOOLEAN);
                        }
                        // Bilang ng tapos (Additional slip) — QA1/QA2 count.
                        if (isset($update['qa1_count'])) {
                            $currentAdd[$idx]['qa1_count'] = max(0, (int) $update['qa1_count']);
                        }
                        if (isset($update['qa2_count'])) {
                            $currentAdd[$idx]['qa2_count'] = max(0, (int) $update['qa2_count']);
                        }
                    }
                }
                $checklist->additional_items = $currentAdd;
            } else {
                $checklist->additional_items = $incomingAdd;
            }
        }

        // Update stage flags
        if (isset($input['ga_done'])) {
            $checklist->ga_done = filter_var($input['ga_done'], FILTER_VALIDATE_BOOLEAN);
            if ($checklist->ga_done && !$checklist->ga_done_at) {
                $checklist->ga_done_at = now();
            } elseif (!$checklist->ga_done) {
                $checklist->ga_done_at = null;
            }
        }
        if (array_key_exists('ga_notes', $input)) {
            $checklist->ga_notes = $input['ga_notes'];
        }
        if (array_key_exists('additional_comments', $input)) {
            $checklist->additional_comments = $input['additional_comments'];
        }
        if (array_key_exists('product_comments', $input)) {
            $checklist->product_comments = $input['product_comments'];
        }

        if (isset($input['qa1_done'])) {
            $checklist->qa1_done = filter_var($input['qa1_done'], FILTER_VALIDATE_BOOLEAN);
            if ($checklist->qa1_done && !$checklist->qa1_done_at) {
                $checklist->qa1_done_at = now();
            } elseif (!$checklist->qa1_done) {
                $checklist->qa1_done_at = null;
            }
        }
        if (array_key_exists('qa1_notes', $input)) {
            $checklist->qa1_notes = $input['qa1_notes'];
        }

        if (isset($input['press_done'])) {
            $checklist->press_done = filter_var($input['press_done'], FILTER_VALIDATE_BOOLEAN);
            if ($checklist->press_done && !$checklist->press_done_at) {
                $checklist->press_done_at = now();
            } elseif (!$checklist->press_done) {
                $checklist->press_done_at = null;
            }
        }

        if (isset($input['qa2_done'])) {
            $checklist->qa2_done = filter_var($input['qa2_done'], FILTER_VALIDATE_BOOLEAN);
            if ($checklist->qa2_done && !$checklist->qa2_done_at) {
                $checklist->qa2_done_at = now();
            } elseif (!$checklist->qa2_done) {
                $checklist->qa2_done_at = null;
            }
        }
        if (array_key_exists('qa2_notes', $input)) {
            $checklist->qa2_notes = $input['qa2_notes'];
        }

        $checklist->save();

        return response()->json([
            'success' => true,
            'message' => 'Checklist saved',
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            abort(404);
        }
        
        // Handle double-encoded JSON (some records store services as a string inside a JSON string)
        $raw = $sale->services;
        $services = json_decode($raw, true);
        if (is_string($services)) {
            $services = json_decode($services, true);
        }
        if (!is_array($services)) {
            $services = [['name' => $raw, 'qty' => 1, 'price' => 0]];
        }
        
        // Normalize: convert flat string arrays to associative format
        $normalized = [];
        foreach ($services as $i => $item) {
            if (is_string($item)) {
                $normalized[] = ['name' => $item, 'qty' => 1, 'price' => 0];
            } else {
                $normalized[] = $item;
            }
        }
        $services = $normalized;
        
        $deptColors = [
            1 => '#0d6efd',
            2 => '#198754',
            3 => '#dc3545',
            4 => '#6f42c1',
            5 => '#fd7e14',
            6 => '#6c757d',
        ];
        $deptLabels = [
            1 => 'iPrint',
            2 => 'Consol',
            3 => 'Cinco',
            4 => 'Class',
            5 => 'MTO',
            6 => 'Other',
        ];
        
        $salesAgent = !empty($sale->sales_agent_id) ? \App\Models\User::find($sale->sales_agent_id) : null;

        return view('sales.prototype.edit', compact('sale', 'services', 'deptColors', 'deptLabels', 'salesAgent'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            abort(404);
        }
        
        $request->validate([
            'department_id' => 'nullable|integer',
            'items' => 'required|array|min:1',
            'items.*.name' => 'required|string|max:255',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
        ]);
        
        $items = $request->items;
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += ($item['qty'] ?? 1) * ($item['price'] ?? 0);
        }
        
        $totalAmount = $subtotal;
        
        \DB::table('prototype_sales')->where('id', $id)->update([
            'services' => json_encode($items),
            'subtotal' => $subtotal,
            'total_amount' => $totalAmount,
            'balance_due' => $totalAmount - ($sale->deposit_paid ?? 0),
            'updated_at' => now(),
        ]);
        
        // Save mockup image from sublimation form
        $items = json_decode($request->items_json, true) ?: [];
        foreach ($items as $item) {
            if (isset($item['sublimationForm']['mockup']) && !empty($item['sublimationForm']['mockup'])) {
                $mockupImages = [[
                    'name' => ($item['sublimationForm']['projectName'] ?? 'mockup') . '-mockup.png',
                    'url' => $item['sublimationForm']['mockup'],
                    'type' => 'sublimation',
                    'is_main' => true,
                ]];
                \DB::table('prototype_sales')->where('id', $id)->update(['mockup_images' => json_encode($mockupImages)]);
                break;
            }
        }

        // Keep base64 mockups out of the DB (services + mockup_images).
        $this->externalizeSaleMockups($id);

        return redirect()->route('sales.prototype.edit', $id)
            ->with('success', 'Order updated successfully! New total: ₱' . number_format($totalAmount, 2));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    /**
     * Display KANBAN board for sales.
     */
    public function kanban($department = null)
    {
        // Department codes from dropdown
        $deptCodeMap = [
            'iprint' => 1,
            'consol' => 2,
            'cinco'  => 3,
            'class'  => 4,
            'mto'    => 5,
            'other'  => 6,
        ];
        $allowedDepts = array_keys($deptCodeMap);
        $activeDept = $department;
        
        // Class Production Manager: forced to Class department only
        $user = auth()->user();
        if ($user && $user->isClassScoped()) {
            $allowedDepts = ['class'];
            $activeDept = 'class';
        }
        
        // Default: show ALL departments (no filter) — for admin view
        $showAll = false;
        
        if (!$activeDept || !in_array($activeDept, $allowedDepts)) {
            $showAll = true;
            $activeDept = 'all';
        }
        
        // Kanban columns matching the database ENUM
        $kanbanOrder = ['new', 'sample_approval', 'design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed'];
        $kanbanLabels = [
            'new'                => 'New',
            'sample_approval'    => 'Sample/Approval',
            'design'            => 'Design',
            'production'        => 'Production',
            'quality_check'      => 'Quality Check',
            'ready_for_delivery' => 'Ready for Delivery',
            'delivered'         => 'Delivered',
            'completed'         => 'Completed',
        ];
        $departmentLabels = [
            1 => 'iPrint',
            2 => 'Consol',
            3 => 'Cinco',
            4 => 'Class',
            5 => 'MTO',
            6 => 'Other',
        ];
        $departmentColors = [
            1 => '#0d6efd',
            2 => '#198754',
            3 => '#dc3545',
            4 => '#6f42c1',
            5 => '#fd7e14',
            6 => '#6c757d',
        ];
        
        // Get sales — filter by department if specific, or get ALL
        $query = \App\Models\PrototypeSale::with(['payments', 'refunds', 'salesAgent'])
            ->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('archived_at');
        
        if (!$showAll) {
            $deptId = $deptCodeMap[$activeDept];
            $query->where('department_id', $deptId);
        }
        
        // Non-admin users only see their own sales (admin & COO see everything)
        // Prod Manager sees ALL Class sales (no agent scoping)
        // Andrew 2026-11-13: CPO/CMO (Jemel, Lastima) see ALL cards too — read-only slips lang.
        if (!$user || (!$user->isAdmin() && !$user->isCoo() && !$user->isClassScoped() && !$user->isKanbanReadOnlySlip())) {
            $query->where('sales_agent_id', $user ? $user->id : null);
        }
        // Manager/admin can override photo-completeness restriction on moves
        $canOverride = $user && ($user->isAdmin() || $user->role === 'manager' || $user->isClassScoped());
        
        // FIX (Andrew 2026-10-03): dating paginate(100) dito ay isang GLOBAL na cap
        // sa LAHAT ng status. Dahil ang mga Completed ay pinaka-luma (created_at desc),
        // ang iba sa kanila ay napuputol sa 100-row boundary. Kaya tuwing may ni-a-archive
        // na visible completed card, may bagong LUMANG completed card na pumapasok sa
        // window -> parang "bumabalik" ang card sa Done at kailangang i-archive ulit.
        // Load ALL matching cards na lang (maliit lang ang dataset).
        $sales = $query->orderBy('created_at', 'desc')->get();
        
        // Initialize columns with proper order
        $columns = [];
        foreach ($kanbanOrder as $k) {
            $columns[$k] = [];
        }

        foreach ($sales as $sale) {
            $status = $sale->kanban_status ?: 'new';
            if (isset($columns[$status])) {
                $columns[$status][] = $sale;
            }
        }

        // Sort each column: priority-tagged first (Prio 1 → 2 → 3), then by created_at desc
        foreach ($columns as $status => &$col) {
            usort($col, function ($a, $b) {
                $pa = $a->priority ?? 99;
                $pb = $b->priority ?? 99;
                if ($pa !== $pb) return $pa <=> $pb;
                return strcmp($b->created_at ?? '', $a->created_at ?? '');
            });
        }
        unset($col);

        // Count of archived projects (for the Archive link badge)
        $archivedCount = \App\Models\PrototypeSale::whereNotNull('archived_at')->count();
        
        // Determine which sales have approved additional products (via change requests)
        $approvedAdditions = [];
        if ($user && $user->isManager()) {
            // PERF FIX (Andrew 2026-12-27): dating dito ay kine-load at jinajson_decode ang
            // services_before / services_after ng LAHAT ng approved change. May mga row na
            // may inline base64 image (25MB+ each) -> lumalabas na 110MB+ decoded -> na-e-exhaust
            // ang 256MB memory limit -> 500 sa buong kanban page (managers/admin lang naman
            // ang dumadaan dito, kaya sila lang ang nag-500).
            // Solusyon: bilangin sa SQL na lang (JSON_LENGTH) — hindi na idedecode ang laman.
            $approvedChangeSaleIds = \DB::table('prototype_sale_changes')
                ->where('status', 'approved')
                ->whereRaw('JSON_LENGTH(services_after) > JSON_LENGTH(services_before)')
                ->pluck('sale_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            foreach ($approvedChangeSaleIds as $sid) {
                $approvedAdditions[$sid] = true;
            }
        }

        // Which visible sales have pending add-on requests or pending change requests
        // (Add Product from the sales page creates a change request — both count)
        $pendingAddonSaleIds = [];
        $pendingAddonCount = 0;
        if ($user && $user->isManager()) {
            $pendingAddons = \DB::table('sale_addon_requests')
                ->where('status', 'pending')
                ->select('sale_id')
                ->get();
            $pendingAddonSaleIds = $pendingAddons->pluck('sale_id')->map(fn($id) => (int) $id)->all();
            // Also count pending change requests (Add Product from sales page)
            $pendingChanges = \DB::table('prototype_sale_changes')
                ->where('status', 'pending')
                ->select('sale_id')
                ->get();
            $pendingChangeSaleIds = $pendingChanges->pluck('sale_id')->map(fn($id) => (int) $id)->all();
            $pendingAddonSaleIds = array_values(array_unique(array_merge($pendingAddonSaleIds, $pendingChangeSaleIds)));
            $pendingAddonCount = count($pendingAddonSaleIds);
        }

        // Sales with OPEN damage reports (badge on kanban card)
        $damageSaleIds = \App\Models\DamageReport::whereNotNull('sale_id')
            ->whereNotIn('status', ['resolved', 'dismissed'])
            ->pluck('sale_id')
            ->map(fn($id) => (int) $id)
            ->all();

        // Freebie slip status per sale (kanban card badge):
        // amber = may pending request, red = approved pero hindi pa done, green = all done
        $freebiePendingSaleIds = [];
        $freebieOpenSaleIds = [];
        $freebieDoneSaleIds = [];
        if ($user && ($user->isManager() || $user->isCoo())) {
            $fbPending = \DB::table('freebie_requests')->where('status', 'pending')->pluck('sale_id');
            $fbOpen = \DB::table('freebie_slips')->where('status', 'open')->pluck('sale_id');
            $fbDone = \DB::table('freebie_slips')->where('status', 'done')->pluck('sale_id');
            $freebiePendingSaleIds = $fbPending->map(fn($id) => (int) $id)->unique()->values()->all();
            $freebieOpenSaleIds = $fbOpen->map(fn($id) => (int) $id)->unique()->values()->all();
            $freebieDoneSaleIds = $fbDone->map(fn($id) => (int) $id)->unique()->values()->all();
        }

        // ---- Kanban header counters (Andrew 2026-12-26) ----
        // Read-only aggregates mula sa NAKA-LOAD nang cards (walang bagong query maliban sa
        // week comparison) para sa header strip + long-term analysis.
        $kbTotal = $sales->count();
        $kbPriority = $sales->filter(fn ($s) => !empty($s->priority) && (int) $s->priority > 0)->count();
        $kbDelayed = $sales->filter(fn ($s) => (int) ($s->is_delayed ?? 0) === 1)->count();
        $today = now()->startOfDay();
        $kbOverdue = $sales->filter(fn ($s) => $s->needed_by && \Illuminate\Support\Carbon::parse($s->needed_by)->lt($today))->count();
        $kbDueSoon = $sales->filter(fn ($s) => $s->needed_by && \Illuminate\Support\Carbon::parse($s->needed_by)->gte($today))->count();
        $kbTotalValue = (float) $sales->sum('total_amount');
        $kbBalanceCount = $sales->filter(fn ($s) => ($s->balance_due_computed ?? 0) > 0.009)->count();
        $kbBalanceTotal = (float) $sales->sum(fn ($s) => max((float) ($s->balance_due_computed ?? 0), 0));
        $kbPendingAddonsHdr = $pendingAddonCount ?? 0;
        // Total pieces sa visible cards (mula sa services JSON)
        $kbPieces = 0;
        foreach ($sales as $ks) {
            $kit = $ks->services;
            if (is_string($kit)) $kit = json_decode($kit, true) ?: [];
            if (!is_array($kit)) continue;
            foreach ($kit as $one) { if (is_array($one)) { $kbPieces += (int) ($one['quantity'] ?? 0); } }
        }
        // Week comparison: bagong cards ngayong linggo vs nakaraang linggo (same scope, created_at)
        $wkStart = now()->subDays(6)->startOfDay();
        $prevWkStart = $wkStart->copy()->subDays(7);
        $wkQuery = \App\Models\PrototypeSale::query()
            ->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('archived_at')
            ->where('created_at', '>=', $prevWkStart);
        if (!$showAll) { $wkQuery->where('department_id', $deptCodeMap[$activeDept]); }
        if (!$user || (!$user->isAdmin() && !$user->isCoo() && !$user->isClassScoped() && !$user->isKanbanReadOnlySlip())) {
            $wkQuery->where('sales_agent_id', $user ? $user->id : null);
        }
        $wkSales = $wkQuery->get(['id', 'created_at', 'total_amount']);
        $thisWeek = $wkSales->filter(fn ($w) => $w->created_at && $w->created_at->gte($wkStart))->count();
        $lastWeek = $wkSales->filter(fn ($w) => $w->created_at && $w->created_at->lt($wkStart))->count();
        $wkPct = $lastWeek > 0 ? (int) round((($thisWeek - $lastWeek) / $lastWeek) * 100) : null;
        $kbWeekDelta = ['cur' => $thisWeek, 'prev' => $lastWeek, 'pct' => $wkPct, 'no_baseline' => ($lastWeek == 0 && $thisWeek > 0)];

        // Phase 3: pending Class overload approvals (visible to managers/COO)
        // NOTE: Panel is now on the Manager Order List header button + modal, hindi na sa kanban.

        return view('sales.prototype.kanban', compact(
            'columns', 'activeDept', 'allowedDepts', 'kanbanLabels', 'kanbanOrder',
            'showAll', 'departmentLabels', 'departmentColors', 'approvedAdditions',
            'canOverride', 'pendingAddonSaleIds', 'pendingAddonCount', 'archivedCount',
            'damageSaleIds', 'freebiePendingSaleIds', 'freebieOpenSaleIds', 'freebieDoneSaleIds',
            'kbTotal', 'kbPriority', 'kbDelayed', 'kbOverdue', 'kbDueSoon', 'kbTotalValue',
            'kbBalanceCount', 'kbBalanceTotal', 'kbPieces', 'kbWeekDelta'
        ));
    }

    /**
     * Display Manager List page with pipeline progress bar.
     */
    /**
     * GA Order List — read-only list for GA/Agent users.
     * Only shows orders tagged FOR SAMPLE / FOR APPROVAL / FOR FORMAT / PRINTING
     * (the production stages GA needs to work on). No editing, no sales details.
     */
    public function gaOrderList()
    {
        $user = auth()->user();
        if (!$user || !($user->isGa() || $user->isManager() || $user->isCoo() || $user->isQa() || $user->isCmo() || $user->isDeptManager())) {
            abort(403, 'Unauthorized access.');
        }

        $request = request();
        $q = trim($request->get('q', ''));
        $stage = $request->get('stage', '');
        $dept = $request->get('dept', '');
        $dateFrom = $request->get('date_from', '');
        $dateTo = $request->get('date_to', '');
        // Date-basis (Andrew 2026-10-09): '' = created_at (default, huwag baguhin),
        // 'due' = effective due date (rescheduled_date kung meron, else estimated_completion_date).
        // Kapag 'due', ang filter at ang FOR FORMAT count ay base sa due date — kaya hindi na
        // kasama ang mga job na gawa nga ngayon pero due next week.
        $dateBasis = trim((string) $request->get('date_basis', ''));
        $delayedOnly = $request->boolean('delayed');
        $priorityOnly = $request->boolean('priority');
        $myJobs = $request->boolean('my_jobs');
        $gaFilter = $request->get('ga', '');
        $dueFilter = trim((string) $request->get('due', '')); // '' | overdue | today | soon | week | none
        $dueSort = trim((string) $request->get('due_sort', '')); // '' | asc | desc

        // Same production stage map + reverse map as the manager order list
        $prodStageMap = [
            'FOR SAMPLE'   => 'sample_approval',
            'FOR APPROVAL' => 'sample_approval',
            'FOR FORMAT'   => 'design',
            'PRINTING'     => 'design',
            'PRESSING'     => 'production',
            'CUTTING'      => 'production',
            'SEWING'       => 'production',
            'QA'           => 'quality_check',
            'HOLD'         => 'new',
            'DISPATCH'     => 'ready_for_delivery',
            'UNPAID'       => 'delivered',
            'DONE'         => 'completed',
            'SUBCON'       => 'production',
        ];
        $statusToStage = [
            'new'                => 'HOLD',
            'sample_approval'    => 'FOR SAMPLE',
            'design'             => 'FOR FORMAT',
            'production'         => 'PRESSING',
            'quality_check'      => 'QA',
            'ready_for_delivery' => 'DISPATCH',
            'delivered'          => 'UNPAID',
            'completed'          => 'DONE',
        ];
        $departmentLabels = [
            1 => "iPrint",
            2 => "Consol",
            3 => "Cinco",
            4 => "Class",
            5 => "MTO",
            6 => "Other",
        ];
        $departmentColors = [
            1 => "#0d6efd",
            2 => "#198754",
            3 => "#dc3545",
            4 => "#6f42c1",
            5 => "#fd7e14",
            6 => "#6c757d",
        ];

        $sales = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('archived_at')
            ->when($user && $user->isClassScoped(), function ($query) {
                $query->where('department_id', 4);
            })
            // CMO (Andrew 2026-09-17): makikita lang ang jobs na naka-assign sa kanya.
            ->when($user && $user->isCmo(), function ($query) use ($user) {
                $query->whereIn('id', function ($sub) use ($user) {
                    $sub->select('prototype_sale_id')
                        ->from('ga_assignments')
                        ->where('user_id', $user->id);
                });
            })
            // External GA (Andrew 2026-09-17): ang makikita lang ay ang mga job na naka-assign
            // sa kanya para sa FOR FORMAT. Kapag na-unassign na o na-tag nang SEWING, wala na sa listahan.
            ->when($user && $user->isExternalGa(), function ($query) use ($user) {
                $query->whereIn('id', function ($sub) use ($user) {
                    $sub->select('prototype_sale_id')
                        ->from('ga_assignments')
                        ->where('user_id', $user->id)
                        ->where('stage', 'FOR FORMAT')
                        ->whereNull('completed_at');
                });
            })
            // iPrint / Consol (dept 1 & 2): IPAKITA LAHAT kahit anong production status ang naka-tag
            // (Andrew 2026-11-08). Class at ibang dept: GA work stages lang ang lumalabas.
            ->where(function ($q) {
                $q->whereIn('department_id', [1, 2])
                  ->orWhereIn('production_stage', ['FOR SAMPLE', 'FOR APPROVAL', 'FOR FORMAT', 'PRINTING', 'PRESSING', 'CUTTING']);
            })
            ->when(filled($q), function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('sales_number', 'like', '%' . $q . '%')
                        ->orWhere('customer_name', 'like', '%' . $q . '%');
                });
            })
            ->when(filled($stage), function ($query) use ($stage) {
                $query->where('production_stage', $stage);
            })
            ->when(filled($dept), function ($query) use ($dept) {
                $query->where('department_id', (int) $dept);
            })
            ->when(filled($dateFrom), function ($query) use ($dateFrom, $dateBasis) {
                if ($dateBasis === 'due') {
                    $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) >= ?', [$dateFrom]);
                } else {
                    $query->whereDate('created_at', '>=', $dateFrom);
                }
            })
            ->when(filled($dateTo), function ($query) use ($dateTo, $dateBasis) {
                if ($dateBasis === 'due') {
                    $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) <= ?', [$dateTo]);
                } else {
                    $query->whereDate('created_at', '<=', $dateTo);
                }
            })
            ->when($delayedOnly, function ($query) {
                $query->where('is_delayed', 1);
            })
            ->when($priorityOnly, function ($query) {
                $query->whereNotNull('priority');
            })
            ->when($myJobs, function ($query) use ($user) {
                $query->whereIn('id', function ($sub) use ($user) {
                    $sub->select('prototype_sale_id')
                        ->from('ga_assignments')
                        ->where('user_id', $user->id);
                });
            })
            ->when(filled($gaFilter), function ($query) use ($gaFilter) {
                $query->whereIn('id', function ($sub) use ($gaFilter) {
                    $sub->select('prototype_sale_id')
                        ->from('ga_assignments')
                        ->where('user_id', (int) $gaFilter);
                });
            })
            // DUE-DATE FILTERS (Andrew 2026-09-10): effective due = rescheduled_date kung meron, else estimated_completion_date.
            // Para hindi na kailangang pumunta sa Calendar para makita kung ano ang due/overdue.
            ->when($dueFilter === 'overdue', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) < ?', [now()->toDateString()]);
            })
            ->when($dueFilter === 'today', function ($query) {
                $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) = ?', [now()->toDateString()]);
            })
            ->when($dueFilter === 'soon', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) BETWEEN ? AND ?', [now()->toDateString(), now()->addDays(3)->toDateString()]);
            })
            ->when($dueFilter === 'week', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) BETWEEN ? AND ?', [now()->toDateString(), now()->addDays(7)->toDateString()]);
            })
            ->when($dueFilter === 'none', function ($query) {
                $query->whereNull('rescheduled_date')->whereNull('estimated_completion_date');
            })
            // Due-date SORT control (Andrew 2026-09-10): asc = pinakamaaga muna, desc = pinakamalayo muna.
            ->when($dueSort === 'asc', function ($query) {
                $query->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) IS NULL')
                    ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) ASC');
            })
            ->when($dueSort === 'desc', function ($query) {
                $query->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) IS NULL')
                    ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) DESC');
            })
            // Kapag may due filter pero walang explicit sort, default na pinakamaaga muna para actionable agad.
            ->when($dueSort === '' && in_array($dueFilter, ['overdue', 'today', 'soon', 'week'], true), function ($query) {
                $query->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) IS NULL')
                    ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) ASC');
            })
            ->orderByRaw("CASE WHEN is_delayed = 1 THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN priority IS NOT NULL THEN 0 ELSE 1 END")
            ->orderBy('priority', 'asc')
            ->orderBy('created_at', 'desc')
            ->paginate(50)
            ->withQueryString();

        // GA users + assignments map for the current page
        // (CMO included so a Manager can tag the CMO user to a stage — Andrew 2026-09-17)
        $gaUsers = \App\Models\User::whereIn('role', ['ga', 'cmo'])->orderBy('name')->get();
        $saleIds = collect($sales->items())->pluck('id')->all();
        $assignments = \App\Models\GaAssignment::with('user')
            ->whereIn('prototype_sale_id', $saleIds)
            ->get()
            ->groupBy('prototype_sale_id');

        // Recent activity log (assign / unassign / done) — latest 30
        $activityLogs = \App\Models\GaAssignmentLog::with(['user', 'actor', 'sale'])
            ->latest()
            ->limit(30)
            ->get();

        // Completed jobs count: GA work counts kapag na-tag na ng Manager ang sale as SEWING or beyond
        // (permanent marker ga_counted_at — kahit pa binalik sa PRINTING, counted pa rin)
        $completedCount = \App\Models\GaAssignment::whereNotNull('completed_at')
            ->whereHas('sale', function ($q) {
                $q->whereNotNull('ga_counted_at');
            })
            ->when($user->isGa(), function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })
            ->distinct()
            ->count('prototype_sale_id');

        // === STAT COUNTERS — BUONG DATASET, HINDI LANG ANG PAGE (Andrew 2026-11-19) ===
        // BUG (naayos ngayon): dating kinukuha ang counts sa `$sales->items()` — page 1
        // lang (50 rows) dahil naka-paginate(50). Kaya ang "FOR FORMAT" stat ay nagpapakita
        // ng 584 pcs (page 1) pero kapag ni-filter mo ang FOR FORMAT, 840 pcs ang buong
        // dataset. Hindi nagmamatch — hindi kasalanan ng filter kundi kulang ang bilang.
        // Ngayon: kino-compute sa BUONG query (walang paginate) para pareho sila lagi.
        //
        // Stage resolution (pareho ng dati): production_stage kung meron, else kanban_status map.
        // Kailangang i-CLONE bago mag-paginate — kaya ang pag-rebuild mula sa parehong filters.
        $gaStatQuery = \App\Models\PrototypeSale::whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('archived_at')
            ->when($user && $user->isClassScoped(), function ($query) {
                $query->where('department_id', 4);
            })
            ->when($user && $user->isCmo(), function ($query) use ($user) {
                $query->whereIn('id', function ($sub) use ($user) {
                    $sub->select('prototype_sale_id')->from('ga_assignments')->where('user_id', $user->id);
                });
            })
            ->when($user && $user->isExternalGa(), function ($query) use ($user) {
                $query->whereIn('id', function ($sub) use ($user) {
                    $sub->select('prototype_sale_id')->from('ga_assignments')
                        ->where('user_id', $user->id)->where('stage', 'FOR FORMAT')->whereNull('completed_at');
                });
            })
            ->where(function ($q) {
                $q->whereIn('department_id', [1, 2])
                  ->orWhereIn('production_stage', ['FOR SAMPLE', 'FOR APPROVAL', 'FOR FORMAT', 'PRINTING', 'PRESSING', 'CUTTING']);
            })
            ->when(filled($q), function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('sales_number', 'like', '%' . $q . '%')
                        ->orWhere('customer_name', 'like', '%' . $q . '%');
                });
            })
            ->when(filled($stage), function ($query) use ($stage) {
                $query->where('production_stage', $stage);
            })
            ->when(filled($dept), function ($query) use ($dept) {
                $query->where('department_id', (int) $dept);
            })
            ->when(filled($dateFrom), function ($query) use ($dateFrom, $dateBasis) {
                if ($dateBasis === 'due') {
                    $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) >= ?', [$dateFrom]);
                } else {
                    $query->whereDate('created_at', '>=', $dateFrom);
                }
            })
            ->when(filled($dateTo), function ($query) use ($dateTo, $dateBasis) {
                if ($dateBasis === 'due') {
                    $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) <= ?', [$dateTo]);
                } else {
                    $query->whereDate('created_at', '<=', $dateTo);
                }
            })
            ->when($delayedOnly, function ($query) { $query->where('is_delayed', 1); })
            ->when($priorityOnly, function ($query) { $query->whereNotNull('priority'); })
            ->when($myJobs, function ($query) use ($user) {
                $query->whereIn('id', function ($sub) use ($user) {
                    $sub->select('prototype_sale_id')->from('ga_assignments')->where('user_id', $user->id);
                });
            })
            ->when(filled($gaFilter), function ($query) use ($gaFilter) {
                $query->whereIn('id', function ($sub) use ($gaFilter) {
                    $sub->select('prototype_sale_id')->from('ga_assignments')->where('user_id', (int) $gaFilter);
                });
            })
            ->when($dueFilter === 'overdue', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) < ?', [now()->toDateString()]);
            })
            ->when($dueFilter === 'today', function ($query) {
                $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) = ?', [now()->toDateString()]);
            })
            ->when($dueFilter === 'soon', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) BETWEEN ? AND ?', [now()->toDateString(), now()->addDays(3)->toDateString()]);
            })
            ->when($dueFilter === 'week', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) BETWEEN ? AND ?', [now()->toDateString(), now()->addDays(7)->toDateString()]);
            })
            ->when($dueFilter === 'none', function ($query) {
                $query->whereNull('rescheduled_date')->whereNull('estimated_completion_date');
            });
        $gaStatRows = $gaStatQuery->get(['id', 'production_stage', 'kanban_status', 'services', 'is_delayed', 'priority']);
        $stageCounts = [];
        $stagePcs = [];
        foreach ($gaStatRows as $s) {
            $sl = $s->production_stage ?: ($statusToStage[$s->kanban_status ?? 'new'] ?? 'HOLD');
            $stageCounts[$sl] = ($stageCounts[$sl] ?? 0) + 1;
            // Bilang ng pcs (total quantity) per stage (Andrew 2026-09-18)
            $svcItems = is_string($s->services) ? json_decode($s->services, true) : ($s->services ?? []);
            $pcs = 0;
            foreach ((array) $svcItems as $svc) {
                if (is_array($svc)) $pcs += (int) ($svc['quantity'] ?? 1);
            }
            $stagePcs[$sl] = ($stagePcs[$sl] ?? 0) + $pcs;
        }
        $delayedCount = $gaStatRows->where('is_delayed', 1)->count();
        $prioCount = $gaStatRows->whereNotNull('priority')->count();

        return view('sales.prototype.ga-order-list', compact('sales', 'prodStageMap', 'statusToStage', 'departmentLabels', 'departmentColors', 'q', 'stage', 'dept', 'dateFrom', 'dateTo', 'delayedOnly', 'priorityOnly', 'myJobs', 'gaFilter', 'gaUsers', 'assignments', 'activityLogs', 'completedCount', 'dueFilter', 'dueSort', 'dateBasis', 'stageCounts', 'stagePcs', 'delayedCount', 'prioCount'));
    }

    /**
     * QA JOB LIST (Trimmer/QA — Andrew 2026-10-21).
     *
     * Parang GA Job List ang hitsura, pero ANG LUMALABAS LANG ay ang mga sale na
     * naka-tag na SEWING / QA / DISPATCH. Kapag na-retag sa iba (hal. PRINTING,
     * DELIVERED), automatic na nawawala sa listahan — walang manual na pag-alis.
     *
     * Read-only: walang assign/unassign/complete — visibility lang para sa trimmer.
     */
    public function qaJobList()
    {
        $user = auth()->user();
        if (!$user || !($user->isTrimmerQa() || $user->isQa() || $user->isProdManager() || $user->isCoo() || $user->isAdmin())) {
            abort(403, 'Unauthorized access.');
        }

        $request = request();
        $q = trim((string) $request->get('q', ''));
        $stage = trim((string) $request->get('stage', ''));
        $dept = $request->get('dept', '');
        $dateFrom = $request->get('date_from', '');
        $dateTo = $request->get('date_to', '');
        $dateBasis = trim((string) $request->get('date_basis', ''));
        $delayedOnly = $request->boolean('delayed');
        $priorityOnly = $request->boolean('priority');
        $dueFilter = trim((string) $request->get('due', ''));
        $dueSort = trim((string) $request->get('due_sort', ''));

        // Trimmer/QA scope: SEWING → QA → DISPATCH lang.
        $qaStages = ['SEWING', 'QA', 'DISPATCH'];

        $statusToStage = [
            'new'                => 'HOLD',
            'sample_approval'    => 'FOR SAMPLE',
            'design'             => 'FOR FORMAT',
            'production'         => 'PRESSING',
            'quality_check'      => 'QA',
            'ready_for_delivery' => 'DISPATCH',
            'delivered'          => 'UNPAID',
            'completed'          => 'DONE',
        ];
        $departmentLabels = [
            1 => "iPrint",
            2 => "Consol",
            3 => "Cinco",
            4 => "Class",
            5 => "MTO",
            6 => "Other",
        ];
        $departmentColors = [
            1 => "#0d6efd",
            2 => "#198754",
            3 => "#dc3545",
            4 => "#6f42c1",
            5 => "#fd7e14",
            6 => "#6c757d",
        ];

        $sales = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('archived_at')
            // ANG CORE RULE: SEWING / QA / DISPATCH lang. Ibang tag → wala na agad.
            ->whereIn('production_stage', $qaStages)
            ->when($user->isClassScoped(), function ($query) {
                $query->where('department_id', 4);
            })
            ->when(filled($q), function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('sales_number', 'like', '%' . $q . '%')
                        ->orWhere('customer_name', 'like', '%' . $q . '%');
                });
            })
            ->when(filled($stage) && in_array($stage, $qaStages, true), function ($query) use ($stage) {
                $query->where('production_stage', $stage);
            })
            ->when(filled($dept), function ($query) use ($dept) {
                $query->where('department_id', (int) $dept);
            })
            ->when(filled($dateFrom), function ($query) use ($dateFrom, $dateBasis) {
                if ($dateBasis === 'due') {
                    $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) >= ?', [$dateFrom]);
                } else {
                    $query->whereDate('created_at', '>=', $dateFrom);
                }
            })
            ->when(filled($dateTo), function ($query) use ($dateTo, $dateBasis) {
                if ($dateBasis === 'due') {
                    $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) <= ?', [$dateTo]);
                } else {
                    $query->whereDate('created_at', '<=', $dateTo);
                }
            })
            ->when($delayedOnly, function ($query) {
                $query->where('is_delayed', 1);
            })
            ->when($priorityOnly, function ($query) {
                $query->whereNotNull('priority');
            })
            ->when($dueFilter === 'overdue', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) < ?', [now()->toDateString()]);
            })
            ->when($dueFilter === 'today', function ($query) {
                $query->whereRaw('DATE(COALESCE(rescheduled_date, estimated_completion_date)) = ?', [now()->toDateString()]);
            })
            ->when($dueFilter === 'soon', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) BETWEEN ? AND ?', [now()->toDateString(), now()->addDays(3)->toDateString()]);
            })
            ->when($dueFilter === 'week', function ($query) {
                $query->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
                    ->whereRaw('COALESCE(rescheduled_date, estimated_completion_date) BETWEEN ? AND ?', [now()->toDateString(), now()->addDays(7)->toDateString()]);
            })
            ->when($dueFilter === 'none', function ($query) {
                $query->whereNull('rescheduled_date')->whereNull('estimated_completion_date');
            })
            ->when($dueSort === 'asc', function ($query) {
                $query->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) IS NULL')
                    ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) ASC');
            })
            ->when($dueSort === 'desc', function ($query) {
                $query->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) IS NULL')
                    ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) DESC');
            })
            ->when($dueSort === '' && in_array($dueFilter, ['overdue', 'today', 'soon', 'week'], true), function ($query) {
                $query->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) IS NULL')
                    ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) ASC');
            })
            // ── HIERARCHY (Andrew 2026-10-21) ─────────────────────────────
            // 1) DISPATCH sa PINAKABABA (tapos na sa QA/SEWING)
            // 2) Priority list muna (⭐ 1,2,3...)
            // 3) Overdue → Due today → Due soon (≤3d) → Later → Walang due date
            // 4) Pinakabago ang nauna sa loob ng parehong grupo
            ->orderByRaw("CASE WHEN production_stage = 'DISPATCH' THEN 1 ELSE 0 END")
            ->orderByRaw("CASE WHEN priority IS NOT NULL THEN 0 ELSE 1 END")
            ->orderBy('priority', 'asc')
            ->orderByRaw("CASE
                WHEN COALESCE(rescheduled_date, estimated_completion_date) IS NULL THEN 4
                WHEN DATE(COALESCE(rescheduled_date, estimated_completion_date)) < CURDATE() THEN 0
                WHEN DATE(COALESCE(rescheduled_date, estimated_completion_date)) = CURDATE() THEN 1
                WHEN DATE(COALESCE(rescheduled_date, estimated_completion_date)) <= DATE_ADD(CURDATE(), INTERVAL 3 DAY) THEN 2
                ELSE 3
            END")
            ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date) ASC')
            ->orderBy('created_at', 'desc')
            ->paginate(50)
            ->withQueryString();

        // QA2 Production slip counting (Andrew 2026-10-21): ilan na ang na-check na
        // checkbox sa production slip — rows + pcs, batched (1 query para sa buong page).
        $prodCheckCounts = \App\Services\ProductionCheckCountService::forSales($sales->pluck('id')->all());

        $stageTotals = [];
        foreach ($qaStages as $st) {
            $stageTotals[$st] = \App\Models\PrototypeSale::whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
                ->whereNull('archived_at')
                ->where('production_stage', $st)
                ->when($user->isClassScoped(), function ($query) {
                    $query->where('department_id', 4);
                })
                ->count();
        }

        return view('sales.prototype.qa-job-list', compact('sales', 'qaStages', 'statusToStage', 'departmentLabels', 'departmentColors', 'q', 'stage', 'dept', 'dateFrom', 'dateTo', 'delayedOnly', 'priorityOnly', 'dueFilter', 'dueSort', 'dateBasis', 'stageTotals', 'prodCheckCounts'));
    }

    /**
     * PRIORITY MOCKUP SLIDESHOW (Andrew 2026-09-10) — read-only full-screen player
     * para sa Manager: ipinapakita ang jobs ayon sa priority (1,2,3...) kasama ang
     * main mockup image, quantity, customer, department, stage, at due date.
     *
     * NOTE: hindi na naka-limit sa 6 GA stages — IPINAPAKITA LAHAT ng may priority
     * (kahit QA / SEWING / DISPATCH atbp) para kumpleto ang 1,2,3... na sequence.
     * scope=prio (default: may priority lang) | all (lahat ng active job, priority muna).
     */
    public function prioritySlideshow()
    {
        $user = auth()->user();
        if (!$user || !($user->isProdManager() || $user->isQa() || $user->isCoo() || $user->isAdmin())) {
            abort(403, 'Unauthorized access.');
        }

        $scope = request()->get('scope', 'prio') === 'all' ? 'all' : 'prio';
        $slides = $this->buildSlideshowSlides($user, $scope);

        return view('sales.prototype.priority-slideshow', compact('slides', 'scope'));
    }

    /**
     * Lightweight endpoint para sa auto-refresh ng slideshow: ibinabalik ang signature
     * ng kasalukuyang priority order. Kapag nagbago (nag-update ng priority ang Manager),
     * ire-reload ng client ang deck para live ang sequence.
     */
    public function prioritySlideshowData()
    {
        $user = auth()->user();
        if (!$user || !($user->isProdManager() || $user->isQa() || $user->isCoo() || $user->isAdmin())) {
            abort(403, 'Unauthorized access.');
        }

        $scope = request()->get('scope', 'prio') === 'all' ? 'all' : 'prio';
        $slides = $this->buildSlideshowSlides($user, $scope);

        $sig = md5(collect($slides)->map(function ($s) {
            return $s['sales_number'] . ':' . ($s['priority'] ?? '-') . ':' . (empty($s['img']) ? '0' : '1');
        })->implode('|'));

        return response()->json(['sig' => $sig, 'count' => count($slides)]);
    }

    /**
     * Export ang priority slideshow bilang MP4 video (pang-TV via USB).
     * Bawat slide = mockup + info panel (Priority / Sale# / Customer / Qty / Dept / Stage / Due).
     * (Andrew 2026-10-16)
     */
    public function prioritySlideshowVideo(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isProdManager() || $user->isQa() || $user->isCoo() || $user->isAdmin())) {
            abort(403, 'Unauthorized access.');
        }

        $scope = $request->get('scope', 'prio') === 'all' ? 'all' : 'prio';
        $sec   = (int) $request->get('sec', 6);
        if ($sec < 2 || $sec > 30) { $sec = 6; }

        $slides = $this->buildSlideshowSlides($user, $scope);
        if (empty($slides)) {
            return redirect()->route('sales.prototype.priority-slideshow', ['scope' => $scope])
                ->with('error', 'Walang slide na ma-e-export.');
        }

        $key = \App\Services\PrioritySlideshowVideo::key($scope, \App\Services\PrioritySlideshowVideo::sig($slides));

        // Ready na (cached) — ibigay agad, walang hintay.
        if (\App\Services\PrioritySlideshowVideo::isReady($key)) {
            return response()->download(\App\Services\PrioritySlideshowVideo::path($key), 'priority-slideshow-' . $scope . '.mp4', ['Content-Type' => 'video/mp4']);
        }

        // Wala pang tumatakbo — simulan sa background (detached) para hindi mag-hang ang tab.
        if (!\App\Services\PrioritySlideshowVideo::isBuilding($key)) {
            $this->startSlideshowVideoBuild((int) $user->id, $scope, $sec);
        }

        return view('sales.prototype.priority-slideshow-preparing', [
            'scope' => $scope, 'sec' => $sec, 'key' => $key, 'total' => count($slides),
        ]);
    }

    /**
     * JSON status ng background MP4 build (para sa progress page).
     */
    public function prioritySlideshowVideoStatus(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isProdManager() || $user->isQa() || $user->isCoo() || $user->isAdmin())) {
            abort(403, 'Unauthorized access.');
        }

        $key = (string) $request->get('key', '');
        if (!\App\Services\PrioritySlideshowVideo::isValidKey($key)) {
            return response()->json(['state' => 'error', 'error' => 'bad key'], 422);
        }

        $st = \App\Services\PrioritySlideshowVideo::status($key);
        if (\App\Services\PrioritySlideshowVideo::isReady($key)) { $st['state'] = 'done'; }
        $st['url'] = route('sales.prototype.priority-slideshow.video.file', ['key' => $key]);

        return response()->json($st);
    }

    /**
     * Ihatid ang tapos nang MP4 (download).
     */
    public function prioritySlideshowVideoFile(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isProdManager() || $user->isQa() || $user->isCoo() || $user->isAdmin())) {
            abort(403, 'Unauthorized access.');
        }

        $key = (string) $request->get('key', '');
        if (!\App\Services\PrioritySlideshowVideo::isValidKey($key)) {
            abort(404);
        }
        if (!\App\Services\PrioritySlideshowVideo::isReady($key)) {
            abort(404, 'Hindi pa ready ang video.');
        }

        return response()->download(
            \App\Services\PrioritySlideshowVideo::path($key),
            'priority-slideshow-' . explode('_', $key)[0] . '.mp4',
            ['Content-Type' => 'video/mp4']
        );
    }

    /**
     * Simulan ang background MP4 build (detached artisan command).
     */
    private function startSlideshowVideoBuild(int $userId, string $scope, int $sec): void
    {
        $php = is_file('/usr/bin/php') ? '/usr/bin/php' : (PHP_BINARY ?: 'php');
        $cmd = 'nohup ' . escapeshellarg($php) . ' ' . escapeshellarg(base_path('artisan'))
            . ' slideshow:build --user=' . $userId
            . ' --scope=' . escapeshellarg($scope)
            . ' --sec=' . $sec
            . ' >> ' . escapeshellarg(storage_path('logs/slideshow_build.log')) . ' 2>&1 &';
        @exec($cmd);
    }

    /**
     * Gumagawa ng MP4 mula sa slides (ImageMagick frame render + ffmpeg encode).
     * Ibinalik ang path ng mp4, o null kapag bigo.
     */
    private function renderSlideshowVideo(array $slides, int $sec = 6): ?string
    {
        if (!function_exists('proc_open')) { return null; }
        if (!$this->runProc(['which', 'ffmpeg'])) { return null; }

        $baseDir = storage_path('app/tmp');
        if (!is_dir($baseDir)) { @mkdir($baseDir, 0775, true); }

        // Linisin ang lumang temp dirs (>2h).
        foreach (glob($baseDir . '/slideshow_*') ?: [] as $old) {
            if (is_dir($old) && filemtime($old) < time() - 7200) {
                foreach (glob($old . '/*') ?: [] as $f) { @unlink($f); }
                @rmdir($old);
            }
        }

        $dir = $baseDir . '/slideshow_' . date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 6);
        if (!@mkdir($dir, 0775, true)) { return null; }

        $fontB = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
        $fontR = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';

        $n = 0;
        foreach ($slides as $s) {
            $out = sprintf('%s/frame_%03d.jpg', $dir, $n);

            // Hanapin ang mockup file sa disk.
            $imgPath = null;
            if (!empty($s['img'])) {
                $rel = ltrim(preg_replace('#^/storage/#', '', $s['img']), '/');
                foreach ([base_path('public/storage/' . $rel), storage_path('app/public/' . $rel)] as $cand) {
                    if (is_file($cand)) { $imgPath = $cand; break; }
                }
            }

            $args = ['convert', '-size', '1920x1080', 'xc:#0b0f14', '-gravity', 'NorthWest'];

            if ($imgPath) {
                $args = array_merge($args, [
                    '(', $imgPath, '-resize', '1200x1000>', '-background', '#0b0f14',
                    '-gravity', 'center', '-extent', '1240x1080', ')',
                    '-gravity', 'NorthWest', '-geometry', '+40+0', '-composite',
                ]);
            } else {
                $args = array_merge($args, [
                    '-font', $fontR, '-pointsize', '34', '-fill', '#64748b',
                    '-annotate', '+120+520', 'Walang mockup na naka-upload',
                ]);
            }

            $x = 1330;
            $y = 150;

            // Priority chip.
            if (!empty($s['priority'])) {
                $ptxt  = 'PRIORITY #' . $s['priority'];
                $chipW = 60 + (int) (strlen($ptxt) * 27);
                $args = array_merge($args, ['-fill', '#6f42c1', '-draw', 'roundrectangle ' . $x . ',' . $y . ' ' . ($x + $chipW) . ',' . ($y + 68) . ' 18,18']);
                $args = array_merge($args, ['-font', $fontB, '-pointsize', '40', '-fill', '#ffffff', '-annotate', '+' . ($x + 30) . '+' . ($y + 16), $this->imEsc($ptxt)]);
                $y += 104;
            } else {
                $args = array_merge($args, ['-font', $fontB, '-pointsize', '34', '-fill', '#64748b', '-annotate', '+' . $x . '+' . $y, 'Walang priority']);
                $y += 84;
            }

            // Sale number.
            $args = array_merge($args, ['-font', $fontR, '-pointsize', '24', '-fill', '#94a3b8', '-annotate', '+' . $x . '+' . $y, $this->imEsc((string) $s['sales_number'])]);
            $y += 62;

            // Customer (max 2 lines).
            foreach ($this->wrapText(trim((string) ($s['customer'] ?: '—')), 20, 2) as $ln) {
                $args = array_merge($args, ['-font', $fontB, '-pointsize', '58', '-fill', '#ffffff', '-annotate', '+' . $x . '+' . $y, $this->imEsc($ln)]);
                $y += 74;
            }
            $y += 22;

            // Info rows.
            $rows = [
                ['Dami (Qty)', (string) ($s['qty'] ?: '—')],
                ['Department', (string) $s['dept']],
                ['Stage', (string) ($s['stage'] ?: '—')],
                ['Due date', (string) ($s['due'] ?: '—')],
            ];
            foreach ($rows as $r) {
                $args = array_merge($args, [
                    '-fill', '#141a22', '-draw', 'roundrectangle ' . $x . ',' . $y . ' 1870,' . ($y + 58) . ' 12,12',
                    '-font', $fontR, '-pointsize', '28', '-fill', '#94a3b8', '-annotate', '+' . ($x + 20) . '+' . ($y + 15), $this->imEsc($r[0]),
                    '-font', $fontB, '-pointsize', '28', '-fill', '#e2e8f0', '-gravity', 'NorthEast', '-annotate', '+50+' . ($y + 15), $this->imEsc($r[1]),
                    '-gravity', 'NorthWest',
                ]);
                $y += 74;
            }

            // Footer.
            $args = array_merge($args, [
                '-font', $fontR, '-pointsize', '20', '-fill', '#475569',
                '-gravity', 'SouthWest', '-annotate', '+30+24',
                'CLASS Apparel PH — ' . \Carbon\Carbon::now('Asia/Manila')->format('M d, Y g:i A'),
                '-gravity', 'NorthWest',
            ]);

            $args = array_merge($args, ['-quality', '90', $out]);
            if (!$this->runProc($args)) { return null; }
            $n++;
        }

        if ($n === 0) { return null; }

        $mp4 = $dir . '/slideshow.mp4';
        $ok = $this->runProc([
            'ffmpeg', '-y', '-framerate', '1/' . $sec, '-i', $dir . '/frame_%03d.jpg',
            '-vf', 'scale=1920:1080,format=yuv420p', '-r', '30',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20',
            '-pix_fmt', 'yuv420p', '-movflags', '+faststart', $mp4,
        ]);

        if (!$ok || !is_file($mp4)) { return null; }

        // Linisin ang frames (nasa mp4 na).
        foreach (glob($dir . '/frame_*.jpg') ?: [] as $f) { @unlink($f); }

        return $mp4;
    }

    /**
     * Patakbo ng external command (array form — walang shell parsing).
     */
    private function runProc(array $args): bool
    {
        $desc   = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc   = proc_open($args, $desc, $pipes);
        if (!is_resource($proc)) { return false; }
        stream_get_contents($pipes[1]); fclose($pipes[1]);
        stream_get_contents($pipes[2]); fclose($pipes[2]);
        return proc_close($proc) === 0;
    }

    /**
     * I-escape ang text para sa ImageMagick -annotate (%, \, leading @).
     */
    private function imEsc(string $t): string
    {
        $t = str_replace('\\', '\\\\', $t);
        $t = str_replace('%', '%%', $t);
        if (isset($t[0]) && $t[0] === '@') { $t = '\\' . $t; }
        return $t;
    }

    /**
     * Word-wrap (multibyte-aware) na may max lines + ellipsis.
     */
    private function wrapText(string $t, int $perLine, int $maxLines): array
    {
        $t = trim(preg_replace('/\s+/', ' ', $t));
        if ($t === '') { return ['—']; }
        if (mb_strlen($t) <= $perLine) { return [$t]; }

        $out = [];
        $cur = '';
        foreach (explode(' ', $t) as $w) {
            $try = $cur === '' ? $w : $cur . ' ' . $w;
            if (mb_strlen($try) <= $perLine) {
                $cur = $try;
            } else {
                if ($cur !== '') { $out[] = $cur; }
                $cur = $w;
                if (count($out) >= $maxLines) { break; }
            }
        }
        if ($cur !== '' && count($out) < $maxLines) { $out[] = $cur; }
        $out = array_slice($out, 0, $maxLines);

        if (mb_strlen(implode(' ', $out)) < mb_strlen($t)) {
            $last = array_pop($out);
            $out[] = rtrim(mb_substr($last, 0, max(1, $perLine - 1))) . '…';
        }
        return $out ?: ['—'];
    }

    /**
     * Build ang slides array mula sa live DB (walang cache) — shared ng page at data endpoint.
     */
    public function buildSlideshowSlides($user, $scope)
    {
        $departmentLabels = [1 => 'iPrint', 2 => 'Consol', 3 => 'Cinco', 4 => 'Class', 5 => 'MTO', 6 => 'Other'];

        $sales = \App\Models\PrototypeSale::query()
            ->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('archived_at')
            ->when($user->isClassScoped(), function ($query) {
                $query->where('department_id', 4);
            })
            // scope=prio → lahat ng may priority (kahit anong stage); scope=all → lahat ng active job
            ->when($scope === 'prio', function ($query) {
                $query->whereNotNull('priority');
            })
            // PER-DEPARTMENT priority (Andrew 2026-11-08): i-group muna per dept bago ang Prio 1..15
            ->orderByRaw('priority IS NULL')      // may priority muna (1,2,3...)
            ->orderBy('department_id', 'asc')
            ->orderBy('priority', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();

        $slides = [];
        foreach ($sales as $s) {
            $mockups = is_array($s->mockup_images) ? $s->mockup_images : (json_decode($s->mockup_images ?? '[]', true) ?: []);
            $img = '';
            foreach ($mockups as $m) {
                if (is_array($m) && !empty($m['is_main']) && !empty($m['url'])) {
                    $img = $m['url'];
                    break;
                }
            }
            if (!$img) {
                foreach ($mockups as $m) {
                    $u = is_array($m) ? ($m['url'] ?? '') : $m;
                    if ($u) { $img = $u; break; }
                }
            }

            $services = is_array($s->services) ? $s->services : (json_decode($s->services ?? '[]', true) ?: []);
            $qty = 0;
            foreach ($services as $svc) {
                $qty += (int) ($svc['quantity'] ?? 1);
            }

            $effDue = $s->rescheduled_date ?: $s->estimated_completion_date;

            $slides[] = [
                'sales_number' => $s->sales_number,
                'customer'     => $s->customer_name,
                'priority'     => $s->priority,
                'qty'          => $qty,
                'stage'        => $s->production_stage,
                'dept'         => $departmentLabels[$s->department_id] ?? ($s->department_name ?: '—'),
                'due'          => $effDue ? \Carbon\Carbon::parse($effDue)->format('M d, Y') : null,
                'img'          => $img,
            ];
        }

        return $slides;
    }

    /**
     * GA Dashboard — performance breakdown per GA, per stage, at monthly stats.
     * Counted lang ang mga sale na na-tag na ng Manager as SEWING or beyond (ga_counted_at set).
     */
    public function gaDashboard()
    {
        $user = auth()->user();
        if (!$user || !($user->isGa() || $user->isManager())) {
            abort(403, 'Unauthorized access.');
        }

        $request = request();
        $month = $request->get('month', '');
        $year = $request->get('year', '');

        // Scope ng GA: sarili lang. Manager: lahat.
        $gaUsers = \App\Models\User::where('role', 'ga')
            ->when(!$user->isManager(), fn ($q) => $q->where('id', $user->id))
            ->orderBy('name')
            ->get();
        $gaIds = $gaUsers->pluck('id')->all();

        // Base query: counted sales (naabot ang SEWING+)
        $countedQuery = \App\Models\PrototypeSale::whereNotNull('ga_counted_at')
            ->when(filled($month), fn ($q) => $q->whereMonth('ga_counted_at', (int) $month))
            ->when(filled($year), fn ($q) => $q->whereYear('ga_counted_at', (int) $year));
        $countedSaleIds = (clone $countedQuery)->pluck('id')->all();

        // Kabuuang counted jobs
        $totalCounted = count($countedSaleIds);

        // Data ng counted sales (services) — para sa item breakdown at per-stage piece count
        $countedSales = (clone $countedQuery)->get(['id', 'services']);

        // Per-GA stats
        $perGa = [];

        // Mapa ng kabuuang piraso per counted sale (para sa per-stage piece count)
        $salePiecesMap = [];
        foreach ($countedSales as $cs) {
            $qtySum = 0;
            $csItems = is_string($cs->services) ? json_decode($cs->services, true) : ($cs->services ?? []);
            foreach ((array) $csItems as $ci) {
                if (is_array($ci)) $qtySum += (int) ($ci['quantity'] ?? 1);
            }
            $salePiecesMap[$cs->id] = $qtySum;
        }

        foreach ($gaUsers as $ga) {
            $assignments = \App\Models\GaAssignment::where('user_id', $ga->id)
                ->whereIn('prototype_sale_id', $countedSaleIds)
                ->get();

            $jobs = $assignments->pluck('prototype_sale_id')->unique()->count();
            $doneStages = $assignments->whereNotNull('completed_at');
            $doneCount = $doneStages->count();

            // Per-stage breakdown (completed)
            $stageBreakdown = [];
            foreach (['FOR SAMPLE', 'FOR APPROVAL', 'FOR FORMAT', 'PRINTING'] as $st) {
                $stageBreakdown[$st] = $doneStages->where('stage', $st)->count();
            }

            // Average time: claimed → DONE (hours) + per-stage pieces & min-per-piece
            $durations = [];
            $stagePieces = [];      // stage => pirasong na-process
            $stageDur = [];         // stage => kabuuang oras
            foreach ($doneStages as $asg) {
                $pieces = $salePiecesMap[$asg->prototype_sale_id] ?? 0;
                $stagePieces[$asg->stage] = ($stagePieces[$asg->stage] ?? 0) + $pieces;
                if ($asg->assigned_at && $asg->completed_at) {
                    $d = \Carbon\Carbon::parse($asg->assigned_at)->diffInHours(\Carbon\Carbon::parse($asg->completed_at));
                    $durations[] = $d;
                    $stageDur[$asg->stage] = ($stageDur[$asg->stage] ?? 0) + $d;
                }
            }
            $avgHours = count($durations) ? round(array_sum($durations) / count($durations), 1) : 0;

            // Oras-per-piraso per stage (min/pc) — justification ng avg time
            $stageMinsPerPiece = [];
            foreach ($stagePieces as $st => $pc) {
                $hrs = $stageDur[$st] ?? 0;
                $stageMinsPerPiece[$st] = ($pc > 0 && $hrs > 0) ? round(($hrs * 60) / $pc, 1) : 0;
            }
            // Overall: total na oras / kabuuang piraso (lahat ng stages)
            $totalStagePieces = array_sum($stagePieces);
            $overallMinsPerPiece = ($totalStagePieces > 0 && array_sum($durations) > 0)
                ? round((array_sum($durations) * 60) / $totalStagePieces, 1)
                : 0;

            $perGa[$ga->id] = [
                'user'             => $ga,
                'jobs'             => $jobs,
                'doneStages'       => $doneCount,
                'stages'           => $stageBreakdown,
                'stagePieces'      => $stagePieces,
                'stageMinsPerPiece'=> $stageMinsPerPiece,
                'overallMinsPerPiece' => $overallMinsPerPiece,
                'avgHours'         => $avgHours,
            ];
        }

        // Monthly trend (all GAs) — huling 12 buwan na may counted jobs
        $monthlyTrend = \DB::table('prototype_sales')
            ->selectRaw("DATE_FORMAT(ga_counted_at, '%Y-%m') as ym, COUNT(*) as total")
            ->whereNotNull('ga_counted_at')
            ->groupBy('ym')
            ->orderByDesc('ym')
            ->limit(12)
            ->get();

        // Recent counted jobs (para makita kung ano ang na-count) — Manager view only
        $recentCounted = \App\Models\PrototypeSale::whereNotNull('ga_counted_at')
            ->when(filled($month), fn ($q) => $q->whereMonth('ga_counted_at', (int) $month))
            ->when(filled($year), fn ($q) => $q->whereYear('ga_counted_at', (int) $year))
            ->orderByDesc('ga_counted_at')
            ->limit(15)
            ->get(['id', 'sales_number', 'customer_name', 'department_id', 'production_stage', 'ga_counted_at']);

        // ── Item quantity breakdown: kung ilang piraso per item type ang na-process ──
        // Group by base garment type (hal. 'POLO ZIPPER' at 'POLO BUTTON' → 'POLO') para mag-total nang tama.
        $itemBreakdown = [];      // ['POLO' => 12, 'JERSEY' => 8, ...]
        $itemDetail = [];         // variant-level: ['POLO BUTTON' => 3, 'POLO ZIPPER' => 5]
        $perGaPieces = [];        // GA id => kabuuang piraso
        foreach ($countedSales as $s) {
            $svcItems = is_string($s->services) ? json_decode($s->services, true) : ($s->services ?? []);
            foreach ((array) $svcItems as $svc) {
                if (!is_array($svc)) continue;
                $qty = (int) ($svc['quantity'] ?? 1);
                // Pangalan ng item: garment name > productType > name
                $sf = $svc['sublimationForm'] ?? [];
                $itemName = $sf['garment']['name']
                    ?? $svc['productType']
                    ?? $svc['name']
                    ?? $svc['product_name']
                    ?? 'Item';
                if (!is_string($itemName) || trim($itemName) === '') $itemName = 'Item';
                // Base type: unang salita ng garment name (POLO ZIPPER → POLO, JERSEY → JERSEY)
                $itemType = strtoupper(trim(explode(' ', trim($itemName))[0]));
                $itemBreakdown[$itemType] = ($itemBreakdown[$itemType] ?? 0) + $qty;
                // Detalyadong variant (POLO BUTTON, POLO ZIPPER, atbp.) — para makita kung ilan kada isa
                $itemDetail[$itemName] = ($itemDetail[$itemName] ?? 0) + $qty;
                // Per-GA: kung sinong GA may assignment sa sale na ito, idagdag ang piraso sa kanya
                $saleGAs = \App\Models\GaAssignment::where('prototype_sale_id', $s->id)
                    ->whereNotNull('completed_at')
                    ->pluck('user_id');
                foreach ($saleGAs as $gid) {
                    $perGaPieces[$gid] = ($perGaPieces[$gid] ?? 0) + $qty;
                }
            }
        }
        arsort($itemBreakdown);
        arsort($itemDetail);
        $totalPieces = array_sum($itemBreakdown);

        return view('sales.prototype.ga-dashboard', compact('gaUsers', 'perGa', 'totalCounted', 'monthlyTrend', 'recentCounted', 'month', 'year', 'itemBreakdown', 'itemDetail', 'totalPieces', 'perGaPieces'));
    }

    /**
     * Pending Payment page (Andrew 2026-10-09) — listahan ng mga order na naka-tag na
     * DISPATCH (ready_for_delivery), naka-group per Agent/User. Layunin: ipa-attach ang
     * payment at ipa-sagot ang notification ng mga agent.
     * Columns: Agent Name · SALES# · Total Amount · Pending Balance · Verified Balance · Unpaid Balance.
     */
    public function pendingPayment(Request $request)
    {
        $user = auth()->user();

        // (2026-12-09, Andrew) TRIAL — si Andrew (user #1) lang muna ang may access.
        // (2026-12-11, Andrew) IBINALIK sa lahat ng dating role, PERO may sariling
        // scoping na bago: ang hindi admin/COO/manager/accountant ay **sariling
        // benta lang** ang nakikita (dati, walang `sales_agent_id` filter para sa
        // kanila dahil "agent_id" lang ang tiningnan ng scopeApply).
        if (!$user) {
            abort(403, 'Unauthorized access.');
        }
        $__isPrivileged = $user->isAdmin() || $user->isCoo() || $user->isManager()
            || $user->isAccountant() || $user->isClassScoped() || $user->isDeptManager();
        // Kailangan may sariling dashboard access (para hindi basta sales_agent lang
        // na walang access sa My Sales).
        if (!$__isPrivileged && !$user->canAccessAgentDashboard()) {
            abort(403, 'Unauthorized access.');
        }

        // "dispatch" = naka-tag na DISPATCH (default, dati). "all" = lahat ng may
        // balanse (potential collectibles, kahit anong stage) — Andrew 2026-10-15.
        // (2026-11-27, Andrew) Bagong scope sa GITNA: "inprod" = nasa production pa
        // (HOLD, FOR SAMPLE, FOR APPROVAL, FOR FORMAT, PRINTING, PRESSING, CUTTING,
        // SEWING, QA). Nasabotahe ng stranding ang dating 2-option logic, kaya inilista
        // ang mga valid scope nang tahasan.
        $reqScope = (string) $request->input('scope');
        $scope = in_array($reqScope, ['all', 'inprod'], true) ? $reqScope : 'dispatch';
        // (2026-12-15, Andrew) iPrint/Consol (dept 1 & 2) ay may SARILING stage
        // listahan (tingnan ang $stageOrderNew sa board): STOCK PREPARATION,
        // STOCK LACKING, SAMPLE PRINT MUNA. Wala sila sa Class listahan, kaya
        // dati hindi lumalabas sa "Nasa Production (HOLD → QA)" ang iPrint
        // orders na nasa mga stage na iyon. Idinagdag dito; wala namang Class
        // sale ang naka-tag ng mga ito (verified sa DB: 0 Class rows).
        $inProdStages = ['HOLD', 'FOR SAMPLE', 'FOR APPROVAL', 'FOR FORMAT', 'PRINTING',
            'PRESSING', 'CUTTING', 'SEWING', 'QA',
            'STOCK PREPARATION', 'STOCK LACKING', 'SAMPLE PRINT MUNA'];

        // Base scope — kaparehong scoping ng Manager List.
        // (2026-12-11, Andrew) Privileged = admin / COO / manager / accountant /
        // dept manager (scoped sa dept nila). Ang iba (sales agent, iPrint agent)
        // ay **sariling benta lang** — ito ang dahilan ng "hindi na nila nakikita
        // ang sa kanila": dating may admin/COO/class lang sa check, kaya ang
        // dept manager (#64) ay nakakakuha ng walang-agent-filter na query.
        $scopeApply = function ($q) use ($user, $__isPrivileged) {
            if ($user && $user->isClassScoped() && !$user->isAdmin() && !$user->isCoo() && !$user->isManager()) {
                $q->where('department_id', 4);
            }
            $__deptScope = $user ? $user->scopedDepartmentId() : null;
            if ($__deptScope && !$user->isAdmin() && !$user->isCoo() && !$user->isManager()) {
                $q->where('department_id', $__deptScope);
            }
            if (!$__isPrivileged) {
                $q->where('sales_agent_id', $user ? $user->id : null);
            }
            return $q;
        };

        // List base — active lang (archived excluded, katulad ng dati).
        $base = \App\Models\PrototypeSale::query()->whereNull('archived_at');
        $scopeApply($base);

        // ---- Money KPIs (potential collectibles) — kaparehong basehan ng Production
        // dashboard ("Pa Sisingilin" + "Pending Verification"): status IN
        // (confirmed,in_production,pending,completed), KASAMA ang archived. ----
        $kpiBase = \App\Models\PrototypeSale::query()
            ->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed']);
        $scopeApply($kpiBase);
        $kpiSales = (clone $kpiBase)->get(['id', 'total_amount', 'deposit_paid', 'payment_status', 'review_settled_amount']);
        $kpiIds = $kpiSales->pluck('id');
        $verifiedStatuses = ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'];

        $paidBySale = collect();
        $pendingBySale = collect();
        $refundedBySale = collect();
        $salesWithPayments = collect();
        if ($kpiIds->isNotEmpty()) {
            $paidBySale = \DB::table('prototype_payments')
                ->whereIn('prototype_sale_id', $kpiIds)
                ->whereIn('payment_status', $verifiedStatuses)
                ->groupBy('prototype_sale_id')
                ->selectRaw('prototype_sale_id, SUM(amount) as amt')
                ->pluck('amt', 'prototype_sale_id');
            $pendingBySale = \DB::table('prototype_payments')
                ->whereIn('prototype_sale_id', $kpiIds)
                ->where('payment_status', 'pending')
                ->groupBy('prototype_sale_id')
                ->selectRaw('prototype_sale_id, SUM(amount) as amt')
                ->pluck('amt', 'prototype_sale_id');
            $refundedBySale = \DB::table('prototype_refunds')
                ->whereIn('prototype_sale_id', $kpiIds)
                ->where('refund_status', 'completed')
                ->groupBy('prototype_sale_id')
                ->selectRaw('prototype_sale_id, SUM(refund_amount) as amt')
                ->pluck('amt', 'prototype_sale_id');
            $salesWithPayments = \DB::table('prototype_payments')
                ->whereIn('prototype_sale_id', $kpiIds)
                ->distinct()
                ->pluck('prototype_sale_id');
        }

        $kpiCollectible = 0.0;
        $kpiCollectibleOrders = 0;
        $kpiPendingVerification = 0.0;
        foreach ($kpiSales as $ms) {
            $paid = $salesWithPayments->contains($ms->id)
                ? (float) ($paidBySale[$ms->id] ?? 0)
                : (float) ($ms->deposit_paid ?? 0);
            $refunded = (float) ($refundedBySale[$ms->id] ?? 0);
            $netPaid = max($paid - $refunded, 0);
            $due = max((float) $ms->total_amount - $netPaid - (float) ($ms->review_settled_amount ?? 0), 0);
            if ($due > 0.009) {
                $kpiCollectible += $due;
                $kpiCollectibleOrders++;
            }
            if ($salesWithPayments->contains($ms->id)) {
                $kpiPendingVerification += (float) ($pendingBySale[$ms->id] ?? 0);
            } elseif ((float) ($ms->deposit_paid ?? 0) > 0 && in_array($ms->payment_status, ['pending', null], true)) {
                $kpiPendingVerification += (float) $ms->deposit_paid;
            }
        }
        $kpi = [
            'collectible' => round($kpiCollectible, 2),
            'collectible_orders' => $kpiCollectibleOrders,
            'pending_verification' => round($kpiPendingVerification, 2),
        ];

        // ---- Filter option lists (mula sa scope) ----
        $agentOptions = (clone $base)->whereNotNull('sales_agent_id')
            ->select('sales_agent_id', 'sales_agent_name')
            ->distinct()
            ->orderBy('sales_agent_name')
            ->get();
        $stageOptions = (clone $base)->whereNotNull('production_stage')
            ->distinct()
            ->orderBy('production_stage')
            ->pluck('production_stage');

        // (2026-12-07, Andrew) Shop filter — parehong basehan ng "Shop" column
        // (shopLabelForSale: sales_departments.name, fallback department_name/code).
        // Kinukuha sa DB para eksakto ang label na lumalabas sa table.
        $shopOptions = collect();
        $__shopDeptIds = (clone $base)->whereNotNull('department_id')->distinct()->pluck('department_id');
        if ($__shopDeptIds->isNotEmpty()) {
            $shopOptions = \DB::table('sales_departments')
                ->whereIn('id', $__shopDeptIds)
                ->orderBy('name')
                ->pluck('name');
        }
        $__shopNamesNoDept = (clone $base)->whereNull('department_id')
            ->whereNotNull('department_name')
            ->distinct()
            ->orderBy('department_name')
            ->pluck('department_name');
        if ($__shopNamesNoDept->isNotEmpty()) {
            $shopOptions = $shopOptions->merge($__shopNamesNoDept);
        }

        // ---- List query (may filters) ----
        $query = (clone $base)->with(['payments', 'completedRefunds', 'salesAgent']);
        if ($scope === 'dispatch') {
            // (2026-11-27, Andrew) Kasama na ang UNPAID stage — ang sisingilin niya sa
            // USER ay nagmumula sa DISPATCH at UNPAID orders, dapat sabay makita.
            $query->whereIn('production_stage', ['DISPATCH', 'UNPAID']);
        } elseif ($scope === 'inprod') {
            // (2026-11-27, Andrew) Nasa production pa — HOLD hanggang QA.
            $query->whereIn('production_stage', $inProdStages);
        }
        $filters = [
            'scope' => $scope,
            'agent_id' => $request->input('agent_id'),
            'stage' => $request->input('stage'),
            'shop' => $request->input('shop'),
            'q' => $request->input('q'),
            'show_all' => $request->boolean('show_all'),
        ];
        // (2026-12-07, Andrew) Shop filter — tinutugma ang Shop column sa table.
        // Sa DB: departamento ayon sa sales_departments.name (o department_name).
        if ($request->filled('shop')) {
            $shopVal = trim((string) $request->shop);
            $shopDeptId = \DB::table('sales_departments')->where('name', $shopVal)->value('id');
            if ($shopDeptId) {
                $query->where('department_id', $shopDeptId);
            } else {
                $query->whereNull('department_id')->where('department_name', $shopVal);
            }
        }
        if ($request->filled('agent_id')) {
            $query->where('sales_agent_id', (int) $request->agent_id);
        }
        if ($request->filled('stage')) {
            $query->where('production_stage', $request->stage);
        }
        if ($request->filled('q')) {
            $term = '%' . trim($request->q) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('customer_name', 'like', $term)
                  ->orWhere('sales_number', 'like', $term)
                  ->orWhere('sales_agent_name', 'like', $term);
            });
        }

        $sales = $query->orderBy('sales_agent_name')->orderBy('id')->get();

        // (2026-12-09, Andrew) "Naka-tag na ganito katagal" — gaano na katagal nasa
        // DISPATCH o UNPAID ang order. Pinagmulan: production_stage_logs (to_stage =
        // kasalukuyang stage, pinakahuling entry). Read-only; walang isinusulat.
        // (2026-12-11, Andrew) Pinalawak: hindi lang DISPATCH/UNPAID — lahat ng
        // kasalukuyang stage, para sa "Nasa Production (HOLD → QA)" list may
        // "X araw naka-PRINTING" din. Read-only pa rin.
        $stageSince = [];
        $__dispatchUnpaidIds = $sales->pluck('id');
        if ($__dispatchUnpaidIds->isNotEmpty()) {
            $__logs = \DB::table('production_stage_logs')
                ->whereIn('prototype_sale_id', $__dispatchUnpaidIds)
                ->orderBy('id')
                ->get(['prototype_sale_id', 'to_stage', 'created_at']);
            $__stageOfSale = $sales->pluck('production_stage', 'id');
            foreach ($__logs as $__l) {
                // Pinakabagong log lang na tumutugma sa kasalukuyang stage ang itinatabi.
                if ((string) $__l->to_stage === (string) ($__stageOfSale[$__l->prototype_sale_id] ?? '')) {
                    $stageSince[$__l->prototype_sale_id] = $__l->created_at;
                }
            }
        }

        $rows = [];
        $running = ['total' => 0.0, 'pending' => 0.0, 'verified' => 0.0, 'unpaid' => 0.0, 'pieces' => 0];
        foreach ($sales as $s) {
            $pending  = (float) $s->payments->where('payment_status', 'pending')->sum('amount');
            $verified = (float) $s->net_paid;                 // verified payments − completed refunds
            $total    = (float) ($s->total_amount ?? 0);
            $unpaid   = (float) $s->balance_due_computed;     // total − verified − review-settled
            $agent    = $s->sales_agent_name ?: ($s->salesAgent->name ?? 'Unassigned');
            $shop     = $this->shopLabelForSale($s);
            $project  = $this->projectLabelForSale($s);
            // (2026-12-02, Andrew) Column "Pcs" — numero lang, walang "pcs" na salita.
            $pieces   = $this->piecesForSale($s);

            $rows[] = [
                'agent'     => $agent,
                'pieces'    => $pieces,
                'agent_id'  => $s->sales_agent_id,
                'id'        => $s->id,
                'number'    => $s->sales_number,
                'customer'  => $s->customer_name,
                'shop'      => $shop,
                'project'   => $project,
                // (2026-11-27, Andrew) Production status column — hiwalay sa Stage.
                // Dito makikita kung DISPATCH o UNPAID ang tag ng order.
                'prod_status' => $s->production_stage ?: (strtoupper((string) ($s->kanban_status ?? '')) ?: '—'),
                // (2026-12-09, Andrew) Gaano na katagal naka-tag (DISPATCH / UNPAID).
                'stage_since'  => $stageSince[$s->id] ?? null,
                'stage_days'   => isset($stageSince[$s->id])
                    ? max(0, (int) floor((time() - strtotime((string) $stageSince[$s->id])) / 86400))
                    : null,
                'stage'     => $s->production_stage ?: ($s->kanban_status ?? ''),
                'total'     => $total,
                'pending'   => $pending,
                'verified'  => $verified,
                'unpaid'    => $unpaid,
                'has_unpaid' => $unpaid > 0.0001,
            ];
            $running['total']    += $total;
            $running['pending']  += $pending;
            $running['verified'] += $verified;
            $running['unpaid']   += $unpaid;
            $running['pieces']   += $pieces;
        }

        // Sa "all" scope: ipakita lang ang may balanse (potential collectibles) by default,
        // maliban kung naka-check ang "ipakita lahat".
        if ($scope === 'all' && !$filters['show_all']) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['has_unpaid']));
        }

        // Per-agent grouping (alphabetical), at per-agent subtotals.
        $groups = [];
        foreach (collect($rows)->groupBy('agent')->sortKeys() as $agent => $rowsOfAgent) {
            $sub = ['total' => 0.0, 'pending' => 0.0, 'verified' => 0.0, 'unpaid' => 0.0, 'pieces' => 0];
            foreach ($rowsOfAgent as $r) {
                $sub['pieces']   += (int) ($r['pieces'] ?? 0);
                $sub['total']    += $r['total'];
                $sub['pending']  += $r['pending'];
                $sub['verified'] += $r['verified'];
                $sub['unpaid']   += $r['unpaid'];
            }
            $groups[] = ['agent' => $agent, 'rows' => $rowsOfAgent->values(), 'sub' => $sub];
        }

        // "List as Text" (Andrew 2026-10-09) — copy-paste friendly na teksto ng listahan.
        $lines = [];
        $lines[] = $scope === 'all'
            ? '💳 PENDING PAYMENT — LAHAT NG MAY BALANSE (potential collectibles)'
            : ($scope === 'inprod'
                ? '💳 PENDING PAYMENT — NASA PRODUCTION PA (HOLD → QA)'
                : '💳 PENDING PAYMENT — DISPATCH + UNPAID orders');
        $lines[] = 'As of: ' . now()->format('M j, Y g:i A');
        $lines[] = count($rows) . ' order · ' . count($groups) . ' agent';
        $lines[] = '';
        $lines[] = '📌 Note: Pa-attach ng payment, at pa-sagot ng notification (urgent notifications na hindi pa nasasagot).';
        $lines[] = '';
        foreach ($groups as $g) {
            $lines[] = '👤 ' . $g['agent'] . ' (' . count($g['rows']) . ') — Unpaid ₱' . number_format($g['sub']['unpaid'], 2);
            foreach ($g['rows'] as $r) {
                $lines[] = '  ' . $r['agent']
                    . ' | ' . $r['number']
                    . ' | ' . ($r['shop'] ?? '—')
                    . ' | ' . ($r['prod_status'] ?? '—')
                    . (isset($r['stage_days']) && $r['stage_days'] !== null
                        ? ' (' . (int) $r['stage_days'] . 'd naka-tag)' : '')
                    . ' | ' . (int) ($r['pieces'] ?? 0)
                    . ' | Total ₱' . number_format($r['total'], 2)
                    . ' | Verified ₱' . number_format($r['verified'], 2)
                    . ' | Unpaid ₱' . number_format($r['unpaid'], 2)
                    . ' | Pending ₱' . number_format($r['pending'], 2);
            }
            $lines[] = '';
        }
        $lines[] = '----';
        $lines[] = 'GRAND TOTAL | Total ₱' . number_format($running['total'], 2)
            . ' | Verified ₱' . number_format($running['verified'], 2)
            . ' | Unpaid ₱' . number_format($running['unpaid'], 2)
            . ' | Pending ₱' . number_format($running['pending'], 2);
        $ppText = implode("\n", $lines);

        return view('sales.prototype.pending-payment', [
            'groups'       => $groups,
            'running'      => $running,
            'orderCount'   => count($rows),
            'agentCount'   => count($groups),
            'ppText'       => $ppText,
            'kpi'          => $kpi,
            'filters'      => $filters,
            'agentOptions' => $agentOptions,
            'stageOptions' => $stageOptions,
            'shopOptions'  => $shopOptions->unique()->values(),
        ]);
    }

    /**
     * (2026-11-30, Andrew) ADMIN-ONLY TV slideshow ng Production Queue.
     * 6 o 9 cards kada slide (TV-safe), priority 1-15 muna, tapos susunod na batches.
     * Read-only — walang DB write; reuses productionQueueList() data.
     */
    public function productionQueueSlideshow(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$this->canViewQueueSlideshow($user)) {
            abort(403, 'Unauthorized access.');
        }

        // (2026-11-30, Andrew) Hierarchy: PRIORITY muna (1-15, tapos susunod na batch),
        // saka OVERDUE. Hindi kasama ang QA (tapos na ang production doon).
        // (2026-12-02, Andrew) Warehouse TV = slideshow only. Ang list data ay
        // internal lang dito; ang page mismo ay naka-block sa canViewQueueListOnly().
        $isSlideshowOnly = method_exists($user, 'isQueueSlideshowOnly') && $user->isQueueSlideshowOnly();
        $req = Request::create($request->path(), 'GET', array_merge($request->query(), [
            'exclude_qa' => 1,
            'slideshow_only' => $isSlideshowOnly ? 1 : 0,
        ]));
        $data = $this->productionQueueList($req)->getData();

        // Flatten: isang card kada service item (kasama ang ADDITIONAL items).
        $flat = [];
        foreach ($data['rows'] as $r) {
            foreach ($r['items'] as $it) {
                $flat[] = $it + [
                    'agent' => $r['agent'],
                    'stage' => $r['stage'],
                    'due' => $r['due'],
                    'due_raw' => $r['due_raw'] ?? '',
                    'priority' => $r['priority'],
                    'sale' => $r['id'],
                    'number' => $r['number'],
                ];
            }
        }

        $today = \Carbon\Carbon::today();

        // Due stamp ng bawat card + overdue flag (para sa sorting at badge).
        foreach ($flat as $i => $c) {
            $flat[$i]['days_late'] = 0;
            $raw = (string) ($c['due_raw'] ?? '');
            if ($raw !== '') {
                $d = \Carbon\Carbon::parse($raw)->startOfDay();
                $diff = $today->diffInDays($d, false);
                $flat[$i]['days_late'] = $diff < 0 ? abs((int) $diff) : 0;
            }
        }

        $isOverdue = function ($c) {
            return !empty($c['days_late']) && $c['days_late'] > 0;
        };

        $withPrio = array_values(array_filter($flat, function ($c) {
            return !empty($c['priority']);
        }));
        $noPrio = array_values(array_filter($flat, function ($c) {
            return empty($c['priority']);
        }));

        $batchKeys = array_values(array_unique(array_map(function ($c) {
            return (int) $c['priority'];
        }, $withPrio)));
        sort($batchKeys);

        $byOverdue = function ($a, $b) {
            return ($b['days_late'] ?? 0) <=> ($a['days_late'] ?? 0);
        };

        // (1) Priority batches: 1, 2, 3 ... hanggang 15 (mga batch na may laman lang),
        //     bawat batch naka-overdue-first.
        $cards = [];
        foreach ($batchKeys as $k) {
            $batch = array_values(array_filter($withPrio, function ($c) use ($k) {
                return (int) $c['priority'] === $k;
            }));
            usort($batch, $byOverdue);
            $cards = array_merge($cards, $batch);
        }

        // (2) Walang priority: OVERDUE muna (pinakamatagal na late sa taas), tapos
        //     ang hindi pa late ayon sa lakas ng "malapit nang ma-late".
        // (2026-11-30, Andrew) Huwag lahat — TOP 15 lang sa overdue, at TOP 15 lang
        // din sa hindi pa late. Kapag may bagong overdue, awtomatikong pumapasok sila.
        $TOP_N = 15;

        $od = array_values(array_filter($noPrio, $isOverdue));
        $notOd = array_values(array_filter($noPrio, function ($c) use ($isOverdue) {
            return !$isOverdue($c);
        }));
        usort($od, $byOverdue);
        usort($notOd, function ($a, $b) {
            return ($b['days_late'] ?? 0) <=> ($a['days_late'] ?? 0);
        });
        $od = array_slice($od, 0, $TOP_N);
        $notOd = array_slice($notOd, 0, $TOP_N);
        $cards = array_merge($cards, $od, $notOd);

        // (2026-11-30, Andrew) 5, 6, o 9 cards kada slide.
        $perSlide = (int) $request->input('per', 6);
        if (!in_array($perSlide, [5, 6, 9], true)) {
            $perSlide = 6;
        }
        // (2026-11-30, Andrew) 7 seconds ang default na palit.
        $seconds = (int) $request->input('sec', 7);
        if ($seconds < 3 || $seconds > 120) {
            $seconds = 7;
        }

        $slides = array_chunk($cards, $perSlide);

        // (2026-12-03, Andrew) Admin note — lalabas bilang HULING slide, hindi kasama sa
        // card count/sorting ng production. Read-only sa TV; ang pagsulat ay hiwalay.
        $queueNotes = [];
        $queueNoteRows = [];
        try {
            $rows = \Illuminate\Support\Facades\DB::table('production_queue_notes')
                ->where('is_active', 1)
                ->orderBy('id')
                ->limit(5)
                ->get(['id', 'body']);
            foreach ($rows as $r) {
                // (2026-12-03, Andrew) Huwag durugin ang line breaks — binabasa ito
                // ng TV at dapat may blankong linya kung may Enter ang admin.
                $txt = trim((string) $r->body);
                $txt = preg_replace('/[\t ]+/u', ' ', $txt);
                $txt = preg_replace('/\n{3,}/u', "\n\n", $txt);
                if ($txt === '') {
                    continue;
                }
                $queueNoteRows[] = ['id' => (int) $r->id, 'body' => $txt];
                $queueNotes[] = $txt;
            }
        } catch (\Throwable $e) {
            $queueNotes = [];
            $queueNoteRows = [];
        }

        return view('production.queue-slideshow', [
            'queueNotes' => $queueNotes,
            'queueNoteRows' => $queueNoteRows,
            'slides' => $slides,
            'perSlide' => $perSlide,
            'seconds' => $seconds,
            'cardCount' => count($cards),
            'prioCount' => count($withPrio),
            'overdueCount' => count(array_filter($cards, $isOverdue)),
            // (2026-11-30, Andrew) Signature para sa LIVE sync: kapag nagbago ang
            // production tagging / priority / due / items, iba na ito -> magre-reload
            // ang TV page. Read-only; walang DB write.
            'slidesSig' => md5(collect($cards)->map(function ($c) {
                return ($c['sale'] ?? '') . '|' . ($c['stage'] ?? '') . '|' . ($c['priority'] ?? '')
                    . '|' . ($c['due'] ?? '') . '|' . ($c['qty'] ?? '') . '|' . ($c['fabric'] ?? '')
                    . '|' . ($c['project'] ?? '') . '|' . ($c['agent'] ?? '');
            })->implode('~')),
            'topN' => $TOP_N,
            'generatedAt' => now(),
        ]);
    }

    /**
     * (2026-12-03, Andrew) Admin-only: mag-save ng note na lumalabas sa TV slideshow.
     * Kapag blangko, patayin na lang ang lahat ng aktibong note (clear).
     */
    public function productionQueueSlideshowNoteSave(Request $request)
    {
        $user = auth()->user();
        if (!$user || !method_exists($user, 'isAdmin') || !$user->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }

        // (2026-12-03, Andrew) Panatilihin ang Enter/blankong linya ng admin.
        $body = (string) $request->input('body', '');
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = preg_replace('/[\t ]+/u', ' ', $body);
        $body = preg_replace('/\n{3,}/u', "\n\n", $body);
        $body = trim($body);
        $noteId = (int) $request->input('note_id', 0);
        if (mb_strlen($body) > 600) {
            $body = mb_substr($body, 0, 600);
        }

        try {
            $tbl = \Illuminate\Support\Facades\DB::table('production_queue_notes');

            if ($noteId > 0) {
                // (2026-12-03, Andrew) I-edit ang umiiral na note. Blangko = burahin.
                if ($body === '') {
                    $tbl->where('id', $noteId)->delete();
                    $msg = 'Nabura ang note.';
                } else {
                    $tbl->where('id', $noteId)->update(['body' => $body, 'updated_at' => now()]);
                    $msg = 'Na-update ang note.';
                }
            } elseif ($body !== '') {
                // Bagong note — idagdag, hindi palitan ang meron na.
                $count = $tbl->where('is_active', 1)->count();
                if ($count >= 5) {
                    return response()->json(['ok' => false, 'message' => 'Hanggang 5 notes lang para hindi mapuno ang TV.'], 422);
                }
                $tbl->insert([
                    'body' => $body,
                    'created_by' => $user->id,
                    'is_active' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $msg = 'Naidagdag ang note. Lalabas ito bilang slide sa TV.';
            } else {
                $msg = 'Walang binago (blangko).';
            }
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Hindi na-save: ' . $e->getMessage()], 500);
        }

        return response()->json(['ok' => true, 'message' => $msg, 'note' => $body]);
    }

    /**
     * (2026-12-08, Andrew) REPLACEMENT APPROVALS — read-only queue para kay CEO.
     * Makikita lahat ng replacement request (pending / approved / rejected),
     * kasama kung SINO ang nag-submit at kailan. Walang ginagalaw na data;
     * approve/reject ay nasa sale page pa rin (hindi duplikado dito).
     */
    /**
     * (2026-12-09, Andrew) DRAFT — Settings para sa Collection Rules.
     *
     * Hanggang dito lang: ipinapakita ang kasalukuyang settings, ang preview ng
     * mga naaapektuhan, at ang dry-run listahan. WALANG notification na
     * ipinapadala at WALANG lock — kahit naka-ON ang toggle, walang tumatakbo
     * dahil wala pang automation command.
     */
    public function collectionRules(Request $request)
    {
        $user = auth()->user();
        if (!$user || ((int) $user->id !== 1 && !$user->isAdmin())) {
            abort(403, 'Collection rules ay para sa admin muna.');
        }

        $snapshot = \App\Services\CollectionRulesService::snapshot();
        $saved = $request->session()->pull('cr_saved', false);

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'is_active' => 'nullable|boolean',
                'dry_run' => 'nullable|boolean',
                'notify_after_days' => 'required|integer|min:1|max:120',
                'notify_repeat_days' => 'required|integer|min:1|max:120',
                'notify_hour' => 'required|integer|min:0|max:23',
                'basis' => 'required|in:percent_of_total,percent_of_unpaid,flat_amount',
                'enforcement' => 'required|in:warn,block',
                'thresholds_json' => 'nullable|string',
            ]);

            $thresholds = [];
            $raw = json_decode((string) ($data['thresholds_json'] ?? '[]'), true);
            if (is_array($raw)) {
                foreach ($raw as $t) {
                    if (!is_array($t)) {
                        continue;
                    }
                    $thresholds[] = [
                        'day' => max(1, (int) ($t['day'] ?? 0)),
                        'percent' => max(0, min(100, (int) ($t['percent'] ?? 0))),
                        'amount' => max(0, (float) ($t['amount'] ?? 0)),
                    ];
                }
            }
            usort($thresholds, fn ($a, $b) => $a['day'] <=> $b['day']);
            if (empty($thresholds)) {
                $thresholds = \App\Services\CollectionRulesService::DEFAULTS['thresholds'];
            }

            $payload = [
                'is_active' => $request->boolean('is_active'),
                'dry_run' => $request->boolean('dry_run'),
                'notify_after_days' => (int) $data['notify_after_days'],
                'notify_repeat_days' => (int) $data['notify_repeat_days'],
                'notify_hour' => (int) $data['notify_hour'],
                'basis' => $data['basis'],
                'enforcement' => $data['enforcement'],
                'thresholds' => json_encode($thresholds),
                'updated_by' => $user->id,
                'updated_at' => now(),
            ];

            $exists = \DB::table('collection_rules_settings')->orderBy('id')->first();
            if ($exists) {
                \DB::table('collection_rules_settings')->where('id', $exists->id)->update($payload);
            } else {
                $payload['created_at'] = now();
                \DB::table('collection_rules_settings')->insert($payload);
            }

            // Redirect-after-POST para hindi maulit ang save sa refresh
            // (at hindi na kailangang i-handle ang double submit).
            return redirect()
                ->route('sales.prototype.collection-rules')
                ->with('cr_saved', true);
        }

        return view('sales.prototype.collection-rules', [
            'snapshot' => $snapshot,
            'saved' => $saved,
            'modes' => \App\Services\CollectionRulesService::MODES,
        ]);
    }

    public function replacementApprovals(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }

        $filter = trim((string) $request->input('filter', 'pending')); // pending | approved | rejected | all
        $q = trim((string) $request->input('q', ''));

        $query = \DB::table('prototype_sales')
            ->whereNotNull('replacement_status')
            ->where('replacement_status', '!=', 'none');

        if ($filter === 'pending') {
            $query->where('replacement_status', 'pending');
        } elseif ($filter === 'approved') {
            $query->where('replacement_status', 'approved');
        } elseif ($filter === 'rejected') {
            $query->where('replacement_status', 'rejected');
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($w) use ($like) {
                $w->where('sales_number', 'like', $like)
                  ->orWhere('customer_name', 'like', $like)
                  ->orWhere('replacement_sales_number', 'like', $like)
                  ->orWhere('replacement_damage_report_no', 'like', $like);
            });
        }

        $sales = $query->orderByDesc('replacement_requested_at')->orderByDesc('id')->get();

        // Pangalan ng mga tao (isang query lang, hindi per row).
        $userIds = $sales->pluck('replacement_requested_by')
            ->merge($sales->pluck('replacement_approved_by'))
            ->filter()->unique()->values()->all();
        $names = $userIds ? \DB::table('users')->whereIn('id', $userIds)->pluck('name', 'id') : collect();

        $rows = [];
        foreach ($sales as $s) {
            $rows[] = [
                'id'         => $s->id,
                'number'     => $s->sales_number,
                'customer'   => $s->customer_name,
                'project'    => $this->projectLabelForSale($s),
                'shop'       => $this->shopLabelForSale($s),
                'stage'      => $s->production_stage ?: ($s->kanban_status ?? '—'),
                'agent'      => $s->sales_agent_name ?: '—',
                'status'     => $s->replacement_status,
                'req_by'     => $names[$s->replacement_requested_by] ?? ('User #' . ($s->replacement_requested_by ?: '—')),
                'req_at'     => $s->replacement_requested_at,
                'ok_by'      => $s->replacement_approved_by ? ($names[$s->replacement_approved_by] ?? ('User #' . $s->replacement_approved_by)) : null,
                'ok_at'      => $s->replacement_approved_at,
                'rej_at'     => $s->replacement_rejected_at,
                'rej_reason' => $s->replacement_reject_reason,
                'ref_sale'   => $s->replacement_sales_number,
                'ref_dmg'    => $s->replacement_damage_report_no,
                'pending_days' => $s->replacement_requested_at
                    ? (int) \Carbon\Carbon::parse($s->replacement_requested_at)->diffInDays(now())
                    : null,
            ];
        }

        // Counts para sa tabs
        $counts = [
            'pending'  => \DB::table('prototype_sales')->where('replacement_status', 'pending')->count(),
            'approved' => \DB::table('prototype_sales')->where('replacement_status', 'approved')->count(),
            'rejected' => \DB::table('prototype_sales')->where('replacement_status', 'rejected')->count(),
            'all'      => \DB::table('prototype_sales')->whereNotNull('replacement_status')->where('replacement_status', '!=', 'none')->count(),
        ];

        return view('sales.prototype.replacement-approvals', [
            'rows'   => $rows,
            'counts' => $counts,
            'filter' => $filter,
            'q'      => $q,
        ]);
    }

    /**
     * (2026-11-30, Andrew) MP4 slide video — i-save sa USB at i-play sa TV/player.
     * Admin-only, display only (walang DB write).
     */
    public function productionQueueSlideshowVideo(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$this->canViewQueueListOnly($user)) {
            abort(403, 'Unauthorized access.');
        }

        $per = (int) $request->input('per', 9);
        if (!in_array($per, [5, 6, 9], true)) {
            $per = 9;
        }
        $sec = (int) $request->input('sec', 7);
        if ($sec < 3 || $sec > 120) {
            $sec = 7;
        }

        $data = $this->productionQueueSlideshow(Request::create($request->path(), 'GET', [
            'per' => $per,
            'sec' => $sec,
        ]))->getData();

        // (2026-12-02, Andrew) Ang Warehouse TV account ay slideshow lang — walang MP4.
        if (method_exists($user, 'isQueueSlideshowOnly') && $user->isQueueSlideshowOnly()) {
            abort(403, 'Unauthorized access.');
        }

        $renderer = new \App\Support\ProductionQueueVideo();
        try {
            $file = $renderer->render($data['slides'], $per, $sec);
        } catch (\Throwable $e) {
            $renderer->cleanup();
            \Log::error('productionQueueSlideshowVideo failed for user ' . $user->id . ': ' . $e->getMessage());
            abort(500, 'Hindi magawa ang MP4 ngayon. Nai-report na sa admin.');
        }
        $renderer->cleanup();

        $name = 'production-queue-' . $per . 'up-' . now()->format('Ymd-Hi') . '.mp4';

        return response()->download($file, $name, [
            'Content-Type' => 'video/mp4',
        ])->deleteFileAfterSend(true);
    }

    /**
     * (2026-11-30, Andrew) Mabilisang "may nagbago ba?" endpoint para sa TV page.
     * Signature lang ang ibinabalik — walang data leak, read-only.
     */
    public function productionQueueSlideshowData(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$this->canViewQueueSlideshow($user)) {
            abort(403, 'Unauthorized access.');
        }

        // (2026-12-03, Andrew) Slideshow-only (Warehouse TV) ay walang Queue List access,
        // kaya hayaang pumasok nang internal para hindi 403 ang LIVE sync niya.
        $isSlideshowOnly = method_exists($user, 'isQueueSlideshowOnly') && $user->isQueueSlideshowOnly();
        $data = $this->productionQueueSlideshow(Request::create($request->path(), 'GET', [
            'per' => $request->input('per', 9),
            'sec' => $request->input('sec', 15),
            'slideshow_only' => $isSlideshowOnly ? 1 : 0,
        ]))->getData();

        // (2026-12-03, Andrew) Kasama na sa sig ang ADMIN NOTE, para kapag may
        // dinagdag/binago sa notes, awtomatikong nagre-refresh ang TV — walang manual.
        $noteSig = '';
        try {
            $noteSig = (string) (\Illuminate\Support\Facades\DB::table('production_queue_notes')
                ->where('is_active', 1)
                ->orderByDesc('id')
                ->value('body') ?? '');
        } catch (\Throwable $e) {
            $noteSig = '';
        }

        return response()->json([
            'sig' => md5(((string) ($data['slidesSig'] ?? '')) . '|note|' . trim($noteSig)),
            'cards' => $data['cardCount'] ?? 0,
            'late' => $data['overdueCount'] ?? 0,
            'at' => now()->toIso8601String(),
        ]);
    }

    /**
     * (2026-11-30, Andrew) Offline na kopya ng TV slideshow — isang HTML file lang,
     * walang internet o login, para i-play sa TV via USB. Admin-only.
     * Display only; walang DB write.
     */
    public function productionQueueSlideshowOffline(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$this->canViewQueueListOnly($user)) {
            abort(403, 'Unauthorized access.');
        }

        $data = $this->productionQueueSlideshow($request)->getData();
        $cards = [];
        foreach ($data['slides'] as $slide) {
            foreach ($slide as $c) {
                $cards[] = $c;
            }
        }

        // Base64 embed ng larawan para gumana kahit walang internet sa TV (USB).
        $publicRoot = public_path();
        $embedded = 0;
        $missing = 0;
        foreach ($cards as $i => $c) {
            $src = (string) ($c['mockup'] ?? '');
            $dataUri = '';
            if ($src !== '') {
                $path = null;
                if (str_starts_with($src, '/')) {
                    $path = $publicRoot . $src;
                }
                if ($path && is_file($path)) {
                    // (2026-11-30) I-resize muna sa max 1200px / JPEG q80 bago i-embed —
                    // 108 mockups x ~500KB = 62MB ang raw; dito bumababa sa ilang MB lang,
                    // kaya kayang i-play sa TV mula sa USB.
                    $bin = null;
                    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                        $raw = @file_get_contents($path);
                        if ($raw !== false) {
                            $img = @imagecreatefromstring($raw);
                            if ($img !== false) {
                                $w = imagesx($img);
                                $h = imagesy($img);
                                $max = 1200;
                                if ($w > $max || $h > $max) {
                                    $sc = min($max / max($w, 1), $max / max($h, 1));
                                    $nw = max(1, (int) round($w * $sc));
                                    $nh = max(1, (int) round($h * $sc));
                                    $dst = imagecreatetruecolor($nw, $nh);
                                    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                                    imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                                    imagedestroy($img);
                                    $img = $dst;
                                }
                                ob_start();
                                imagejpeg($img, null, 80);
                                $bin = ob_get_clean();
                                imagedestroy($img);
                            }
                        }
                    }
                    if ($bin === null) {
                        // Fallback (walang GD): gamitin ang orihinal.
                        $bin = @file_get_contents($path);
                    }
                    if ($bin !== false && $bin !== null && $bin !== '') {
                        $dataUri = 'data:image/jpeg;base64,' . base64_encode($bin);
                        $embedded++;
                    }
                }
            }
            if ($dataUri === '') {
                $missing++;
            }
            $cards[$i]['mockup_inline'] = $dataUri;
        }

        $html = view('production.queue-slideshow-offline', [
            'cards' => $cards,
            'perSlide' => $data['perSlide'],
            'seconds' => $data['seconds'],
            'generatedAt' => now(),
            'cardCount' => count($cards),
            'overdueCount' => $data['overdueCount'],
            'embedded' => $embedded,
            'missing' => $missing,
        ])->render();

        $name = 'production-queue-' . now()->format('Ymd-Hi') . '.html';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * (2026-11-30) Safe stringifier para sa mixed data (string | array | null).
     * Ang services/sublimationForm fields ay minsan array (ex. {"id","name"}), minsan
     * string — kaya kailangang hindi mag-"Array to string conversion".
     */
    private static function ipxText($v, string $fallback = ''): string
    {
        if (is_string($v)) {
            return trim($v);
        }
        if (is_array($v)) {
            foreach (['name', 'label', 'title', 'value', 'text'] as $k) {
                if (isset($v[$k]) && is_scalar($v[$k])) {
                    return trim((string) $v[$k]);
                }
            }
            return $fallback;
        }
        if (is_scalar($v)) {
            return trim((string) $v);
        }
        return $fallback;
    }

    /**
     * (2026-11-30, Andrew) ADMIN-ONLY "Production Queue" — listahan ng mga order na nasa
     * production (FOR FORMAT -> QA) kasama ang MOCKUP, 1-word project name, at FABRIC.
     * Read-only; walang DB write at walang binabago sa existing pages/features.
     */
    /**
     * (2026-11-30, Andrew) Sino ang puwedeng makakita ng Production Queue pages.
     * Admin + dalawang partikular na user (Mark Lorenz - GA, Mary Ann - QA).
     * Id-based para hindi lumawak ang access sa lahat ng GA/QA.
     */
    protected function canViewProductionQueue($user): bool
    {
        if (!$user) {
            return false;
        }
        if (method_exists($user, 'isAdmin') && $user->isAdmin()) {
            return true;
        }
        $allowedIds = (array) config('production_queue.allowed_user_ids', [22, 31]);
        $allowedEmails = (array) config('production_queue.allowed_emails', [
            'graphicartist2@classapparelph.com',
            'qaclass1@classapparelph.com',
        ]);

        if (in_array((int) $user->id, array_map('intval', $allowedIds), true)) {
            return true;
        }

        // (2026-12-02, Andrew) Username-based grant (hal. "warehouse") — para kahit
        // ibang account id, mananatiling tama ang access.
        $allowedUsernames = (array) config('production_queue.allowed_usernames', []);
        if (!empty($user->username)
            && in_array(strtolower((string) $user->username), array_map('strtolower', $allowedUsernames), true)) {
            return true;
        }

        return in_array(strtolower((string) $user->email), array_map('strtolower', $allowedEmails), true);
    }

    /**
     * (2026-12-02, Andrew) Ang Warehouse TV account ay SLIDESHOW viewer lang —
     * walang list view, walang MP4 download. Read-only pa rin; walang DB write.
     */
    /**
     * (2026-12-02, Andrew) Warehouse TV = slideshow lang.
     * Bawal ang Queue List, MP4, at HTML download.
     */
    protected function canViewQueueListOnly($user): bool
    {
        if (!$user) {
            return false;
        }

        // (2026-12-03, Andrew) Slideshow-only accounts (Warehouse TV) get the
        // read-only Queue List page too. Walang download/video links doon, kaya safe.
        return $this->canViewProductionQueue($user);
    }

    /**
     * Slideshow-only accounts (Warehouse TV) — pasok lang sa slideshow.
     */
    protected function canViewQueueSlideshow($user): bool
    {
        return $this->canViewProductionQueue($user);
    }

    public function productionQueueList(Request $request)
    {
        $user = auth()->user();
        // (2026-11-30, Andrew) Admin + ang dalawang in-approve na user lang ang puwede:
        // Mark Lorenz (GA) at Mary Ann (QA). Read-only page, walang binabago.
        // (2026-12-02) Exception: internal call mula sa slideshow para sa
        // slideshow-only accounts (Warehouse TV) — data lang, hindi page.
        $isInternalSlideshow = $request->boolean('slideshow_only');
        if ($isInternalSlideshow) {
            if (!$user || !$this->canViewQueueSlideshow($user)) {
                abort(403, 'Unauthorized access.');
            }
        } elseif (!$user || !$this->canViewQueueListOnly($user)) {
            abort(403, 'Unauthorized access.');
        }

        $stages = ['FOR FORMAT', 'PRINTING', 'PRESSING', 'CUTTING', 'SEWING', 'QA'];

        // (2026-11-30, Andrew) Puwedeng iwanan ang QA sa labas — para sa slideshow
        // "hindi pa tapos" lang ang ipinapakita.
        if ($request->boolean('exclude_qa')) {
            $stages = array_values(array_diff($stages, ['QA']));
        }

        // (2026-11-30, Andrew) CLASS lang — huwag isama ang iPrint / Consol orders
        // (department_id 4 = Class). Para klaseng order lang ang laman ng TV.
        $sales = \App\Models\PrototypeSale::query()
            ->whereNull('archived_at')
            ->where('department_id', 4)
            ->whereIn('production_stage', $stages)
            ->orderByRaw('CASE WHEN priority IS NULL THEN 2 ELSE 1 END')
            ->orderBy('priority')
            ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date, needed_by) IS NULL')
            ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date, needed_by) ASC')
            ->orderBy('id')
            ->get(['id', 'sales_number', 'customer_name', 'services', 'production_stage',
                   'sales_agent_name', 'sales_agent_id', 'priority', 'mockup_images',
                   'estimated_completion_date', 'rescheduled_date', 'needed_by']);

        $rows = [];
        foreach ($sales as $s) {
            $svc = is_array($s->services) ? $s->services : (json_decode((string) $s->services, true) ?: []);
            $items = [];
            foreach ((array) $svc as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $sf = $it['sublimationForm'] ?? null;
                $sf = is_array($sf) ? $sf : [];

                // Main mockup: sariling mockup -> first item mockup -> sale mockup_images.
                $mock = $sf['mockupUrl'] ?? ($sf['mockup'] ?? ($it['mockup'] ?? null));
                $fabric = $sf['fabric']['name'] ?? ($it['fabric']['name'] ?? '');
                $garment = $sf['garment']['name'] ?? ($it['garment']['name'] ?? '');
                $projectRaw = $sf['projectName'] ?? ($it['project_name'] ?? ($it['name'] ?? ''));
                $desc = $sf['description'] ?? '';

                // (2026-11-30, Andrew) Ang ADDITIONAL item ay hiwalay na card palagi,
                // kasama ang SARILING mockup at SARILING fabric (iba minsan ang tela).
                $isAdditional = stripos((string) self::ipxText($projectRaw), 'additional') !== false
                    || stripos((string) self::ipxText($it['name'] ?? ''), 'additional') !== false;

                // (2026-11-30, Andrew) Kapag "Additional Order - JOANNE" ang projectName,
                // ang ipapakita ay "Joanne - Additional" (pangalan muna, tapos label).
                $rawProject = self::ipxText($projectRaw);
                $projWord = self::ipxFirstName($rawProject) ?: self::ipxFirstName(self::ipxText($s->customer_name));
                if ($isAdditional) {
                    $projWord = preg_replace('/^\s*additional\s*order\s*/i', '', $rawProject);
                    $projWord = trim((string) preg_replace('/^\s*additional\s*[:\-]?\s*/i', '', $projWord));
                    $projWord = self::ipxFirstName($projWord) ?: ($projWord !== '' ? $projWord : '');
                    if ($projWord === '') {
                        $projWord = self::ipxFirstName(self::ipxText($s->customer_name));
                    }
                    $projWord = trim($projWord . ' - Additional');
                } elseif (preg_match('/^\s*reprocess\s*order/i', $rawProject)) {
                    // (2026-11-30, Andrew) "Reprocess Order - NKTIEA" -> "Nktiea - Reprocess"
                    $rp = trim((string) preg_replace('/^\s*reprocess\s*order\s*[:\-]?\s*/i', '', $rawProject));
                    $rp = self::ipxFirstName($rp) ?: $rp;
                    if ($rp === '') { $rp = self::ipxFirstName(self::ipxText($s->customer_name)); }
                    $projWord = trim($rp . ' - Reprocess');
                }

                $items[] = [
                    'is_additional' => $isAdditional,
                    'project' => $projWord,
                    'fabric' => self::ipxText($fabric),
                    'garment' => self::ipxText($garment),
                    'desc' => self::ipxText($desc),
                    // (2026-11-30) May mockup value na filename lang (walang /storage o
                    // http) — hindi nagre-render; ituring na walang mockup para malinis.
                    'mockup' => (function ($m) {
                        $m = trim($m);
                        if ($m === '' || str_starts_with($m, 'data:')) {
                            return '';
                        }
                        if (str_starts_with($m, 'http') || str_starts_with($m, '/')) {
                            return $m;
                        }
                        return '';
                    })(self::ipxText($mock)),
                    'qty' => (int) ($it['quantity'] ?? ($it['totalQty'] ?? 0)),
                ];
            }

            // Backfill: kung walang sariling mockup ang MAIN item, gamitin ang main
            // mockup ng SALE (mockup_images) — huwag ang mockup ng additional item.
            if (!empty($items)) {
                $saleMocks = is_array($s->mockup_images) ? $s->mockup_images : (json_decode((string) $s->mockup_images, true) ?: []);
                $mainSaleMock = '';
                foreach ((array) $saleMocks as $mi) {
                    if (is_array($mi)) {
                        $u = self::ipxText($mi['url'] ?? '');
                        if ($u !== '' && (!empty($mi['is_main']) || $mainSaleMock === '')) {
                            $mainSaleMock = $u;
                            if (!empty($mi['is_main'])) {
                                break;
                            }
                        }
                    }
                }
                foreach ($items as $idx => $row) {
                    if ($row['mockup'] === '' && empty($row['is_additional']) && $mainSaleMock !== '') {
                        $items[$idx]['mockup'] = $mainSaleMock;
                    }
                }
            }

            if (empty($items)) {
                // Walang services item — isang row pa rin, walang mockup/fabric.
                $items[] = [
                    'project' => self::ipxFirstName(self::ipxText($s->customer_name)) ?: ('Sale ' . $s->id),
                    'fabric' => '', 'garment' => '', 'desc' => '', 'mockup' => '', 'qty' => 0,
                ];
            }

            $dueDate = $s->rescheduled_date ?: ($s->estimated_completion_date ?: $s->needed_by);
            $rows[] = [
                'id' => $s->id,
                'number' => $s->sales_number,
                'stage' => (string) $s->production_stage,
                'agent' => self::ipxFirstName(self::ipxText($s->sales_agent_name)) ?: ($s->sales_agent_id ? 'Agent ' . $s->sales_agent_id : '—'),
                'priority' => $s->priority,
                'due' => $dueDate ? \Carbon\Carbon::parse($dueDate)->format('M j') : '',
                'due_raw' => $dueDate ? \Carbon\Carbon::parse($dueDate)->toDateString() : '',
                'items' => $items,
            ];
        }

        $withMock = 0;
        $totalItems = 0;
        foreach ($rows as $r) {
            foreach ($r['items'] as $it) {
                $totalItems++;
                if ($it['mockup'] !== '') {
                    $withMock++;
                }
            }
        }

        return view('production.queue-list', [
            'rows' => $rows,
            'stages' => $stages,
            'orderCount' => count($rows),
            'itemCount' => $totalItems,
            'withMockup' => $withMock,
            'generatedAt' => now(),
        ]);
    }

    /**
     * (2026-11-28, Andrew) "First name" ng project/agent para sa text list.
     * Hinahati sa : - | ( ) / at kinukuha ang pinakaunang makabuluhang salita.
     */
    private static function ipxFirstName(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }
        // Alisin ang common prefix ("FS:", "PROJECT:", atbp.)
        $raw = preg_replace('/^\s*(?:fs|project|proj)\s*[:\-]\s*/i', '', $raw);
        $parts = preg_split('/[\s:\-\|\/(),\.]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        // Laktawan ang mga purong numero / walang saysay na token
        foreach ((array) $parts as $tok) {
            if (preg_match('/[A-Za-z]/', $tok)) {
                return ucfirst(mb_strtolower(rtrim($tok, '.')));
            }
        }
        return $raw;
    }

    /**
     * (2026-11-28, Andrew) Read-only text list ng mga order na nasa production pa
     * (FOR FORMAT → QA), format: "1. Project Name - <pcs> piraso - Agent".
     * ADMIN-ONLY — hindi ito lumalabas sa ibang account.
     * Walang DB write, at hindi ginalaw ang list()/filter logic.
     */
    public function inProductionList(Request $request)
    {
        // Sariling gate lang: admin (Andrew). 403 sa lahat ng iba.
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }

        $stages = ['FOR FORMAT', 'PRINTING', 'PRESSING', 'CUTTING', 'SEWING', 'QA'];

        $sales = \App\Models\PrototypeSale::query()
            ->whereNull('archived_at')
            ->whereIn('production_stage', $stages)
            // (2026-11-28, Andrew) Priority 1 -> 15 muna, tapos due date (pinakamaaga
            // sa taas). Ang walang priority ay nasa dulo ng priority grouping.
            ->orderByRaw('CASE WHEN priority IS NULL THEN 2 ELSE 1 END')
            ->orderBy('priority')
            ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date, needed_by) IS NULL')
            ->orderByRaw('COALESCE(rescheduled_date, estimated_completion_date, needed_by) ASC')
            ->orderBy('id')
            ->get(['id', 'sales_number', 'customer_name', 'services', 'customer_notes',
                   'internal_notes', 'production_stage', 'sales_agent_name', 'sales_agent_id',
                   'department_id', 'priority', 'estimated_completion_date', 'rescheduled_date',
                   'needed_by']);

        $rows = [];
        $perStage = [];
        $totalPcs = 0;
        foreach ($sales as $s) {
            // Piraso: suma ng quantity sa services (array o JSON string, walang crash).
            $svc = is_array($s->services) ? $s->services : json_decode((string) $s->services, true);
            $pcs = 0;
            if (is_array($svc)) {
                foreach ($svc as $it) {
                    if (is_array($it)) {
                        $pcs += (int) ($it['quantity'] ?? 1);
                    }
                }
            }

            // Project name: unang item ng services -> sublimationForm.projectName -> customer.
            $project = '';
            if (is_array($svc) && isset($svc[0]) && is_array($svc[0])) {
                $project = trim((string) ($svc[0]['name'] ?? ''));
            }
            if ($project === '') {
                // Fallback: may sale na walang pangalan sa services — hanapin ang
                // "Project:" na nakasulat sa customer_notes / internal_notes.
                foreach ([(string) $s->customer_notes, (string) $s->internal_notes] as $blob) {
                    if ($blob !== '' && preg_match('/project\s*(?:name)?\s*[:\-]\s*([^\r\n|]+)/i', $blob, $mm)) {
                        $project = trim($mm[1]);
                        if ($project !== '') { break; }
                    }
                }
            }
            if ($project === '') {
                $project = trim((string) ($s->customer_name ?? '')) ?: ('Sale #' . $s->id);
            }

            $agent = trim((string) ($s->sales_agent_name ?? ''));
            if ($agent === '') {
                $agent = $s->sales_agent_id ? ('Agent #' . $s->sales_agent_id) : '—';
            }

            // (2026-11-28, Andrew) First name lang ng project at ng agent.
            $project = self::ipxFirstName($project);
            $agent = self::ipxFirstName($agent);

            $dueDate = $s->rescheduled_date ?: ($s->estimated_completion_date ?: $s->needed_by);
            $dueLabel = '';
            $daysLeft = null;
            if ($dueDate) {
                $d = \Carbon\Carbon::parse($dueDate)->startOfDay();
                $dueLabel = $d->format('M j');
                $daysLeft = (int) \Carbon\Carbon::today()->diffInDays($d, false);
            }

            $stage = (string) $s->production_stage;
            $perStage[$stage] = ($perStage[$stage] ?? 0) + 1;
            $totalPcs += $pcs;

            $rows[] = [
                'id' => $s->id,
                'number' => $s->sales_number,
                'project' => $project,
                'pcs' => $pcs,
                'agent' => $agent,
                'stage' => $stage,
                'priority' => $s->priority,
                'due' => $dueLabel,
                'days_left' => $daysLeft,
            ];
        }

        // Text list — eksaktong format na hinihingi: "1. Project - <pcs> piraso - Agent"
        $lines = [];
        $n = 0;
        foreach ($rows as $r) {
            $n++;
            $dueTxt = '';
            if ($r['due'] !== '') {
                $dl = $r['days_left'];
                $dueTxt = ' - ' . $r['due'] . ' ('
                    . ($dl === null ? '' : ($dl < 0 ? abs($dl) . 'd late' : ($dl === 0 ? 'today' : $dl . 'd')))
                    . ')';
            }
            $lines[] = $n . '. ' . $r['project'] . ' - ' . $r['pcs'] . ' piraso - ' . $r['agent'] . $dueTxt;
        }
        $text = implode("\n", $lines);

        return view('sales.prototype.in-production-list', [
            'rows' => $rows,
            'text' => $text,
            'orderCount' => count($rows),
            'totalPcs' => $totalPcs,
            'perStage' => $perStage,
            'stages' => $stages,
            'generatedAt' => now(),
        ]);
    }

    public function list(Request $request)
    {
        $deptCodeMap = [
            "iprint" => 1,
            "consol" => 2,
            "cinco"  => 3,
            "class"  => 4,
            "mto"    => 5,
            "other"  => 6,
        ];
        $kanbanStatuses = ["new", "sample_approval", "design", "production", "quality_check", "ready_for_delivery", "delivered", "completed"];
        $kanbanLabels = [
            "new"                => "New",
            "sample_approval"    => "Sample/Approval",
            "design"            => "Design",
            "production"        => "Production",
            "quality_check"      => "QC",
            "ready_for_delivery" => "Ready",
            "delivered"         => "Delivered",
            "completed"         => "Completed",
        ];

        // Production stage tags → kanban status mapping (Production Status dropdown)
        $prodStageMap = [
            // Bagong stage list (Andrew 2026-11-08) — grouped sa ilalim ng kanban column
            'HOLD'              => 'new',
            'STOCK PREPARATION' => 'new',
            'STOCK LACKING'     => 'new',
            'SAMPLE PRINT MUNA' => 'sample_approval',
            'FOR APPROVAL'      => 'sample_approval',
            'FOR FORMAT'        => 'design',
            'PRINTING'          => 'design',
            'PRESSING'          => 'production',
            'QA'                => 'quality_check',
            'DISPATCH'          => 'ready_for_delivery',
            'UNPAID'            => 'delivered',
            'DONE'              => 'completed',
            // Legacy stages — dati nang naka-tag ang mga sale, valid pa rin (hidden sa dropdown)
            'FOR SAMPLE'   => 'sample_approval',
            'CUTTING'      => 'production',
            'SEWING'       => 'production',
            'SUBCON'       => 'production',
        ];

        // Dropdown grouping: kanban column → mga stage sa ilalim nito.
        $stageGroups = [
            ['label' => 'New',               'status' => 'new',                'stages' => ['HOLD', 'STOCK PREPARATION', 'STOCK LACKING']],
            ['label' => 'Sample/Approval',   'status' => 'sample_approval',    'stages' => ['SAMPLE PRINT MUNA', 'FOR APPROVAL']],
            ['label' => 'Design',            'status' => 'design',             'stages' => ['FOR FORMAT', 'PRINTING']],
            ['label' => 'Production',        'status' => 'production',         'stages' => ['PRESSING']],
            ['label' => 'Quality Check',     'status' => 'quality_check',      'stages' => ['QA']],
            ['label' => 'Ready for Delivery','status' => 'ready_for_delivery', 'stages' => ['DISPATCH']],
            ['label' => 'Delivered',         'status' => 'delivered',          'stages' => ['UNPAID']],
            ['label' => 'Completed',         'status' => 'completed',          'stages' => ['DONE']],
        ];
        // Dalawang MAGKAIBANG listahan (Andrew 2026-11-08):
        //  - Class (at iba pang dept) → lumang stage flow
        //  - iPrint / Consol (dept 1 & 2) → bagong stage list
        $stageOrderClass = [
            'FOR SAMPLE', 'FOR APPROVAL', 'FOR FORMAT', 'PRINTING', 'PRESSING',
            'CUTTING', 'SEWING', 'QA', 'HOLD', 'DISPATCH', 'UNPAID', 'DONE',
        ];
        $stageOrderNew = [
            'HOLD', 'STOCK PREPARATION', 'STOCK LACKING', 'SAMPLE PRINT MUNA',
            'FOR APPROVAL', 'FOR FORMAT', 'PRINTING', 'PRESSING', 'QA',
            'DISPATCH', 'UNPAID', 'DONE',
        ];
        // Legacy / special — para hindi mawala ang lumang naka-tag na sale sa dropdown
        $legacyStages = ['FOR SAMPLE', 'CUTTING', 'SEWING'];

        // Reverse: kanban status → representative stage (for dropdown display)
        $statusToStage = [
            'new'                => 'HOLD',
            'sample_approval'    => 'FOR APPROVAL',
            'design'             => 'FOR FORMAT',
            'production'         => 'PRESSING',
            'quality_check'      => 'QA',
            'ready_for_delivery' => 'DISPATCH',
            'delivered'          => 'UNPAID',
            'completed'          => 'DONE',
        ];
        $departmentLabels = [
            1 => "iPrint",
            2 => "Consol",
            3 => "Cinco",
            4 => "Class",
            5 => "MTO",
            6 => "Other",
        ];
        $departmentColors = [
            1 => "#0d6efd",
            2 => "#198754",
            3 => "#dc3545",
            4 => "#6f42c1",
            5 => "#fd7e14",
            6 => "#6c757d",
        ];

        $query = \App\Models\PrototypeSale::with(['payments', 'refunds', 'salesAgent'])->whereIn("status", ["confirmed", "in_production", "pending", "completed"])
        ->whereNull('archived_at');

        // SAFETY NET (auto-clear + auto-promote): kung may na-left na PRIO sa mga sale na
        // DISPATCH/UNPAID/DONE na (dati kasi pwedeng ma-tag ang PRIO kahit DISPATCH na — stage
        // guard sa updatePriority ang fix), i-clear ito automatic at i-shift pataas ang mga
        // natitirang PRIO. Para hindi na kailangan i-re-tag ang DISPATCH para lang mawala ang PRIO.
        // (Requested by Andrew 2026-09-01)
        $stalePrioIds = \App\Models\PrototypeSale::whereIn('production_stage', ['DISPATCH', 'UNPAID', 'DONE'])
            ->whereNotNull('priority')
            ->whereNull('deleted_at')
            ->pluck('id');
        if ($stalePrioIds->isNotEmpty()) {
            \App\Models\PrototypeSale::whereIn('id', $stalePrioIds)->update(['priority' => null]);
            $this->reindexPriorities();
        }

        // Department scope (Andrew 2026-11-08):
        //  - Class manager/QA  → Class lang
        //  - iPrint / Consol manager (users.department = iPrint|Consol) → sariling dept lang
        //  - CEO / COO / admin → walang restriction (lahat)
        $user = auth()->user();
        $scopedDeptId = $user ? $user->scopedDepartmentId() : null;
        if ($scopedDeptId) {
            $query->where('department_id', $scopedDeptId);
        }

        // Non-admin users only see their own sales (admin & COO see everything)
        // Prod/Dept managers see ALL sales ng dept nila (no agent scoping)
        if (!$user || (!$user->isAdmin() && !$user->isCoo() && !$scopedDeptId)) {
            $query->where('sales_agent_id', $user ? $user->id : null);
        }
        
        // ============================================================
        // FILTERS — SERVER-SIDE (Andrew 2026-09-18)
        // Dating client-side (JS) lang: 50 rows (current page) lang ang
        // na-fi-filter at nawawala lahat kapag lumipat ng page. Ngayon
        // server-side na — sakop ang BUONG dataset at tumatagal across
        // pages (withQueryString sa pagination). Same semantics as the old JS.
        // ============================================================
        $filters = [
            'q'         => trim((string) $request->get('q', '')),
            'date_from' => (string) $request->get('date_from', ''),
            'date_to'   => (string) $request->get('date_to', ''),
            'stage'     => (string) $request->get('stage', ''),
            'dept'      => (string) $request->get('dept', ''),
            'status'    => (string) $request->get('status', ''),
            'prio'      => $request->boolean('prio'),
            'payment'   => (string) $request->get('payment', ''),
            'agent'     => (string) $request->get('agent', ''),
            'photo'     => (string) $request->get('photo', ''),
            'time_req'  => (string) $request->get('time_req', ''),
            'days_left' => (string) $request->get('days_left', ''),
            'time_sort' => (string) $request->get('time_sort', ''),
            'due_sort'  => (string) $request->get('due_sort', ''),
        ];

        // --- Cheap SQL filters ---
        if ($filters['q'] !== '') {
            $query->where(function ($w) use ($filters) {
                $w->where('customer_name', 'like', '%' . $filters['q'] . '%')
                  ->orWhere('sales_number', 'like', '%' . $filters['q'] . '%')
                  ->orWhere('customer_phone', 'like', '%' . $filters['q'] . '%');
            });
        }
        if ($filters['date_from'] !== '') $query->whereDate('created_at', '>=', $filters['date_from']);
        if ($filters['date_to'] !== '')   $query->whereDate('created_at', '<=', $filters['date_to']);
        if ($filters['status'] !== '')    $query->where('kanban_status', $filters['status']);
        if ($filters['dept'] !== '')      $query->where('department_id', (int) $filters['dept']);
        if ($filters['agent'] !== '')     $query->where('sales_agent_name', $filters['agent']);
        if ($filters['prio'])             $query->whereNotNull('priority');

        if ($filters['time_req'] === 'set') {
            $query->whereNotNull('needed_by');
        } elseif ($filters['time_req'] === 'requested') {
            $query->whereNull('needed_by')->whereNotNull('time_requested_at');
        } elseif ($filters['time_req'] === 'none') {
            $query->whereNull('needed_by')->whereNull('time_requested_at');
        }

        // Production-stage filter — mirrors row data-stage = production_stage ?: statusToStage[kanban]
        if ($filters['stage'] === self::STAGE_FILTER_BACKJOB) {
            // (Andrew 2026-12-28) "May Backjob" option — lahat ng stage na may ACTIVE
            // backjob comment (same rule ng BACKJOB lock/badge sa list).
            $bjIds = $this->activeBackjobSaleIds(false);
            $query->whereIn('id', $bjIds ?: [0]);
        } elseif ($filters['stage'] !== '') {
            $stage = $filters['stage'];
            $kanbanForStage = array_keys(array_filter($statusToStage, fn ($v) => $v === $stage));
            $query->where(function ($w) use ($stage, $kanbanForStage) {
                $w->where('production_stage', $stage);
                if (!empty($kanbanForStage)) {
                    $w->orWhere(function ($w2) use ($kanbanForStage) {
                        $w2->whereNull('production_stage')->whereIn('kanban_status', $kanbanForStage);
                    });
                }
            });
        }

        // --- Complex filters (photo / payment / days-left): computed in PHP for EXACT
        //     parity with the previous client-side logic (JSON image types, payment
        //     accessors, due-date buckets). Small dataset → lightweight select only. ---
        if ($filters['photo'] !== '' || $filters['payment'] !== '' || $filters['days_left'] !== '') {
            $candCols = ['id', 'production_stage', 'kanban_status', 'rescheduled_date', 'estimated_completion_date',
                         'total_amount', 'review_settled_amount', 'deposit_paid', 'payment_status',
                         'payment_account_id', 'design_images'];
            $candidates = (clone $query)->select($candCols)->with(['payments', 'refunds', 'completedRefunds'])->get();
            $keepIds = [];
            foreach ($candidates as $s) {
                if ($filters['photo'] !== '') {
                    $di = is_array($s->design_images) ? $s->design_images : (json_decode((string) $s->design_images, true) ?: []);
                    $hasFile  = collect($di)->contains('type', 'file_screenshot');
                    $hasColor = collect($di)->contains('type', 'sample_color');
                    if (($hasFile && $hasColor) !== ($filters['photo'] === 'complete')) continue;
                }
                if ($filters['days_left'] !== '') {
                    $dlStageLabel = $s->production_stage ?: ($statusToStage[$s->kanban_status ?? 'new'] ?? 'HOLD');
                    $dlStage = $prodStageMap[$dlStageLabel] ?? $dlStageLabel;
                    $dlDate = in_array($dlStage, ['ready_for_delivery', 'delivered', 'completed'])
                        ? null : ($s->rescheduled_date ?: $s->estimated_completion_date);
                    $bucket = 'none';
                    if ($dlDate) {
                        $left = (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($dlDate)->startOfDay(), false);
                        if ($left < 0) $bucket = 'overdue';
                        elseif ($left === 0) $bucket = 'today';
                        elseif ($left <= 3) $bucket = 'soon';
                        else $bucket = 'later';
                    }
                    if ($bucket !== $filters['days_left']) continue;
                }
                if ($filters['payment'] !== '') {
                    $net = (float) $s->net_paid;
                    $bal = (float) $s->balance_due_computed;
                    $refunded = (float) $s->total_refunded;
                    $pay = $s->payment_status;
                    $match = false;
                    switch ($filters['payment']) {
                        case 'paid':     $match = $net > 0 && $bal <= 0 && $refunded <= 0 && $pay !== 'po' && $pay !== 'reject_pending'; break;
                        case 'refunded': $match = $refunded > 0 && $bal <= 0 && $net > 0; break;
                        case 'pending':  $match = $pay === 'pending' && !empty($s->payment_account_id); break;
                        case 'po':       $match = $pay === 'po'; break;
                        case 'rejected': $match = $pay === 'rejected'; break;
                        case 'balance':  $match = $bal > 0 && $net > 0; break;
                    }
                    if (!$match) continue;
                }
                $keepIds[] = $s->id;
            }
            $query->whereIn('id', $keepIds);
        }

        // Delayed → top, PERO kapag DISPATCH na (o UNPAID/DONE) hindi na ito dapat harangin ang tuktok
        // ng list — pababa na ito para umangat ang iba (Andrew 2026-09-12). Nananatili pa rin ang DELAYED icon.
        // PRIORITY muna, bago DELAYED (Andrew 2026-09-28): mas mataas ang hierarchy ng Prio —
        // lahat ng may priority (Prio 1,2,3...) ang nauuna, tapos ang delayed na wala pang tapos,
        // then ang iba. Panatili pa rin ang dispatch rule (delayed na DISPATCH/UNPAID/DONE = pababa).
        // Due expression: rescheduled_date → estimated_completion_date; NULL kapag DISPATCH/UNPAID/DONE.
        $dueExpr = "(CASE WHEN COALESCE(CASE production_stage "
            . "WHEN 'FOR SAMPLE' THEN 'sample_approval' WHEN 'FOR APPROVAL' THEN 'sample_approval' "
            . "WHEN 'FOR FORMAT' THEN 'design' WHEN 'PRINTING' THEN 'design' "
            . "WHEN 'PRESSING' THEN 'production' WHEN 'CUTTING' THEN 'production' WHEN 'SEWING' THEN 'production' "
            . "WHEN 'QA' THEN 'quality_check' WHEN 'HOLD' THEN 'new' "
            . "WHEN 'DISPATCH' THEN 'ready_for_delivery' WHEN 'UNPAID' THEN 'delivered' WHEN 'DONE' THEN 'completed' "
            . "ELSE production_stage END, kanban_status, 'new') IN ('ready_for_delivery','delivered','completed') "
            . "THEN NULL ELSE COALESCE(rescheduled_date, estimated_completion_date) END)";

        // Default hierarchy (Andrew 2026-10-14 — pinalitan na ang dati na `created_at DESC`):
        //   1) PRIORITY muna (Prio 1..15 ang nauuna)
        //   2) Delayed na hindi pa tapos (in-progress)
        //   3) DUE: OVERDUE → DUE TODAY → ayon sa days left (pinakamalapit muna).
        //      Ang DISPATCH/UNPAID/DONE (o walang due date) = NULL = napupunta sa huli.
        $ordered = $query->orderByRaw("CASE WHEN priority IS NOT NULL THEN 0 ELSE 1 END")
            ->orderBy('priority', 'asc')
            ->orderByRaw("CASE WHEN is_delayed = 1 AND (production_stage IS NULL OR production_stage NOT IN ('DISPATCH','UNPAID','DONE')) THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN $dueExpr IS NULL THEN 1 ELSE 0 END")
            ->orderByRaw("$dueExpr asc")
            ->orderBy('id', 'asc');

        // Optional sort by Set Time (needed_by) or Due date — server-side para consistent across pages.
        if ($filters['time_sort'] !== '') {
            $dir = $filters['time_sort'] === 'desc' ? 'desc' : 'asc';
            $ordered->reorder()
                ->orderByRaw('CASE WHEN needed_by IS NULL THEN 1 ELSE 0 END')
                ->orderBy('needed_by', $dir);
        } elseif ($filters['due_sort'] !== '') {
            $dir = $filters['due_sort'] === 'desc' ? 'desc' : 'asc';
            $ordered->reorder()
                ->orderByRaw("CASE WHEN $dueExpr IS NULL THEN 1 ELSE 0 END")
                ->orderByRaw("$dueExpr $dir");
        }

        $sales = $ordered->paginate(50)->withQueryString();

        // Production check counts (GA/QA1/QA2 checked) para sa Progress meter — read-only, batched (1 query).
        $prodCheckCounts = \App\Services\ProductionCheckCountService::forSales($sales->pluck('id')->all());

        // Priorities already in use (unique prio enforcement) — same scope as the list
        $usedPrioQuery = \App\Models\PrototypeSale::whereIn("status", ["confirmed", "in_production", "pending", "completed"])
            ->whereNull('deleted_at')
            ->whereNotNull('priority');
        if ($scopedDeptId) {
            $usedPrioQuery->where('department_id', $scopedDeptId);
        }
        if (!$user || (!$user->isAdmin() && !$user->isCoo() && !$scopedDeptId)) {
            $usedPrioQuery->where('sales_agent_id', $user ? $user->id : null);
        }
        // PER-DEPARTMENT "Taken" map (Andrew 2026-11-08): bawat dept may sariling Prio 1..15.
        $usedPrioritiesByDept = [];
        foreach ($usedPrioQuery->get(['priority', 'sales_number', 'department_id']) as $__pr) {
            $usedPrioritiesByDept[(int) ($__pr->department_id ?? 0)][(int) $__pr->priority] = $__pr->sales_number;
        }
        $usedPriorities = $usedPrioritiesByDept[(int) ($scopedDeptId ?? 0)] ?? [];
        
        // Determine if current user is an agent-type user
        $isAgent = $user && !$user->isAdmin() && !$user->isDeptManager() && ($user->isSalesAgent() || $user->isSalesRepresentative());

        // Force-insert Prio: Manager (admin/manager/prod_manager) + COO lang ang pwedeng
        // mag-override ng Taken number (mag-shift pababa ng +1 ang iba).
        $canForcePriority = $user && ($user->isManager() || $user->isCoo());

        // Max priority slot (Prio 1..15) — requested by Andrew 2026-09-15
        $priorityMax = 15;
        
        // Count pending changes per sale for manager notification badges
        $pendingCounts = [];
        $totalPending = 0;
        $pendingChangesList = collect();
        if ($user && ($user->isManager() || $user->isDeptManager())) {
            $saleIds = $sales->pluck('id');
            $pendingRows = \DB::table('prototype_sale_changes')
                ->where('status', 'pending')
                ->whereIn('sale_id', $saleIds)
                ->groupBy('sale_id')
                ->selectRaw('sale_id, COUNT(*) as pending_count')
                ->pluck('pending_count', 'sale_id');
            $pendingCounts = $pendingRows->toArray();
            $totalPending = array_sum($pendingCounts);
            
            // Get full pending changes data for the notification modal
            $pendingChangesList = \DB::table('prototype_sale_changes')
                ->join('prototype_sales', 'prototype_sale_changes.sale_id', '=', 'prototype_sales.id')
                ->where('prototype_sale_changes.status', 'pending')
                ->whereIn('prototype_sale_changes.sale_id', $saleIds)
                ->orderBy('prototype_sale_changes.created_at', 'desc')
                ->select([
                    'prototype_sale_changes.id as change_id',
                    'prototype_sale_changes.sale_id',
                    'prototype_sale_changes.change_summary',
                    'prototype_sale_changes.total_before',
                    'prototype_sale_changes.total_after',
                    'prototype_sale_changes.created_at as change_created_at',
                    'prototype_sales.sales_number',
                    'prototype_sales.customer_name',
                ])
                ->limit(50)
                ->get();
        }
        
        // Get last notification info per sale+type for cooldown display
        $lastNotifs = collect();
        if ($user && $user->isManager()) {
            $saleIds = $sales->pluck('id');
            $lastNotifs = \App\Models\SaleNotification::whereIn('sale_id', $saleIds)
                ->orderBy('created_at', 'desc')
                ->get()
                ->groupBy('sale_id')
                ->map(function ($group) {
                    return $group->groupBy('type')->map(function ($typeGroup) {
                        $latest = $typeGroup->first();
                        return [
                            'last_at' => $latest->created_at,
                            'reminder_count' => $typeGroup->max('reminder_count'),
                        ];
                    });
                });
        }

        // Open production feedback count (badge on header button) — same scope as the
        // Production Feedback list page: managers see ALL feedback (Class-scoped for
        // prod_manager), and it counts anything NOT yet resolved (open + acknowledged).
        $openFeedbackCount = 0;
        if ($user && $user->isManager()) {
            $fbQuery = \App\Models\ProductionFeedback::whereIn('status', ['open', 'acknowledged']);
            if ($scopedDeptId) {
                $fbQuery->whereHas('sale', function ($q) use ($scopedDeptId) {
                    $q->where('department_id', $scopedDeptId);
                });
            }
            $openFeedbackCount = $fbQuery->count();
        }

        // ⚠️ Delay count — ONLY delays still needing manager review (unreviewed).
        // Once acknowledged/resolved/dismissed, it drops out of the count (Andrew/CEO 2026-09-14).
        // The full history stays visible on the Delay List page.
        $delayCount = \App\Models\PrototypeSale::where('is_delayed', 1)
            ->whereNull('delay_review_status')
            ->notDispatched();
        if ($scopedDeptId) {
            $delayCount->where('department_id', $scopedDeptId);
        }
        $delayCount = $delayCount->count();

        // ⏸️ On Hold count (Andrew 2026-10-06) — bilang ng naka-HOLD na project sa
        // Manager Order List scope. Tugma sa stage derivation: production_stage='HOLD'
        // O kaya NULL ang stage + kanban_status='new'.
        $holdCountQuery = \App\Models\PrototypeSale::whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('archived_at')
            ->where(function ($w) {
                $w->where('production_stage', 'HOLD')
                  ->orWhere(function ($w2) {
                      $w2->whereNull('production_stage')->where('kanban_status', 'new');
                  });
            });
        if ($scopedDeptId) {
            $holdCountQuery->where('department_id', $scopedDeptId);
        }
        $holdCount = $holdCountQuery->count();

        // 🔧 Backjob count — same FIFO logic as backjobList():
        // main slip counts once if it has any active comment;
        // each additional project counts once if it has an active comment.
        $backjobCount = 0;
        // 🔒 DISPATCH-lock set: sale ids na may ACTIVE backjob comment o open freebie slip
        // (hindi pwedeng i-DISPATCH hangga't hindi na-clear lahat)
        $backjobLockSaleIds = [];
        $bjLatestAt = []; // sale_id => pinakabagong backjob timestamp (para sa "Dumating na ba?" badge)
        $bjChecklists = \App\Models\ProductionChecklist::where(function ($q) {
            $q->whereNotNull('ga_notes')->where('ga_notes', '!=', '')
              ->orWhereNotNull('additional_comments')->where('additional_comments', '!=', '')
              ->orWhereNotNull('product_comments')->where('product_comments', '!=', '');
        })->get();
        foreach ($bjChecklists as $chk) {
            $bjSale = \DB::table('prototype_sales')->find($chk->sale_id);
            if (!$bjSale) continue;
            if ($scopedDeptId && (int) $bjSale->department_id !== $scopedDeptId) continue;

            $bjMain = json_decode($chk->ga_notes ?? '', true) ?: [];
            if (is_array($bjMain)) {
                foreach ($bjMain as $c) {
                    if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $backjobCount++; $backjobLockSaleIds[(int) $chk->sale_id] = true; break; }
                }
            }

            $bjAdd = json_decode($chk->additional_comments ?? '', true) ?: [];
            if (is_array($bjAdd)) {
                foreach ($bjAdd as $itemId => $comments) {
                    if (!is_array($comments)) continue;
                    foreach ($comments as $c) {
                        if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $backjobCount++; $backjobLockSaleIds[(int) $chk->sale_id] = true; break; }
                    }
                }
            }

            // Latest backjob timestamp — lahat ng comments (active o resolved)
            $scanLatestBj = function ($comments) use (&$bjLatestAt, $chk) {
                foreach ((array) $comments as $c) {
                    if (!is_array($c) || !empty($c['deleted'])) continue;
                    $at = $c['at'] ?? null;
                    if (!$at) continue;
                    $sid = (int) $chk->sale_id;
                    if (!isset($bjLatestAt[$sid]) || strtotime($at) > strtotime($bjLatestAt[$sid])) {
                        $bjLatestAt[$sid] = $at;
                    }
                }
            };
            // ⚠️ I-decode muna ang product_comments BAGO i-scan — dati kasi `$bjProd` ay
            // galing pa sa nakaraang checklist row (undefined sa unang row), kaya ang
            // product-comment backjob ng isang sale ay naipapasa sa ibang sale at
            // hindi nababasa ang sarili nyang bagong backjob (Andrew 2026-10-27).
            $bjProd = json_decode($chk->product_comments ?? '', true) ?: [];

            $scanLatestBj($bjMain);
            foreach ((array) $bjAdd as $cs) { $scanLatestBj($cs); }
            foreach ((array) $bjProd as $cs) { $scanLatestBj($cs); }
            if (is_array($bjProd)) {
                foreach ($bjProd as $itemId => $comments) {
                    if (!is_array($comments)) continue;
                    foreach ($comments as $c) {
                        if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $backjobCount++; $backjobLockSaleIds[(int) $chk->sale_id] = true; break; }
                    }
                }
            }
        }

        // "Dumating na Backjob" badge state (Andrew 2026-10-22):
        // pending kapag may backjob na mas bago kaysa sa huling ack (o wala pang ack).
        $backjobBadges = [];
        if (!empty($bjLatestAt)) {
            $ackMap = \DB::table('prototype_sales')->whereIn('id', array_keys($bjLatestAt))
                ->pluck('backjob_ack_at', 'id');
            foreach ($bjLatestAt as $sid => $latestAt) {
                $ack = $ackMap[$sid] ?? null;
                $backjobBadges[$sid] = ($ack && strtotime($ack) >= strtotime($latestAt)) ? 'done' : 'pending';
            }
        }

        // 🔧 BACKJOB STATUS lock (Andrew 2026-09-18): backjob COMMENTS lang — HINDI kasama ang
        // open freebie slip. Ang freebie slip ay may sariling DISPATCH rule (nasa $backjobLockSaleIds
        // at sa server-side DISPATCH guard). Ito ang basehan ng BACKJOB na label sa production status dropdown.
        $backjobStatusSaleIds = array_keys($backjobLockSaleIds);

        // 🎁 Open freebie slips count (consistent sa backjobList rows)
        $fbSlipQuery = \DB::table('freebie_slips')
            ->join('prototype_sales', 'freebie_slips.sale_id', '=', 'prototype_sales.id')
            ->where('freebie_slips.status', 'open');
        if ($scopedDeptId) {
            $fbSlipQuery->where('prototype_sales.department_id', $scopedDeptId);
        }
        $backjobCount += $fbSlipQuery->count();
        // 🎁 Open freebie slips = kasama rin sa DISPATCH lock
        foreach ($fbSlipQuery->pluck('freebie_slips.sale_id') as $fbSid) {
            $backjobLockSaleIds[(int) $fbSid] = true;
        }
        $backjobLockSaleIds = array_keys($backjobLockSaleIds);
        // Customer na may >1 sale = repeat. First sale nila ay HINDI flagged; ang mga kasunod lang.
        $repeatCustomers = \App\Models\PrototypeSale::whereNotNull('customer_id')
            ->whereNull('deleted_at')
            ->groupBy('customer_id')
            ->havingRaw('COUNT(*) > 1')
            ->selectRaw('customer_id, MIN(id) as first_id')
            ->get()
            ->keyBy('customer_id');
        $repeatEmails = \DB::table('prototype_sales')
            ->whereNotNull('customer_email')
            ->whereNull('deleted_at')
            ->selectRaw('LOWER(TRIM(customer_email)) as email, MIN(id) as first_id')
            ->groupBy('email')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->keyBy('email');

        // Pending approval panel — managers/COO only (Phase 3)
        $pendingApprovals = collect();
        $listUser = auth()->user();
        if ($listUser && ($listUser->isManager() || $listUser->isCoo())) {
            $pendingApprovals = \App\Models\PrototypeSale::with(['payments', 'refunds'])
                ->where('status', 'pending_approval')
                ->whereNull('archived_at')
                ->orderBy('created_at', 'desc')
                ->get();
        }

        // Freebie indicator per sale (row badge): amber pending / red open slip / green done
        $fbPendingIds = [];
        $fbOpenIds = [];
        $fbDoneIds = [];
        if ($listUser && ($listUser->isManager() || $listUser->isCoo())) {
            $fbPendingIds = \DB::table('freebie_requests')->where('status', 'pending')->pluck('sale_id')->map(fn($id) => (int) $id)->unique()->values()->all();
            $fbOpenIds = \DB::table('freebie_slips')->where('status', 'open')->pluck('sale_id')->map(fn($id) => (int) $id)->unique()->values()->all();
            $fbDoneIds = \DB::table('freebie_slips')->where('status', 'done')->pluck('sale_id')->map(fn($id) => (int) $id)->unique()->values()->all();
        }
        $freebiePendingCount = count($fbPendingIds);

        // Agent filter options — lahat ng agents sa scope (server-side na, hindi na JS populate)
        $agentOptionsQuery = \App\Models\PrototypeSale::whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('archived_at')
            ->whereNotNull('sales_agent_name');
        if ($scopedDeptId) {
            $agentOptionsQuery->where('department_id', $scopedDeptId);
        }
        if (!$user || (!$user->isAdmin() && !$user->isCoo() && !$scopedDeptId)) {
            $agentOptionsQuery->where('sales_agent_id', $user ? $user->id : null);
        }
        $agentOptions = $agentOptionsQuery->distinct()->orderBy('sales_agent_name')->pluck('sales_agent_name');

        // (2026-12-09, Andrew) KNITTED CUFFS / COLLAR badges para sa Progress column.
        // Read-only: binabasa lang ang services[].sublimationForm.specifications.
        // Isang beses lang kinukuha para sa buong listahan (walang per-row query).
        $knittedBySale = [];
        foreach ($sales as $__ks) {
            $__sv = $__ks->services ?? [];
            if (is_string($__sv)) { $__sv = json_decode($__sv, true); }
            if (!is_array($__sv)) { continue; }
            $__labels = [];
            foreach ($__sv as $__it) {
                if (!is_array($__it)) { continue; }
                $__sp = $__it['sublimationForm']['specifications'] ?? null;
                if (!is_array($__sp)) { continue; }
                foreach (['cuffs' => 'KNITTED CUFFS', 'collar' => 'KNITTED COLLAR'] as $__k => $__lbl) {
                    $__v = strtoupper(trim((string) ($__sp[$__k] ?? '')));
                    if ($__v !== '' && str_contains($__v, 'KNITTED') && !in_array($__lbl, $__labels, true)) {
                        $__labels[] = $__lbl;
                    }
                }
            }
            if ($__labels) { $knittedBySale[$__ks->id] = $__labels; }
        }

        // WH → CLASS delivery schedule — single global set (Andrew 2026-10-22).
        // Visible/editable sa CEO (admin), COO at QA lang.
        $canSetWhClass = $user && ($user->isAdmin() || $user->isCoo() || $user->isQa());
        $whClassRow = \DB::table('wh_class_schedule')->where('id', 1)->first();
        $whClassSchedule = $whClassRow && $whClassRow->scheduled_at ? \Carbon\Carbon::parse($whClassRow->scheduled_at) : null;
        $whClassNote = $whClassRow->note ?? null;
        $whClassTravel = (int) ($whClassRow->travel_minutes ?? 120);
        $whClassSetBy = $whClassRow && $whClassRow->set_by ? \App\Models\User::find($whClassRow->set_by) : null;

        return view("sales.prototype.list", compact(
            "sales", "kanbanStatuses", "kanbanLabels", "prodStageMap", "statusToStage",
            "filters", "agentOptions",
            "departmentLabels", "departmentColors", "isAgent", "canForcePriority",
            "pendingCounts", "totalPending", "pendingChangesList",
            "lastNotifs", "openFeedbackCount", "usedPriorities", "usedPrioritiesByDept",
            "delayCount", "backjobCount", "backjobLockSaleIds", "backjobStatusSaleIds", "backjobBadges", "repeatCustomers", "repeatEmails",
            "pendingApprovals", "fbPendingIds", "fbOpenIds", "fbDoneIds", "freebiePendingCount",
            "priorityMax",
            "prodCheckCounts",
            "holdCount",
            "canSetWhClass", "whClassSchedule", "whClassNote", "whClassSetBy", "whClassTravel",
            "stageGroups", "stageOrderClass", "stageOrderNew", "legacyStages", "scopedDeptId",
            "knittedBySale"
        ));
    }

    /**
     * I-mark na "Dumating na Backjob" ang sale (Andrew 2026-10-22).
     * Kapag may bagong backjob pagkatapos nito, babalik sa "dumating na ba?" ang badge.
     */
    public function ackBackjob(Request $request, $id)
    {
        $sale = \App\Models\PrototypeSale::findOrFail($id);
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Unauthorized access.');
        }

        $sale->backjob_ack_at = now();
        $sale->save();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'acked_at' => $sale->backjob_ack_at]);
        }
        return redirect()->back()->with('success', 'Na-mark na: Dumating na Backjob.');
    }

    /**
     * Save the single global WH → CLASS delivery schedule (Andrew 2026-10-22).
     * One row lang (id = 1). Allowed: CEO (admin), COO, QA.
     */
    public function saveWhClassSchedule(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isAdmin() || $user->isCoo() || $user->isQa()), 403, 'Unauthorized access.');

        if ($request->boolean('clear')) {
            \DB::table('wh_class_schedule')->updateOrInsert(
                ['id' => 1],
                ['scheduled_at' => null, 'note' => null, 'set_by' => $user->id, 'updated_at' => now()]
            );
            return redirect()->back()->with('success', 'WH → CLASS schedule cleared.');
        }

        $data = $request->validate([
            'scheduled_at' => 'required|date',
            'note' => 'nullable|string|max:255',
            'travel_minutes' => 'nullable|integer|min:0|max:1440',
        ]);

        $row = \DB::table('wh_class_schedule')->where('id', 1)->first();
        $payload = [
            'scheduled_at' => $data['scheduled_at'],
            'note' => $data['note'] ?? null,
            'travel_minutes' => (int) ($data['travel_minutes'] ?? 120),
            'set_by' => $user->id,
            'updated_at' => now(),
        ];
        if ($row) {
            \DB::table('wh_class_schedule')->where('id', 1)->update($payload);
        } else {
            $payload['created_at'] = now();
            \DB::table('wh_class_schedule')->insert($payload + ['id' => 1]);
        }

        return redirect()->back()->with('success', 'WH → CLASS schedule saved: '
            . \Carbon\Carbon::parse($data['scheduled_at'])->format('M d, Y g:i A'));
    }

    public function updateKanbanStatus(Request $request, $id)
    {
        $request->validate([
            'kanban_status' => 'required|in:new,sample_approval,design,production,quality_check,ready_for_delivery,delivered,completed'
        ]);
        
        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // PAYMENT LOCK (server-side): cannot move to Completed while there is a pending balance due.
        // (Restored 2026-09-05 — this lock was removed 2026-09-01 in commit 211ab16. Andrew: block lahat,
        // walang makaka-DONE habang may balance kahit ₱1.)
        $balanceDue = (float) $sale->balance_due_computed;
        if ($request->kanban_status === 'completed' && $balanceDue > 0) {
            $msg = 'Hindi ma-move sa Completed: may pending balance pa na ₱' . number_format($balanceDue, 2) . '. Kailangan munang mabayaran bago i-DONE.';
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        // PHOTO LOCK (server-side): non-manager users cannot move a sale to Design and beyond
        // until both file screenshot + approved sample color are uploaded.
        $lockedStatuses = ['sample_approval', 'design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed'];
        $user = auth()->user();
        $canOverride = $user && ($user->isAdmin() || $user->role === 'manager' || $user->isClassScoped());
        if (in_array($request->kanban_status, $lockedStatuses) && !$canOverride) {
            $dImgs = is_string($sale->design_images) ? json_decode($sale->design_images, true) : ($sale->design_images ?? []);
            $hasFileShot = collect($dImgs)->contains('type', 'file_screenshot');
            $hasColorShot = collect($dImgs)->contains('type', 'sample_color');
            if (!($hasFileShot && $hasColorShot)) {
                if ($request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Hindi ma-move: kulang pang photos (File Screenshot / Sample Color). Kailangan muna kumpleto bago lumipat sa ' . $request->kanban_status . '.',
                    ], 422);
                }
                return redirect()->back()->with('error', 'Hindi ma-move: kulang pang photos (File Screenshot / Sample Color).');
            }
        }

        $sale->kanban_status = $request->kanban_status;

        // AUTO-CLEAR PRIO: kapag na-move sa ready_for_delivery (DISPATCH) o higit pa,
        // tanggalin ang priority tag automatic. (Requested by Andrew 2026-09-01)
        $clearedPriority = false;
        if (in_array($request->kanban_status, ['ready_for_delivery', 'delivered', 'completed']) && $sale->priority) {
            $sale->priority = null;
            $clearedPriority = true;
        }

        $sale->save();

        // AUTO-PROMOTE (reindex): i-shift pataas ang mga natitirang PRIO kapag may na-clear na slot.
        if ($clearedPriority) {
            $this->reindexPriorities();
        }
        
        if ($request->ajax()) {
            return response()->json(['success' => true]);
        }
        
        return redirect()->back()->with('success', 'Status updated!');
    }

    /**
     * Update sale status.
     */
    /**
     * Tag a sale as SUBCON (subcontracted). Class Production Manager / CEO / COO only
     * (Andrew 2026-10-08). Once tagged, the production status is LOCKED until undoSubcon().
     */
    public function markSubcon(Request $request, $id)
    {
        $sale = \App\Models\PrototypeSale::findOrFail($id);
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isProdManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only the Class Production Manager, CEO, and COO can tag SUBCON.'], 403);
        }
        if (($sale->production_stage ?? '') === 'SUBCON') {
            return response()->json(['success' => false, 'message' => 'Naka-SUBCON na ang order na ito.'], 422);
        }
        $prevStage = $sale->production_stage;
        $sale->production_stage = 'SUBCON';
        $sale->save();
        \App\Models\ProductionStageLog::record($sale, $prevStage, 'SUBCON', $user->id);
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id'     => $sale->id,
            'user_id'     => $user->id,
            'action'      => 'subcon_tagged',
            'description' => 'Order tagged SUBCON (subcontracted). Previous production status: ' . ($prevStage ?: '—') . '.',
            'details'     => json_encode(['previous_stage' => $prevStage]),
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        return response()->json(['success' => true, 'production_stage' => 'SUBCON', 'message' => 'Na-tag na ang order bilang SUBCON. LOCKED na ang production status hangga’t hindi inundo.']);
    }

    /**
     * Undo the SUBCON tag — restores the previous production stage so production
     * history can move again. Class Production Manager / CEO / COO only (Andrew 2026-10-08).
     */
    public function undoSubcon(Request $request, $id)
    {
        $sale = \App\Models\PrototypeSale::findOrFail($id);
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isProdManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only the Class Production Manager, CEO, and COO can undo SUBCON.'], 403);
        }
        if (($sale->production_stage ?? '') !== 'SUBCON') {
            return response()->json(['success' => false, 'message' => 'Hindi naka-SUBCON ang order na ito.'], 422);
        }
        $prevStage = \App\Models\ProductionStageLog::where('prototype_sale_id', $sale->id)
            ->where('to_stage', 'SUBCON')
            ->orderByDesc('id')
            ->value('from_stage');
        $restore = $prevStage ?: 'HOLD';
        $sale->production_stage = $restore;
        $sale->save();
        \App\Models\ProductionStageLog::record($sale, 'SUBCON', $restore, $user->id);
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id'     => $sale->id,
            'user_id'     => $user->id,
            'action'      => 'subcon_undone',
            'description' => 'SUBCON tag removed. Production status restored to ' . $restore . '.',
            'details'     => json_encode(['restored_stage' => $restore]),
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        return response()->json(['success' => true, 'production_stage' => $restore, 'message' => 'Na-undo ang SUBCON — ibinalik ang production status sa ' . $restore . '.']);
    }

    /**
     * REPLACEMENT — live lookup ng SALES NUMBER / DAMAGE REPORT NO.
     * Kapag may kaparehas sa system => found + clickable link.
     * Kung wala => warning lang (hindi hard block). Andrew 2026-10-26.
     */
    public function lookupReplacementRef(Request $request, $id)
    {
        $type = $request->query('type');
        $q = trim((string) $request->query('q', ''));

        if ($q === '') {
            return response()->json(['found' => false, 'message' => 'Maglagay muna ng reference number.']);
        }

        if ($type === 'sale') {
            $sale = \DB::table('prototype_sales')
                ->whereRaw('UPPER(TRIM(sales_number)) = ?', [mb_strtoupper($q)])
                ->first(['id', 'sales_number']);

            if (!$sale) {
                return response()->json([
                    'found' => false,
                    'message' => '⚠️ Walang kaparehas na SALES NUMBER sa system: ' . $q,
                ]);
            }

            return response()->json([
                'found' => true,
                'id' => $sale->id,
                'label' => $sale->sales_number,
                'url' => route('sales.prototype.show', $sale->id),
            ]);
        }

        if ($type === 'damage') {
            $report = \DB::table('damage_reports')
                ->whereRaw('UPPER(TRIM(report_no)) = ?', [mb_strtoupper($q)])
                ->first(['id', 'report_no', 'sale_id', 'status']);

            if (!$report) {
                return response()->json([
                    'found' => false,
                    'message' => '⚠️ Walang kaparehas na DAMAGE REFERENCE NUMBER sa system: ' . $q,
                ]);
            }

            $linkedSale = $report->sale_id
                ? \DB::table('prototype_sales')->where('id', $report->sale_id)->first(['id', 'sales_number'])
                : null;

            return response()->json([
                'found' => true,
                'id' => $report->id,
                'label' => $report->report_no,
                'url' => route('damage.show', $report->id),
                'sale_id' => $report->sale_id,
                'sale_number' => $linkedSale->sales_number ?? null,
                'status' => $report->status,
            ]);
        }

        return response()->json(['found' => false, 'message' => 'Invalid reference type.'], 400);
    }

    /**
     * REPLACEMENT — i-submit ng USER ang sale as replacement. Kailangan valid
     * pareho ang SALES NUMBER at DAMAGE REPORT NO. Pending muna kay CEO/admin.
     * Andrew 2026-10-26.
     */
    public function requestReplacement(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'You must be logged in.'], 401);
        }
        if ($user->isGa() || $user->isTrimmerQa()) {
            return response()->json(['success' => false, 'message' => 'Hindi available ang replacement sa role mo.'], 403);
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);
        $status = $sale->replacement_status ?? 'none';

        if ($status === 'approved') {
            return response()->json(['success' => false, 'message' => 'Approved na ang replacement ng order na ito.'], 422);
        }
        if ($status === 'pending') {
            return response()->json(['success' => false, 'message' => 'May pending replacement request na ang order na ito — hinihintay pa ang approval ni CEO.'], 422);
        }

        $salesNo = trim((string) $request->input('sales_number', ''));
        $dmgNo = trim((string) $request->input('damage_reference', ''));

        if ($salesNo === '' || $dmgNo === '') {
            return response()->json(['success' => false, 'message' => 'Kailangan pareho ang SALES NUMBER at DAMAGE REFERENCE NUMBER.'], 422);
        }

        $linked = \DB::table('prototype_sales')
            ->whereRaw('UPPER(TRIM(sales_number)) = ?', [mb_strtoupper($salesNo)])
            ->first(['id', 'sales_number']);
        if (!$linked) {
            return response()->json(['success' => false, 'message' => '⚠️ Walang kaparehas na SALES NUMBER sa system: ' . $salesNo], 422);
        }

        $dmg = \DB::table('damage_reports')
            ->whereRaw('UPPER(TRIM(report_no)) = ?', [mb_strtoupper($dmgNo)])
            ->first(['id', 'report_no', 'sale_id']);
        if (!$dmg) {
            return response()->json(['success' => false, 'message' => '⚠️ Walang kaparehas na DAMAGE REFERENCE NUMBER sa system: ' . $dmgNo], 422);
        }

        \DB::table('prototype_sales')->where('id', $sale->id)->update([
            'is_replacement' => 0,
            'replacement_status' => 'pending',
            'replacement_sales_number' => $linked->sales_number,
            'replacement_sale_id' => $linked->id,
            'replacement_damage_report_id' => $dmg->id,
            'replacement_damage_report_no' => $dmg->report_no,
            'replacement_requested_by' => $user->id,
            'replacement_requested_at' => now(),
            'replacement_approved_by' => null,
            'replacement_approved_at' => null,
            'replacement_rejected_at' => null,
            'replacement_reject_reason' => null,
            'updated_at' => now(),
        ]);

        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'action' => 'replacement_requested',
            'description' => 'Replacement requested — linked to sale ' . $linked->sales_number . ' and damage report ' . $dmg->report_no . '. Waiting for CEO approval.',
            'details' => json_encode([
                'replacement_sale_id' => $linked->id,
                'replacement_sales_number' => $linked->sales_number,
                'damage_report_id' => $dmg->id,
                'damage_report_no' => $dmg->report_no,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Na-submit na for approval. Hinihintay na lang ang approval ni CEO.']);
    }

    /**
     * REPLACEMENT — approve (CEO/admin only). ZERO lahat ng amounts at
     * naka-flag as replacement; tuloy pa rin sa production. Andrew 2026-10-26.
     */
    public function approveReplacement(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'CEO/admin lang ang pwedeng mag-approve ng replacement.'], 403);
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);
        if (($sale->replacement_status ?? 'none') !== 'pending') {
            return response()->json(['success' => false, 'message' => 'Walang pending replacement request ang order na ito.'], 422);
        }

        $snapshot = [
            'subtotal' => $sale->subtotal,
            'tax' => $sale->tax,
            'total_amount' => $sale->total_amount,
            'deposit_paid' => $sale->deposit_paid,
            'balance_due' => $sale->balance_due,
            'overpayment' => $sale->overpayment,
            'review_settled_amount' => $sale->review_settled_amount,
            'overall_subtotal' => $sale->overall_subtotal,
            'overall_total_amount' => $sale->overall_total_amount,
            'overall_deposit_paid' => $sale->overall_deposit_paid,
            'overall_tax' => $sale->overall_tax,
            'snapshotted_at' => now()->toDateTimeString(),
            'approved_by' => $user->id,
        ];

        \DB::table('prototype_sales')->where('id', $sale->id)->update([
            'is_replacement' => 1,
            'replacement_status' => 'approved',
            'replacement_approved_by' => $user->id,
            'replacement_approved_at' => now(),
            'replacement_amount_snapshot' => json_encode($snapshot),
            'subtotal' => 0,
            'tax' => 0,
            'total_amount' => 0,
            'deposit_paid' => 0,
            'balance_due' => 0,
            'overpayment' => 0,
            'review_settled_amount' => 0,
            'overall_subtotal' => 0,
            'overall_total_amount' => 0,
            'overall_deposit_paid' => 0,
            'overall_tax' => 0,
            'updated_at' => now(),
        ]);

        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'action' => 'replacement_approved',
            'description' => 'Replacement APPROVED — sale ' . $sale->sales_number . ' linked to sale ' . ($sale->replacement_sales_number ?: '—') . ' and damage report ' . ($sale->replacement_damage_report_no ?: '—') . '. All amounts set to ZERO.',
            'details' => json_encode([
                'replacement_sales_number' => $sale->replacement_sales_number,
                'damage_report_no' => $sale->replacement_damage_report_no,
                'amount_snapshot' => $snapshot,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Na-approve ang replacement — ZERO na ang amounts ng order na ito sa lahat ng totals.']);
    }

    /**
     * REPLACEMENT — reject (CEO/admin only). Babalik sa normal sale (amounts intact).
     * Andrew 2026-10-26.
     */
    public function rejectReplacement(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'CEO/admin lang ang pwedeng mag-reject ng replacement.'], 403);
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);
        if (($sale->replacement_status ?? 'none') !== 'pending') {
            return response()->json(['success' => false, 'message' => 'Walang pending replacement request ang order na ito.'], 422);
        }

        $reason = trim((string) $request->input('reason', ''));

        \DB::table('prototype_sales')->where('id', $sale->id)->update([
            'is_replacement' => 0,
            'replacement_status' => 'rejected',
            'replacement_rejected_at' => now(),
            'replacement_reject_reason' => $reason !== '' ? $reason : null,
            'updated_at' => now(),
        ]);

        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'action' => 'replacement_rejected',
            'description' => 'Replacement REJECTED — sale ' . $sale->sales_number . '. ' . ($reason !== '' ? 'Reason: ' . $reason : 'No reason provided.'),
            'details' => json_encode([
                'replacement_sales_number' => $sale->replacement_sales_number,
                'damage_report_no' => $sale->replacement_damage_report_no,
                'reason' => $reason,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Na-reject ang replacement request.']);
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'kanban_status' => 'required|string'
        ]);

        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // Class Production Manager: Class department only
        if (auth()->user() && auth()->user()->isClassScoped() && (int) $sale->department_id !== 4) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        // iPrint / Consol manager (users.department) → sariling department lang (Andrew 2026-11-08)
        $__u = auth()->user();
        if ($__u && !$__u->isClassScoped()) {
            $__allowedDept = $__u->scopedDepartmentId();
            if ($__allowedDept && (int) $sale->department_id !== $__allowedDept) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access — sariling department lang ang pwedeng i-tag.'], 403);
            }
        }

        // (2026-11-24) STAGE-TAGGING RACE FIX: kung ang sale ay pinindot BAGO mag-render
        // ang stage dropdown (o sabay ng ibang user), hindi dapat "bumalik sa dati" ang
        // stage. Ipinapadala ng client ang `expected_from_stage`; kapag hindi tugma sa
        // kasalukuyang DB value, may nangyaring ibang change — sabihin sa UI.
        if ($request->filled('expected_from_stage')) {
            $expected = trim((string) $request->input('expected_from_stage'));
            $current = trim((string) ($sale->production_stage ?? ''));
            if ($expected !== $current) {
                return response()->json([
                    'success' => false,
                    'stale' => true,
                    'message' => 'Nagbago ang stage (mula ' . ($current ?: 'HOLD') . '). I-refresh at i-tag muli.',
                    'production_stage' => $current,
                ], 409);
            }
        }

        // Stage change guard: kung ang hinihinging stage ay PAREHO sa kasalukuyan,
        // huwag nang mag-save (iwasan ang conflicting writes na nagpapabalik sa dati).
        if ($request->filled('production_stage') && trim((string) $request->production_stage) === trim((string) $sale->production_stage)) {
            return response()->json([
                'success' => true,
                'unchanged' => true,
                'status' => $sale->kanban_status,
                'production_stage' => $sale->production_stage,
            ]);
        }

        // 🔒 SUBCON LOCK (Andrew 2026-10-08): kapag naka-SUBCON ang order, LOCKED ang
        // production status — hindi pwedeng mag-tag ng ibang stage (dropdown man o kanban
        // drag). Kailangan munang i-Undo ang Subcon (Prod Manager / CEO / COO).
        if (($sale->production_stage ?? '') === 'SUBCON') {
            return response()->json([
                'success' => false,
                'message' => '🔒 Naka-SUBCON ang order na ito — LOCKED ang production status. I-undo muna ang Subcon (Prod Manager / CEO / COO) bago makapag-tag ng ibang stage.',
            ], 422);
        }

        // PAYMENT LOCK (server-side): cannot mark as DONE/completed while there is a pending balance due.
        // (Restored 2026-09-05 — this lock was removed 2026-09-01 in commit 211ab16. Andrew: block lahat,
        // walang makaka-DONE habang may balance kahit ₱1.) Unconditional — applies to ALL roles.
        $balanceDue = (float) $sale->balance_due_computed;
        $targetIsDone = $request->kanban_status === 'completed' || $request->input('production_stage') === 'DONE';
        if ($targetIsDone && $balanceDue > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Hindi ma-mark na DONE: may pending balance pa na ₱' . number_format($balanceDue, 2) . '. Kailangan munang mabayaran bago i-DONE.',
            ], 422);
        }

        // TIERED PHOTO LOCK (server-side):
        //  - Moving INTO sample_approval (FOR SAMPLE / FOR APPROVAL) requires the File Screenshot.
        //  - Moving past it (FOR FORMAT / PRINTING / CUTTING / etc.) requires File Screenshot + Approved Sample Color.
        $sampleStatuses = ['sample_approval'];
        $pastSampleStatuses = ['design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed'];
        $user = auth()->user();
        $canOverride = $user && ($user->isAdmin() || $user->role === 'manager' || $user->isClassScoped());
        if (!$canOverride) {
            $dImgs = is_string($sale->design_images) ? json_decode($sale->design_images, true) : ($sale->design_images ?? []);
            $hasFileShot = collect($dImgs)->contains('type', 'file_screenshot');
            $hasColorShot = collect($dImgs)->contains('type', 'sample_color');
            if (in_array($request->kanban_status, $sampleStatuses) && !$hasFileShot) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hindi ma-move sa Sample/Approval: kulang ang File Screenshot. I-upload muna bago i-tag.',
                ], 422);
            }
            if (in_array($request->kanban_status, $pastSampleStatuses) && !($hasFileShot && $hasColorShot)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hindi ma-move: kulang pang photos (File Screenshot / Sample Color). Kailangan muna kumpleto bago lumipat sa ' . $request->kanban_status . '.',
                ], 422);
            }
        }

        // 🔒 BACKJOB/FREEBIE LOCK — production status dropdown lang (Andrew 2026-09-09):
        // habang may ACTIVE backjob comment (production slips) o OPEN freebie slip ang order,
        // hindi pwedeng i-tag DISPATCH. Dapat ma-clear/ma-complete muna lahat.
        $bjDropdownStage = strtoupper((string) $request->input('production_stage'));
        if ($request->filled('production_stage') && $bjDropdownStage === 'DISPATCH') {
            $bjLocked = false;
            $bjReasons = [];
            // (a) Active backjob comments — same FIFO logic as backjobList()
            $bjChks = \App\Models\ProductionChecklist::where('sale_id', $sale->id)
                ->where(function ($q) {
                    $q->whereNotNull('ga_notes')->where('ga_notes', '!=', '')
                      ->orWhereNotNull('additional_comments')->where('additional_comments', '!=', '')
                      ->orWhereNotNull('product_comments')->where('product_comments', '!=', '');
                })->get();
            foreach ($bjChks as $bjChk) {
                $bjMain = json_decode($bjChk->ga_notes ?? '', true) ?: [];
                if (is_array($bjMain)) {
                    foreach ($bjMain as $c) {
                        if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $bjLocked = true; $bjReasons['backjob'] = true; break 2; }
                    }
                }
                foreach (['additional_comments', 'product_comments'] as $bjField) {
                    $bjData = json_decode($bjChk->{$bjField} ?? '', true) ?: [];
                    if (!is_array($bjData)) continue;
                    foreach ($bjData as $itemId => $comments) {
                        if (!is_array($comments)) continue;
                        foreach ($comments as $c) {
                            if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $bjLocked = true; $bjReasons['backjob'] = true; break 3; }
                        }
                    }
                }
            }
            // (b) Open freebie slip
            if (\DB::table('freebie_slips')->where('sale_id', $sale->id)->where('status', 'open')->exists()) {
                $bjLocked = true;
                $bjReasons['freebie'] = true;
            }
            if ($bjLocked) {
                $reasonParts = [];
                if (!empty($bjReasons['backjob'])) $reasonParts[] = '🔧 active backjob comment';
                if (!empty($bjReasons['freebie'])) $reasonParts[] = '🎁 open freebie slip';
                $msg = 'Hindi ma-DISPATCH: may ' . implode(' at ', $reasonParts) . ' pa ang order na ito. Kailangan munang ma-clear lahat bago i-tag DISPATCH.';
                if ($request->ajax()) {
                    return response()->json(['success' => false, 'message' => $msg], 422);
                }
                return redirect()->back()->with('error', $msg);
            }
        }

        // (2026-11-24) OPTIMISTIC LOCK: i-verify kung ang stage ay hindi nagbago
        // mula nang i-render ang UI. Kung nagbago, huwag i-overwrite — nag-cacause ito
        // ng "bumabalik sa PRESSING" kapag may dalawang sabay na nagbabago.
        $__prevStageDb = trim((string) ($sale->getOriginal('production_stage') ?? $sale->production_stage ?? ''));
        $__incoming = trim((string) $request->input('production_stage'));
        $__expected = trim((string) $request->input('expected_from_stage'));
        if ($__expected === '' && $__incoming !== '') {
            // Walang expected na ipinadala -> gamitin ang na-load na value sa session
            // para hindi ma-blind-overwrite ang change ng ibang user.
            $__expected = $__prevStageDb;
        }
        if ($__expected !== '' && $__incoming !== '' && $__expected !== $__prevStageDb) {
            return response()->json([
                'success' => false,
                'stale' => true,
                'message' => 'Nagbago ang stage habang nag-sasave (kasalukuyan: ' . ($__prevStageDb ?: 'HOLD') . '). I-refresh ang page at i-tag muli.',
                'production_stage' => $__prevStageDb,
            ], 409);
        }

        $sale->kanban_status = $request->kanban_status;
        $oldProductionStage = $sale->production_stage; // para sa stage-timing log (Andrew 2026-09-18)
        if ($request->filled('production_stage')) {
            $sale->production_stage = $request->production_stage;
        } else {
            // KEEP IN SYNC: kanban drags don't send a stage tag — derive it from the
            // kanban status so the manager order list never drifts from the kanban column.
            $stageFromKanban = [
                'new'                => 'HOLD',
                'sample_approval'    => 'FOR SAMPLE',
                'design'             => 'FOR FORMAT',
                'production'         => 'PRESSING',
                'quality_check'      => 'QA',
                'ready_for_delivery' => 'DISPATCH',
                'delivered'          => 'UNPAID',
                'completed'          => 'DONE',
            ];
            $sale->production_stage = $stageFromKanban[$request->kanban_status] ?? $sale->production_stage;
        }

        // GA count: kapag na-tag na ang sale as SEWING (or beyond), i-record kung kailan
        // — permanenteng counted na ito sa GA Dashboard (kahit pa binalik sa PRINTING).
        $gaCountingStages = ['SEWING', 'QA', 'DISPATCH', 'UNPAID', 'DONE'];
        if (in_array($sale->production_stage, $gaCountingStages) && empty($sale->ga_counted_at)) {
            $sale->ga_counted_at = now();
        }

        // AUTO-CLEAR PRIO: kapag na-DISPATCH na ang production status (o UNPAID/DONE),
        // hindi na kailangan ang priority tag — tanggalin automatic para makapag-tag ng bago
        // nang hindi manual. (Requested by Andrew 2026-09-01)
        $clearedPriority = false;
        if (in_array($sale->production_stage, ['DISPATCH', 'UNPAID', 'DONE']) && $sale->priority) {
            $sale->priority = null;
            $clearedPriority = true;
        }

        $sale->save();

        // Stage-timing log: i-record ang bawat pagbabago ng production_stage (SEWING, QA, atbp.)
        // Read-only ito para sa analytics; hindi nakakaapekto sa main flow. (Andrew 2026-09-18)
        if (($oldProductionStage ?? null) !== $sale->production_stage) {
            \App\Models\ProductionStageLog::record($sale, $oldProductionStage, $sale->production_stage, $user ? $user->id : null);
        }
        // i-shift pataas ang mga natitirang PRIO (dating PRIO 2 → PRIO 1) para walang gap.
        // Ang priority_map ay ginagamit ng frontend para i-update agad ang UI (no reload).
        $priorityMap = null;
        if ($clearedPriority) {
            $priorityMap = $this->reindexPriorities();
            $priorityMap[$sale->id] = null; // kasama ang na-clear na sale (para sa instant UI)
        }

        return response()->json([
            'success' => true,
            'status' => $sale->kanban_status,
            'production_stage' => $sale->production_stage,
            'priority' => $sale->priority,
            'priority_map' => $priorityMap,
        ]);
    }

    /**
     * Sinong pwedeng gumamit ng dalawang tag button sa Show page?
     * (Andrew 2026-10-25) Lahat ng nagbebenta + CEO + COO.
     * EXCLUDED: QA/Trimmer (role trimmer_qa) at GA (James, Mark Lorenz).
     */
    protected function canUseProdTagButtons($user): bool
    {
        if (!$user) {
            return false;
        }
        if ($user->isTrimmerQa() || $user->isGa()) {
            return false;
        }
        return $user->isSalesAgent() || $user->isQa() || $user->isAdmin() || $user->isCoo();
    }

    /**
     * Shared guard para sa File Screenshot → FOR SAMPLE at Approved Sample Color → FOR FORMAT.
     * Return: ['allowed' => bool, 'reason' => ?string]
     *
     * Rules (Andrew 2026-10-25):
     *  1. Stage rule — FOR SAMPLE: kailangan HOLD. FOR FORMAT: HOLD / FOR SAMPLE / FOR APPROVAL.
     *  2. Blocked habang pending approval sa calendar, may pending reprocess/change, o pending add-on.
     *  3. Blocked kapag may kahit ISANG check na sa Production Slip o Additional Slip.
     *  4. Kailangan ng uploaded File Screenshot (FOR SAMPLE) at File Screenshot + Sample Color (FOR FORMAT).
     */
    protected function productionTagState($sale, $user, string $target): array
    {
        $target = strtoupper($target); // 'FOR SAMPLE' | 'FOR FORMAT'

        if (!$user) {
            return ['allowed' => false, 'reason' => 'Kailangan mong mag-login.'];
        }
        if (!$this->canUseProdTagButtons($user)) {
            return ['allowed' => false, 'reason' => 'Wala kang access sa tag button na ito.'];
        }

        // QA / Sales Agent: sariling benta lang (pareho ng upload-design-image rule).
        if ($user->isQa() && (int) $sale->sales_agent_id !== (int) $user->id) {
            return ['allowed' => false, 'reason' => 'Sariling benta lang ang pwedeng i-tag.'];
        }

        if (!empty($sale->archived_at) || ($sale->status ?? '') === 'cancelled') {
            return ['allowed' => false, 'reason' => 'Archived / cancelled ang order na ito.'];
        }

        $stage = strtoupper(trim((string) ($sale->production_stage ?? '')));
        if ($stage === '') {
            $stage = 'HOLD';
        }

        if ($target === 'FOR SAMPLE' && $stage === 'FOR SAMPLE') {
            return ['allowed' => false, 'reason' => 'Naka-FOR SAMPLE na ang production status.'];
        }
        if ($target === 'FOR FORMAT' && $stage === 'FOR FORMAT') {
            return ['allowed' => false, 'reason' => 'Naka-FOR FORMAT na ang production status.'];
        }

        // (1) Stage rule
        $stageAllowed = $target === 'FOR SAMPLE'
            ? in_array($stage, ['HOLD'], true)
            : in_array($stage, ['HOLD', 'FOR SAMPLE', 'FOR APPROVAL'], true);
        if (!$stageAllowed) {
            return [
                'allowed' => false,
                'reason' => $target === 'FOR SAMPLE'
                    ? 'Kailangan nasa HOLD ang production status (kasalukuyan: ' . $stage . ').'
                    : 'Kailangan HOLD / FOR SAMPLE / FOR APPROVAL ang production status (kasalukuyan: ' . $stage . ').',
            ];
        }

        // (2) Pending approvals
        if (($sale->status ?? '') === 'pending_approval') {
            return ['allowed' => false, 'reason' => 'Pending pa sa calendar approval ang order na ito.'];
        }
        $pendingChange = \DB::table('prototype_sale_changes')
            ->where('sale_id', $sale->id)
            ->where('status', 'pending')
            ->exists();
        if ($pendingChange) {
            return ['allowed' => false, 'reason' => 'May pending reprocess / change request pa ang order na ito.'];
        }
        $pendingAddon = \DB::table('sale_addon_requests')
            ->where('sale_id', $sale->id)
            ->where('status', 'pending')
            ->exists();
        if ($pendingAddon) {
            return ['allowed' => false, 'reason' => 'May pending add product request pa ang order na ito.'];
        }

        // (3) May check na sa Production Slip / Additional Slip
        if ($this->productionSlipHasAnyCheck((int) $sale->id)) {
            return ['allowed' => false, 'reason' => 'May naka-check na sa Production Slip / Additional Slip — hindi na pwedeng gamitin ang button na ito.'];
        }

        // (4) Upload requirement
        $dImgs = is_string($sale->design_images) ? json_decode($sale->design_images, true) : ($sale->design_images ?? []);
        $hasFileShot = collect($dImgs)->contains('type', 'file_screenshot');
        $hasColorShot = collect($dImgs)->contains('type', 'sample_color');
        if (!$hasFileShot) {
            return ['allowed' => false, 'reason' => 'Mag-upload muna ng File Screenshot.'];
        }
        if ($target === 'FOR FORMAT' && !$hasColorShot) {
            return ['allowed' => false, 'reason' => 'Mag-upload muna ng Approved Sample Color.'];
        }

        return ['allowed' => true, 'reason' => null];
    }

    /**
     * May kahit isang naka-check na ba (GA / QA1 / QA2) sa Production Slip o Additional Slip?
     * Checkbox lang ang binibilang (ga_done / qa1_done / qa2_done).
     */
    protected function productionSlipHasAnyCheck(int $saleId): bool
    {
        $checklist = \App\Models\ProductionChecklist::where('sale_id', $saleId)->first();
        if (!$checklist) {
            return false;
        }

        $buckets = [
            is_array($checklist->items) ? $checklist->items : (json_decode($checklist->items ?? '[]', true) ?: []),
            is_array($checklist->additional_items) ? $checklist->additional_items : (json_decode($checklist->additional_items ?? '[]', true) ?: []),
        ];

        foreach ($buckets as $rows) {
            if (!is_array($rows)) {
                continue;
            }
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach (['ga_done', 'qa1_done', 'qa2_done'] as $flag) {
                    if (!empty($row[$flag])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * File Screenshot → FOR SAMPLE (may confirmation sa UI).
     */
    public function tagForSample(Request $request, $id)
    {
        return $this->applyProductionTag($request, $id, 'FOR SAMPLE');
    }

    /**
     * Approved Sample Color → FOR FORMAT (may confirmation sa UI).
     */
    public function tagForFormat(Request $request, $id)
    {
        return $this->applyProductionTag($request, $id, 'FOR FORMAT');
    }

    /**
     * I-apply ang tag pagkatapos ng lahat ng locks. Naglo-log sa production_stage_logs
     * (Tagging Timeline) at prototype_sale_audit_logs (history).
     */
    protected function applyProductionTag(Request $request, $id, string $target)
    {
        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        $user = auth()->user();
        $state = $this->productionTagState($sale, $user, $target);
        if (!$state['allowed']) {
            $msg = $state['reason'] ?? 'Hindi ma-tag ang order na ito.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $targetStage = $target === 'FOR SAMPLE' ? 'FOR SAMPLE' : 'FOR FORMAT';
        $targetKanban = $target === 'FOR SAMPLE' ? 'sample_approval' : 'design';

        $oldStage = $sale->production_stage;
        $sale->production_stage = $targetStage;
        $sale->kanban_status = $targetKanban;
        $sale->save();

        // Tagging Timeline (production_stage_logs)
        \App\Models\ProductionStageLog::record($sale, $oldStage, $targetStage, $user ? $user->id : null);

        // Audit history — hindi dapat makasira ng main flow kung mabigo.
        try {
            \DB::table('prototype_sale_audit_logs')->insert([
                'sale_id' => $sale->id,
                'user_id' => $user ? $user->id : null,
                'action' => $target === 'FOR SAMPLE' ? 'tagged_for_sample' : 'tagged_for_format',
                'description' => ($target === 'FOR SAMPLE' ? 'File Screenshot → tagged FOR SAMPLE' : 'Approved Sample Color → tagged FOR FORMAT')
                    . ' (production status: ' . ($oldStage ?: 'HOLD') . ' → ' . $targetStage . ')',
                'details' => json_encode([
                    'from_stage' => $oldStage,
                    'to_stage' => $targetStage,
                    'kanban_status' => $targetKanban,
                    'source' => $target === 'FOR SAMPLE' ? 'file_screenshot_button' : 'sample_color_button',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('tag audit log failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Na-tag na: ' . $targetStage,
            'production_stage' => $sale->production_stage,
            'kanban_status' => $sale->kanban_status,
        ]);
    }

    /**
     * Set priority tag (Prio 1/2/3) for a sale — manager order list.
     */
    public function updatePriority(Request $request, $id)
    {
        $prioMax = 15; // max priority slot (1..15) — requested by Andrew 2026-09-15
        $request->validate([
            'priority' => 'nullable|integer|min:1|max:' . $prioMax,
        ]);

        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // STAGE GUARD: hindi na pwedeng mag-tag ng PRIO ang sale na DISPATCH na (o UNPAID/DONE)
        // — auto-cleared na dapat ito. Payagan lang ang pag-clear (empty) kung may leftover.
        // Ito ang root cause ng "bumabalik ang PRIO kahit DISPATCH na": dati kasi walang check
        // dito, kaya pwedeng ma-tag ulit ang PRIO at hindi na ito dumadaan sa auto-clear.
        // (Fixed by Andrew request 2026-09-01)
        if ($request->filled('priority') && in_array($sale->production_stage, ['DISPATCH', 'UNPAID', 'DONE'])) {
            return response()->json([
                'success' => false,
                'message' => 'Hindi na ma-tag ng PRIO ang order na ito — DISPATCH na ang production status (auto-cleared ang priority).',
            ], 422);
        }

        // Class Production Manager: Class department only
        if (auth()->user() && auth()->user()->isClassScoped() && (int) $sale->department_id !== 4) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }
        // iPrint / Consol manager → sariling dept lang (Andrew 2026-11-08)
        if (auth()->user() && !auth()->user()->isClassScoped()) {
            $__pDept = auth()->user()->scopedDepartmentId();
            if ($__pDept && (int) $sale->department_id !== $__pDept) {
                return response()->json(['success' => false, 'message' => 'Unauthorized access — sariling department lang.'], 403);
            }
        }

        // Unique priority enforcement: a priority number can only be used by ONE sale at a time.
        // FORCE INSERT (2026-09-09, by Andrew): Manager/CEO/COO lang ang pwedeng mag-override ng
        // Taken number — cascade shift: lahat ng may Prio >= chosen ay uurong +1, at ang makalampas
        // sa max (Prio 15) ay mawawalan ng tag. Ang target sale ang kukuha ng chosen number.
        if ($request->filled('priority')) {
            $prio = (int) $request->priority;
            $prioDept = (int) ($sale->department_id ?? 0);
            $holder = \App\Models\PrototypeSale::whereIn("status", ["confirmed", "in_production", "pending", "completed"])
                ->whereNull('deleted_at')
                ->where('department_id', $prioDept)
                ->where('priority', $prio)
                ->where('id', '!=', $sale->id)
                ->first();
            if ($holder) {
                $user = auth()->user();
                $canForce = $user && ($user->isManager() || $user->isCoo());
                $isForce = $request->boolean('force');
                if (!$isForce || !$canForce) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Prio ' . $prio . ' ay nagamit na sa ' . $holder->sales_number . ' (' . ($holder->customer_name ?: 'no customer') . '). Alisin muna ang tag doon bago gamitin dito' . ($canForce ? ' — o i-force insert para i-shift pababa ang iba.' : '.') ,
                        'can_force' => $canForce,
                        'holder' => $holder->sales_number,
                    ], 422);
                }

                // Cascade: i-shift +1 ang bawat occupied slot simula sa chosen number pataas.
                // Hihinto kapag may bakanteng slot; ang malampas sa max (Prio 15) ay made-default sa null (mawalan ng tag).
                $toShift = \App\Models\PrototypeSale::whereIn("status", ["confirmed", "in_production", "pending", "completed"])
                    ->whereNull('deleted_at')
                    ->where('department_id', $prioDept)
                    ->whereNotNull('priority')
                    ->where('priority', '>=', $prio)
                    ->where('id', '!=', $sale->id)
                    ->orderBy('priority', 'asc')
                    ->get();
                $slot = $prio;
                $clearedId = null;
                $clearedNumber = null;
                foreach ($toShift as $s) {
                    $cur = (int) $s->priority;
                    if ($cur === $slot) {
                        $newPrio = $cur + 1;
                        if ($newPrio > $prioMax) {
                            $clearedNumber = $s->sales_number;
                            $clearedId = $s->id;
                            $s->priority = null;
                        } else {
                            $s->priority = $newPrio;
                        }
                        $s->save();
                        $slot = $cur + 1;
                    } elseif ($cur > $slot) {
                        break; // may bakante — hindi na kailangang i-shift pa
                    }
                }
                $sale->priority = $prio;
                $sale->priority_set_at = now();
                $sale->save();

                // Buong priority map para sa instant UI (kabilang ang na-clear na dating max Prio)
                $all = \App\Models\PrototypeSale::whereIn("status", ["confirmed", "in_production", "pending", "completed"])
                    ->whereNull('deleted_at')
                    ->where('department_id', $prioDept)
                    ->whereNotNull('priority')
                    ->orderBy('priority', 'asc')
                    ->get(['id', 'priority']);
                $map = [];
                foreach ($all as $a) {
                    $map[$a->id] = (int) $a->priority;
                }
                $map[$sale->id] = $prio;
                if ($clearedId) {
                    $map[$clearedId] = null; // bump-off: ang dating max Prio ay mawawalan ng tag sa UI agad
                }

                $msg = '✅ Force insert: Prio ' . $prio . ' na ang order na ito — na-shift pababa (+1) ang mga naunang may Prio ≥ ' . $prio . '.';
                if ($clearedNumber) {
                    $msg .= ' Ang dating Prio ' . $prioMax . ' (' . $clearedNumber . ') ay nawalan ng tag.';
                }

                // Timeline log (additive, Andrew 2026-10-08): itala ang priority tag.
                $this->logPriorityChange($sale->id, $prio, true, $clearedNumber);

                return response()->json([
                    'success' => true,
                    'priority' => $sale->priority,
                    'priority_set_at' => $sale->priority_set_at ? $sale->priority_set_at->format('M j, Y g:i A') : null,
                    'priority_map' => $map,
                    'message' => $msg,
                ]);
            }
        }

        $prevPriority = $sale->priority; // para ma-log lang kapag talagang nagbago (Andrew 2026-10-08)
        $clearedPriority = !$request->filled('priority') && $sale->priority;
        $sale->priority = $request->filled('priority') ? (int) $request->priority : null;
        // Timestamp kada mag-tag sa dropdown; null kapag na-clear. (Andrew 2026-09-24)
        $sale->priority_set_at = $request->filled('priority') ? now() : null;
        $sale->save();

        // AUTO-PROMOTE: kapag may na-clear na PRIO slot, i-shift pataas ang mga natitirang PRIO
        // (ex. dating PRIO 2 → PRIO 1) para walang gap.
        if ($clearedPriority) {
            $this->reindexPriorities();
        }

        // Timeline log (additive, Andrew 2026-10-08): itala kung nagbago ang Prio (tag/clear).
        if ($clearedPriority) {
            $this->logPriorityChange($sale->id, null, false, null, $prevPriority);
        } elseif ((int) $prevPriority !== (int) $sale->priority) {
            $this->logPriorityChange($sale->id, (int) $sale->priority, false, null);
        }

        // Full priority map para sa instant UI — palaging i-return para ma-refresh ang "(Taken)"
        // state ng LAHAT ng dropdown kahit walang page reload. (Fix 2026-09-09: stale dropdown —
        // kapag may na-tag na bagong Prio, dapat agad markahan ang numero na Taken sa ibang rows.)
        $all = \App\Models\PrototypeSale::whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('deleted_at')
            ->where('department_id', (int) ($sale->department_id ?? 0))
            ->whereNotNull('priority')
            ->orderBy('priority', 'asc')
            ->get(['id', 'priority']);
        $priorityMap = [];
        foreach ($all as $a) {
            $priorityMap[$a->id] = (int) $a->priority;
        }
        if ($clearedPriority) {
            $priorityMap[$sale->id] = null; // kasama ang na-clear na sale (para sa instant UI)
        } else {
            $priorityMap[$sale->id] = (int) $sale->priority;
        }

        return response()->json([
            'success' => true,
            'priority' => $sale->priority,
            'priority_set_at' => $sale->priority_set_at ? $sale->priority_set_at->format('M j, Y g:i A') : null,
            'priority_map' => $priorityMap,
            'message' => $sale->priority ? "Prio " . $sale->priority . " na ang order na ito" : 'Naalis ang priority tag',
        ]);
    }

    /**
     * Timeline log para sa priority changes (ADDITIVE, Andrew 2026-10-08).
     * Isinulat sa `prototype_sale_audit_logs` para lumabas rin sa Tagging Timeline
     * (SaleStageTaggingService) at sa Audit History. Hindi nito ginagalaw ang ibang features.
     */
    private function logPriorityChange(int $saleId, ?int $priority, bool $force = false, ?string $clearedNumber = null, ?int $prevPriority = null): void
    {
        try {
            $userId = auth()->id();
            if (!$userId) {
                $userId = (int) (\App\Models\PrototypeSale::where('id', $saleId)->value('sales_agent_id') ?: 1);
            }

            if ($priority === null) {
                $action = 'priority_cleared';
                $desc = 'Naalis ang Prio tag' . ($prevPriority ? ' (dating Prio ' . $prevPriority . ')' : '');
            } else {
                $action = $force ? 'priority_forced' : 'priority_tagged';
                $desc = ($force ? 'Force insert: ' : '') . 'Prio ' . $priority . ' na ang order na ito';
                if ($force && $clearedNumber) {
                    $desc .= '; na-shift pababa (+1) ang mga naunang may Prio ≥ ' . $priority . ' (naalis ang tag ng ' . $clearedNumber . ')';
                }
            }

            \DB::table('prototype_sale_audit_logs')->insert([
                'sale_id'     => $saleId,
                'user_id'     => $userId,
                'action'      => $action,
                'description' => $desc,
                'details'     => json_encode(['priority' => $priority, 'previous' => $prevPriority, 'force' => $force]),
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        } catch (\Throwable $e) {
            // Huwag masira ang priority flow dahil lang sa logging.
            \Log::warning('logPriorityChange failed: ' . $e->getMessage());
        }
    }

    /**
     * AUTO-PROMOTE (reindex): kapag may na-clear na PRIO slot, i-shift pataas ang mga
     * natitirang PRIO numbers para walang gap — ex. na-DISPATCH ang PRIO 1, ang dating
     * PRIO 2 ay magiging PRIO 1. Same scope as the uniqueness check sa updatePriority.
     * Returns: [sale_id => priority] map ng lahat ng may PRIO (para sa instant UI update).
     * (Requested by Andrew 2026-09-01)
     */
    protected function reindexPriorities()
    {
        // PER-DEPARTMENT (Andrew 2026-11-08): bawat dept may sariling Prio 1..15.
        $sales = \App\Models\PrototypeSale::whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('deleted_at')
            ->whereNotNull('priority')
            ->orderBy('department_id', 'asc')
            ->orderBy('priority', 'asc')
            ->orderBy('created_at', 'asc')
            ->get(['id', 'priority', 'department_id']);

        $map = [];
        $next = [];
        foreach ($sales as $sale) {
            $d = (int) ($sale->department_id ?? 0);
            if (!isset($next[$d])) $next[$d] = 1;
            $want = $next[$d];
            if ((int) $sale->priority !== $want) {
                $sale->priority = $want;
                $sale->save();
            }
            $map[$sale->id] = $want;
            $next[$d] = $want + 1;
        }

        return $map;
    }

    /**
     * Assign a GA to a stage of a job (claim button). GA can only assign themselves;
     * managers/admins can assign anyone.
     */
    public function assignGa(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isGa() || $user->isManager() || $user->isQa())) {
            abort(403, 'Unauthorized access.');
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }
        $stage = $request->get('stage', '');
        $targetUserId = (int) $request->get('user_id', 0);

        $allowedStages = ['FOR SAMPLE', 'FOR APPROVAL', 'FOR FORMAT', 'PRINTING'];
        if (!in_array($stage, $allowedStages, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid stage.'], 422);
        }

        // Stage lock: stages that already finished (before current production stage) can't be assigned
        $stageOrder = ['FOR SAMPLE' => 0, 'FOR APPROVAL' => 1, 'FOR FORMAT' => 2, 'PRINTING' => 3, 'PRESSING' => 4, 'CUTTING' => 5];
        $curIdx = $stageOrder[$sale->production_stage] ?? 0;
        $targetIdx = $stageOrder[$stage] ?? 0;
        if ($targetIdx < $curIdx) {
            return response()->json([
                'success' => false,
                'message' => 'Tapos na ang ' . $stage . ' stage — hindi na pwedeng i-assign. Ibabalik muna ang job sa stage na ito para i-enable ulit.',
            ], 422);
        }

        // GA can only assign themselves; managers can assign anyone
        if ($user->isGa()) {
            // GA free choice: pwede mag-claim kung walang tag si manager.
            // Kapag may tag na sa ibang GA, hindi na pwedeng i-override.
            $existing = \App\Models\GaAssignment::where('prototype_sale_id', $sale->id)
                ->where('stage', $stage)
                ->first();
            if ($existing && $existing->user_id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Claimed na ni ' . ($existing->user->name ?? 'isa pang GA') . ' ang ' . $stage . ' stage. Hingin mo kay Manager kung gusto mong palitan.',
                ], 409);
            }
            $targetUserId = $user->id;
        } else {
            if (!$targetUserId) {
                return response()->json(['success' => false, 'message' => 'Select a GA to assign.'], 422);
            }
        }

        $target = \App\Models\User::find($targetUserId);
        if (!$target || !($target->isGa() || $target->isCmo())) {
            return response()->json(['success' => false, 'message' => 'Target user is not a GA.'], 422);
        }

        \App\Models\GaAssignment::updateOrCreate(
            ['prototype_sale_id' => $sale->id, 'stage' => $stage],
            [
                'user_id' => $targetUserId,
                'assigned_by' => $user->id,
                'assigned_at' => now(),
                'completed_at' => null,
            ]
        );

        \App\Models\GaAssignmentLog::create([
            'prototype_sale_id' => $sale->id,
            'stage' => $stage,
            'user_id' => $targetUserId,
            'action' => 'assigned',
            'actor_id' => $user->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => $stage . ' assigned to ' . $target->name,
        ]);
    }

    /**
     * Unassign a GA from a stage of a job.
     */
    public function unassignGa(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isGa() || $user->isManager() || $user->isQa() || $user->isCmo())) {
            abort(403, 'Unauthorized access.');
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }
        $stage = $request->get('stage', '');

        $assignment = \App\Models\GaAssignment::where('prototype_sale_id', $sale->id)
            ->where('stage', $stage)
            ->first();
        if (!$assignment) {
            return response()->json(['success' => false, 'message' => 'No assignment found.'], 404);
        }

        // GA/CMO can only unassign themselves; managers/QA can unassign anyone
        if (($user->isGa() || $user->isCmo()) && $assignment->user_id !== $user->id) {
            return response()->json(['success' => false, 'message' => 'You can only unassign your own claim.'], 403);
        }

        \App\Models\GaAssignmentLog::create([
            'prototype_sale_id' => $sale->id,
            'stage' => $stage,
            'user_id' => $assignment->user_id,
            'action' => 'unassigned',
            'actor_id' => $user->id,
        ]);

        $assignment->delete();

        return response()->json([
            'success' => true,
            'message' => 'Assignment removed.',
        ]);
    }

    /**
     * Mark a GA stage assignment as DONE (toggle). GA marks own work; managers can toggle anyone.
     */
    public function completeGa(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isGa() || $user->isManager() || $user->isQa() || $user->isCmo())) {
            abort(403, 'Unauthorized access.');
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }
        $stage = $request->get('stage', '');

        $allowedStages = ['FOR SAMPLE', 'FOR APPROVAL', 'FOR FORMAT', 'PRINTING'];
        if (!in_array($stage, $allowedStages, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid stage.'], 422);
        }

        $assignment = \App\Models\GaAssignment::where('prototype_sale_id', $sale->id)
            ->where('stage', $stage)
            ->first();
        if (!$assignment) {
            return response()->json(['success' => false, 'message' => 'No assignment found.'], 404);
        }

        // GA/CMO can only toggle their own claim; managers/QA can toggle anyone
        if (($user->isGa() || $user->isCmo()) && $assignment->user_id !== $user->id) {
            return response()->json(['success' => false, 'message' => 'You can only mark your own claim as done.'], 403);
        }

        // Toggle: mark done, or bawiin kung nagkamali
        if ($assignment->completed_at) {
            $assignment->update(['completed_at' => null]);
            \App\Models\GaAssignmentLog::create([
                'prototype_sale_id' => $sale->id,
                'stage' => $stage,
                'user_id' => $assignment->user_id,
                'action' => 'uncompleted',
                'actor_id' => $user->id,
            ]);
            return response()->json(['success' => true, 'message' => 'DONE mark removed — binawi.', 'done' => false]);
        }

        $assignment->update(['completed_at' => now()]);
        \App\Models\GaAssignmentLog::create([
            'prototype_sale_id' => $sale->id,
            'stage' => $stage,
            'user_id' => $assignment->user_id,
            'action' => 'completed',
            'actor_id' => $user->id,
        ]);
        return response()->json(['success' => true, 'message' => 'Marked as DONE ✓', 'done' => true]);
    }

    /**
     * Verify payment for a sale.
     */
    public function calendar()
    {
        if (auth()->user() && auth()->user()->isExternalGa()) {
            abort(403, 'Unauthorized access.');
        }
        $departments = \DB::table('sales_departments')->where('is_active', true)->get();

        // Class Production Manager: Class department only
        $user = auth()->user();
        if ($user && $user->isClassScoped()) {
            $departments = collect([(object) ['id' => 4, 'name' => 'Class', 'code' => 'class', 'is_active' => true]]);
        }

        // AGENT FILTER visibility — only viewers na makikita ang agent names.
        // Restricted viewers (CPO/CMO/Sales Agent/Rep/GA) ay binlanko ang sales_agent_name
        // sa calendarData(), kaya walang saysay ang filter sa kanila (Andrew 2026-09-21).
        $canFilterAgent = $user && !($user->isCpo() || $user->isCmo() || $user->isSalesAgent()
            || $user->isSalesRepresentative() || $user->isGa());

        // Same production stage map + reverse map as the manager order list
        $prodStageMap = [
            'FOR SAMPLE'   => 'sample_approval',
            'FOR APPROVAL' => 'sample_approval',
            'FOR FORMAT'   => 'design',
            'PRINTING'     => 'design',
            'PRESSING'     => 'production',
            'CUTTING'      => 'production',
            'SEWING'       => 'production',
            'QA'           => 'quality_check',
            'HOLD'         => 'new',
            'DISPATCH'     => 'ready_for_delivery',
            'UNPAID'       => 'delivered',
            'DONE'         => 'completed',
            'SUBCON'       => 'production',
        ];
        $statusToStage = [
            'new'                => 'HOLD',
            'sample_approval'    => 'FOR SAMPLE',
            'design'             => 'FOR FORMAT',
            'production'         => 'PRESSING',
            'quality_check'      => 'QA',
            'ready_for_delivery' => 'DISPATCH',
            'delivered'          => 'UNPAID',
            'completed'          => 'DONE',
        ];

        // Optional: ?date=YYYY-MM-DD para direkta sa araw na iyon (ginagamit ng Pending Approval
        // "Silipin sa Calendar" link — Andrew 2026-09-12).
        $focusDate = trim((string) request()->get('date', ''));
        if ($focusDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $focusDate)) {
            $focusDate = '';
        }

        return view('sales.prototype.calendar', compact('departments', 'prodStageMap', 'statusToStage', 'focusDate', 'canFilterAgent'));
    }

    public function calendarData(Request $request)
    {
        $startDate = $request->start_date;
        $endDate = $request->end_date;
        $department = $request->department;

        // Class Production Manager: forced to Class department
        $user = auth()->user();
        if ($user && $user->isClassScoped()) {
            $department = 'Class';
        }

        // MEMORY FIX (2026-09-15): `prototype_sales.services` embeds the full mockup as a base64
        // data URI (up to ~4 MB per row). Loading it for every Class sale blew the 256M PHP limit
        // (calendar 500 / "failed to load calendar" for CEO, Prod Manager, COO, QA).
        // We strip the inline base64 BEFORE hydration (MySQL-side). The cover thumbnail still comes
        // from `mockup_images` (mockup_url) below, so the calendar's mockup display is unaffected.
        // NOTE: keep every other column so the formatter below keeps working.
        $servicesExpr = <<<'SQL'
REGEXP_REPLACE(services, '"mockup":\\s*"data:[^"]*"', '"mockup":""') as services
SQL;

        $query = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->select(array_diff(\Schema::getColumnListing('prototype_sales'), ['services']))
            ->addSelect(\DB::raw($servicesExpr))
            ->whereIn('status', ['pending', 'confirmed', 'in_production', 'completed'])
            // Hide archived projects (consistent with kanban — archived = filed away)
            ->whereNull('archived_at');
        
        // Non-admin users only see their own sales (admin & COO see everything — consistent with manager list & kanban)
        // CPO/CMO/Sales Agents also see everything, but agent names/mockups are hidden in the formatted response
        // Prod Manager sees ALL Class sales (no agent scoping)
        if (!$user || (!$user->isAdmin() && !$user->isCoo() && !$user->isCpo() && !$user->isCmo() && !$user->isSalesAgent() && !$user->isSalesRepresentative() && !$user->isClassScoped() && !$user->isGa())) {
            $query->where('sales_agent_id', $user ? $user->id : null);
        }
        
        // Filter by date range (use created_at, estimated_completion_date, rescheduled_date, or split range)
        $query->where(function($q) use ($startDate, $endDate) {
            $q->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
              ->orWhereBetween('estimated_completion_date', [$startDate, $endDate])
              ->orWhereBetween('rescheduled_date', [$startDate, $endDate])
              // Split sales: kasama rin kapag ang split range nila ay sumasapaw sa visible window
              ->orWhere(function($q2) use ($startDate, $endDate) {
                  $q2->whereNotNull('split_start_date')
                     ->whereNotNull('split_end_date')
                     ->whereDate('split_start_date', '<=', $endDate)
                     ->whereDate('split_end_date', '>=', $startDate);
              });
        });
        
        // Filter by department
        if ($department && $department !== 'all') {
            $query->where('department_name', $department);
        }
        
        $projects = $query->orderBy('created_at', 'desc')->get();
        
        // Also get all sales with date_needed if they have it stored differently
        // We return all data needed by the frontend
        $projectsFormatted = $projects->map(function($p) {
            $items = [];
            $raw = $p->services;
            $services = [];
            // FIX (2026-10-22, Andrew): $totalQty dati ay nasa loob ng `if ($raw)` — kapag
            // walang services (null/empty) nag-throw ng "Undefined variable $totalQty"
            // -> 500 -> "Failed to load calendar" tuwing ALL at iPrint tab.
            $totalQty = 0;
            if ($raw) {
                // Handle cases: string JSON, already decoded array, or just a string
                if (is_string($raw)) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $services = $decoded;
                    } elseif ($raw !== '[]' && $raw !== '') {
                        $services = [$raw];
                    }
                } elseif (is_array($raw)) {
                    $services = $raw;
                }
                // Parse items into structured format
                $totalQty = 0;
                foreach ($services as $s) {
                    if (is_string($s)) {
                        $items[] = ['name' => $s, 'qty' => 1];
                        $totalQty += 1;
                    } elseif (is_array($s)) {
                        $items[] = $s;
                        $totalQty += (int)($s['quantity'] ?? $s['qty'] ?? 1);
                    }
                }
            }

            // Mockup thumbnail (same logic as manager list) — main cover first
            $mockups = is_string($p->mockup_images) ? json_decode($p->mockup_images, true) : ($p->mockup_images ?? []);
            $mainMockup = null;
            foreach ($mockups as $m) {
                if (is_array($m) && !empty($m['is_main'])) { $mainMockup = $m; break; }
            }
            if (!$mainMockup && !empty($mockups)) $mainMockup = $mockups[0];
            $firstMockup = $mainMockup;
            $firstMockupUrl = is_string($firstMockup) ? $firstMockup : ($firstMockup['url'] ?? '');

            // Description summary (same as manager list)
            $descParts = [];
            foreach ($items as $it) {
                if (is_array($it) && !empty($it['name'])) {
                    $descParts[] = $it['name'];
                }
            }
            $description = $descParts ? implode(' + ', array_slice($descParts, 0, 2)) : '';

            // Product label (e.g. TSHIRT VNECK) — from first service's sublimationForm garment
            $productLabel = '';
            foreach ($services as $svc) {
                if (is_array($svc)) {
                    $sf = $svc['sublimationForm'] ?? null;
                    if (is_array($sf)) {
                        $garment = $sf['garment'] ?? null;
                        if (is_array($garment) && !empty($garment['name'])) {
                            $productLabel = trim($garment['name']);
                            break;
                        }
                        if (!empty($sf['description'])) {
                            $productLabel = trim(explode(' - ', $sf['description'])[0]);
                            break;
                        }
                    }
                }
            }
            if (!$productLabel) {
                // Prefer a short readable label extracted from the raw service name
                // e.g. "FS: MIKE/FS CC/WHITE ZIPPER/18 PCS/... - POLO ZIPPER (POLYDEX 180 GSM)" -> "POLO ZIPPER"
                $shortLabel = '';
                foreach ($services as $svc) {
                    $rawName = is_array($svc) ? ($svc['name'] ?? '') : (is_string($svc) ? $svc : '');
                    if (!$rawName) {
                        continue;
                    }
                    $clean = $rawName;
                    if (strpos($clean, ' - ') !== false) {
                        $clean = trim(substr($clean, strrpos($clean, ' - ') + 3));
                    }
                    $clean = trim(preg_replace('/\s*\([^)]*\)/', '', $clean));
                    $clean = trim(explode(' +', $clean)[0]);
                    $clean = trim($clean, " -/");
                    if ($clean !== '' && mb_strlen($clean) <= 60) {
                        $shortLabel = $clean;
                        break;
                    }
                }
                $productLabel = $shortLabel ?: ($description ? trim(explode(' + ', $description)[0]) : ($p->customer_name ?? ''));
            }

            // Photo lock (same rule as manager order list): non-admin/manager cannot move to Design+ without photos
            $dImgs = is_string($p->design_images) ? json_decode($p->design_images, true) : ($p->design_images ?? []);
            $hasFileShot = collect($dImgs)->contains('type', 'file_screenshot');
            $hasColorShot = collect($dImgs)->contains('type', 'sample_color');
            $hasPhotos = $hasFileShot && $hasColorShot;
            $user = auth()->user();
            $canOverrideStatus = $user && $user->isManager();
            $isRestrictedViewer = $user && ($user->isCpo() || $user->isCmo() || $user->isSalesAgent() || $user->isSalesRepresentative() || $user->isGa());
            // Andrew 2026-11-13: Dept managers (iPrint / Consol) are role=sales_agent pero
            // MANAGER na rin — dapat may mockup thumbnail sila (dating null dahil sa isSalesAgent()).
            $__mockupHidden = $isRestrictedViewer
                && !($user && $user->isDeptManager() && !$user->isCpo() && !$user->isCmo() && !$user->isGa());

            return [
                'id' => $p->id,
                'sales_number' => $p->sales_number,
                'customer_name' => $p->customer_name,
                'customer_phone' => $p->customer_phone,
                'department_id' => $p->department_id,
                'department_name' => $p->department_name,
                'total_amount' => $p->total_amount,
                'subtotal' => $p->subtotal,
                'deposit_paid' => $p->deposit_paid,
                'balance_due' => $p->balance_due,
                'balance_due_computed' => (float) $p->balance_due_computed,
                'kanban_status' => $p->kanban_status,
                'production_stage' => $p->production_stage,
                'priority' => $p->priority,
                'services' => $items,
                'total_qty' => $totalQty,
                'mockup_url' => $__mockupHidden ? null : $firstMockupUrl,
                'description' => $description,
                'product_label' => $productLabel,
                'sales_agent_name' => $isRestrictedViewer ? '' : ($p->sales_agent_name ? trim(explode(' ', trim($p->sales_agent_name))[0]) : ''),
                'sales_agent_id' => $isRestrictedViewer ? null : $p->sales_agent_id,
                'has_photos' => $hasPhotos,
                // Tiered photo lock (same rules as manager order list) — Andrew 2026-11-08
                'has_file_shot' => $hasFileShot,
                'has_color_shot' => $hasColorShot,
                'can_override' => $canOverrideStatus,
                'date_needed' => $p->estimated_completion_date,
                'estimated_completion_date' => $p->estimated_completion_date,
                'rescheduled_date' => $p->rescheduled_date,
                'split_start_date' => $p->split_start_date ? $p->split_start_date->format('Y-m-d') : null,
                'split_end_date' => $p->split_end_date ? $p->split_end_date->format('Y-m-d') : null,
                'split_chunks' => $p->split_start_date && $p->split_end_date ? $this->getSplitChunkMap($p) : (object) [],
                'created_at' => $p->created_at,
                'status' => $p->status,
            ];
        });
        
        return response()->json(['projects' => $projectsFormatted]);
    }

    /**
     * Archive a completed project — sets archived_at. Only completed sales can be archived.
     */
    public function archive(Request $request, $id)
    {
        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // CEO (admin) and COO only — managers hanggang DONE lang, hindi pwede mag-archive.
        // (Requested by Andrew 2026-09-01)
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only the CEO and COO can archive projects.'], 403);
        }

        if ($sale->kanban_status !== 'completed') {
            return response()->json(['success' => false, 'message' => 'Only Completed projects can be archived.'], 422);
        }

        if ($sale->archived_at) {
            return response()->json(['success' => false, 'message' => 'Project is already archived.'], 422);
        }

        // ARCHIVE LOCK (payment review): hindi pa ma-archive habang may ACCEPTED
        // payment review request na pending pa ang CEO/COO review (Andrew 2026-09-09).
        // Status 'accepted' = na-verify na ng Accountant (balance = 0, DONE unlocked)
        // pero hindi pa na-ma-mark na 'reviewed' ng CEO/COO.
        $pendingExecReview = \DB::table('payment_review_requests')
            ->where('prototype_sale_id', $id)
            ->where('status', 'accepted')
            ->exists();
        if ($pendingExecReview) {
            return response()->json([
                'success' => false,
                'message' => 'Hindi pa ma-archive: may payment review na in-accept ng Accountant pero pending pa ang close-out review (final sign-off). I-mark muna itong reviewed sa close-out review list.',
            ], 422);
        }

        $sale->archived_at = now();
        $sale->save();

        return response()->json([
            'success' => true,
            'message' => '📦 Project ' . ($sale->sales_number ?: '#' . $sale->id) . ' archived.',
        ]);
    }

    /**
     * BULK ARCHIVE — archive-eligible check + execute (Andrew 2026-11-19).
     *
     * Two actions on the same route:
     *   GET  ?preview=1  -> returns the count/list of eligible + skipped (no writes)
     *   POST             -> archives the eligible ones
     *
     * ARCHIVE CRITERIA (same rules as the single-sale archive() above, sinuri isa-isa):
     *   1. CEO (admin) or COO only — managers cannot archive at all.
     *   2. kanban_status === 'completed' AND production_stage === 'DONE'.
     *   3. Not already archived, not deleted.
     *   4. WALANG pending close-out review na 'accepted' pa lang — kailangang
     *      na-mark nang REVIEWED (final sign-off) bago ma-archive.
     *   5. WALANG payment na 'edit_pending' — hard block, kahit closed out na ang review.
     *      (Andrew 2026-11-19: "hindi dapat ma-tag yun kasi edit pending pa")
     *   6. Settled na ang bayad — may close-out (review_settled_amount > 0 o
     *      balance_due <= 0), O sapat ang verified payments sa total_amount.
     *
     * Anything that fails a criterion is skipped and reported back with the reason,
     * never silently archived.
     */
    public function archiveCompleted(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isCoo())) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Only the CEO and COO can archive projects.'], 403);
            }
            abort(403, 'Only the CEO and COO can archive projects.');
        }

        $VERIFIED = ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'];

        // Candidate set: DONE + completed, active, not archived.
        $candidates = \App\Models\PrototypeSale::with('payments')
            ->where('kanban_status', 'completed')
            ->where('production_stage', 'DONE')
            ->whereNull('archived_at')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        // Pending exec sign-off: ang `accepted` pa lang ay HINDI pa closed out —
        // kailangan pang i-mark na `reviewed` ng CEO/COO bago ma-archive.
        // (Andrew 2026-11-19: basta closed out review na, pwede nang i-archive.)
        $pendingReviewIds = collect();
        if ($candidates->isNotEmpty() && \Schema::hasTable('payment_review_requests')) {
            $pendingReviewIds = \DB::table('payment_review_requests')
                ->whereIn('prototype_sale_id', $candidates->pluck('id')->all())
                ->where('status', 'accepted')   // accepted = verified ng accountant, wala pang sign-off
                ->pluck('prototype_sale_id')
                ->map(fn ($v) => (int) $v)
                ->flip();
        }

        $eligible = [];
        $skipped  = [];

        // Status ng bawat payment para sa edit_pending check (isang query).
        $salePaymentStatuses = [];
        if ($candidates->isNotEmpty()) {
            foreach (\DB::table('prototype_payments')
                ->whereIn('prototype_sale_id', $candidates->pluck('id')->all())
                ->get(['prototype_sale_id', 'payment_status']) as $row) {
                $salePaymentStatuses[(int) $row->prototype_sale_id][$row->payment_status] = true;
            }
        }

        foreach ($candidates as $sale) {
            // CLOSE-OUT MODEL (Andrew 2026-11-19):
            // Kung may ACCEPTED/REVIEWED na close-out review, settled na ang balance
            // kahit kulang ang raw payment sum — hindi na kailangang mag-compare ng
            // payments vs total. Ang tanging hadlang ay ang edit_pending.
            $paid = (float) $sale->payments
                ->filter(fn ($p) => in_array($p->payment_status, $VERIFIED, true))
                ->sum('amount');
            $total = (float) $sale->total_amount;
            $balanceDue = (float) ($sale->balance_due_computed ?? 0);
            $settled = (float) ($sale->review_settled_amount ?? 0);
            $hasCloseOut = $settled > 0 || $balanceDue <= 0;

            $statuses = $salePaymentStatuses[(int) $sale->id] ?? [];
            $hasEditPending = isset($statuses['edit_pending']);

            $reason = null;
            if ($pendingReviewIds->has((int) $sale->id)) {
                $reason = 'Pending close-out review (CEO/COO sign-off). I-mark muna na REVIEWED sa close-out review list.';
            } elseif ($hasEditPending) {
                // HARD BLOCK (Andrew 2026-11-19): may payment na hinihingi ang edit.
                // Hinding-hindi ma-archive kahit closed out pa ang review.
                $reason = 'May payment na EDIT PENDING — kailangang maayos muna bago i-archive.';
            } elseif (!$hasCloseOut && $total > 0 && $paid + 0.005 < $total) {
                $reason = 'Kulang ang bayad: ₱' . number_format($paid, 2) . ' ng ₱' . number_format($total, 2)
                    . ' (status: ' . ($sale->payment_status ?: '—') . ').';
            } elseif ($total <= 0 && !$hasCloseOut) {
                $reason = 'Walang halaga (₱0.00) — titingnan muna bago i-archive.';
            }

            if ($reason) {
                $skipped[] = [
                    'id' => (int) $sale->id,
                    'sales_number' => $sale->sales_number,
                    'customer' => $sale->customer_name,
                    'reason' => $reason,
                ];
                continue;
            }

            $eligible[] = $sale;
        }

        $summary = [
            'eligible_count' => count($eligible),
            'eligible_amount' => array_sum(array_map(fn ($s) => (float) $s->total_amount, $eligible)),
            'skipped_count' => count($skipped),
            'skipped' => $skipped,
            'candidates' => count($candidates),
        ];

        // PREVIEW — walang writes.
        if ($request->isMethod('GET') || $request->boolean('preview')) {
            $summary['success'] = true;
            $summary['preview'] = true;
            $summary['eligible'] = array_map(fn ($s) => [
                'id' => (int) $s->id,
                'sales_number' => $s->sales_number,
                'customer' => $s->customer_name,
                'total' => (float) $s->total_amount,
            ], $eligible);
            return response()->json($summary);
        }

        // EXECUTE — isa-isang isulat, may transaction at final re-check.
        \DB::beginTransaction();
        try {
            $archivedIds = [];
            foreach ($eligible as $sale) {
                $fresh = \App\Models\PrototypeSale::whereNull('archived_at')->whereNull('deleted_at')
                    ->where('kanban_status', 'completed')->where('production_stage', 'DONE')
                    ->find($sale->id);
                if (!$fresh) {
                    continue;
                }
                $fresh->archived_at = now();
                $fresh->save();
                $archivedIds[] = (int) $fresh->id;
            }
            \DB::commit();
        } catch (\Throwable $e) {
            \DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Hindi natuloy ang archive: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'archived_count' => count($archivedIds),
            'archived_amount' => array_sum(array_map(fn ($s) => (float) $s->total_amount, $eligible)),
            'archived_ids' => $archivedIds,
            'skipped_count' => count($skipped),
            'skipped' => $skipped,
            'message' => '📦 ' . count($archivedIds) . ' completed order(s) archived'
                . (count($skipped) ? ', ' . count($skipped) . ' nilaktawan (hindi pa qualified).' : '.'),
        ]);
    }

    /**
     * Archive page — list of archived projects.
     */
    public function archived(Request $request)
    {
        // CEO (admin) and COO only — managers hanggang DONE lang, hindi pwede sa Archive page.
        // (Requested by Andrew 2026-09-01)
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isCoo())) {
            abort(403, 'Only the CEO and COO can view archived projects.');
        }

        $query = \App\Models\PrototypeSale::with(['payments', 'refunds', 'salesAgent'])
            ->whereNotNull('archived_at')
            ->orderByDesc('archived_at');

        // Department filter
        if ($request->filled('department') && $request->department !== 'all') {
            $query->where('department_id', $request->department);
        }

        // (2026-12-14, Andrew) Filter ng agent sa Archive page. Read-only: pumipili
        // lang ng sales_agent_id, walang binabago. Gumagamit ng pangalan ng agent
        // mula sa sales_agent_name (fallback sa users) para kahit inactive/naalis
        // na ang account, lumalabas pa rin ang pangalan.
        $agentFilter = trim((string) $request->input('agent', ''));
        if ($agentFilter !== '' && $agentFilter !== 'all') {
            $query->where('sales_agent_id', (int) $agentFilter);
        }

        $sales = $query->paginate(25)->withQueryString();

        // Reuse the list view data helpers where possible
        $departments = \DB::table('sales_departments')->where('is_active', true)->get();

        // Dropdown ng agent: sa mga archived sale lang, para hindi mahaba ang listahan.
        $agentOptions = \DB::table('prototype_sales')
            ->whereNotNull('archived_at')
            ->selectRaw("sales_agent_id AS id, COALESCE(NULLIF(MAX(sales_agent_name), ''), 'Agent #' || sales_agent_id) AS name")
            ->whereNotNull('sales_agent_id')
            ->groupBy('sales_agent_id')
            ->orderBy('name')
            ->get();

        return view('sales.prototype.archived', compact('sales', 'departments', 'agentOptions'));
    }

    /**
     * Restore an archived project back to the kanban board (Completed column).
     */
    public function restore(Request $request, $id)
    {
        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // CEO (admin) and COO only — same rule as archive.
        // (Requested by Andrew 2026-09-01)
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only the CEO and COO can restore projects.'], 403);
        }

        if (!$sale->archived_at) {
            return response()->json(['success' => false, 'message' => 'Project is not archived.'], 422);
        }

        $sale->archived_at = null;
        $sale->save();

        return response()->json([
            'success' => true,
            'message' => '↩ Project restored to the kanban board.',
        ]);
    }

    /**
     * Reschedule a project on the calendar — stores the new date in
     * rescheduled_date WITHOUT touching the original estimated_completion_date.
     */
    public function reschedule(Request $request, $id)
    {
        $request->validate([
            'date' => 'required|date',
        ]);

        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // Split guard: naka-split ang project → bawal i-drag/reschedule; alisin muna ang split
        if ($sale->split_start_date && $sale->split_end_date) {
            return response()->json([
                'success' => false,
                'message' => 'Naka-split ang project na ito — hindi pwedeng i-drag/i-reschedule. Buksan ang project at i-remove muna ang split (✂ Split) bago ilipat.',
            ], 422);
        }

        // Only managers/admins/staff/prod_manager/COO can reschedule
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->role === 'staff' || $user->isCoo())) {
            return response()->json([
                'success' => false,
                'message' => 'Only managers can reschedule projects.',
            ], 403);
        }

        $newDate = \Carbon\Carbon::parse($request->date)->format('Y-m-d');
        $originalDate = $sale->estimated_completion_date ? \Carbon\Carbon::parse($sale->estimated_completion_date)->format('Y-m-d') : null;

        // NO-PAST RULE (server-side): the project can only be moved to TODAY (Manila) or a future
        // date. Pwede pa bumalik basta hindi pa tapos ang araw sa PH (e.g. Sept 1 pa ngayon → pwede
        // i-usog sa Sept 1). Once the day has passed (Sept 2 na), bawal na bumalik sa Sept 1.
        // (mirrors the frontend drag-drop check in calendar.blade.php)
        $todayManila = \Carbon\Carbon::now('Asia/Manila')->format('Y-m-d');
        if ($newDate < $todayManila) {
            return response()->json([
                'success' => false,
                'message' => 'Hindi pwedeng i-usog paurong sa nakaraang araw. Pwede lang sa ' . \Carbon\Carbon::parse($todayManila)->format('M d, Y') . ' (ngayon, PH) o mas future date.',
            ], 422);
        }

        $sale->rescheduled_date = $newDate;
        $sale->save();

        // Audit trail
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'action' => 'rescheduled',
            'description' => 'Project rescheduled from ' . ($originalDate ? \Carbon\Carbon::parse($originalDate)->format('M d, Y') : 'none') . ' to ' . \Carbon\Carbon::parse($newDate)->format('M d, Y') . ' on the calendar (original date kept).',
            'details' => json_encode([
                'from_date' => $originalDate,
                'to_date' => $newDate,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Project moved to ' . \Carbon\Carbon::parse($newDate)->format('M d, Y') . '. Original date (' . ($originalDate ? \Carbon\Carbon::parse($originalDate)->format('M d, Y') : 'none') . ') is kept.',
            'rescheduled_date' => $newDate,
            'original_date' => $originalDate,
        ]);
    }

    /**
     * Split a big Class project across multiple calendar dates (e.g. 300 pcs →
     * 100/100/100 over 3 dates). Only stores split_start_date/split_end_date on
     * the sale — original estimated_completion_date / rescheduled_date stay
     * untouched (sales page + kanban unaffected). All day-load math reads the
     * split range via getSplitChunkMap().
     */
    public function splitSale(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only the CEO, COO and Class Production Manager can split projects.'], 403);
        }

        $request->validate([
            'split_start_date' => 'required|date',
            'split_end_date' => 'required|date',
        ]);

        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Project not found.'], 404);
        }

        // Class scope only — consistent with the Class calendar (capacity 180/day)
        if ($sale->department_name !== 'Class') {
            return response()->json(['success' => false, 'message' => 'Pwede lang i-split ang mga Class department projects.'], 422);
        }

        $startRaw = date('Y-m-d', strtotime($request->split_start_date));
        $endRaw = date('Y-m-d', strtotime($request->split_end_date));
        $start = \Carbon\Carbon::parse($startRaw);
        $end = \Carbon\Carbon::parse($endRaw);

        if ($end->lt($start)) {
            return response()->json(['success' => false, 'message' => 'Ang end date ay hindi pwedeng mauna sa start date.'], 422);
        }

        // NO-PAST RULE (server-side): bawal bumalik sa nakaraang araw (same as drag/reschedule)
        $todayManila = \Carbon\Carbon::now('Asia/Manila')->format('Y-m-d');
        if ($startRaw < $todayManila) {
            return response()->json([
                'success' => false,
                'message' => 'Hindi pwedeng pumili ng nakaraang araw. Pwede lang sa ' . \Carbon\Carbon::parse($todayManila)->format('M d, Y') . ' (ngayon, PH) o mas future date.',
            ], 422);
        }

        // Safety cap: max 45 calendar days per split (sapat na para sa malalaking volume)
        $numDays = (int) $start->diffInDays($end) + 1;
        if ($numDays > 45) {
            return response()->json(['success' => false, 'message' => 'Masyadong mahaba ang split range (max 45 araw). Pumili ng mas maikli o hatiin sa dalawang split.'], 422);
        }
        if ($numDays < 2) {
            return response()->json(['success' => false, 'message' => 'Pumili ng hindi bababa sa 2 araw para magkaroon ng split.'], 422);
        }

        // Validate: hindi dapat lumampas sa 180 effective pcs/day ang bawat araw ng split
        // (sinasama ang ibang sales sa araw na yun, minus ang kontribusyon ng sale na ito kung nandoon)
        $probe = clone $sale;
        $probe->split_start_date = $startRaw;
        $probe->split_end_date = $endRaw;
        $map = $this->getSplitChunkMap($probe);
        foreach ($map as $date => $chunk) {
            if ($chunk['eff'] > 180) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hindi pa rin kasya sa isang araw: ' . \Carbon\Carbon::parse($date)->format('M d, Y') . ' ay magiging ' . $chunk['eff'] . ' effective pcs (>180). Pumili ng mas maraming araw o mas maliit na volume kada araw.',
                ], 422);
            }
            // Day load sa araw na yun (kasama na ang sale na ito kung naka-eksena siya dito ngayon)
            $dayLoad = $this->getClassDayLoad($date);
            // Alisin ang kasalukuyang kontribusyon ng sale na ito sa araw na yun para walang double-count
            $currentContribution = 0;
            $saleEffDate = null;
            if ($sale->rescheduled_date) $saleEffDate = $sale->rescheduled_date->format('Y-m-d');
            elseif ($sale->estimated_completion_date) $saleEffDate = $sale->estimated_completion_date->format('Y-m-d');
            else $saleEffDate = $sale->created_at ? date('Y-m-d', strtotime($sale->created_at)) : null;
            if ($sale->split_start_date && $sale->split_end_date) {
                $currentContribution = $this->getSplitDayEffectivePcs($sale, $date);
            } elseif ($saleEffDate === $date) {
                $currentContribution = $this->computeEffectivePcsFromItems($sale->services ?? []);
            }
            $existingOther = max($dayLoad - $currentContribution, 0);
            $totalAfter = $existingOther + $chunk['eff'];
            if ($totalAfter > 180) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lalampas sa 180 effective pcs/day ang ' . \Carbon\Carbon::parse($date)->format('M d, Y') . ' (' . $totalAfter . '). Pumili ng ibang dates o dagdagan ang bilang ng araw.',
                ], 422);
            }
        }

        $sale->split_start_date = $startRaw;
        $sale->split_end_date = $endRaw;
        $sale->save();

        // Audit trail
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'action' => 'split',
            'description' => 'Project split across ' . $numDays . ' dates (' . \Carbon\Carbon::parse($startRaw)->format('M d, Y') . ' — ' . \Carbon\Carbon::parse($endRaw)->format('M d, Y') . '). Original date kept.',
            'details' => json_encode([
                'split_start_date' => $startRaw,
                'split_end_date' => $endRaw,
                'num_days' => $numDays,
                'chunks' => $map,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Project na-split sa ' . $numDays . ' dates (' . \Carbon\Carbon::parse($startRaw)->format('M d, Y') . ' — ' . \Carbon\Carbon::parse($endRaw)->format('M d, Y') . '). Ipakikita na ito sa bawat araw ng range.',
            'split_start_date' => $startRaw,
            'split_end_date' => $endRaw,
        ]);
    }

    /**
     * Remove the split → balik sa original date placement (display-only revert).
     */
    public function removeSplit(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only the CEO, COO and Class Production Manager can modify splits.'], 403);
        }

        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Project not found.'], 404);
        }
        if (!$sale->split_start_date && !$sale->split_end_date) {
            return response()->json(['success' => false, 'message' => 'Ang project na ito ay wala pang split.'], 422);
        }

        $prevStart = $sale->split_start_date ? $sale->split_start_date->format('Y-m-d') : null;
        $prevEnd = $sale->split_end_date ? $sale->split_end_date->format('Y-m-d') : null;
        $sale->split_start_date = null;
        $sale->split_end_date = null;
        $sale->save();

        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'action' => 'split_removed',
            'description' => 'Split removed — project back to its original date placement.',
            'details' => json_encode([
                'removed_start' => $prevStart,
                'removed_end' => $prevEnd,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Split inalis — balik na ang project sa original date placement nito.',
        ]);
    }


    /**
     * Recompute sale-level deposit_paid/balance_due/overpayment from VERIFIED payments only.
     * Called after payment status changes (reject/cancel/edit) so the stored overpayment
     * never shows a refund offer for money that isn't confirmed yet.
     */
    protected function recalcSalePaymentTotals(int $saleId): void
    {
        $sale = \DB::table('prototype_sales')->find($saleId);
        if (!$sale) {
            return;
        }
        $totalVerified = \App\Models\PrototypePayment::where('prototype_sale_id', $saleId)
            ->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])
            ->sum('amount');
        $totalRefunded = \App\Models\PrototypeRefund::where('prototype_sale_id', $saleId)
            ->where('refund_status', 'completed')
            ->sum('refund_amount');
        $netPaid = max($totalVerified - $totalRefunded, 0);
        $newBalanceDue = max((float) $sale->total_amount - $netPaid, 0);
        $newOverpayment = $netPaid > (float) $sale->total_amount ? ($netPaid - (float) $sale->total_amount) : 0;
        \DB::table('prototype_sales')->where('id', $saleId)->update([
            'deposit_paid' => $totalVerified,
            'balance_due' => $newBalanceDue,
            'overpayment' => $newOverpayment,
            'updated_at' => now(),
        ]);
    }

    /**
     * I-sync ang SALE-level reject state mula sa payment rows. (Andrew 2026-11-22)
     *
     * BUG NA INayos: kapag payment-level ang ni-reject (additional payment, atbp.),
     * ang `prototype_payments.payment_status` ay nagiging `reject_pending` / `rejected`,
     * pero ang `prototype_sales.payment_status` ay NAIWAN sa `reject_pending` at
     * `reject_requested_by` = NULL. Resulta: orphan na card sa verification page na
     * "Requested by Unknown" at hindi ma-confirm ninuman.
     *
     * Rules:
     *  - May `reject_pending` pa ring payment  -> sale = reject_pending, requester = pinakauna
     *  - Wala nang reject_pending, at may rejected -> sale = rejected (kung walang verified)
     *  - Kung may verified payments pa -> huwag galawin ang sale status (may totoong bayad)
     */
    protected function syncSaleRejectStatus(int $saleId): void
    {
        try {
            $sale = \DB::table('prototype_sales')->find($saleId);
            if (!$sale) return;
            // Sale-level reject_pending lang ang i-sync; ibang status ay hindi natin ginalaw.
            if ($sale->payment_status !== 'reject_pending') return;

            $pays = \DB::table('prototype_payments')
                ->where('prototype_sale_id', $saleId)
                ->get(['id', 'payment_status', 'reject_requested_by', 'reject_requested_at']);

            $pending = $pays->where('payment_status', 'reject_pending');
            $verifiedStates = ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'];
            $verified = $pays->whereIn('payment_status', $verifiedStates);
            $rejected = $pays->where('payment_status', 'rejected');

            if ($pending->count() > 0) {
                // May pending pa — ibigay sa sale ang requester ng pinakauna (para
                // magkaroon ng "Requested by" at may pwedeng mag-confirm).
                $first = $pending->sortBy('reject_requested_at')->first();
                if (empty($sale->reject_requested_by) && !empty($first->reject_requested_by)) {
                    \DB::table('prototype_sales')->where('id', $saleId)->update([
                        'reject_requested_by' => $first->reject_requested_by,
                        'reject_requested_at' => $first->reject_requested_at,
                        'updated_at' => now(),
                    ]);
                }
                return;
            }

            // Wala nang pending. Kung may verified payments pa, huwag galawin
            // (may totoong bayad — baka ibang payment ang na-reject lang).
            if ($verified->count() > 0) return;

            // Lahat ng payments ay rejected — i-sync ang sale.
            if ($rejected->count() > 0) {
                \DB::table('prototype_sales')->where('id', $saleId)->update([
                    'payment_status' => 'rejected',
                    'reject_requested_by' => null,
                    'reject_requested_at' => null,
                    'updated_at' => now(),
                ]);
                \App\Models\PaymentAuditLog::create([
                    'prototype_sale_id' => $saleId,
                    'payment_account_id' => $sale->payment_account_id,
                    'user_id' => auth()->id(),
                    'action' => 'status_synced',
                    'remarks' => 'Sale status auto-synced to rejected (payment-level reject)',
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('syncSaleRejectStatus failed for sale ' . $saleId . ': ' . $e->getMessage());
        }
    }

    public function verifyPayment(Request $request, $id)
    {
        // If a payment_id is specified, verify that specific payment
        $paymentId = $request->payment_id;

        if ($paymentId) {
            return $this->verifyIndividualPayment($request, $id, $paymentId);
        }

        // No payment_id = verify/reject the initial deposit on prototype_sales directly
        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

        $action = $request->action;
        $remark = $request->remark;

        // Two-verifier approval: confirm/cancel actions (confirm_reject, cancel_reject,
        // confirm_edit, cancel_edit) are done by a DIFFERENT verifier than the requester —
        // kaya ang account-ownership restriction sa ibaba ay HINDI dapat mag-apply sa kanila.
        $secondVerifierActions = ['confirm_reject', 'cancel_reject', 'confirm_edit', 'cancel_edit'];

        // Non-admin verifiers can only verify payments tagged to their own accounts
        if (!in_array($action, $secondVerifierActions, true)
            && !auth()->user()->isAdmin()
            && $sale->payment_account_id) {
            $accountOwner = \DB::table('payment_accounts')->where('id', $sale->payment_account_id)->value('user_id');
            if (!(int) $accountOwner || (int) $accountOwner !== (int) auth()->id()) {
                return response()->json(['error' => 'You can only verify payments for your own accounts.'], 403);
            }
        }

        if ($action === 'verify') {
            // Require a tagged account and positive deposit before verifying
            if (!$sale->payment_account_id) {
                return response()->json(['error' => 'Cannot verify — no payment account assigned. Please re-tag an account first.'], 400);
            }
            if ((float) $sale->deposit_paid <= 0) {
                return response()->json(['error' => 'Cannot verify — no deposit amount recorded.'], 400);
            }

            // Determine if deposit equals full amount
            $newStatus = ($sale->deposit_paid >= $sale->total_amount) ? 'full_payment_verified' : 'down_payment_verified';

            \DB::table('prototype_sales')->where('id', $id)->update([
                'payment_status' => $newStatus,
                'verified_by' => auth()->id(),
                'verified_at' => now(),
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $sale->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'verified',
                'remarks' => $remark,
            ]);

            $msg = 'Payment verified!';
        } elseif ($action === 'reject') {
            if (!$remark || !trim($remark)) {
                return response()->json(['error' => 'Rejection reason is required.'], 400);
            }
            // Two-verifier approval: first verifier only requests rejection
            \DB::table('prototype_sales')->where('id', $id)->update([
                'payment_status' => 'reject_pending',
                'reject_requested_by' => auth()->id(),
                'reject_requested_at' => now(),
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $sale->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'reject_requested',
                'remarks' => $remark,
            ]);

            $this->recalcSalePaymentTotals((int) $id);

            $msg = 'Rejection requested — waiting for a second verifier to confirm.';
        } elseif ($action === 'confirm_reject') {
            if (!$remark || !trim($remark)) {
                return response()->json(['error' => 'Confirmation reason is required.'], 400);
            }
            if ($sale->payment_status !== 'reject_pending') {
                return response()->json(['error' => 'This rejection is not pending approval.'], 400);
            }
            if ($sale->reject_requested_by == auth()->id()) {
                return response()->json(['error' => 'You cannot confirm your own rejection request — another verifier is required.'], 400);
            }

            \DB::table('prototype_sales')->where('id', $id)->update([
                'payment_status' => 'rejected',
                'verified_by' => auth()->id(),
                'verified_at' => now(),
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $sale->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'rejected',
                'remarks' => $remark,
            ]);

            $this->recalcSalePaymentTotals((int) $id);

            $msg = 'Rejection confirmed — payment is now rejected.';
        } elseif ($action === 'cancel_reject') {
            if ($sale->payment_status !== 'reject_pending') {
                return response()->json(['error' => 'This rejection is not pending approval.'], 400);
            }
            if ($sale->reject_requested_by != auth()->id()) {
                return response()->json(['error' => 'Only the verifier who requested the rejection can cancel it.'], 400);
            }

            \DB::table('prototype_sales')->where('id', $id)->update([
                'payment_status' => 'pending',
                'reject_requested_by' => null,
                'reject_requested_at' => null,
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $sale->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'reject_cancelled',
                'remarks' => $remark,
            ]);

            $this->recalcSalePaymentTotals((int) $id);

            $msg = 'Rejection request cancelled — back to pending.';
        } elseif ($action === 'request_verify') {
            \DB::table('prototype_sales')->where('id', $id)->update([
                'verify_requested_at' => now(),
                'verify_requested_by' => auth()->id(),
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $sale->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'requested_verify',
                'remarks' => $remark ?: 'Manager requested verification',
            ]);

            $msg = 'Verification request sent!';
        } elseif ($action === 're_tag') {
            $newAccountId = $request->new_account_id;
            if (!$newAccountId) {
                return response()->json(['error' => 'Please select a new account'], 400);
            }

            $oldAccount = \App\Models\PaymentAccount::find($sale->payment_account_id);
            $newAccount = \App\Models\PaymentAccount::find($newAccountId);

            \DB::table('prototype_sales')->where('id', $id)->update([
                'payment_account_id' => $newAccountId,
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $newAccountId,
                'user_id' => auth()->id(),
                'action' => 're_tagged',
                'old_value' => $oldAccount?->name,
                'new_value' => $newAccount?->name,
                'remarks' => $remark,
            ]);

            $msg = 'Payment re-tagged from ' . ($oldAccount?->name ?? 'Unknown') . ' to ' . ($newAccount?->name ?? 'Unknown') . '.';
        } elseif ($action === 'edit_ref') {
            $newRef = $request->new_reference_number;
            $newDate = $request->new_payment_date;
            $newAmount = $request->new_amount;

            $changes = [];
            $oldParts = [];
            $newParts = [];

            if ($newRef && $newRef !== $sale->reference_number) {
                $changes['reference_number'] = $newRef;
                $oldParts[] = 'Ref: ' . ($sale->reference_number ?: '—');
                $newParts[] = 'Ref: ' . $newRef;
            }
            if ($newDate && $newDate !== optional($sale->payment_date)->format('Y-m-d')) {
                $changes['payment_date'] = $newDate;
                $oldParts[] = 'Date: ' . (optional($sale->payment_date)->format('Y-m-d') ?: '—');
                $newParts[] = 'Date: ' . $newDate;
            }
            if ($newAmount !== null && $newAmount !== '' && (float) $newAmount != (float) $sale->deposit_paid) {
                $changes['deposit_paid'] = $newAmount;
                $changes['balance_due'] = max($sale->total_amount - (float) $newAmount, 0);
                $oldParts[] = 'Amount: ₱' . number_format((float) $sale->deposit_paid, 2);
                $newParts[] = 'Amount: ₱' . number_format((float) $newAmount, 2);
            }

            if (empty($changes)) {
                return response()->json(['error' => 'No changes to save — please fill in Reference #, Payment Date, or Amount.'], 400);
            }

            // Two-verifier approval: store as pending edit, apply after a second verifier confirms
            \DB::table('prototype_sales')->where('id', $id)->update([
                'payment_status' => 'edit_pending',
                'edit_requested_by' => auth()->id(),
                'edit_requested_at' => now(),
                'edit_original_status' => $sale->payment_status,
                'pending_reference_number' => $changes['reference_number'] ?? null,
                'pending_payment_date' => $changes['payment_date'] ?? null,
                'pending_amount' => $changes['deposit_paid'] ?? null,
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $sale->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'edit_requested',
                'old_value' => implode(', ', $oldParts),
                'new_value' => implode(', ', $newParts),
                'remarks' => $remark,
            ]);

            $msg = 'Edit requested — awaiting a second verifier to confirm.';
        } elseif ($action === 'confirm_edit') {
            if ($sale->payment_status !== 'edit_pending') {
                return response()->json(['error' => 'This sale has no pending edit request.'], 400);
            }
            if (!$remark || !trim($remark)) {
                return response()->json(['error' => 'Confirmation reason is required.'], 400);
            }
            if ($sale->edit_requested_by == auth()->id()) {
                return response()->json(['error' => 'You cannot confirm your own edit request — another verifier is required.'], 400);
            }

            $changes = [];
            $oldParts = [];
            $newParts = [];

            if ($sale->pending_reference_number) {
                $changes['reference_number'] = $sale->pending_reference_number;
                $oldParts[] = 'Ref: ' . ($sale->reference_number ?: '—');
                $newParts[] = 'Ref: ' . $sale->pending_reference_number;
            }
            if ($sale->pending_payment_date) {
                $changes['payment_date'] = $sale->pending_payment_date;
                $oldParts[] = 'Date: ' . (optional($sale->payment_date)->format('Y-m-d') ?: '—');
                $newParts[] = 'Date: ' . $sale->pending_payment_date;
            }
            if ($sale->pending_amount !== null) {
                $changes['deposit_paid'] = $sale->pending_amount;
                $changes['balance_due'] = max($sale->total_amount - (float) $sale->pending_amount, 0);
                $oldParts[] = 'Amount: ₱' . number_format((float) $sale->deposit_paid, 2);
                $newParts[] = 'Amount: ₱' . number_format((float) $sale->pending_amount, 2);
            }

            $changes['payment_status'] = $sale->edit_original_status ?: 'pending';
            $changes['edit_requested_by'] = null;
            $changes['edit_requested_at'] = null;
            $changes['edit_original_status'] = null;
            $changes['pending_reference_number'] = null;
            $changes['pending_payment_date'] = null;
            $changes['pending_amount'] = null;
            $changes['updated_at'] = now();

            \DB::table('prototype_sales')->where('id', $id)->update($changes);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $sale->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'edited_ref',
                'old_value' => implode(', ', $oldParts),
                'new_value' => implode(', ', $newParts),
                'remarks' => $remark,
            ]);

            $msg = 'Edit confirmed and applied.';
        } elseif ($action === 'cancel_edit') {
            if ($sale->payment_status !== 'edit_pending') {
                return response()->json(['error' => 'This sale has no pending edit request.'], 400);
            }

            \DB::table('prototype_sales')->where('id', $id)->update([
                'payment_status' => $sale->edit_original_status ?: 'pending',
                'edit_requested_by' => null,
                'edit_requested_at' => null,
                'edit_original_status' => null,
                'pending_reference_number' => null,
                'pending_payment_date' => null,
                'pending_amount' => null,
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_account_id' => $sale->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'edit_cancelled',
                'old_value' => 'Pending edit',
                'new_value' => 'Cancelled',
                'remarks' => $remark,
            ]);

            $msg = 'Edit request cancelled.';
        } else {
            return response()->json(['error' => 'Invalid action'], 400);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'sale_id' => $id,
                'payment_status' => \DB::table('prototype_sales')->where('id', $id)->value('payment_status'),
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Verify/reject an individual payment record.
     */
    protected function verifyIndividualPayment(Request $request, $saleId, $paymentId)
    {
        $payment = \App\Models\PrototypePayment::findOrFail($paymentId);
        $sale = \DB::table('prototype_sales')->find($saleId);
        if (!$sale) {
            return response()->json(['error' => 'Sale not found'], 404);
        }

        $action = $request->action;
        $remark = $request->remark;

        // Two-verifier approval: confirm/cancel actions (confirm_reject, cancel_reject,
        // confirm_edit, cancel_edit) are done by a DIFFERENT verifier than the requester —
        // kaya ang account-ownership restriction sa ibaba ay HINDI dapat mag-apply sa kanila.
        $secondVerifierActions = ['confirm_reject', 'cancel_reject', 'confirm_edit', 'cancel_edit'];

        // Non-admin verifiers can only verify payments tagged to their own accounts
        if (!in_array($action, $secondVerifierActions, true)
            && !auth()->user()->isAdmin()
            && $payment->payment_account_id) {
            $accountOwner = \DB::table('payment_accounts')->where('id', $payment->payment_account_id)->value('user_id');
            if (!(int) $accountOwner || (int) $accountOwner !== (int) auth()->id()) {
                return response()->json(['error' => 'You can only verify payments for your own accounts.'], 403);
            }
        }

        if ($action === 'verify') {
            // Require account and amount before verifying
            if (!$payment->payment_account_id) {
                return response()->json(['error' => 'Cannot verify — no payment account assigned. Please re-tag an account first.'], 400);
            }
            if ((float) $payment->amount <= 0) {
                return response()->json(['error' => 'Cannot verify — payment amount must be greater than 0.'], 400);
            }

            // Determine payment status based on the payment's own type
            if ($payment->payment_type === 'down_payment') {
                $newStatus = 'down_payment_verified';
            } elseif (in_array($payment->payment_type, ['fullpayment', 'full_payment'])) {
                $newStatus = 'full_payment_verified';
            } else {
                $newStatus = 'additional_payment_verified';
            }

            $payment->update([
                'payment_status' => $newStatus,
                'verified_by' => auth()->id(),
                'verified_at' => now(),
            ]);

            // Recompute sale-level deposit_paid from all verified payments
            $totalVerified = \App\Models\PrototypePayment::where('prototype_sale_id', $saleId)
                ->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])
                ->sum('amount');
            // Net paid = verified payments minus completed refunds (refunds must reduce what's owed/overpaid)
            $totalRefunded = \App\Models\PrototypeRefund::where('prototype_sale_id', $saleId)
                ->where('refund_status', 'completed')
                ->sum('refund_amount');
            $netPaid = max($totalVerified - $totalRefunded, 0);
            $newBalanceDue = max($sale->total_amount - $netPaid, 0);
            $newOverpayment = $netPaid > $sale->total_amount ? ($netPaid - $sale->total_amount) : 0;
            \DB::table('prototype_sales')->where('id', $saleId)->update([
                'deposit_paid' => $totalVerified,
                'balance_due' => $newBalanceDue,
                'overpayment' => $newOverpayment,
                'updated_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $saleId,
                'payment_id' => $payment->id,
                'payment_account_id' => $payment->payment_account_id,
                'user_id' => auth()->id(),
                'action' => $newStatus,
                'remarks' => $remark,
            ]);

            $msg = 'Payment verified — ' . str_replace('_', ' ', $newStatus) . '!';

        } elseif ($action === 'reject') {
            if (!$remark || !trim($remark)) {
                return response()->json(['error' => 'Rejection reason is required.'], 400);
            }
            // Two-verifier approval: first verifier only requests rejection
            $payment->update([
                'payment_status' => 'reject_pending',
                'reject_requested_by' => auth()->id(),
                'reject_requested_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $saleId,
                'payment_id' => $payment->id,
                'payment_account_id' => $payment->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'reject_requested',
                'remarks' => $remark,
            ]);

            $this->recalcSalePaymentTotals((int) $saleId);
            $this->syncSaleRejectStatus((int) $saleId);

            $msg = 'Rejection requested — waiting for a second verifier to confirm.';

        } elseif ($action === 'confirm_reject') {
            if (!$remark || !trim($remark)) {
                return response()->json(['error' => 'Confirmation reason is required.'], 400);
            }
            if ($payment->payment_status !== 'reject_pending') {
                return response()->json(['error' => 'This rejection is not pending approval.'], 400);
            }
            if ($payment->reject_requested_by == auth()->id()) {
                return response()->json(['error' => 'You cannot confirm your own rejection request — another verifier is required.'], 400);
            }

            $payment->update([
                'payment_status' => 'rejected',
                'verified_by' => auth()->id(),
                'verified_at' => now(),
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $saleId,
                'payment_id' => $payment->id,
                'payment_account_id' => $payment->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'rejected',
                'remarks' => $remark,
            ]);

            $this->recalcSalePaymentTotals((int) $saleId);
            $this->syncSaleRejectStatus((int) $saleId);

            $msg = 'Rejection confirmed — payment is now rejected.';

        } elseif ($action === 'cancel_reject') {
            if ($payment->payment_status !== 'reject_pending') {
                return response()->json(['error' => 'This rejection is not pending approval.'], 400);
            }
            if ($payment->reject_requested_by != auth()->id()) {
                return response()->json(['error' => 'Only the verifier who requested the rejection can cancel it.'], 400);
            }

            $payment->update([
                'payment_status' => 'pending',
                'reject_requested_by' => null,
                'reject_requested_at' => null,
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $saleId,
                'payment_id' => $payment->id,
                'payment_account_id' => $payment->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'reject_cancelled',
                'remarks' => $remark,
            ]);

            $this->recalcSalePaymentTotals((int) $saleId);
            $this->syncSaleRejectStatus((int) $saleId);

            $msg = 'Rejection request cancelled — back to pending.';

        } elseif ($action === 're_tag') {
            $newAccountId = $request->new_account_id;
            if (!$newAccountId) {
                return response()->json(['error' => 'Please select a new account'], 400);
            }

            $oldAccount = \App\Models\PaymentAccount::find($payment->payment_account_id);
            $newAccount = \App\Models\PaymentAccount::find($newAccountId);

            $payment->update([
                'payment_account_id' => $newAccountId,
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $saleId,
                'payment_id' => $payment->id,
                'payment_account_id' => $newAccountId,
                'user_id' => auth()->id(),
                'action' => 're_tagged',
                'old_value' => $oldAccount?->name,
                'new_value' => $newAccount?->name,
                'remarks' => $remark,
            ]);

            $msg = 'Payment re-tagged from ' . ($oldAccount?->name ?? 'Unknown') . ' to ' . ($newAccount?->name ?? 'Unknown') . '.';

        } elseif ($action === 'edit_ref') {
            $newRef = $request->new_reference_number;
            $newDate = $request->new_payment_date;
            $newAmount = $request->new_amount;

            $changes = [];
            $oldParts = [];
            $newParts = [];

            if ($newRef && $newRef !== $payment->reference_number) {
                $changes['reference_number'] = $newRef;
                $oldParts[] = 'Ref: ' . ($payment->reference_number ?: '—');
                $newParts[] = 'Ref: ' . $newRef;
            }
            if ($newDate && $newDate !== optional($payment->payment_date)->format('Y-m-d')) {
                $changes['payment_date'] = $newDate;
                $oldParts[] = 'Date: ' . (optional($payment->payment_date)->format('Y-m-d') ?: '—');
                $newParts[] = 'Date: ' . $newDate;
            }
            if ($newAmount !== null && $newAmount !== '' && (float) $newAmount != (float) $payment->amount) {
                $changes['amount'] = $newAmount;
                $oldParts[] = 'Amount: ₱' . number_format((float) $payment->amount, 2);
                $newParts[] = 'Amount: ₱' . number_format((float) $newAmount, 2);
            }

            if (empty($changes)) {
                return response()->json(['error' => 'No changes to save — please fill in Reference #, Payment Date, or Amount.'], 400);
            }

            // Two-verifier approval: store as pending edit, apply after a second verifier confirms
            $payment->update([
                'payment_status' => 'edit_pending',
                'edit_requested_by' => auth()->id(),
                'edit_requested_at' => now(),
                'edit_original_status' => $payment->payment_status,
                'pending_reference_number' => $changes['reference_number'] ?? null,
                'pending_payment_date' => $changes['payment_date'] ?? null,
                'pending_amount' => $changes['amount'] ?? null,
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $saleId,
                'payment_id' => $payment->id,
                'payment_account_id' => $payment->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'edit_requested',
                'old_value' => implode(', ', $oldParts),
                'new_value' => implode(', ', $newParts),
                'remarks' => $remark,
            ]);

            $msg = 'Edit requested — awaiting a second verifier to confirm.';
        } elseif ($action === 'confirm_edit') {
            if ($payment->payment_status !== 'edit_pending') {
                return response()->json(['error' => 'This payment has no pending edit request.'], 400);
            }
            if (!$remark || !trim($remark)) {
                return response()->json(['error' => 'Confirmation reason is required.'], 400);
            }
            if ($payment->edit_requested_by == auth()->id()) {
                return response()->json(['error' => 'You cannot confirm your own edit request — another verifier is required.'], 400);
            }

            $changes = [];
            $oldParts = [];
            $newParts = [];

            if ($payment->pending_reference_number) {
                $changes['reference_number'] = $payment->pending_reference_number;
                $oldParts[] = 'Ref: ' . ($payment->reference_number ?: '—');
                $newParts[] = 'Ref: ' . $payment->pending_reference_number;
            }
            if ($payment->pending_payment_date) {
                $changes['payment_date'] = $payment->pending_payment_date;
                $oldParts[] = 'Date: ' . (optional($payment->payment_date)->format('Y-m-d') ?: '—');
                $newParts[] = 'Date: ' . $payment->pending_payment_date;
            }
            if ($payment->pending_amount !== null) {
                $changes['amount'] = $payment->pending_amount;
                $oldParts[] = 'Amount: ₱' . number_format((float) $payment->amount, 2);
                $newParts[] = 'Amount: ₱' . number_format((float) $payment->pending_amount, 2);
            }

            $changes['payment_status'] = $payment->edit_original_status ?: 'pending';
            $changes['edit_requested_by'] = null;
            $changes['edit_requested_at'] = null;
            $changes['edit_original_status'] = null;
            $changes['pending_reference_number'] = null;
            $changes['pending_payment_date'] = null;
            $changes['pending_amount'] = null;

            $payment->update($changes);

            // Recompute sale-level deposit_paid/balance_due if amount changed
            if (array_key_exists('amount', $changes)) {
                $totalVerified = \App\Models\PrototypePayment::where('prototype_sale_id', $saleId)
                    ->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])
                    ->sum('amount');
                // Net paid = verified payments minus completed refunds
                $totalRefunded = \App\Models\PrototypeRefund::where('prototype_sale_id', $saleId)
                    ->where('refund_status', 'completed')
                    ->sum('refund_amount');
                $netPaid = max($totalVerified - $totalRefunded, 0);
                $newBalanceDue = max($sale->total_amount - $netPaid, 0);
                $newOverpayment = $netPaid > $sale->total_amount ? ($netPaid - $sale->total_amount) : 0;
                \DB::table('prototype_sales')->where('id', $saleId)->update([
                    'deposit_paid' => $totalVerified,
                    'balance_due' => $newBalanceDue,
                    'overpayment' => $newOverpayment,
                    'updated_at' => now(),
                ]);
            }

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $saleId,
                'payment_id' => $payment->id,
                'payment_account_id' => $payment->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'edited_ref',
                'old_value' => implode(', ', $oldParts),
                'new_value' => implode(', ', $newParts),
                'remarks' => $remark,
            ]);

            $msg = 'Edit confirmed and applied.';
        } elseif ($action === 'cancel_edit') {
            if ($payment->payment_status !== 'edit_pending') {
                return response()->json(['error' => 'This payment has no pending edit request.'], 400);
            }

            $payment->update([
                'payment_status' => $payment->edit_original_status ?: 'pending',
                'edit_requested_by' => null,
                'edit_requested_at' => null,
                'edit_original_status' => null,
                'pending_reference_number' => null,
                'pending_payment_date' => null,
                'pending_amount' => null,
            ]);

            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $saleId,
                'payment_id' => $payment->id,
                'payment_account_id' => $payment->payment_account_id,
                'user_id' => auth()->id(),
                'action' => 'edit_cancelled',
                'old_value' => 'Pending edit',
                'new_value' => 'Cancelled',
                'remarks' => $remark,
            ]);

            $msg = 'Edit request cancelled.';
        } else {
            return response()->json(['error' => 'Invalid action'], 400);
        }

        // Recompute sale-level payment_status from actual payment records
        $this->syncSalePaymentStatus($saleId);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
            ]);
        }

        return redirect()->route('sales.prototype.verification')->with('success', $msg);
    }

    /**
     * Recompute a sale's payment_status from its prototype_payments.
     * Fixes stale 'pending' left behind when individual payments are verified
     * (the verify flow used to update only the payment row, never the sale).
     * Leaves the sale status untouched when no payment rows exist yet
     * (initial-deposit flow manages the sale status directly).
     */
    protected function syncSalePaymentStatus($saleId)
    {
        $payments = \App\Models\PrototypePayment::where('prototype_sale_id', $saleId)->get(['payment_status']);
        if ($payments->isEmpty()) {
            return;
        }
        $sale = \DB::table('prototype_sales')->find($saleId);
        if (!$sale) {
            return;
        }

        $statuses = $payments->pluck('payment_status');
        if ($statuses->contains('pending')) {
            $newStatus = 'pending';
        } elseif ($statuses->contains('reject_pending')) {
            $newStatus = 'reject_pending';
        } elseif ($statuses->contains('edit_pending')) {
            $newStatus = 'edit_pending';
        } elseif ((float) $sale->balance_due <= 0) {
            $newStatus = 'full_payment_verified';
        } elseif ($statuses->contains('full_payment_verified') || $statuses->contains('down_payment_verified')) {
            $newStatus = 'down_payment_verified';
        } elseif ($statuses->contains('additional_payment_verified')) {
            $newStatus = 'additional_payment_verified';
        } elseif ($statuses->contains('verified')) {
            $newStatus = 'verified';
        } else {
            return; // all rejected / nothing verified — leave as-is
        }

        \DB::table('prototype_sales')->where('id', $saleId)->update([
            'payment_status' => $newStatus,
            'updated_at' => now(),
        ]);
    }

    /**
     * I-extract ang lahat ng 6-digit tokens sa isang reference string.
     * Hal: "908953 / 142757" -> ['908953','142757']; "1645" -> []; "N/A" -> [].
     * (Andrew 2026-09-17 — duplicate reference detection)
     */
    protected function sixDigitTokens($ref): array
    {
        // Kunin ang buong numeric run na >=6 digits (exact match).
        // Kaya ang "1234567" ay HINDI katumbas ng "123456" (ibang ref yun).
        preg_match_all('/\d{6,}/', (string) $ref, $m);
        return array_values(array_unique($m[0] ?? []));
    }

    /**
     * Index ng lahat ng 6-digit reference tokens ng mga NABERIFY na payment
     * (prototype_sales + prototype_payments + layout_jobs). Read-only ito.
     * Return: [ token => [ ['sale_id'=>..,'sales_number'=>..,'source'=>..], ... ] ]
     */
    protected function verifiedReferenceIndex(): array
    {
        $idx = [];
        $add = function ($ref, $saleId, $salesNumber, $source, $recordId = null) use (&$idx) {
            foreach ($this->sixDigitTokens($ref) as $t) {
                $idx[$t][] = ['sale_id' => $saleId, 'sales_number' => $salesNumber, 'source' => $source, 'record_id' => $recordId];
            }
        };

        $verifiedStates = ['down_payment_verified', 'additional_payment_verified', 'full_payment_verified', 'verified'];

        foreach (\DB::table('prototype_sales')
            ->whereIn('payment_status', $verifiedStates)
            ->whereNotNull('reference_number')->where('reference_number', '!=', '')
            ->select('id', 'sales_number', 'reference_number')->get() as $r) {
            $add($r->reference_number, $r->id, $r->sales_number, 'sale', $r->id);
        }

        foreach (\DB::table('prototype_payments')
            ->whereIn('payment_status', $verifiedStates)
            ->whereNotNull('reference_number')->where('reference_number', '!=', '')
            ->select('id', 'prototype_sale_id', 'reference_number')->get() as $r) {
            $sn = \DB::table('prototype_sales')->where('id', $r->prototype_sale_id)->value('sales_number');
            $add($r->reference_number, $r->prototype_sale_id, $sn, 'payment', $r->id);
        }

        foreach (\DB::table('layout_jobs')
            ->where('type', 'paid')->where('payment_status', 'verified')
            ->whereNotNull('payment_reference')->where('payment_reference', '!=', '')
            ->select('id', 'sale_id', 'payment_reference')->get() as $r) {
            $sn = $r->sale_id ? \DB::table('prototype_sales')->where('id', $r->sale_id)->value('sales_number') : null;
            $add($r->payment_reference, $r->sale_id, $sn, 'layout', $r->id);
        }

        return $idx;
    }

    /**
     * Index ng lahat ng 6-digit reference tokens ng mga PENDING (hindi pa verified)
     * na payment — para ma-detect ang PENDING vs PENDING duplicate (Andrew 2026-09-18).
     * Same 3 sources sa verifiedReferenceIndex() pero pending states lang. Read-only.
     * Return: [ token => [ ['sale_id'=>..,'sales_number'=>..,'source'=>..], ... ] ]
     */
    protected function pendingReferenceIndex(): array
    {
        $idx = [];
        $add = function ($ref, $saleId, $salesNumber, $source, $recordId = null) use (&$idx) {
            foreach ($this->sixDigitTokens($ref) as $t) {
                $idx[$t][] = ['sale_id' => $saleId, 'sales_number' => $salesNumber, 'source' => $source, 'record_id' => $recordId];
            }
        };

        // Pending initial deposits (prototype_sales) — same scoping sa listahan (skip archived/deleted),
        // at same condition sa display: sale-level lang kapag WALANG prototype_payments (initial deposit).
        // (Para hindi makapasok sa index ang stale sale rows na may verified payment na — Andrew 2026-09-18.)
        foreach (\DB::table('prototype_sales')
            ->where('payment_status', 'pending')
            ->whereNull('deleted_at')->whereNull('archived_at')
            ->whereNotNull('reference_number')->where('reference_number', '!=', '')
            ->whereNotExists(function ($query) {
                $query->select(\DB::raw(1))
                    ->from('prototype_payments')
                    ->whereColumn('prototype_payments.prototype_sale_id', '=', 'prototype_sales.id');
            })
            ->select('id', 'sales_number', 'reference_number')->get() as $r) {
            $add($r->reference_number, $r->id, $r->sales_number, 'sale', $r->id);
        }

        // Pending additional payments (prototype_payments)
        foreach (\DB::table('prototype_payments')
            ->where('payment_status', 'pending')
            ->whereNotNull('reference_number')->where('reference_number', '!=', '')
            ->select('id', 'prototype_sale_id', 'reference_number')->get() as $r) {
            $sn = \DB::table('prototype_sales')->where('id', $r->prototype_sale_id)->value('sales_number');
            $add($r->reference_number, $r->prototype_sale_id, $sn, 'payment', $r->id);
        }

        // Pending layout job payments (layout_jobs)
        foreach (\DB::table('layout_jobs')
            ->where('type', 'paid')->where('payment_status', 'pending')
            ->whereNotNull('payment_reference')->where('payment_reference', '!=', '')
            ->select('id', 'sale_id', 'payment_reference')->get() as $r) {
            $sn = $r->sale_id ? \DB::table('prototype_sales')->where('id', $r->sale_id)->value('sales_number') : null;
            $add($r->payment_reference, $r->sale_id, $sn, 'layout', $r->id);
        }

        // Edit-pending na PROPOSED (bagong) ref — `pending_reference_number`. Para ma-check
        // agad ang bagong ref kahit hindi pa na-approve ang edit (Andrew 2026-09-18).
        // Tandaan: ang mismong edit row ay may payment_status='edit_pending' kaya HINDI sya
        // kasama sa alinman sa 'pending' o 'verified' na queries sa itaas (walang double count).
        foreach (\DB::table('prototype_sales')
            ->where('payment_status', 'edit_pending')
            ->whereNull('deleted_at')->whereNull('archived_at')
            ->whereNotNull('pending_reference_number')->where('pending_reference_number', '!=', '')
            ->select('id', 'sales_number', 'pending_reference_number')->get() as $r) {
            $add($r->pending_reference_number, $r->id, $r->sales_number, 'sale', $r->id);
        }
        foreach (\DB::table('prototype_payments')
            ->where('payment_status', 'edit_pending')
            ->whereNotNull('pending_reference_number')->where('pending_reference_number', '!=', '')
            ->select('id', 'prototype_sale_id', 'pending_reference_number')->get() as $r) {
            $sn = \DB::table('prototype_sales')->where('id', $r->prototype_sale_id)->value('sales_number');
            $add($r->pending_reference_number, $r->prototype_sale_id, $sn, 'payment', $r->id);
        }

        return $idx;
    }

    /**
     * Hanapin ang mga matching na reference para sa isang ref.
     * Sinusuri ang parehong verified at pending indexes; ang bawat hit ay may 'verified' flag
     * (true = verified match, false = pending match) — Andrew 2026-09-18.
     *
     * Same-sale handling:
     *  - VERIFIED matches: HINDI ini-exclude ang same-sale. Kapag verified na ang isang ref,
     *    ibig sabihin nagamit/na-verify na ito — kahit parehong sale pa, dapat i-flag
     *    (hal. muling pag-submit ng same down payment — sale 88, pay#77 vs pay#116).
     *  - PENDING matches: ini-exclude ang same-sale — dahil ang reference ay kino-copy sa
     *    prototype_sales at prototype_payments ng PAREHONG payment (mirror copy), hindi duplicate.
     */
    protected function duplicateRefMatches($ref, $excludeSaleId, array $index, array $pendingIndex = [], bool $excludeSameSaleForVerified = false, $selfSource = null, $selfRecordId = null): array
    {
        $hits = [];
        foreach ($this->sixDigitTokens($ref) as $t) {
            // Verified matches — walang same-sale exclusion (ref na nagamit na = dapat i-flag).
            // Exception: edit-pending cards ($excludeSameSaleForVerified=true) — para hindi
            // ma-flag laban sa sariling sale/record (Andrew 2026-09-18).
            foreach (($index[$t] ?? []) as $h) {
                if ($excludeSameSaleForVerified && $excludeSaleId !== null && (int) $h['sale_id'] === (int) $excludeSaleId) continue;
                // Self-exclusion by record identity — mahalaga kapag sale_id = NULL
                // (hal. standalone layout jobs), para hindi mag-flag laban sa sarili (Andrew 2026-09-25).
                if ($selfRecordId !== null && ($h['source'] ?? null) === $selfSource && (int) ($h['record_id'] ?? 0) === (int) $selfRecordId) continue;
                $hits[$t . '|' . $h['source'] . '|' . $h['sale_id'] . '|v'] = $h + ['token' => $t, 'verified' => true];
            }
            // Pending matches — same-sale ay mirror copy ng parehong payment → hindi duplicate.
            // EXCEPTION: kung LAYOUT job ang katugma, hindi ito mirror ng sale↔payment — ibang
            // payment entity ito. Kaya i-flag pa rin kahit parehong sale, para pareho ang badge
            // sa layout card AT sa payment verification card (Andrew 2026-10-13).
            foreach (($pendingIndex[$t] ?? []) as $h) {
                if ($excludeSaleId !== null && (int) $h['sale_id'] === (int) $excludeSaleId && ($h['source'] ?? null) !== 'layout') continue;
                // Self-exclusion by record identity (tingnan sa itaas) — Andrew 2026-09-25.
                if ($selfRecordId !== null && ($h['source'] ?? null) === $selfSource && (int) ($h['record_id'] ?? 0) === (int) $selfRecordId) continue;
                $hits[$t . '|' . $h['source'] . '|' . $h['sale_id'] . '|p'] = $h + ['token' => $t, 'verified' => false];
            }
        }
        return array_values($hits);
    }

    /**
     * Payment verification dashboard - shows all pending and recent payments.
     */
    public function paymentVerification(Request $request)
    {
        // Server-side payment-date filter para sa VERIFIED section (Andrew 2026-10-22).
        // Dati limit(50) lang — kaya ang mga September na bayad hindi lumalabas kahit
        // i-filter, dahil hindi sila kasama sa 50 pinakabago.
        $pvFrom = $request->query('pfrom');
        $pvTo = $request->query('pto');

        $verifierUser = auth()->user();
        // Each verifier only sees payments tagged to their own payment accounts
        // (applies to admin too — Andrew sees only Drew GCash, not other verifiers' payments)
        $ownAccountFilter = $verifierUser ? $verifierUser->id : null;

        // Include initial deposits from prototype_sales that don't have matching prototype_payments yet
        $pendingPayments = \DB::table('prototype_payments')
            ->leftJoin('prototype_sales', 'prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
            ->leftJoin('payment_accounts', 'prototype_payments.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as verifier', 'prototype_payments.verified_by', '=', 'verifier.id')
            ->when($ownAccountFilter, fn($q) => $q->where('payment_accounts.user_id', $ownAccountFilter))
            // Deleted sales (soft-deleted sa Manager List) ay hindi na dapat lumabas sa
            // verification queue — nakabitin lang sila doon kahit burado na ang sale.
            ->whereNull('prototype_sales.deleted_at')
            ->select([
                'prototype_payments.*',
                'prototype_payments.id as payment_id',
                'prototype_payments.screenshot_path as payment_screenshot_path',
                'prototype_sales.id as sale_id',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.total_amount',
                'prototype_sales.deposit_paid',
                'prototype_sales.sales_agent_id',
                'payment_accounts.name as account_name',
                'payment_accounts.user_id as account_user_id',
                'verifier.name as verified_by_name',
                \DB::raw("'prototype_payments' as payment_source"),
                \DB::raw('prototype_sales.status as sale_status'),
            ]);

        // Get sales with pending initial deposits that don't have any prototype_payment yet
        $initialDeposits = \DB::table('prototype_sales')
            ->leftJoin('payment_accounts', 'prototype_sales.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as verifier', 'prototype_sales.verified_by', '=', 'verifier.id')
            ->when($ownAccountFilter, fn($q) => $q->where('payment_accounts.user_id', $ownAccountFilter))
            ->whereNotExists(function ($query) {
                $query->select(\DB::raw(1))
                    ->from('prototype_payments')
                    ->whereColumn('prototype_payments.prototype_sale_id', '=', 'prototype_sales.id');
            })
            ->where('prototype_sales.deposit_paid', '>', 0)
            ->whereNull('prototype_sales.deleted_at')
            ->whereNull('prototype_sales.archived_at')
            ->where(function ($q) {
                $q->where('prototype_sales.payment_status', 'pending')
                  ->orWhereNull('prototype_sales.payment_status');
            })
            ->select([
                \DB::raw('NULL as id'),
                \DB::raw('prototype_sales.id as prototype_sale_id'),
                \DB::raw("'down_payment' as payment_type"),
                \DB::raw('prototype_sales.deposit_paid as amount'),
                \DB::raw('prototype_sales.payment_method as payment_method'),
                \DB::raw('prototype_sales.payment_account_id as payment_account_id'),
                \DB::raw('prototype_sales.reference_number as reference_number'),
                \DB::raw('prototype_sales.payment_screenshot_path as screenshot_path'),
                \DB::raw('prototype_sales.payment_status as payment_status'),
                \DB::raw('NULL as verified_by'),
                \DB::raw('NULL as verified_at'),
                \DB::raw('NULL as reject_requested_by'),
                \DB::raw('NULL as reject_requested_at'),
                \DB::raw('NULL as edit_requested_by'),
                \DB::raw('NULL as edit_requested_at'),
                \DB::raw('NULL as edit_original_status'),
                \DB::raw('NULL as pending_reference_number'),
                \DB::raw('NULL as pending_payment_date'),
                \DB::raw('NULL as pending_amount'),
                \DB::raw('prototype_sales.payment_date as payment_date'),
                \DB::raw('NULL as notes'),
                \DB::raw('prototype_sales.created_at as created_at'),
                \DB::raw('prototype_sales.updated_at as updated_at'),
                \DB::raw('NULL as payment_id'),
                \DB::raw('prototype_sales.payment_screenshot_path as payment_screenshot_path'),
                \DB::raw('prototype_sales.id as sale_id'),
                \DB::raw('prototype_sales.sales_number as sales_number'),
                \DB::raw('prototype_sales.customer_name as customer_name'),
                \DB::raw('prototype_sales.total_amount as total_amount'),
                \DB::raw('prototype_sales.deposit_paid as deposit_paid'),
                \DB::raw('prototype_sales.sales_agent_id as sales_agent_id'),
                \DB::raw('payment_accounts.name as account_name'),
                \DB::raw('payment_accounts.user_id as account_user_id'),
                \DB::raw('NULL as verified_by_name'),
                \DB::raw("'initial_deposit' as payment_source"),
                \DB::raw('prototype_sales.status as sale_status'),
            ]);

        // Merge: pending/additional deposits from prototype_payments + initial deposits from prototype_sales
        // Only truly pending payments need verification — rejected ones are already handled (agent edits/resubmits)
        $pendingPayments = $pendingPayments
            ->where('prototype_payments.payment_status', 'pending')
            ->union($initialDeposits)
            // Sort by PETSA NG BAYAD (hindi entry time) — Andrew 2026-10-22
            ->orderBy('payment_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        // Verified payments remain unchanged (querying only prototype_payments)
        $verifiedPayments = \DB::table('prototype_payments')
            ->leftJoin('prototype_sales', 'prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
            ->leftJoin('payment_accounts', 'prototype_payments.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as verifier', 'prototype_payments.verified_by', '=', 'verifier.id')
            ->select([
                'prototype_payments.*',
                'prototype_payments.id as payment_id',
                'prototype_payments.screenshot_path as payment_screenshot_path',
                'prototype_sales.id as sale_id',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.total_amount',
                'prototype_sales.deposit_paid',
                'prototype_sales.sales_agent_id',
                'payment_accounts.name as account_name',
                'verifier.name as verified_by_name',
                // Huling nag-confirm ng edit sa payment na ito (second verifier) —
                // para may bakas sa Recently Verified kung sino nag-apply ng edit
                // at ano ang nabago, hindi lang kung sino ang unang nag-verify.
                \DB::raw("(SELECT l.user_id FROM payment_audit_logs l
                        WHERE l.action = 'edited_ref'
                          AND l.prototype_sale_id = prototype_sales.id
                          AND (l.payment_id = prototype_payments.id OR l.payment_id IS NULL)
                        ORDER BY l.id DESC LIMIT 1) as last_edit_confirmer_id"),
            ])
            ->whereIn('prototype_payments.payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])
            ->whereNull('prototype_sales.archived_at')
            ->whereNull('prototype_sales.deleted_at')
            ->when($ownAccountFilter, fn($q) => $q->where('payment_accounts.user_id', $ownAccountFilter))
            ->when($pvFrom, fn($q) => $q->whereDate('prototype_payments.payment_date', '>=', $pvFrom))
            ->when($pvTo, fn($q) => $q->whereDate('prototype_payments.payment_date', '<=', $pvTo))
            ->orderBy('prototype_payments.payment_date', 'desc')
            ->limit(($pvFrom || $pvTo) ? 500 : 50)
            ->get();

        // Dropdown for re-tagging shows ALL active accounts (incl. other verifiers'
        // and company accounts) so admin can re-tag payments between verifiers.
        // Card visibility above still stays scoped to the verifier's own accounts.
        $accounts = \App\Models\PaymentAccount::with('user')->where('is_active', true)
            ->get();

        // Pending rejections awaiting a second verifier (two-verifier approval)
        $pendingRejections = \DB::table('prototype_payments')
            ->leftJoin('prototype_sales', 'prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
            ->leftJoin('payment_accounts', 'prototype_payments.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as requester', 'prototype_payments.reject_requested_by', '=', 'requester.id')
            ->where('prototype_payments.payment_status', 'reject_pending')
            // Second-verifier approval: dapat makita ito ng LAHAT ng verifier (hindi lang
            // sa account owner) para may makapag-confirm — tinanggal ang ownAccountFilter dito
            ->select([
                'prototype_sales.id as sale_id',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.total_amount',
                'prototype_sales.deposit_paid',
                'prototype_payments.amount',
                'prototype_payments.payment_method',
                'prototype_payments.reference_number',
                'prototype_payments.payment_date',
                'prototype_payments.screenshot_path as payment_screenshot_path',
                'prototype_payments.reject_requested_by',
                'prototype_payments.reject_requested_at',
                'payment_accounts.name as account_name',
                'requester.name as requester_name',
                \DB::raw("'additional_payment' as payment_source"),
                'prototype_payments.id as payment_id',
            ])
            ->union(\DB::table('prototype_sales')
                ->leftJoin('payment_accounts', 'prototype_sales.payment_account_id', '=', 'payment_accounts.id')
                ->leftJoin('users as requester', 'prototype_sales.reject_requested_by', '=', 'requester.id')
                ->where('prototype_sales.payment_status', 'reject_pending')
                ->whereNull('prototype_sales.deleted_at')
                ->whereNull('prototype_sales.archived_at')
                // Sale-level entries only for initial deposits — skip sales already showing
                // a reject_pending entry at the payment level (prevents duplicates)
                ->whereNotExists(function ($query) {
                    $query->select(\DB::raw(1))
                        ->from('prototype_payments')
                        ->whereColumn('prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
                        ->where('prototype_payments.payment_status', 'reject_pending');
                })
            // Second-verifier approval: visible sa lahat ng verifier (consistent sa cashflow page)
            ->select([
                    'prototype_sales.id as sale_id',
                    'prototype_sales.sales_number',
                    'prototype_sales.customer_name',
                    'prototype_sales.total_amount',
                    'prototype_sales.deposit_paid',
                    \DB::raw('prototype_sales.deposit_paid as amount'),
                    'prototype_sales.payment_method',
                    'prototype_sales.reference_number',
                    'prototype_sales.payment_date',
                    'prototype_sales.payment_screenshot_path',
                    'prototype_sales.reject_requested_by',
                    'prototype_sales.reject_requested_at',
                    'payment_accounts.name as account_name',
                    'requester.name as requester_name',
                    \DB::raw("'initial_deposit' as payment_source"),
                    \DB::raw('NULL as payment_id'),
                ]))
            ->orderBy('reject_requested_at', 'desc')
            ->get();

        // === REJECTION REASONS (Andrew 2026-11-19) ===
        // Dati, kailangang buksan pa ang sale page para malaman kung BAKIT na-reject.
        // Ngayon kasama na ang dahilan dito mismo sa verification hub.
        // Source: payment_audit_logs.remarks (action = reject_requested / rejected).
        $pvRejectReasons = [];
        $pvRejectReasonsFlat = [];
        try {
            // (2026-12-04, Andrew) Ang dapat lumabas ay ang VERIFIER NA NAG-REJECT
            // (reject_requested), hindi ang nag-confirm. Ang 'rejected' ay fallback
            // para sa lumang logs na walang request row.
            $pvLogs = \App\Models\PaymentAuditLog::with('user')
                ->whereIn('action', ['reject_requested', 'rejected'])
                ->whereNotNull('remarks')
                ->where('remarks', '!=', '')
                // Sqlite-safe priority ordering (walang FIELD()); MariaDB man o sqlite,
                // mauuna pa rin ang 'rejected' para mapalitan ito ng 'reject_requested'
                // sa loop sa ibaba (flat = pinakamataas na priority).
                ->orderByRaw("CASE WHEN action = 'rejected' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->limit(600)
                ->get();
            // Index by sale id; panatilihin ang MGA pinakabagong entries per sale
            // para ma-match sa tamang pending rejection (may sales na 2x na-reject
            // sa loob ng ilang minuto — iba ang dahilan ng bawat isa).
            foreach ($pvLogs as $lg) {
                $sid = (int) $lg->prototype_sale_id;
                $entry = [
                    'remarks' => $lg->remarks,
                    'by' => $lg->user?->display_label ?? ($lg->user?->name ?? 'Verifier'),
                    'at' => $lg->created_at,
                    'action' => $lg->action,
                ];
                $pvRejectReasons[$sid][] = $entry;              // newest first
                // (2026-12-04, Andrew) 'reject_requested' ang palaging pipiliin bilang
                // dahilan ng pag-reject; ang 'rejected' (confirmation) ay fallback lang.
                if (!isset($pvRejectReasonsFlat[$sid])
                    || ($entry['action'] === 'reject_requested' && $pvRejectReasonsFlat[$sid]['action'] !== 'reject_requested')) {
                    $pvRejectReasonsFlat[$sid] = $entry;
                }
            }
        } catch (\Throwable $e) {
            // Huwag ipa-crash ang page kung may schema/log issue.
        }

        // === EDIT CONFIRMATION HISTORY (Andrew 2026-11-22) ===
        // Kapag may nag-confirm ng edit (second verifier), babalik ang payment sa
        // pending verification ng original requester. Dati, wala nang bakas kung
        // SINO ang nag-confirm at ANO ang nabago. Ngayon, dala ng bawat pending
        // edit entry ang pinakabagong 'edited_ref' log ng sale (kasama ang
        // naka-apply na ref/date/amount sa old/new value).
        $pvEditConfirmHistory = [];
        try {
            $pvEditLogs = \App\Models\PaymentAuditLog::with('user')
                ->where('action', 'edited_ref')
                ->orderByDesc('id')
                ->limit(400)
                ->get();
            foreach ($pvEditLogs as $lg) {
                $sid = (int) $lg->prototype_sale_id;
                if (!isset($pvEditConfirmHistory[$sid])) {
                    $pvEditConfirmHistory[$sid] = [
                        'by' => $lg->user?->display_label ?? ($lg->user?->name ?? 'Verifier'),
                        'at' => $lg->created_at,
                        'old' => $lg->old_value,
                        'new' => $lg->new_value,
                        'remarks' => $lg->remarks,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Huwag ipa-crash ang page kung may schema/log issue.
        }


        // Pending edit requests (change ref/amount/date) awaiting a second verifier
        $pendingEdits = \DB::table('prototype_payments')
            ->leftJoin('prototype_sales', 'prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
            ->leftJoin('payment_accounts', 'prototype_payments.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as requester', 'prototype_payments.edit_requested_by', '=', 'requester.id')
            ->where('prototype_payments.payment_status', 'edit_pending')
            // Second-verifier approval: visible sa lahat ng verifier (hindi lang sa account owner)
            ->select([
                'prototype_sales.id as sale_id',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.total_amount',
                'prototype_sales.deposit_paid',
                'prototype_payments.amount',
                'prototype_payments.payment_method',
                'prototype_payments.reference_number',
                'prototype_payments.payment_date',
                'prototype_payments.screenshot_path as payment_screenshot_path',
                'prototype_payments.edit_requested_by',
                'prototype_payments.edit_requested_at',
                'prototype_payments.edit_original_status',
                'prototype_payments.pending_reference_number',
                'prototype_payments.pending_payment_date',
                'prototype_payments.pending_amount',
                'payment_accounts.name as account_name',
                'requester.name as requester_name',
                \DB::raw("'additional_payment' as payment_source"),
                'prototype_payments.id as payment_id',
            ])
            ->union(\DB::table('prototype_sales')
                ->leftJoin('payment_accounts', 'prototype_sales.payment_account_id', '=', 'payment_accounts.id')
                ->leftJoin('users as requester', 'prototype_sales.edit_requested_by', '=', 'requester.id')
                ->where('prototype_sales.payment_status', 'edit_pending')
                ->whereNull('prototype_sales.deleted_at')
                ->whereNull('prototype_sales.archived_at')
                // Sale-level entries only for initial deposits — skip sales already showing
                // an edit_pending entry at the payment level (prevents duplicates)
                ->whereNotExists(function ($query) {
                    $query->select(\DB::raw(1))
                        ->from('prototype_payments')
                        ->whereColumn('prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
                        ->where('prototype_payments.payment_status', 'edit_pending');
                })
            // Second-verifier approval: visible sa lahat ng verifier (consistent sa cashflow page)
            ->select([
                    'prototype_sales.id as sale_id',
                    'prototype_sales.sales_number',
                    'prototype_sales.customer_name',
                    'prototype_sales.total_amount',
                    'prototype_sales.deposit_paid',
                    \DB::raw('prototype_sales.deposit_paid as amount'),
                    'prototype_sales.payment_method',
                    'prototype_sales.reference_number',
                    'prototype_sales.payment_date',
                    'prototype_sales.payment_screenshot_path',
                    'prototype_sales.edit_requested_by',
                    'prototype_sales.edit_requested_at',
                    'prototype_sales.edit_original_status',
                    'prototype_sales.pending_reference_number',
                    'prototype_sales.pending_payment_date',
                    'prototype_sales.pending_amount',
                    'payment_accounts.name as account_name',
                    'requester.name as requester_name',
                    \DB::raw("'initial_deposit' as payment_source"),
                    \DB::raw('NULL as payment_id'),
                ]))
            ->orderBy('edit_requested_at', 'desc')
            ->get();

        // Layout job payments pending verification — connected sa hub para isang tinginan lang
        // (same scoping: sariling payment account lang ng verifier, katulad ng prototype payments)
        $pendingLayoutJobs = \DB::table('layout_jobs')
            ->leftJoin('payment_accounts', 'layout_jobs.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as ga', 'layout_jobs.ga_user_id', '=', 'ga.id')
            // Linked sale (optional) — para makita ng verifier kung may sale na naka-link
            // sa layout na pinapa-verify (read-only; additive lang, walang naapektuhan).
            ->leftJoin('prototype_sales', 'layout_jobs.sale_id', '=', 'prototype_sales.id')
            ->when($ownAccountFilter, fn($q) => $q->where('payment_accounts.user_id', $ownAccountFilter))
            ->where('layout_jobs.type', 'paid')
            ->where('layout_jobs.payment_status', 'pending')
            ->select([
                'layout_jobs.id',
                'layout_jobs.job_no',
                'layout_jobs.customer_name',
                'layout_jobs.description',
                'layout_jobs.amount',
                'layout_jobs.payment_reference',
                'layout_jobs.payment_date',
                'layout_jobs.payment_screenshot_path',
                'layout_jobs.payment_account_id',
                'layout_jobs.ga_user_id',
                'layout_jobs.created_at',
                'layout_jobs.sale_id',
                'layout_jobs.linked_to_sale_at',
                'prototype_sales.sales_number as sale_number',
                'payment_accounts.name as account_name',
                'payment_accounts.user_id as account_user_id',
                'ga.name as ga_name',
            ])
            ->orderBy('layout_jobs.created_at', 'desc')
            ->get();

        // Duplicate reference detection (Andrew 2026-09-17; extended 2026-09-18) —
        // read-only; hindi nagbabago ng data. Minamarkahan ang bawat pending na may 6-digit
        // token na kapareho ng NABERIFY nang ref (verified match) O kaya ng isa pang
        // PENDING pa lang na ref (pending match).
        $refIndex = $this->verifiedReferenceIndex();
        $pendingRefIndex = $this->pendingReferenceIndex();
        foreach ($pendingPayments as $p) {
            $p->dup_matches = $this->duplicateRefMatches($p->reference_number ?? '', $p->prototype_sale_id ?? $p->sale_id ?? null, $refIndex, $pendingRefIndex);
            $p->dup_verified_count = collect($p->dup_matches)->where('verified', true)->count();
            $p->dup_pending_count = collect($p->dup_matches)->where('verified', false)->count();
        }
        foreach ($pendingLayoutJobs as $lj) {
            // HINDI ipinapasa ang sale_id dito: ang layout job ay IBANG payment entity sa
            // sale payment, kaya kung magkatulad ang ref ay duplicate dapat i-flag — hindi
            // ito kasama sa sale↔payment mirror exclusion (Andrew 2026-10-13).
            $lj->dup_matches = $this->duplicateRefMatches($lj->payment_reference ?? '', null, $refIndex, $pendingRefIndex, false, 'layout', $lj->id);
            $lj->dup_verified_count = collect($lj->dup_matches)->where('verified', true)->count();
            $lj->dup_pending_count = collect($lj->dup_matches)->where('verified', false)->count();
        }
        // Edit requests (edit_pending) — gamitin ang PROPOSED new ref (pending_reference_number);
        // kapag walang bagong ref (amount/date lang ang binago) ay ang kasalukuyang ref ang i-check.
        // Same-sale exclusion sa verified (self-record guard) — Andrew 2026-09-18.
        foreach ($pendingEdits as $pe) {
            $candidateRef = $pe->pending_reference_number ?: ($pe->reference_number ?? '');
            $pe->dup_matches = $this->duplicateRefMatches($candidateRef, $pe->sale_id ?? null, $refIndex, $pendingRefIndex, true);
            $pe->dup_verified_count = collect($pe->dup_matches)->where('verified', true)->count();
            $pe->dup_pending_count = collect($pe->dup_matches)->where('verified', false)->count();
        }
        // === EDIT-CONFIRM HISTORY per PAYMENT (Andrew 2026-11-22) ===
        // Kapag na-confirm ang isang edit, bumabalik ang payment sa Pending Verification.
        // Dati, hindi malaman kung BAKIT may nalihis na date/amount o sino ang humawak.
        // Ngayon, ang pinakabagong 'edited_ref' log ng BAWAT payment ay kalakip.
        $pvPaymentEditHist = [];
        try {
            $pvPayIds = collect($pendingPayments)->pluck('payment_id')->filter()->values()->all();
            if (!empty($pvPayIds)) {
                $pvPayLogs = \App\Models\PaymentAuditLog::with('user')
                    ->where('action', 'edited_ref')
                    ->whereIn('payment_id', $pvPayIds)
                    ->orderByDesc('id')
                    ->limit(500)
                    ->get();
                foreach ($pvPayLogs as $lg) {
                    $pid = (int) $lg->payment_id;
                    if (!isset($pvPaymentEditHist[$pid])) {
                        $pvPaymentEditHist[$pid] = [
                            'by' => $lg->user?->display_label ?? ($lg->user?->name ?? 'Verifier'),
                            'at' => $lg->created_at,
                            'old' => $lg->old_value,
                            'new' => $lg->new_value,
                            'remarks' => $lg->remarks,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // Huwag ipa-crash ang page.
        }

        $dupRefCount = collect($pendingPayments)->filter(function ($p) { return !empty($p->dup_matches); })->count()
                     + collect($pendingLayoutJobs)->filter(function ($l) { return !empty($l->dup_matches); })->count()
                     + collect($pendingEdits)->filter(function ($e) { return !empty($e->dup_matches); })->count();

        return view('sales.prototype.verification', compact('pendingPayments', 'verifiedPayments', 'accounts', 'pendingRejections', 'pendingEdits', 'pendingLayoutJobs', 'dupRefCount', 'pvFrom', 'pvTo', 'pvRejectReasons', 'pvRejectReasonsFlat', 'pvEditConfirmHistory', 'pvPaymentEditHist'));
    }

    /**
     * DUPLICATE REFERENCE REPORT — dedicated, searchable, READ-ONLY page para sa mga verifier
     * (Andrew 2026-09-21). Ipinapakita ang lahat ng ref # na may duplicate (verified man o
     * pending) gamit ang PAREHONG detection na ginagamit ng Payment Verification page
     * (verifiedReferenceIndex / pendingReferenceIndex / duplicateRefMatches). Walang
     * sinusulat/binabagong data — display/read lang.
     *
     * Route: GET /sales/verification/duplicates   (name: sales.verification.duplicates)
     */
    public function duplicateReferences(Request $request)
    {
        $user = auth()->user();
        // VERIFIERS ONLY — mga may hawak na payment account (same scoping ng Payment
        // Verification page). Walang blanket role-based access (Andrew 2026-09-21).
        $hasPaymentAccount = $user ? \DB::table('payment_accounts')->where('user_id', $user->id)->exists() : false;
        if (!$user || !$hasPaymentAccount) {
            abort(403, 'Duplicate reference report is for verifiers only.');
        }

        $verifiedStates = ['down_payment_verified', 'additional_payment_verified', 'full_payment_verified', 'verified'];

        // Parehong index na gamit ng verification page (read-only).
        $verifiedIndex = $this->verifiedReferenceIndex();
        $pendingIndex  = $this->pendingReferenceIndex();

        // Candidate records mula sa 3 sources — lahat ng may ref #.
        $candidates = collect();

        foreach (\DB::table('prototype_sales')
            ->whereNotNull('reference_number')->where('reference_number', '!=', '')
            ->whereNull('deleted_at')
            ->select('id', 'sales_number', 'customer_name', 'reference_number', 'payment_status')
            ->get() as $r) {
            $candidates->push([
                'source' => 'sale', 'record_id' => $r->id, 'sale_id' => $r->id,
                'sales_number' => $r->sales_number, 'customer_name' => $r->customer_name,
                'ref' => $r->reference_number, 'status' => $r->payment_status, 'job_no' => null,
            ]);
        }
        foreach (\DB::table('prototype_payments as p')
            ->leftJoin('prototype_sales as s', 'p.prototype_sale_id', '=', 's.id')
            ->whereNotNull('p.reference_number')->where('p.reference_number', '!=', '')
            ->select('p.id', 'p.prototype_sale_id', 'p.reference_number', 'p.payment_status',
                's.sales_number', 's.customer_name')
            ->get() as $r) {
            $candidates->push([
                'source' => 'payment', 'record_id' => $r->id, 'sale_id' => $r->prototype_sale_id,
                'sales_number' => $r->sales_number, 'customer_name' => $r->customer_name,
                'ref' => $r->reference_number, 'status' => $r->payment_status, 'job_no' => null,
            ]);
        }
        foreach (\DB::table('layout_jobs as lj')
            ->leftJoin('prototype_sales as s', 'lj.sale_id', '=', 's.id')
            ->where('lj.type', 'paid')
            ->whereNotNull('lj.payment_reference')->where('lj.payment_reference', '!=', '')
            ->select('lj.id', 'lj.sale_id', 'lj.payment_reference', 'lj.payment_status',
                'lj.job_no', 'lj.customer_name as lj_customer', 's.sales_number', 's.customer_name')
            ->get() as $r) {
            $candidates->push([
                'source' => 'layout', 'record_id' => $r->id, 'sale_id' => $r->sale_id,
                'sales_number' => $r->sales_number, 'customer_name' => $r->customer_name ?: $r->lj_customer,
                'ref' => $r->payment_reference, 'status' => $r->payment_status, 'job_no' => $r->job_no,
            ]);
        }

        // Token → listahan ng records (isang ref ay pwedeng may higit sa isang 6+ digit token).
        $tokenMap = [];
        $flagCount = ['verified' => 0, 'pending' => 0];
        foreach ($candidates as $c) {
            $isVerified = in_array($c['status'], $verifiedStates, true);
            $exclSameVerified = $isVerified || $c['status'] === 'edit_pending';
            $matches = $this->duplicateRefMatches($c['ref'], $c['sale_id'], $verifiedIndex, $pendingIndex, $exclSameVerified, $c['source'], $c['record_id']);
            $c['bucket'] = $isVerified ? 'verified' : 'pending';
            $c['flagged'] = !empty($matches);
            $c['dup_verified'] = collect($matches)->where('verified', true)->count();
            $c['dup_pending'] = collect($matches)->where('verified', false)->count();
            if ($c['flagged']) { $flagCount[$c['bucket']]++; }
            foreach ($this->sixDigitTokens($c['ref']) as $t) {
                $tokenMap[$t][$c['source'] . '|' . $c['record_id']] = $c;
            }
        }

        // Buuin ang report: token na may >=1 flagged record. Optional search ('q').
        $q = trim((string) $request->query('q', ''));
        $report = [];
        foreach ($tokenMap as $token => $recs) {
            $recs = array_values($recs);
            $anyFlag = collect($recs)->contains(fn ($r) => $r['flagged']);
            if (!$anyFlag) continue;

            $distinctSales = collect($recs)->map(function ($r) {
                return ($r['source'] === 'layout' && !$r['sale_id']) ? 'layout:' . $r['record_id'] : 'sale:' . $r['sale_id'];
            })->unique()->count();

            if ($q !== '') {
                $needle = mb_strtolower($q);
                $hit = mb_strpos(mb_strtolower($token), $needle) !== false;
                if (!$hit) {
                    foreach ($recs as $r) {
                        $blob = mb_strtolower(($r['ref'] ?? '') . ' ' . ($r['sales_number'] ?? '') . ' ' . ($r['customer_name'] ?? '') . ' ' . ($r['job_no'] ?? ''));
                        if (mb_strpos($blob, $needle) !== false) { $hit = true; break; }
                    }
                }
                if (!$hit) continue;
            }

            $report[] = [
                'token' => $token,
                'distinct_sales' => $distinctSales,
                'records' => $recs,
                'flagged_count' => collect($recs)->where('flagged', true)->count(),
            ];
        }

        usort($report, function ($a, $b) {
            if ($a['distinct_sales'] !== $b['distinct_sales']) return $b['distinct_sales'] <=> $a['distinct_sales'];
            return strcmp($a['token'], $b['token']);
        });

        $summary = [
            'tokens' => count($report),
            'verified_flags' => $flagCount['verified'],
            'pending_flags' => $flagCount['pending'],
            'total_records' => $candidates->count(),
        ];

        return view('sales.prototype.verification-duplicates', compact('report', 'q', 'summary'));
    }

    /**
     * Cash flow view - per account breakdown.
     */
    public function cashFlow(Request $request)
    {
        $accountId = $request->account_id;
        $agentId = $request->agent_id;
        $method = $request->method;
        $dateFrom = $request->date_from;
        $dateTo = $request->date_to;
        $search = trim((string) $request->search);

        $accounts = \App\Models\PaymentAccount::where('is_active', true)->get();
        $agents = \App\Models\User::where('role', 'sales_agent')->orderBy('name')->get();
        $paymentMethods = ['cash', 'bank_transfer', 'gcash', 'paymaya', 'credit_card', 'other'];

        $query = \DB::table('prototype_payments')
            ->leftJoin('prototype_sales', 'prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
            ->leftJoin('payment_accounts', 'prototype_payments.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as verifier', 'prototype_payments.verified_by', '=', 'verifier.id')
            ->select([
                'prototype_payments.*',
                'prototype_sales.id as sale_id',
                \DB::raw('NULL as layout_id'),
                \DB::raw("'prototype' as source"),
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.total_amount',
                'prototype_sales.deposit_paid',
                'prototype_sales.sales_agent_id',
                'payment_accounts.name as account_name',
                'verifier.name as verified_by_name',
            ])
            ->whereIn('prototype_payments.payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified']);

        if ($accountId) {
            $query->where('prototype_payments.payment_account_id', $accountId);
        }

        if ($agentId) {
            $query->where('prototype_sales.sales_agent_id', $agentId);
        }

        if ($method) {
            $query->where('prototype_payments.payment_method', $method);
        }

        if ($dateFrom) {
            $query->whereDate('prototype_payments.payment_date', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('prototype_payments.payment_date', '<=', $dateTo);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('prototype_sales.customer_name', 'like', '%' . $search . '%')
                  ->orWhere('prototype_sales.sales_number', 'like', '%' . $search . '%')
                  ->orWhere('prototype_payments.reference_number', 'like', '%' . $search . '%');
            });
        }

        $payments = $query->orderBy('prototype_payments.verified_at', 'desc')->get();

        // Verified layout job payments (paid layout jobs) — kasama sa cash flow para isang tingin
        $layoutQuery = \DB::table('layout_jobs')
            ->leftJoin('payment_accounts', 'layout_jobs.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as verifier', 'layout_jobs.payment_verified_by', '=', 'verifier.id')
            ->select([
                'layout_jobs.id as layout_id',
                \DB::raw('NULL as sale_id'),
                \DB::raw("'layout' as source"),
                'layout_jobs.job_no as sales_number',
                'layout_jobs.customer_name',
                \DB::raw("'layout' as payment_type"),
                'layout_jobs.amount',
                'layout_jobs.payment_reference as reference_number',
                'layout_jobs.payment_verified_at as verified_at',
                'payment_accounts.name as account_name',
                'layout_jobs.payment_account_id',
                'verifier.name as verified_by_name',
            ])
            ->where('layout_jobs.type', 'paid')
            ->where('layout_jobs.payment_status', 'verified')
            ->whereNotNull('layout_jobs.payment_account_id');

        if ($accountId) {
            $layoutQuery->where('layout_jobs.payment_account_id', $accountId);
        }

        if ($dateFrom) {
            $layoutQuery->whereDate('layout_jobs.payment_verified_at', '>=', $dateFrom);
        }

        if ($dateTo) {
            $layoutQuery->whereDate('layout_jobs.payment_verified_at', '<=', $dateTo);
        }

        if ($search) {
            $layoutQuery->where(function ($q) use ($search) {
                $q->where('layout_jobs.customer_name', 'like', '%' . $search . '%')
                  ->orWhere('layout_jobs.job_no', 'like', '%' . $search . '%')
                  ->orWhere('layout_jobs.payment_reference', 'like', '%' . $search . '%');
            });
        }

        $layoutPayments = $layoutQuery->get();

        // Merge prototype + layout payments, newest verification first
        $payments = $payments->concat($layoutPayments)->sortByDesc('verified_at')->values();

        // Calculate totals per account for the summary
        $accountTotals = \DB::table('prototype_payments')
            ->select([
                'payment_account_id',
                \DB::raw('COUNT(*) as total_count'),
                \DB::raw('COALESCE(SUM(amount), 0) as total_deposit'),
            ])
            ->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])
            ->groupBy('payment_account_id')
            ->get()
            ->keyBy('payment_account_id');

        // Total sale value per account (distinct sales, avoids double-counting multi-payment sales)
        $accountSaleTotals = \DB::table(\DB::raw('(SELECT DISTINCT p.payment_account_id, p.prototype_sale_id, s.total_amount FROM prototype_payments p JOIN prototype_sales s ON s.id = p.prototype_sale_id WHERE p.payment_status IN (\'verified\', \'down_payment_verified\', \'additional_payment_verified\', \'full_payment_verified\')) as t'))
            ->select([
                't.payment_account_id',
                \DB::raw('COUNT(*) as sale_count'),
                \DB::raw('COALESCE(SUM(t.total_amount), 0) as total_value'),
            ])
            ->groupBy('t.payment_account_id')
            ->get()
            ->keyBy('payment_account_id');

        // Completed refunds per account (subtract from collected: refunds reduce money in)
        // Use DISTINCT to avoid multiplying refund amount across multiple payments of the same sale
        $accountRefundTotals = \DB::table(\DB::raw('(SELECT DISTINCT COALESCE(r.refund_account_id, p.payment_account_id) as account_id, r.prototype_sale_id, r.refund_amount FROM prototype_refunds r LEFT JOIN prototype_payments p ON p.prototype_sale_id = r.prototype_sale_id AND p.payment_status IN (\'verified\', \'down_payment_verified\', \'additional_payment_verified\', \'full_payment_verified\') WHERE r.refund_status = \'completed\') as t'))
            ->select([
                't.account_id',
                \DB::raw('COALESCE(SUM(t.refund_amount), 0) as total_refunded'),
            ])
            ->groupBy('t.account_id')
            ->get()
            ->keyBy('account_id');

        // Pending payments count per account (payments awaiting verification).
        // Andrew 2026-11-22: dating kasama ang 'reject_pending' at 'edit_pending' —
        // kaya lumalabas ang badge na 3 (reject 1 + pending 2) kahit 2 lang ang
        // totoong hinihintay na i-VERIFY. Ang reject_pending ay hinihintay ang
        // CONFIRM REJECT (Rejected & Cancelled panel), at ang edit_pending ay
        // hinihintay ang CONFIRM EDIT (Pending Edit Approval) — hindi Verify.
        // Para tugma ang bilang sa listahan ng Pending Verification, 'pending' lang.
        $pendingCounts = \DB::table('prototype_payments')
            ->leftJoin('prototype_sales', 'prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
            ->select([
                'prototype_payments.payment_account_id',
                \DB::raw('COUNT(*) as pending_count'),
            ])
            ->where('prototype_payments.payment_status', 'pending')
            // Parehong exclusion ng verification queue — deleted at archived na sale
            // ay hindi na lumalabas doon, kaya hindi rin dapat umabot sa count.
            ->whereNull('prototype_sales.deleted_at')
            ->whereNull('prototype_sales.archived_at')
            ->groupBy('prototype_payments.payment_account_id')
            ->get()
            ->keyBy('payment_account_id');

        // Pending initial deposits per account (sales with deposit but no payment record yet)
        $pendingDepositCounts = \DB::table('prototype_sales')
            ->select([
                'payment_account_id',
                \DB::raw('COUNT(*) as pending_count'),
            ])
            ->where('payment_status', 'pending')
            ->where('deposit_paid', '>', 0)
            ->whereNull('deleted_at')
            ->whereNotExists(function ($query) {
                $query->select(\DB::raw(1))
                    ->from('prototype_payments')
                    ->whereColumn('prototype_payments.prototype_sale_id', '=', 'prototype_sales.id');
            })
            ->groupBy('payment_account_id')
            ->get()
            ->keyBy('payment_account_id');

        // Verified layout job amounts per account (kasama sa Collected)
        $layoutAccountTotals = \DB::table('layout_jobs')
            ->select([
                'payment_account_id',
                \DB::raw('COUNT(*) as layout_count'),
                \DB::raw('COALESCE(SUM(amount), 0) as total_deposit'),
            ])
            ->where('type', 'paid')
            ->where('payment_status', 'verified')
            ->whereNotNull('payment_account_id')
            ->groupBy('payment_account_id')
            ->get()
            ->keyBy('payment_account_id');

        // Layout jobs awaiting payment verification (badge per account)
        $pendingLayoutCounts = \DB::table('layout_jobs')
            ->select([
                'payment_account_id',
                \DB::raw('COUNT(*) as pending_count'),
            ])
            ->where('type', 'paid')
            ->where('payment_status', 'pending')
            ->whereNotNull('payment_account_id')
            ->groupBy('payment_account_id')
            ->get()
            ->keyBy('payment_account_id');

        // Recent audit trail
        $auditLogs = \App\Models\PaymentAuditLog::with(['user', 'prototypeSale', 'paymentAccount'])
            ->orderBy('created_at', 'desc')
            ->limit(100)
            ->get();

        // Pending rejections awaiting a second verifier (two-verifier approval)
        $pendingRejections = \DB::table('prototype_payments')
            ->leftJoin('prototype_sales', 'prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
            ->leftJoin('payment_accounts', 'prototype_payments.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as requester', 'prototype_payments.reject_requested_by', '=', 'requester.id')
            ->where('prototype_payments.payment_status', 'reject_pending')
            ->select([
                'prototype_sales.id as sale_id',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.total_amount',
                'prototype_sales.deposit_paid',
                'prototype_payments.amount',
                'prototype_payments.payment_method',
                'prototype_payments.reference_number',
                'prototype_payments.payment_date',
                'prototype_payments.screenshot_path as payment_screenshot_path',
                'prototype_payments.reject_requested_by',
                'prototype_payments.reject_requested_at',
                'payment_accounts.name as account_name',
                'requester.name as requester_name',
                \DB::raw("'additional_payment' as payment_source"),
                'prototype_payments.id as payment_id',
            ])
            ->union(\DB::table('prototype_sales')
                ->leftJoin('payment_accounts', 'prototype_sales.payment_account_id', '=', 'payment_accounts.id')
                ->leftJoin('users as requester', 'prototype_sales.reject_requested_by', '=', 'requester.id')
                ->where('prototype_sales.payment_status', 'reject_pending')
                ->whereNull('prototype_sales.deleted_at')
                // Sale-level entries only for initial deposits — skip sales already showing
                // a reject_pending entry at the payment level (prevents duplicates)
                ->whereNotExists(function ($query) {
                    $query->select(\DB::raw(1))
                        ->from('prototype_payments')
                        ->whereColumn('prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
                        ->where('prototype_payments.payment_status', 'reject_pending');
                })
                ->select([
                    'prototype_sales.id as sale_id',
                    'prototype_sales.sales_number',
                    'prototype_sales.customer_name',
                    'prototype_sales.total_amount',
                    'prototype_sales.deposit_paid',
                    \DB::raw('prototype_sales.deposit_paid as amount'),
                    'prototype_sales.payment_method',
                    'prototype_sales.reference_number',
                    'prototype_sales.payment_date',
                    'prototype_sales.payment_screenshot_path',
                    'prototype_sales.reject_requested_by',
                    'prototype_sales.reject_requested_at',
                    'payment_accounts.name as account_name',
                    'requester.name as requester_name',
                    \DB::raw("'initial_deposit' as payment_source"),
                    \DB::raw('NULL as payment_id'),
                ]))
            ->orderBy('reject_requested_at', 'desc')
            ->get();

        // Pending edit requests (change ref/amount/date) awaiting a second verifier
        $pendingEdits = \DB::table('prototype_payments')
            ->leftJoin('prototype_sales', 'prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
            ->leftJoin('payment_accounts', 'prototype_payments.payment_account_id', '=', 'payment_accounts.id')
            ->leftJoin('users as requester', 'prototype_payments.edit_requested_by', '=', 'requester.id')
            ->where('prototype_payments.payment_status', 'edit_pending')
            ->select([
                'prototype_sales.id as sale_id',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.total_amount',
                'prototype_sales.deposit_paid',
                'prototype_payments.amount',
                'prototype_payments.payment_method',
                'prototype_payments.reference_number',
                'prototype_payments.payment_date',
                'prototype_payments.screenshot_path as payment_screenshot_path',
                'prototype_payments.edit_requested_by',
                'prototype_payments.edit_requested_at',
                'prototype_payments.edit_original_status',
                'prototype_payments.pending_reference_number',
                'prototype_payments.pending_payment_date',
                'prototype_payments.pending_amount',
                'payment_accounts.name as account_name',
                'requester.name as requester_name',
                \DB::raw("'additional_payment' as payment_source"),
                'prototype_payments.id as payment_id',
            ])
            ->union(\DB::table('prototype_sales')
                ->leftJoin('payment_accounts', 'prototype_sales.payment_account_id', '=', 'payment_accounts.id')
                ->leftJoin('users as requester', 'prototype_sales.edit_requested_by', '=', 'requester.id')
                ->where('prototype_sales.payment_status', 'edit_pending')
                ->whereNull('prototype_sales.deleted_at')
                // Sale-level entries only for initial deposits — skip sales already showing
                // an edit_pending entry at the payment level (prevents duplicates)
                ->whereNotExists(function ($query) {
                    $query->select(\DB::raw(1))
                        ->from('prototype_payments')
                        ->whereColumn('prototype_payments.prototype_sale_id', '=', 'prototype_sales.id')
                        ->where('prototype_payments.payment_status', 'edit_pending');
                })
                ->select([
                    'prototype_sales.id as sale_id',
                    'prototype_sales.sales_number',
                    'prototype_sales.customer_name',
                    'prototype_sales.total_amount',
                    'prototype_sales.deposit_paid',
                    \DB::raw('prototype_sales.deposit_paid as amount'),
                    'prototype_sales.payment_method',
                    'prototype_sales.reference_number',
                    'prototype_sales.payment_date',
                    'prototype_sales.payment_screenshot_path',
                    'prototype_sales.edit_requested_by',
                    'prototype_sales.edit_requested_at',
                    'prototype_sales.edit_original_status',
                    'prototype_sales.pending_reference_number',
                    'prototype_sales.pending_payment_date',
                    'prototype_sales.pending_amount',
                    'payment_accounts.name as account_name',
                    'requester.name as requester_name',
                    \DB::raw("'initial_deposit' as payment_source"),
                    \DB::raw('NULL as payment_id'),
                ]))
            ->orderBy('edit_requested_at', 'desc')
            ->get();

        return view('sales.prototype.cashflow', compact('accounts', 'agents', 'paymentMethods', 'payments', 'accountTotals', 'accountSaleTotals', 'accountRefundTotals', 'pendingCounts', 'pendingDepositCounts', 'layoutAccountTotals', 'pendingLayoutCounts', 'auditLogs', 'pendingRejections', 'pendingEdits', 'accountId', 'agentId', 'method', 'dateFrom', 'dateTo', 'search'));
    }

    /**
     * Get audit logs for a specific sale (AJAX).
     */
    public function getAuditLogs($saleId = null)
    {
        $query = \App\Models\PaymentAuditLog::with(['user', 'paymentAccount']);

        if ($saleId) {
            $query->where('prototype_sale_id', $saleId);
        }

        // Apply payment_id filter if present (from new prototype_payments system)
        $paymentId = request('payment_id');
        if ($paymentId) {
            $query->where('payment_id', $paymentId);
        }

        $limit = request('limit', 50);
        $logs = $query->orderBy('created_at', 'desc')->limit($limit)->get();

        return response()->json($logs);
    }

    /**
     * Get audit logs for a specific payment account (AJAX).
     */
    public function getAccountHistory($accountId)
    {
        $logs = \App\Models\PaymentAuditLog::with(['user', 'prototypeSale', 'paymentAccount'])
            ->where('payment_account_id', $accountId)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($logs);
    }

    // ================================================================
    // AGENT METHODS — Simplified Sales for Sales Agents & Reps
    // ================================================================
    /**
     * Show dedicated Sales Team dashboard — "My Sales" for agents/reps.
     */
    /**
     * Simpleng paliwanag ng bawat production stage para sa sales agents
     * (Andrew 2026-10-21) — para malaman nila kung nasaan na ang order.
     */
    private function stageNoteText(?string $stage): string
    {
        // Andrew 2026-10-21: CUTTING at SEWING lang muna ang may lalabas na text.
        $map = [
            'CUTTING' => 'Cutting na ito, pwedeng sa WH or sa CLASS.',
            'SEWING' => 'Sewing na ito ibig sabihin nasa CLASS na.',
        ];

        $key = strtoupper(trim((string) $stage));

        return $map[$key] ?? '';
    }

    /**
     * PROGRESS panel (Andrew 2026-10-21) — production info ng isang sale para sa sales team
     * dashboard. Read-only JSON lang; walang binabago sa data.
     */
    public function saleProgress($id)
    {
        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found'], 404);
        }

        $user = auth()->user();
        if ($user && $user->isSalesAgent() && (int) $sale->sales_agent_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // Stage + last movement
        $lastLog = \App\Models\ProductionStageLog::where('prototype_sale_id', $sale->id)
            ->orderByDesc('id')->first();
        $lastBy = $lastLog && $lastLog->changed_by ? \App\Models\User::find($lastLog->changed_by) : null;

        // GA/QA assignments (pinakabago kada stage)
        $assignments = \DB::table('ga_assignments')
            ->leftJoin('users', 'ga_assignments.user_id', '=', 'users.id')
            ->where('ga_assignments.prototype_sale_id', $sale->id)
            ->orderByDesc('ga_assignments.assigned_at')
            ->limit(8)
            ->get(['ga_assignments.stage', 'users.name as user_name', 'ga_assignments.assigned_at', 'ga_assignments.completed_at']);

        // Production slip progress (GA / QA1 / QA2 rows + pcs)
        $counts = \App\Services\ProductionCheckCountService::forSales([$sale->id])[$sale->id] ?? [];

        // Backjob states from production_checklists
        $chk = \App\Models\ProductionChecklist::where('sale_id', $sale->id)->first();
        $bj = ['active' => 0, 'waiting_qa' => 0, 'verified' => 0, 'items' => []];
        $bjAll = []; // lahat ng backjob items — para sa WH → CLASS cutoff counting
        if ($chk) {
            $decode = function ($raw) {
                try { return json_decode($raw ?? '', true) ?: []; } catch (\Exception $e) { return []; }
            };
            $svcItems = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
            $nameById = [];
            foreach ((array) $svcItems as $svc) {
                if (is_array($svc) && !empty($svc['id'])) {
                    $nameById[(string) $svc['id']] = $svc['name'] ?? 'Project';
                }
            }

            $scan = function ($comments, $project) use (&$bj, &$bjAll) {
                foreach ((array) $comments as $c) {
                    if (!is_array($c) || !empty($c['deleted'])) continue;
                    if (empty($c['done'])) {
                        $bj['active']++;
                        $state = 'pending';
                    } elseif (empty($c['verified'])) {
                        $bj['waiting_qa']++;
                        $state = 'waiting_qa';
                    } else {
                        $bj['verified']++;
                        $state = 'verified';
                    }
                    $item = [
                        'project' => $project,
                        'state' => $state,
                        'at' => $c['at'] ?? '',
                        'done_at' => $c['done_at'] ?? '',
                        'verified_at' => $c['verified_at'] ?? '',
                    ];
                    $bjAll[] = $item;
                    // Andrew 2026-10-21: huwag isama ang pangalan (privacy) at ang nilalaman
                    // ng backjob — position (GA/QA) + oras lang ang ipapakita.
                    if (count($bj['items']) < 6) {
                        $bj['items'][] = $item;
                    }
                }
            };

            $scan($decode($chk->ga_notes), 'Main Production Slip');
            foreach ($decode($chk->additional_comments) as $itemId => $comments) {
                $scan($comments, $nameById[(string) $itemId] ?? 'Additional Project');
            }
            foreach ($decode($chk->product_comments) as $itemId => $comments) {
                $scan($comments, $nameById[(string) $itemId] ?? 'Main Product');
            }

            // Oras kung kailan natapos ang PINAKABAGONG backjob (Andrew 2026-10-22).
            // Time lang ang ipapakita — walang pangalan/p detalye.
            $lastBjAt = null;
            foreach ($bjAll as $it) {
                $t = !empty($it['verified_at']) ? $it['verified_at'] : (!empty($it['done_at']) ? $it['done_at'] : null);
                if ($t && ($lastBjAt === null || $t > $lastBjAt)) {
                    $lastBjAt = $t;
                }
            }
            if ($lastBjAt) {
                $bj['last_at'] = \Carbon\Carbon::parse($lastBjAt)->format('g:i A');
            }
        }

        // WH → CLASS schedule + backjob cutoff explanation (Andrew 2026-10-22).
        // Logic: kapag may naka-set na oras ng padala, bilangin kung ilang backjob
        // ang natapos ng GA at na-verify ng QA BAGO ang cutoff na iyon.
        $whClass = null;
        $whRow = \DB::table('wh_class_schedule')->where('id', 1)->first();
        if ($whRow && $whRow->scheduled_at) {
            $sched = \Carbon\Carbon::parse($whRow->scheduled_at);
            $travel = (int) ($whRow->travel_minutes ?? 120);
            $arrival = $sched->copy()->addMinutes($travel);

            $total = count($bjAll);
            $gaDoneBy = 0;
            $qaVerifiedBy = 0;
            $pendingGa = 0;
            $pendingQa = 0;
            foreach ($bjAll as $it) {
                $doneAt = !empty($it['done_at']) ? \Carbon\Carbon::parse($it['done_at']) : null;
                $verifiedAt = !empty($it['verified_at']) ? \Carbon\Carbon::parse($it['verified_at']) : null;
                $doneBefore = $doneAt && $doneAt->lte($sched);
                $verifiedBefore = $verifiedAt && $verifiedAt->lte($sched);

                if ($doneBefore) {
                    $gaDoneBy++;
                } else {
                    $pendingGa++;
                }
                if ($verifiedBefore) {
                    $qaVerifiedBy++;
                } elseif ($doneBefore) {
                    $pendingQa++;
                }
            }

            $cutoffLabel = $sched->format('g:i A');
            $arrivalLabel = $arrival->format('g:i A');
            $travelLabel = $travel % 60 === 0
                ? ($travel / 60) . ' oras'
                : $travel . ' min';

            if ($total === 0) {
                $headline = 'Walang backjob — ready ipadala ng ' . $cutoffLabel . ' mula WH → CLASS; dating ~' . $arrivalLabel . ' (' . $travelLabel . ' travel).';
            } elseif ($pendingGa > 0) {
                $headline = 'May ' . $pendingGa . ' backjob pang hindi tapos ng GA bago mag ' . $cutoffLabel
                    . ' — hindi kasama sa shipment na ito; next batch na.';
            } elseif ($pendingQa > 0) {
                $headline = 'Tapos na ng GA ang ' . $gaDoneBy . ' backjob, pero ' . $pendingQa
                    . ' pa ang hinihintay na QA verification bago mag ' . $cutoffLabel
                    . ' — kailangan ma-verify bago ang cutoff para makasama sa padala.';
            } else {
                $headline = 'Tapos na ang backjob from GA to QA (' . $qaVerifiedBy . '/' . $total
                    . ') bago mag ' . $cutoffLabel . ' — ipapadala ng ' . $cutoffLabel
                    . ' mula WH → CLASS, dating ~' . $arrivalLabel . ' (' . $travelLabel
                    . ' travel) — possible start ng tahi ' . $arrivalLabel . '.';
            }

            // Backjob arrival status (Andrew 2026-10-22): base sa "Dumating na Backjob" ack.
            // Kapag may bagong backjob pagkatapos ng ack, itinuturing na HINDI pa dumating.
            $ackAt = $sale->backjob_ack_at ? \Carbon\Carbon::parse($sale->backjob_ack_at) : null;
            $latestBjAt = null;
            foreach ($bjAll as $it) {
                $atRaw = $it['at'] ?? null;
                if ($atRaw && ($latestBjAt === null || strtotime($atRaw) > strtotime($latestBjAt))) {
                    $latestBjAt = $atRaw;
                }
            }
            $arrived = $ackAt && (!$latestBjAt || $ackAt->timestamp >= strtotime($latestBjAt));

            if (!$arrived) {
                $arrivalNote = 'Hindi pa dumating ang backjob sa Class (ETA ' . $arrivalLabel . ').';
            } else {
                $deltaMin = (int) round(($ackAt->timestamp - $arrival->timestamp) / 60);
                if ($deltaMin <= -1) {
                    $arrivalNote = 'Dumating ang backjob ng ' . $ackAt->format('g:i A') . ' — mas napaaga ng '
                        . abs($deltaMin) . ' min sa ETA na ' . $arrivalLabel
                        . '. Aayusin lang at ipapasok na sa sewing.';
                } elseif ($deltaMin === 0) {
                    $arrivalNote = 'Dumating ang backjob ng ' . $ackAt->format('g:i A')
                        . ' — sakto sa ETA. Aayusin lang at ipapasok na sa sewing.';
                } else {
                    $arrivalNote = 'Dumating ang backjob ng ' . $ackAt->format('g:i A') . ' — '
                        . $deltaMin . ' min late sa ETA na ' . $arrivalLabel
                        . '. Aayusin lang at ipapasok na sa sewing.';
                }
            }

            $whClass = [
                'scheduled_at' => $sched->toDateTimeString(),
                'scheduled_label' => $sched->format('M d, g:i A'),
                'travel_minutes' => $travel,
                'travel_label' => $travelLabel,
                'arrival_label' => $arrivalLabel,
                'cutoff_label' => $cutoffLabel,
                'note' => $whRow->note ?: '',
                'total' => $total,
                'ga_done' => $gaDoneBy,
                'qa_verified' => $qaVerifiedBy,
                'pending_ga' => $pendingGa,
                'pending_qa' => $pendingQa,
                'headline' => $headline,
                'arrived' => (bool) $arrived,
                'ack_label' => $arrived ? $ackAt->format('g:i A') : null,
                'arrival_note' => $arrivalNote,
            ];
        }

        // Mockup (main)
        $mockups = is_string($sale->mockup_images) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
        $mockupUrl = '';
        foreach ((array) $mockups as $m) {
            if (is_array($m) && !empty($m['is_main']) && !empty($m['url'])) { $mockupUrl = $m['url']; break; }
        }
        if (!$mockupUrl && !empty($mockups)) {
            $first = is_array($mockups[0]) ? ($mockups[0]['url'] ?? '') : $mockups[0];
            $mockupUrl = $first ?: '';
        }

        return response()->json([
            'success' => true,
            'sale' => [
                'id' => $sale->id,
                'sales_number' => $sale->sales_number,
                'customer' => $sale->customer_name,
                'agent' => $sale->sales_agent_name,
                'stage' => $sale->production_stage ?: 'HOLD',
                'priority' => $sale->priority,
                'needed_by' => $sale->needed_by,
                'created_at' => $sale->created_at,
                'mockup_url' => $mockupUrl,
            ],
            'stage_note' => $this->stageNoteText($sale->production_stage ?: 'HOLD'),
            'last_move' => $lastLog ? [
                'from' => $lastLog->from_stage,
                'to' => $lastLog->to_stage,
                'at' => $lastLog->created_at,
                'by' => $lastBy->name ?? '',
            ] : null,
            'assignments' => $assignments->map(function ($a) {
                return [
                    'stage' => $a->stage,
                    'user' => $a->user_name ?: '—',
                    'assigned_at' => $a->assigned_at,
                    'completed_at' => $a->completed_at,
                ];
            }),
            'wh_class' => $whClass,
            'counts' => [
                'ga' => $counts['ga'] ?? null,
                'qa1' => $counts['qa1'] ?? null,
                'qa2' => $counts['qa2'] ?? null,
            ],
            'backjob' => $bj,
            'print_slip_url' => route('sales.prototype.print-slip', $sale->id),
            'show_url' => route('sales.prototype.show', $sale->id),
        ]);
    }

    public function agentDashboard(Request $request)
    {
        $user = auth()->user();
        // (2026-11-27, Andrew) Sinumang nakaka-access ng "My Sales Dashboard" ay dapat
        // may access din sa mga self-service page (My Pending Payment / My Archived /
        // Active Jobs). Iisa na lang ang basehan — walang "Unauthorized" para sa kanila.
        if (!$user->canAccessAgentDashboard()) {
            abort(403, 'Unauthorized access.');
        }

        // Ihiwalay ang archived: hindi na lumalabas sa active dashboard list.
        // Pupunta sila sa "My Archived" view (agentArchived) — Andrew 2026-09-24.
        $query = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->where('sales_agent_id', $user->id)
            ->whereNull('archived_at');

        // Search: customer name or sales number
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', '%' . $search . '%')
                  ->orWhere('sales_number', 'like', '%' . $search . '%')
                  ->orWhere('customer_phone', 'like', '%' . $search . '%');
            });
        }

        // Date range filter
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from . ' 00:00:00');
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to . ' 23:59:59');
        }

        // Payment status filter
        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        // Kanban/order status filter
        if ($request->filled('kanban_status')) {
            $query->where('kanban_status', $request->kanban_status);
        }

        // Department/shop filter
        if ($request->filled('department')) {
            $query->where('department_name', $request->department);
        }

        // Production stage counts for quick-view chips (computed BEFORE the stage filter narrows the list,
        // so all stage counts stay visible; respects search/date/payment/kanban/department/services filters)
        $stageRows = (clone $query)->get(['id', 'production_stage', 'kanban_status', 'services', 'time_requested_at', 'needed_by']);
        if ($request->filled('services')) {
            $serviceFilter = $request->services;
            $stageRows = $stageRows->filter(function ($sale) use ($serviceFilter) {
                $items = is_array($sale->services) ? $sale->services : (json_decode($sale->services, true) ?: []);
                foreach ($items as $item) {
                    if (($item['name'] ?? '') === $serviceFilter) {
                        return true;
                    }
                }
                return false;
            })->values();
        }
        $prodStageCounts = [];
        foreach ($stageRows as $sale) {
            $stage = $sale->production_stage ?: (match ($sale->kanban_status ?? 'new') {
                'new' => 'HOLD',
                'sample_approval' => 'FOR SAMPLE',
                'design' => 'FOR FORMAT',
                'production' => 'PRINTING',
                'quality_check' => 'QA',
                'ready_for_delivery' => 'DISPATCH',
                'delivered' => 'UNPAID',
                'completed' => 'DONE',
                default => 'HOLD',
            });
            $prodStageCounts[$stage] = ($prodStageCounts[$stage] ?? 0) + 1;
        }

        // Time Request counts for quick-view buttons (computed BEFORE the time_request filter narrows the list,
        // so all counts stay visible; respects search/date/payment/kanban/department/services/production_stage filters)
        $timeRequestCounts = [
            'pending' => 0,
            'set' => 0,
            'none' => 0,
        ];
        foreach ($stageRows as $sale) {
            if (!empty($sale->needed_by)) {
                $timeRequestCounts['set']++;
            } elseif (!empty($sale->time_requested_at)) {
                $timeRequestCounts['pending']++;
            } else {
                $timeRequestCounts['none']++;
            }
        }

        // Production stage filter — matches actual production_stage OR the stage derived from kanban status
        if ($request->filled('production_stage')) {
            $stageFilter = $request->production_stage;
            $stageToKanban = [
                'FOR SAMPLE' => 'sample_approval',
                'FOR APPROVAL' => 'sample_approval',
                'FOR FORMAT' => 'design',
                'PRINTING' => 'design',
                'PRESSING' => 'production',
                'CUTTING' => 'production',
                'SEWING' => 'production',
                'QA' => 'quality_check',
                'HOLD' => 'new',
                'DISPATCH' => 'ready_for_delivery',
                'UNPAID' => 'delivered',
                'DONE' => 'completed',
            ];
            $query->where(function ($q) use ($stageFilter, $stageToKanban) {
                $q->where('production_stage', $stageFilter)
                  ->orWhere(function ($q2) use ($stageFilter, $stageToKanban) {
                      $q2->whereNull('production_stage')
                         ->where('kanban_status', $stageToKanban[$stageFilter] ?? '');
                  });
            });
        }

        // Department/shop filter
        if ($request->filled('department')) {
            $query->where('department_name', $request->department);
        }

        // Time Request filter: pending (may request, wala pang set na oras), set (may needed_by na), none (walang request)
        if ($request->filled('time_request')) {
            $timeFilter = $request->time_request;
            if ($timeFilter === 'pending') {
                $query->whereNotNull('time_requested_at')->whereNull('needed_by');
            } elseif ($timeFilter === 'set') {
                $query->whereNotNull('needed_by');
            } elseif ($timeFilter === 'none') {
                $query->whereNull('time_requested_at')->whereNull('needed_by');
            }
        }

        // Completed sales sink to the bottom; newest first within each group, so the very bottom = oldest dates
        // Sort by days left (due date) or by needed-by date/time when requested — toggle asc/desc via sort & dir params
        $sort = $request->get('sort');
        $dir = strtolower($request->get('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        if ($sort === 'days_left') {
            $sales = $query
                ->orderByRaw("CASE WHEN kanban_status IN ('ready_for_delivery','delivered','completed') THEN 1 ELSE 0 END")
                ->orderByRaw("COALESCE(rescheduled_date, estimated_completion_date) IS NULL")
                ->orderByRaw("COALESCE(rescheduled_date, estimated_completion_date) " . $dir)
                ->get();
        } elseif ($sort === 'needed_by') {
            // Date & Time sort — by the agent-set needed_by time; sales without a set time sink to the bottom
            $sales = $query
                ->orderByRaw("CASE WHEN kanban_status IN ('ready_for_delivery','delivered','completed') THEN 1 ELSE 0 END")
                ->orderByRaw('needed_by IS NULL')
                ->orderByRaw('needed_by ' . $dir)
                ->get();
        } else {
            $sales = $query
                ->orderByRaw("CASE WHEN kanban_status = 'completed' THEN 1 ELSE 0 END")
                ->orderBy('created_at', 'desc')
                ->get();
        }

        // Services filter (services is a JSON array of items, so filter the collection)
        if ($request->filled('services')) {
            $serviceFilter = $request->services;
            $sales = $sales->filter(function ($sale) use ($serviceFilter) {
                $items = is_array($sale->services) ? $sale->services : (json_decode($sale->services, true) ?: []);
                foreach ($items as $item) {
                    if (($item['name'] ?? '') === $serviceFilter) {
                        return true;
                    }
                }
                return false;
            })->values();
        }

        // Verification request count per sale (kung ilang beses na nag-request ang agent)
        $verificationCounts = \App\Models\SaleNotification::where('type', 'verification_request')
            ->whereIn('sale_id', $sales->pluck('id'))
            ->selectRaw('sale_id, MAX(reminder_count) as cnt')
            ->groupBy('sale_id')
            ->pluck('cnt', 'sale_id');

        $statuses = ['new', 'sample_approval', 'design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed'];
        $statusLabels = [
            'new'                => 'New',
            'sample_approval'    => 'Sample/Approval',
            'design'            => 'Design',
            'production'        => 'Production',
            'quality_check'      => 'Quality Check',
            'ready_for_delivery' => 'Ready for Delivery',
            'delivered'         => 'Delivered',
            'completed'         => 'Completed',
        ];

        // Get unique departments for filter dropdown
        $departments = \DB::table('prototype_sales')
            ->select('department_name')
            ->distinct()
            ->where('sales_agent_id', $user->id)
            ->whereNotNull('department_name')
            ->orderBy('department_name')
            ->pluck('department_name')
            ->toArray();

        // Preserve filter state for the view
        $filters = $request->only(['date_from', 'date_to', 'payment_status', 'kanban_status', 'department', 'search', 'services', 'production_stage', 'time_request', 'sort', 'dir']);

        // Totals summary: pieces, value, collected (net of refunds), balance
        $totalPieces = 0;
        $totalValue = 0;
        $totalCollected = 0;
        $totalBalance = 0;
        foreach ($sales as $sale) {
            $items = is_array($sale->services) ? $sale->services : (json_decode($sale->services, true) ?: []);
            foreach ($items as $item) {
                $totalPieces += (int) ($item['quantity'] ?? 0);
            }
            $totalValue += (float) $sale->total_amount;
            $collected = $sale->payments
                ->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])
                ->sum('amount');
            $refunded = $sale->refunds
                ->where('refund_status', 'completed')
                ->sum('refund_amount');
            $netCollected = max($collected - $refunded, 0);
            $totalCollected += $netCollected;
            $totalBalance += max((float) $sale->total_amount - $netCollected, 0);
        }

        // Unique services (item names) for the filter dropdown — from the agent's own sales
        $services = collect();
        foreach ($sales as $sale) {
            $items = is_array($sale->services) ? $sale->services : (json_decode($sale->services, true) ?: []);
            foreach ($items as $item) {
                if (!empty($item['name'])) {
                    $services->push($item['name']);
                }
            }
        }
        $services = $services->unique()->sort()->values()->toArray();

        // Production stage options for the filter dropdown (same tags as manager list)
        $prodStageOptions = [
            'HOLD' => 'Hold',
            'FOR SAMPLE' => 'For Sample',
            'FOR APPROVAL' => 'For Approval',
            'FOR FORMAT' => 'For Format',
            'PRINTING' => 'Printing',
            'PRESSING' => 'Pressing',
            'CUTTING' => 'Cutting',
            'SEWING' => 'Sewing',
            'QA' => 'QA',
            'DISPATCH' => 'Dispatched',
            'UNPAID' => 'Delivered (Unpaid)',
            'DONE' => 'Done',
        ];

        // Unread notifications for the agent
        $notifications = \App\Models\SaleNotification::with(['sale', 'fromUser'])
            ->where('to_user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();
        $unreadCount = $notifications->where('is_read', false)->count();

        // Urgent notifications (2nd reminder+) that still need the agent's response
        $urgentNotifications = $notifications->filter(function ($n) {
            return $n->is_urgent
                && ($n->reminder_count ?? 1) >= 2
                && !$n->response
                && $n->is_read == false;
        })->values();

        // Production check counts (GA/QA1/QA2 checked) — read-only, batched (1 query) para sa status progress meter.
        $prodCheckCounts = \App\Services\ProductionCheckCountService::forSales($sales->pluck('id')->all());

        // Team Board Spotlight (Andrew 2026-11-13) — TOP 1 + TOP 3 banner sa /sales/team.
        // Read-only; null kapag naka-off ang leaderboard sa board settings o walang sales pa.
        $teamSpotlight = \App\Services\TeamBoardSpotlightService::standings();

        // Pending Balance per department (Andrew 2026-11-13) — reminder sa ilalim
        // ng floating card: iPrint / Consol / Class na natitirang bayad.
        $pendingBalance = \App\Services\PendingBalanceService::forCurrentUser();

        return view('sales.prototype.agent-dashboard', compact('sales', 'statuses', 'statusLabels', 'departments', 'filters', 'notifications', 'urgentNotifications', 'unreadCount', 'totalPieces', 'totalValue', 'totalCollected', 'totalBalance', 'services', 'verificationCounts', 'prodStageOptions', 'prodStageCounts', 'timeRequestCounts', 'prodCheckCounts', 'teamSpotlight', 'pendingBalance'));
    }

    /**
     * "My Archived" — agent-facing, READ-ONLY list ng mga na-archive na order NA KANYA LANG
     * (sales_agent_id = current user). Walang archive/restore button — CEO/COO lang ang may power
     * na mag-archive/restore. Layunin: para bumaba ang active dashboard list ng agent pero
     * may sariling archive view sila. (Andrew 2026-09-24)
     */
    /**
     * "My Active Jobs" (Andrew 2026-11-26) — text-style list ng mga order na
     * nasa FOR FORMAT / PRINTING / PRESSING / CUTTING / SEWING / QA pa lang.
     * Read-only: display lang, walang binabago sa sale o sa stage.
     */
    public function agentActiveJobs(Request $request)
    {
        $user = auth()->user();
        $stages = ['FOR FORMAT', 'PRINTING', 'PRESSING', 'CUTTING', 'SEWING', 'QA'];

        $query = \App\Models\PrototypeSale::query()
            ->where('sales_agent_id', $user->id)
            ->whereNull('archived_at')
            ->whereIn('production_stage', $stages);

        if ($request->filled('q')) {
            $term = '%' . trim($request->q) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('customer_name', 'like', $term)
                  ->orWhere('sales_number', 'like', $term);
            });
        }

        $sales = $query->orderBy('estimated_completion_date')->orderBy('id')->get([
            'id', 'sales_number', 'customer_name', 'production_stage',
            'estimated_completion_date', 'rescheduled_date', 'services', 'total_amount',
        ]);

        $rows = [];
        foreach ($sales as $s) {
            $qty = 0;
            $svc = is_string($s->services) ? (json_decode($s->services, true) ?: []) : (array) $s->services;
            foreach ($svc as $it) {
                if (!is_array($it)) continue;
                if (isset($it['quantity']) && (int) $it['quantity'] > 0) {
                    $qty += (int) $it['quantity'];
                } else {
                    $qty += (int) ($it['printing']['printQty'] ?? 0);
                }
            }
            $due = $s->rescheduled_date ?: $s->estimated_completion_date;
            $daysLeft = null;
            if ($due) {
                $daysLeft = (int) \Carbon\Carbon::now()->startOfDay()
                    ->diffInDays(\Carbon\Carbon::parse($due)->startOfDay(), false);
            }
            $rows[] = [
                'id' => $s->id,
                'sales_number' => $s->sales_number,
                'customer' => $s->customer_name,
                'stage' => $s->production_stage,
                'qty' => $qty,
                'due' => $due,
                'days_left' => $daysLeft,
                'total' => (float) ($s->total_amount ?? 0),
            ];
        }

        // Text block — kaparehong format ng hinihingi ni Andrew:
        // "SALE-... · 1 pcs — ANDREW - 5 Days due"
        $lines = [];
        foreach ($rows as $i => $r) {
            $dueTxt = 'walang due date';
            if ($r['days_left'] !== null) {
                if ($r['days_left'] < 0) {
                    $dueTxt = abs($r['days_left']) . ' Day(s) overdue';
                } elseif ($r['days_left'] === 0) {
                    $dueTxt = 'Due today';
                } else {
                    $dueTxt = $r['days_left'] . ' Day(s) due';
                }
            }
            $lines[] = ($i + 1) . '. ' . $r['sales_number']
                . ' · ' . $r['qty'] . ' pcs — ' . mb_strtoupper($r['customer'] ?: '-')
                . ' (' . $r['stage'] . ') - ' . $dueTxt;
        }
        $text = implode("\n", $lines);

        return view('sales.prototype.agent-active-jobs', [
            'rows' => $rows,
            'text' => $text,
            'stages' => $stages,
            'search' => (string) $request->q,
        ]);
    }

    /**
     * (2026-11-27, Andrew) Sariling Pending Payment ng agent — read-only.
     * Button nasa /sales/team kahanay ng My Archived / Active Jobs / Production Feedback.
     * Reuse lang ng pendingPayment() logic via the "agent_id" filter, para iisang
     * computation lang ang pinagmumulan ng numero (walang bagong formula).
     */
    public function agentPendingPayment(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Unauthorized access.');
        }
        // (2026-11-27, Andrew) Parehas na gate sa "My Sales Dashboard" — basta na-access
        // niya iyon, may access din siya dito.
        if (!$user->canAccessAgentDashboard()) {
            abort(403, 'Unauthorized access.');
        }

        // Read-only page: pinipilit ang sariling agent_id kahit ano pa ang nasa URL.
        // (2026-12-11, Andrew) Dati "all" lang o "dispatch" — kaya ang pag-click sa
        // "Nasa Production (HOLD → QA)" sa personal pending page ay bumabalik sa
        // dispatch (walang nangyayari). Ngayon: pinapasa ang tamang scope.
        $__reqScope = (string) $request->query('scope');
        // (2026-12-11, Andrew) Ang personal pending page ay naka-limang scope tab pero
        // ganito dati: "all" lang o "dispatch" — kaya ang click sa "Nasa Production
        // (HOLD → QA)" ay bumabalik sa dispatch, parang walang nangyayari.
        // Tinatanggap na ang lahat ng valid na scope ng main page.
        $__validScopes = ['all', 'inprod', 'dispatch', 'hold', 'notlate', 'late', 'replacement'];
        $merged = array_merge($request->query(), [
            'agent_id' => $user->id,
            'scope' => in_array($__reqScope, $__validScopes, true) ? $__reqScope : 'dispatch',
        ]);
        $inner = Request::create($request->path(), 'GET', $merged);

        try {
            $data = app(\App\Http\Controllers\PrototypeSalesController::class)
                ->pendingPayment($inner)
                ->getData();
        } catch (\Throwable $e) {
            // (2026-11-27) Isang sale lang na may sirang data ay hindi dapat mag-500/403
            // sa buong page. I-log ang totoong error para susunod na ma-trace kung sino.
            \Log::error('agentPendingPayment failed for user ' . $user->id . ' (' . $user->name . '): ' . $e->getMessage(), [
                'file' => $e->getFile(), 'line' => $e->getLine(),
            ]);
            $data = [
                'groups' => [], 'running' => ['total' => 0, 'pending' => 0, 'verified' => 0, 'unpaid' => 0],
                'orderCount' => 0, 'agentCount' => 0,
                'kpi' => ['collectible' => 0, 'collectible_orders' => 0, 'pending_verification' => 0],
                'ppText' => 'Walang ma-load.', 'filters' => ['scope' => $merged['scope']],
                'agentOptions' => collect(), 'stageOptions' => collect(), 'rows' => [],
            ];
        }

        // Read-only: walang edit/verify actions dito, at sarili lang ang agent filter.
        // (2026-11-27, Andrew) "mukhang nakikita lahat" — nakikita pala ang COMPANY-WIDE
        // KPI sa itaas. Dito sariling bilang lang ang ipinapakita sa mga KPI card, para
        // walang total ng ibang agent na lumalabas sa page ng isang agent.
        $selfCollectible = 0.0;
        $selfCollectibleOrders = 0;
        $selfPendingVerif = 0.0;
        foreach ($data['groups'] as $g) {
            foreach ($g['rows'] as $row) {
                $selfPendingVerif += (float) ($row['pending'] ?? 0);
                if ((float) ($row['unpaid'] ?? 0) > 0.009) {
                    $selfCollectible += (float) $row['unpaid'];
                    $selfCollectibleOrders++;
                }
            }
        }
        $data['kpi'] = [
            'collectible' => round($selfCollectible, 2),
            'collectible_orders' => $selfCollectibleOrders,
            'pending_verification' => round($selfPendingVerif, 2),
        ];
        $data['agentSelfView'] = true;
        $data['selfAgentName'] = $user->name;
        $data['hasOwnSales'] = $data['orderCount'] > 0 || $data['kpi']['collectible_orders'] > 0;

        return view('sales.prototype.agent-pending-payment', $data);
    }

    public function agentArchived(Request $request)
    {
        $user = auth()->user();
        // (2026-11-27, Andrew) Sinumang nakaka-access ng "My Sales Dashboard" ay dapat
        // may access din sa mga self-service page (My Pending Payment / My Archived /
        // Active Jobs). Iisa na lang ang basehan — walang "Unauthorized" para sa kanila.
        if (!$user->canAccessAgentDashboard()) {
            abort(403, 'Unauthorized access.');
        }

        $query = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->where('sales_agent_id', $user->id)
            ->whereNotNull('archived_at')
            ->orderByDesc('archived_at');

        // Search: customer name or sales number
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', '%' . $search . '%')
                  ->orWhere('sales_number', 'like', '%' . $search . '%');
            });
        }

        $sales = $query->paginate(25)->withQueryString();

        return view('sales.prototype.agent-archived', compact('sales'));
    }

    /**
     * "Action Required" gate page.
     * Ipinapakita ang lahat ng dapat tapusin ng isang sales agent bago siya
     * makapasok sa My Sales Dashboard / Create Sales:
     *  - Urgent notifications na walang sagot
     *  - Open production feedback (kailangang i-acknowledge)
     *  - Active sales na kulang ang File Photo / Approved Sample Color
     * Kapag zero na ang blockers, awtomatikong ibabalik sa dashboard. (Andrew 2026-09-18)
     */
    public function agentActionRequired(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return redirect()->route('login');
        }

        // Non-agents have nothing to clear here.
        if (!$user->isSalesAgent()) {
            return redirect()->route('sales.team.dashboard');
        }

        $blockers = \App\Services\AgentActionService::blockers($user);

        // Cleared na → papasukin na sa dashboard.
        if ($blockers['total'] === 0) {
            return redirect()->route('sales.team.dashboard');
        }

        return view('sales.prototype.action-required', [
            'urgent'   => $blockers['urgent'],
            'feedback' => $blockers['feedback'],
            'missing'  => $blockers['missing'],
            'counts'   => $blockers['counts'],
            'total'    => $blockers['total'],
        ]);
    }

    /**
     * Sales Dashboard — KPIs, trend chart, top products & opportunity table.
     * Agents see their own sales; admins/representatives see everything.
     */
    public function salesDashboard(Request $request)
    {
        $user = auth()->user();
        if (!$user || (!$user->isSalesAgent() && !$user->isSalesRepresentative() && !$user->isAdmin() && !$user->isCoo() && !$user->isCpo() && !$user->isCmo() && !$user->isQa())) {
            abort(403, 'Unauthorized access.');
        }

        $query = \App\Models\PrototypeSale::with(['payments', 'refunds']);

        // Scope: agents/COO/CPO/CMO see only their own sales
        if (($user->isSalesAgent() || $user->isCoo() || $user->isCpo() || $user->isCmo() || $user->isQa()) && !$user->isAdmin()) {
            $query->where('sales_agent_id', $user->id);
        }

        // Filters
        $filters = [
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
            'payment_status' => $request->payment_status,
            'kanban_status' => $request->kanban_status,
            'department' => $request->department,
            'product' => $request->product,
            'production_stage' => $request->production_stage,
        ];

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from . ' 00:00:00');
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to . ' 23:59:59');
        }
        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }
        if ($request->filled('kanban_status')) {
            $query->where('kanban_status', $request->kanban_status);
        }
        if ($request->filled('department')) {
            $query->where('department_name', $request->department);
        }

        // Production stage counts for quick-view chips (computed BEFORE the stage filter
        // narrows the list, so all stage counts stay visible)
        $stageRows = (clone $query)->get(['id', 'production_stage', 'kanban_status']);
        $prodStageCounts = [];
        foreach ($stageRows as $sale) {
            $stage = $sale->production_stage ?: (match ($sale->kanban_status ?? 'new') {
                'new' => 'HOLD',
                'sample_approval' => 'FOR SAMPLE',
                'design' => 'FOR FORMAT',
                'production' => 'PRINTING',
                'quality_check' => 'QA',
                'ready_for_delivery' => 'DISPATCH',
                'delivered' => 'UNPAID',
                'completed' => 'DONE',
                default => 'HOLD',
            });
            $prodStageCounts[$stage] = ($prodStageCounts[$stage] ?? 0) + 1;
        }

        // Production stage filter — matches actual production_stage OR the stage derived from kanban status
        if ($request->filled('production_stage')) {
            $stageFilter = $request->production_stage;
            $stageToKanban = [
                'FOR SAMPLE' => 'sample_approval',
                'FOR APPROVAL' => 'sample_approval',
                'FOR FORMAT' => 'design',
                'PRINTING' => 'design',
                'PRESSING' => 'production',
                'CUTTING' => 'production',
                'SEWING' => 'production',
                'QA' => 'quality_check',
                'HOLD' => 'new',
                'DISPATCH' => 'ready_for_delivery',
                'UNPAID' => 'delivered',
                'DONE' => 'completed',
            ];
            $query->where(function ($q) use ($stageFilter, $stageToKanban) {
                $q->where('production_stage', $stageFilter)
                  ->orWhere(function ($q2) use ($stageFilter, $stageToKanban) {
                      $q2->whereNull('production_stage')
                         ->where('kanban_status', $stageToKanban[$stageFilter] ?? '');
                  });
            });
        }

        $sales = $query->orderBy('created_at', 'desc')->get();

        // ---- KPIs ----
        $totalOrders = $sales->count();
        $totalRevenue = $sales->sum('total_amount');
        $totalBalance = 0;
        $totalCollected = $sales->sum(function ($s) {
            $collected = $s->payments->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])->sum('amount');
            $refunded = $s->refunds->where('refund_status', 'completed')->sum('refund_amount');
            return max($collected - $refunded, 0);
        });
        $totalBalance = $sales->sum(function ($s) {
            $collected = $s->payments->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'])->sum('amount');
            $refunded = $s->refunds->where('refund_status', 'completed')->sum('refund_amount');
            $netCollected = max($collected - $refunded, 0);
            return max((float) $s->total_amount - $netCollected, 0);
        });
        $totalPieces = 0;

        // ---- Product aggregation from services JSON ----
        $productMap = []; // name => ['qty' => int, 'revenue' => float, 'orders' => int, 'type' => string]
        $dailyTrend = []; // 'Y-m-d' => ['revenue' => float, 'orders' => int]

        foreach ($sales as $sale) {
            // Defensive: may mga legacy/test row na NULL ang created_at (hal. TEST-20260906-FB, id 37)
            // — huwag mag-crash sa ->format(); updated_at ang fallback, at laktawan kung wala pa rin. (Andrew 2026-10-09)
            $day = optional($sale->created_at ?? $sale->updated_at)->format('Y-m-d');
            if ($day !== null) {
                if (!isset($dailyTrend[$day])) {
                    $dailyTrend[$day] = ['revenue' => 0, 'orders' => 0];
                }
                $dailyTrend[$day]['revenue'] += (float) $sale->total_amount;
                $dailyTrend[$day]['orders'] += 1;
            }

            $items = $sale->services;
            if (is_string($items)) {
                $items = json_decode($items, true) ?: [];
            }
            $items = is_array($items) ? $items : [];

            foreach ($items as $item) {
                if (!is_array($item)) continue;

                $rawName = $item['name'] ?? ($item['garment']['name'] ?? null);
                if (!$rawName) continue;

                // Group by BASE GARMENT TYPE (e.g. "POLO BUTTON") instead of the full
                // spec/project name — para mag-add up ang parehong product kahit iba ang
                // project name, GSM, o fabric. (Andrew 2026-09-09)
                $sf = $item['sublimationForm'] ?? [];
                $garmentName = trim((string) ($sf['garment']['name'] ?? ''));
                if ($garmentName !== '') {
                    $name = strtoupper($garmentName);
                } else {
                    $spec = \App\Models\PrototypeSale::itemSpecSummary($item);
                    $name = ($spec && $spec !== 'Item') ? $spec : $rawName;
                }

                $qty = (int) ($item['quantity'] ?? 0);
                $unitPrice = (float) ($item['unitPrice'] ?? 0);
                $lineTotal = (float) ($item['totalPrice'] ?? ($unitPrice * $qty));
                $type = $item['productType'] ?? ($item['department'] ?? 'General');

                if (!isset($productMap[$name])) {
                    $productMap[$name] = ['qty' => 0, 'revenue' => 0, 'orders' => 0, 'type' => $type, 'projects' => []];
                }
                $productMap[$name]['qty'] += $qty;
                $productMap[$name]['revenue'] += $lineTotal;
                $productMap[$name]['orders'] += 1;
                if (!in_array($rawName, $productMap[$name]['projects'])) {
                    $productMap[$name]['projects'][] = $rawName;
                }
                $totalPieces += $qty;
            }
        }

        // Sort products by revenue (best sellers first)
        uasort($productMap, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

        // Product name filter (applied after aggregation)
        if ($request->filled('product')) {
            $needle = strtolower(trim($request->product));
            $productMap = array_filter($productMap, fn($p, $n) => str_contains(strtolower($n), $needle), ARRAY_FILTER_USE_BOTH);
        }

        // ---- Shop aggregation (department_name on the sale, fallback to item department) ----
        $shopMap = [];
        foreach ($sales as $sale) {
            $shop = trim((string) ($sale->department_name ?? ''));
            $items = $sale->services;
            if (is_string($items)) {
                $items = json_decode($items, true) ?: [];
            }
            $items = is_array($items) ? $items : [];
            if ($shop === '') {
                foreach ($items as $it) {
                    if (is_array($it) && !empty($it['department'])) {
                        $shop = trim((string) $it['department']);
                        break;
                    }
                }
            }
            if ($shop === '') {
                $shop = 'No Shop';
            }
            if (!isset($shopMap[$shop])) {
                $shopMap[$shop] = ['revenue' => 0, 'orders' => 0, 'pieces' => 0];
            }
            $shopMap[$shop]['revenue'] += (float) $sale->total_amount;
            $shopMap[$shop]['orders'] += 1;
            foreach ($items as $it) {
                if (is_array($it)) {
                    $shopMap[$shop]['pieces'] += (int) ($it['quantity'] ?? 0);
                }
            }
        }
        uasort($shopMap, fn($a, $b) => $b['revenue'] <=> $a['revenue']);
        $shopLabels = array_keys($shopMap);
        $shopRevenue = array_map(fn($s) => round($s['revenue'], 2), array_values($shopMap));
        $shopOrders = array_map(fn($s) => $s['orders'], array_values($shopMap));
        $shopPieces = array_map(fn($s) => $s['pieces'], array_values($shopMap));

        // Distinct shops for the filter dropdown (sale-level + item-level)
        $departments = \DB::table('prototype_sales')
            ->whereNotNull('department_name')
            ->distinct()
            ->orderBy('department_name')
            ->pluck('department_name');
        $itemDepts = collect();
        foreach (\DB::table('prototype_sales')->whereNotNull('services')->get(['services']) as $row) {
            $itms = json_decode($row->services, true) ?: [];
            foreach ((array) $itms as $it) {
                if (is_array($it) && !empty($it['department'])) {
                    $itemDepts->push(trim((string) $it['department']));
                }
            }
        }
        $departments = $departments->merge($itemDepts)->unique()->sort()->values();

        // ---- Chart data ----
        ksort($dailyTrend);

        // Fill gaps between first and last sale date so the trend line is continuous
        if (count($dailyTrend) > 1) {
            $dates = array_keys($dailyTrend);
            $start = \Carbon\Carbon::parse(min($dates));
            $end = \Carbon\Carbon::parse(max($dates));
            if ($start->diffInDays($end) <= 45) {
                for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                    $key = $d->format('Y-m-d');
                    if (!isset($dailyTrend[$key])) {
                        $dailyTrend[$key] = ['revenue' => 0, 'orders' => 0];
                    }
                }
                ksort($dailyTrend);
            }
        }

        $trendLabels = array_keys($dailyTrend);
        $trendRevenue = array_map(fn($d) => round($d['revenue'], 2), array_values($dailyTrend));
        $trendOrders = array_map(fn($d) => $d['orders'], array_values($dailyTrend));

        $topProducts = array_slice($productMap, 0, 10, true);
        $productLabels = array_map(fn($name) => $topProducts[$name]['qty'] . 'x ' . $topProducts[$name]['type'], array_keys($topProducts));
        $productRevenue = array_map(fn($p) => round($p['revenue'], 2), $topProducts);

        // Payment status breakdown for pie chart
        $statusMap = [];
        foreach ($sales as $sale) {
            $st = $sale->payment_status ?: 'pending';
            if (!isset($statusMap[$st])) {
                $statusMap[$st] = 0;
            }
            $statusMap[$st] += (float) $sale->total_amount;
        }
        $paymentLabels = array_keys($statusMap);
        $paymentValues = array_map(fn($v) => round($v, 2), array_values($statusMap));

        $statuses = ['new', 'sample_approval', 'design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed'];
        $statusLabels = [
            'new' => 'New',
            'sample_approval' => 'Sample/Approval',
            'design' => 'Design',
            'production' => 'Production',
            'quality_check' => 'Quality Check',
            'ready_for_delivery' => 'Ready for Delivery',
            'delivered' => 'Delivered',
            'completed' => 'Completed',
        ];

        $prodStageOptions = [
            'HOLD' => 'Hold',
            'FOR SAMPLE' => 'For Sample',
            'FOR APPROVAL' => 'For Approval',
            'FOR FORMAT' => 'For Format',
            'PRINTING' => 'Printing',
            'PRESSING' => 'Pressing',
            'CUTTING' => 'Cutting',
            'SEWING' => 'Sewing',
            'QA' => 'QA',
            'DISPATCH' => 'Dispatched',
            'UNPAID' => 'Delivered (Unpaid)',
            'DONE' => 'Done',
        ];

        return view('sales.prototype.sales-dashboard', compact(
            'sales', 'filters', 'statuses', 'statusLabels',
            'totalOrders', 'totalRevenue', 'totalBalance', 'totalCollected', 'totalPieces',
            'productMap', 'trendLabels', 'trendRevenue', 'trendOrders',
            'topProducts', 'productLabels', 'productRevenue',
            'paymentLabels', 'paymentValues',
            'shopLabels', 'shopRevenue', 'shopOrders', 'shopPieces', 'departments',
            'prodStageCounts', 'prodStageOptions'
        ));
    }

    /**
     * Mark a sale as delayed (agent confirms the item is delayed).
     * The manager order list will then float it to the top with a DELAYED badge.
     */
    public function markDelayed(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Unauthorized access.');
        }

        // Ang MAY-ARI ng sale (sales_agent_id = user) ang pwedeng mag-mark ng delay sa
        // sarili niyang sale — anuman ang role (tugma sa submitTime; pan-fix sa QA/class-scoped
        // owners na 403 dati). (Andrew 2026-10-06)
        $sale = \App\Models\PrototypeSale::where('sales_agent_id', $user->id)->findOrFail($id);

        $sale->is_delayed = true;
        $sale->delayed_at = now();
        // Optional feedback/reason from the agent (customer feedback, reason for delay)
        $feedback = trim((string) $request->input('feedback'));
        if ($feedback !== '') {
            $sale->delay_feedback = $feedback;
            $sale->delay_feedback_updated_at = now();
        }
        $sale->save();

        return response()->json(['success' => true, 'is_delayed' => true]);
    }

    /**
     * Bulk request: manager enables the Set Time button for ALL sales that are
     * due within 1 day (or overdue) across all agents' My Sales dashboards.
     */
    public function requestTimeAll(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->role === 'manager' || $user->isCoo() || $user->isClassScoped())) {
            abort(403, 'Only managers can request times.');
        }

        $query = \App\Models\PrototypeSale::whereNull('deleted_at')
            ->whereNotNull('sales_agent_id')
            ->whereNotNull(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'))
            ->where(\DB::raw('COALESCE(rescheduled_date, estimated_completion_date)'), '<=', now()->addDay())
            ->whereNotIn('kanban_status', ['ready_for_delivery', 'delivered', 'completed']);

        // Dept scope: Class manager → Class; iPrint/Consol manager → sariling dept (Andrew 2026-11-08)
        $__rtDept = $user->scopedDepartmentId();
        if ($__rtDept) {
            $query->where('department_id', $__rtDept);
        }

        $sales = $query->get();
        $count = 0;
        foreach ($sales as $sale) {
            $sale->time_requested_at = now();
            $sale->time_requested_by = $user->id;
            $sale->save();

            // Notify the agent only if there's no pending time_request for this sale
            $already = \App\Models\SaleNotification::where('sale_id', $sale->id)
                ->where('type', 'time_request')
                ->where('to_user_id', $sale->sales_agent_id)
                ->whereNull('response')
                ->exists();
            if (!$already) {
                \App\Models\SaleNotification::create([
                    'sale_id' => $sale->id,
                    'from_user_id' => $user->id,
                    'to_user_id' => $sale->sales_agent_id,
                    'type' => 'time_request',
                    'is_urgent' => true,
                    'reminder_count' => 1,
                    'title' => '⏰ Set needed time: ' . $sale->sales_number,
                    'message' => 'Pakiset kung anong oras kailangan ang project (due within 1 day). I-click ang Set Time sa My Sales.',
                ]);
            }
            $count++;
        }

        return response()->json([
            'success' => true,
            'message' => $count . ' sale(s) enabled for time setting. ✅',
            'count' => $count,
        ]);
    }

    /**
     * Manager requests the sales agent to set a needed-by time for the project.
     * Creates a notification to the agent so they know to set the time in My Sales.
     */
    public function requestTime(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->role === 'manager' || $user->isCoo() || $user->isClassScoped())) {
            abort(403, 'Only managers can request a time.');
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // Dept scope: Class manager → Class; iPrint/Consol manager → sariling dept (Andrew 2026-11-08)
        $__rtDept = $user->scopedDepartmentId();
        if ($__rtDept && (int) $sale->department_id !== $__rtDept) {
            abort(403, 'Unauthorized access.');
        }

        $sale->time_requested_at = now();
        $sale->time_requested_by = $user->id;
        $sale->save();

        // Notify the sales agent (if the sale has one)
        if ($sale->sales_agent_id) {
            \App\Models\SaleNotification::create([
                'sale_id' => $sale->id,
                'from_user_id' => $user->id,
                'to_user_id' => $sale->sales_agent_id,
                'type' => 'time_request',
                'is_urgent' => true,
                'reminder_count' => 1,
                'title' => '⏰ Set needed time: ' . $sale->sales_number,
                'message' => 'Pakiset kung anong oras kailangan ang project. I-click ang Set Time sa My Sales.',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Time request sent to the sales agent. ✅',
        ]);
    }

    /**
     * Sales agent sets the needed-by time for the project (from My Sales).
     */
    public function submitTime(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Unauthorized access.');
        }

        // Ang MAY-ARI ng sale (sales_agent_id = user) ang dapat makapag-set ng oras — anuman
        // ang role (hal. QA/class-scoped na may hawak na sales, gaya ni Mary Ann Villanueva).
        // Dating role-only gate (sales_agent/rep/admin) lang kaya 403 ang mga tulad niya,
        // kahit na hawak niya ang sale at nakikita ang "Set Time" button. (Andrew 2026-10-06)
        $sale = \App\Models\PrototypeSale::where('sales_agent_id', $user->id)->findOrFail($id);

        // Reason/note ay MANDATORY — bawal ang walang reason (Andrew 2026-10-06).
        // Bukod sa 'required', sinisigurado rin na hindi lang whitespace ("   ") ang laman,
        // kung hindi kasi pumapasa ito sa plain 'required' tapos nagiging blangko pagkatapos i-trim.
        $request->validate([
            'needed_by' => 'required|date',
            'time_note' => ['required', 'string', 'max:2000', function ($attribute, $value, $fail) {
                if (trim((string) $value) === '') {
                    $fail('Kailangan ng reason/note bago i-send — bawal ang walang reason.');
                }
            }],
        ]);

        $sale->needed_by = \Carbon\Carbon::parse($request->needed_by);
        $sale->time_note = trim((string) $request->time_note);
        $sale->save();

        // Mark any pending time_request notifications as responded
        \App\Models\SaleNotification::where('sale_id', $sale->id)
            ->where('type', 'time_request')
            ->where('to_user_id', $user->id)
            ->whereNull('response')
            ->update([
                'response' => 'Agent set needed time to ' . $sale->needed_by->format('M d, Y g:i A'),
                'responded_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Needed time saved! ✅',
            'needed_by' => $sale->needed_by->format('M d, Y g:i A'),
            'time_note' => $sale->time_note,
        ]);
    }

    /**
     * "Set Time List" — manager page: lahat ng order na may set na needed time
     * at ang reason/note, at pwedeng i-arrange ng manager (drag-and-drop) depende
     * sa bigat ng dahilan. (Andrew 2026-09-24)
     */
    public function setTimeList(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo())) {
            abort(403, 'Only managers can view the Set Time List.');
        }

        $classScoped = $user->isClassScoped();
        $classDept = $classScoped ? 4 : null;

        $query = \App\Models\PrototypeSale::with(['payments', 'refunds', 'salesAgent'])
            // I-exclude ang NON-active status (cancelled/draft) — tugma sa Manager Order List
            // base filter. Dati, lumalabas pa rin sa Set Time List ang cancelled na may
            // lumang needed_by (hal. SALE-20260912-6AA5149CDD8FB) kahit wala na sa Manager Order List.
            // (Andrew 2026-10-06)
            ->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            // === NEEDED TIME HINDI NA REQUIRED (Andrew 2026-11-14) ===
            // Dati: `whereNotNull('needed_by')` — kaya kahit naka-Prio ang order sa Manager
            // Order List, HINDI ito lumalabas sa Set Time List habang wala pang needed time
            // na nire-request ng agent. Resulta: 13 orders na may Prio 1..15 pero ZERO ang
            // lumalabas sa page (at zero rin sa "⭐ May Prio" filter).
            // Ngayon: kasama ang LAHAT ng naka-Prio mula sa Manager Order List (parehong base
            // filter: active status, hindi archived, hindi SUBCON) kahit walang needed_by.
            // Yung may needed_by, tulad ng dati pa rin — walang binago sa kanila.
            ->where(function ($q) {
                $q->whereNotNull('needed_by')
                  ->orWhereNotNull('priority');
            })
            ->whereNull('archived_at')
            // I-exclude ang mga naka-tag nang SUBCON (subcontracted) — wala na sila sa
            // prod floor kaya hindi na dapat lumabas sa Set Time List. (Andrew 2026-10-23)
            ->where(function ($q) {
                $q->whereNull('production_stage')
                  ->orWhere('production_stage', '<>', 'SUBCON');
            });

        // === Auto-done (Andrew 2026-10-06; pinalawak 2026-10-14) ===
        // Kapag na-tag nang DISPATCH / UNPAID / DONE / HOLD ang order, AWTOMATIKONG
        // nililipat sa Done tab (hindi na lumalabas sa Active). Ito ang mga "tapos na"
        // stages — wala nang natitirang trabaho, kaya hindi na dapat makita sa Set Time List
        // active view. (Andrew 2026-10-14: idagdag ang UNPAID at HOLD.)
        // Active = hindi pa manual-done AT wala sa ['DISPATCH','UNPAID','DONE','HOLD'].
        $activeFilter = function ($q) {
            $q->whereNull('set_time_done_at')
              ->where(function ($q2) {
                  $q2->whereNull('production_stage')
                     ->orWhereNotIn('production_stage', ['DISPATCH', 'UNPAID', 'DONE', 'HOLD']);
              })
              ->where(function ($q2) {
                  $q2->whereNull('kanban_status')
                     ->orWhereNotIn('kanban_status', ['ready_for_delivery', 'delivered', 'completed']);
              });
        };
        // Done = manual-done O kaya na-tag nang DISPATCH/UNPAID/DONE/HOLD.
        $doneFilter = function ($q) {
            $q->where(function ($q2) {
                $q2->whereNotNull('set_time_done_at')
                   ->orWhereIn('production_stage', ['DISPATCH', 'UNPAID', 'DONE', 'HOLD'])
                   ->orWhereIn('kanban_status', ['ready_for_delivery', 'delivered', 'completed']);
            });
        };

        if ($classDept !== null) {
            $query->where('department_id', $classDept);
        }

        // Search: customer o sales #
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', '%' . $search . '%')
                  ->orWhere('sales_number', 'like', '%' . $search . '%');
            });
        }

        // Agent filter (by id — tama ang value na ipinapasa ng dropdown)
        if ($request->filled('agent')) {
            $query->where('sales_agent_id', $request->agent);
        }

        // Department filter
        if ($request->filled('department')) {
            $query->where('department_id', (int) $request->department);
        }

        // Production Status filter (stage label)
        if ($request->filled('status')) {
            $stage = strtoupper(trim($request->status));
            $stageKanbanMap = [
                'HOLD'        => ['new'],
                'FOR SAMPLE'  => ['sample_approval'],
                'FOR FORMAT'  => ['design'],
                'PRESSING'    => ['production'],
                'QA'          => ['quality_check'],
                'DISPATCH'    => ['ready_for_delivery'],
                'UNPAID'      => ['delivered'],
                'DONE'        => ['completed'],
            ];
            $kanbanForStage = $stageKanbanMap[$stage] ?? [];
            $query->where(function ($q) use ($stage, $kanbanForStage) {
                $q->where('production_stage', $stage)
                  ->orWhere(function ($q2) use ($kanbanForStage) {
                      $q2->whereNull('production_stage')->whereIn('kanban_status', $kanbanForStage ?: ['__none__']);
                  });
            });
        }

        // Prio filter (connected na sa Manager Order List na PRIO 1..15 slots):
        // 1 = may Prio, none = wala pang Prio. (Dati: set_time_prio reminder)
        if ($request->filled('prio')) {
            $prio = $request->prio;
            if ($prio === '1') {
                $query->whereNotNull('priority');
            } elseif ($prio === 'none') {
                $query->whereNull('priority');
            }
        }

        // Needed date range
        if ($request->filled('date_from')) {
            $query->whereDate('needed_by', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('needed_by', '<=', $request->date_to);
        }

        // === Set Time List "Done" place (Andrew 2026-09-24) ===
        // Active = wala pang set_time_done_at; Done = may set_time_done_at.
        // HINDI ito nakakaapekto sa Manager Order List / production status.
        $tab = $request->get('tab', 'active') === 'done' ? 'done' : 'active';
        $activeCount = (clone $query)->where($activeFilter)->count();
        $doneCount = (clone $query)->where($doneFilter)->count();
        if ($tab === 'done') {
            $query->where($doneFilter);
        } else {
            $query->where($activeFilter);
        }

        if ($tab === 'done') {
            $sales = $query->orderByDesc('set_time_done_at')->get();
        } else {
        // Sorting — default: Needed date ↑ (chronological; maagang date muna, hindi nahahalo ang susunod na araw; Andrew 2026-10-08)
        $sort = $request->get('sort', 'needed_asc');
        switch ($sort) {
            case 'needed_asc':
                // Inuuna ang naka-Prio (Prio 1..15), tapos ang may needed date, tapos id.
                // Dahil kasama na ngayon ang naka-Prio na walang needed time (Andrew 2026-11-14),
                // kung plain `orderBy('needed_by')` lang, mahuhulog sila sa pinaka-ilalim
                // (NULL = huli sa MySQL ASC) at para bang wala pa rin sila.
                $sales = $query->orderByRaw('priority IS NULL')
                    ->orderBy('priority', 'asc')
                    ->orderBy('needed_by')
                    ->orderBy('id')
                    ->get();
                break;
            case 'needed_desc':
                $sales = $query->orderByDesc('needed_by')->orderBy('id')->get();
                break;
            case 'sales_number':
                $sales = $query->orderBy('sales_number')->get();
                break;
            case 'customer':
                $sales = $query->orderBy('customer_name')->get();
                break;
            case 'agent':
                $sales = $query->orderBy('sales_agent_name')->get();
                break;
            case 'prio':
                $sales = $query->orderByRaw('priority IS NULL')->orderBy('priority', 'asc')->orderBy('needed_by')->get();
                break;
            case 'arrangement':
            default:
                $sales = $query->orderByRaw('priority IS NULL')      // inuuna ang naka-Prio
                    ->orderBy('priority', 'asc')
                    ->orderByRaw('set_time_sort IS NULL')            // ina-arrange muna (may sort), tapos ang wala pa
                    ->orderBy('set_time_sort')
                    ->orderBy('needed_by')
                    ->get();
                break;
        }
        }

        // === Dispatch tagging time (Done tab) — mula production_stage_logs ===
        // Ipinapakita kung kailan (unang beses) na-tag na DISPATCH ang order.
        $dispatchAt = [];
        $saleIdsForLogs = $sales->pluck('id')->all();
        if (!empty($saleIdsForLogs) && \Illuminate\Support\Facades\Schema::hasTable('production_stage_logs')) {
            $logs = \DB::table('production_stage_logs')
                ->whereIn('prototype_sale_id', $saleIdsForLogs)
                ->where('to_stage', 'DISPATCH')
                ->selectRaw('prototype_sale_id, MIN(created_at) as first_at')
                ->groupBy('prototype_sale_id')
                ->get();
            foreach ($logs as $l) {
                $dispatchAt[$l->prototype_sale_id] = $l->first_at;
            }
        }

        // Agents na may set na time (para sa filter dropdown) — id + pangalan
        $agents = \App\Models\PrototypeSale::whereNotNull('needed_by')
            ->whereNull('archived_at')
            ->when($classDept !== null, fn ($q) => $q->where('department_id', $classDept))
            ->whereNotNull('sales_agent_id')
            ->whereNotNull('sales_agent_name')
            ->select('sales_agent_id', 'sales_agent_name')
            ->distinct()
            ->orderBy('sales_agent_name')
            ->get();

        // Departments para sa filter dropdown
        $departments = \App\Models\PrototypeSale::whereNotNull('needed_by')
            ->whereNull('archived_at')
            ->whereNotNull('department_id')
            ->when($classDept !== null, fn ($q) => $q->where('department_id', $classDept))
            ->select('department_id', 'department_name')
            ->distinct()
            ->orderBy('department_name')
            ->get();

        // === Status display (kapareho ng Manager List) ===
        // Para kapag nagpalit ng production status sa Manager List, pareho ang label dito.
        $statusToStage = [
            'new'                => 'HOLD',
            'sample_approval'    => 'FOR SAMPLE',
            'design'             => 'FOR FORMAT',
            'production'         => 'PRESSING',
            'quality_check'      => 'QA',
            'ready_for_delivery' => 'DISPATCH',
            'delivered'          => 'UNPAID',
            'completed'          => 'DONE',
        ];

        // === Prio (connected na sa Manager Order List Prio 1..15) ===
        // Kaparehong scope ng uniqueness check ng Manager List (para tugma ang "Taken" labels).
        $usedPrioQuery = \App\Models\PrototypeSale::whereIn('status', ['confirmed', 'in_production', 'pending', 'completed'])
            ->whereNull('deleted_at')
            ->whereNotNull('priority');
        if ($classScoped) {
            $usedPrioQuery->where('department_id', 4);
        }
        if (!$user->isAdmin() && !$user->isCoo() && !$classScoped) {
            $usedPrioQuery->where('sales_agent_id', $user->id);
        }
        // PER-DEPARTMENT "Taken" map (Andrew 2026-11-08)
        $usedPrioritiesByDept = [];
        foreach ($usedPrioQuery->get(['priority', 'sales_number', 'department_id']) as $__pr) {
            $usedPrioritiesByDept[(int) ($__pr->department_id ?? 0)][(int) $__pr->priority] = $__pr->sales_number;
        }
        $usedPriorities = [];
        $canForcePriority = $user->isManager() || $user->isCoo();
        $priorityMax = 15;

        // === "List as Text" helpers (Andrew 2026-10-09) ===
        // (1) BACKJOB per sale — active backjob comment (main/product/additional slip) O open freebie slip.
        //     Kaparehong detection logic ng backjobList()/DISPATCH-lock, pero boolean per sale lang.
        $stlSaleIds = $sales->pluck('id')->map(fn ($v) => (int) $v)->all();
        $stlBackjobSaleIds = [];
        if (!empty($stlSaleIds)) {
            $bjChecklists = \App\Models\ProductionChecklist::whereIn('sale_id', $stlSaleIds)
                ->where(function ($q) {
                    $q->whereNotNull('ga_notes')->where('ga_notes', '!=', '')
                      ->orWhereNotNull('additional_comments')->where('additional_comments', '!=', '')
                      ->orWhereNotNull('product_comments')->where('product_comments', '!=', '');
                })->get(['sale_id', 'ga_notes', 'additional_comments', 'product_comments']);
            foreach ($bjChecklists as $chk) {
                $sid = (int) $chk->sale_id;
                if (isset($stlBackjobSaleIds[$sid])) continue;
                // Main slip (ga_notes) — any active comment
                foreach ((json_decode($chk->ga_notes ?? '', true) ?: []) as $c) {
                    if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $stlBackjobSaleIds[$sid] = true; break; }
                }
                if (isset($stlBackjobSaleIds[$sid])) continue;
                // Additional + product comments (keyed by item id)
                foreach (['additional_comments', 'product_comments'] as $fld) {
                    $map = json_decode($chk->{$fld} ?? '', true) ?: [];
                    if (!is_array($map)) continue;
                    $hit = false;
                    foreach ($map as $comments) {
                        if (!is_array($comments)) continue;
                        foreach ($comments as $c) {
                            if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $hit = true; break 2; }
                        }
                    }
                    if ($hit) { $stlBackjobSaleIds[$sid] = true; break; }
                }
            }
            // Open freebie slips = backjob din
            foreach (\DB::table('freebie_slips')->whereIn('sale_id', $stlSaleIds)->where('status', 'open')->pluck('sale_id') as $fbid) {
                $stlBackjobSaleIds[(int) $fbid] = true;
            }
        }
        $stlBackjobSaleIds = array_keys($stlBackjobSaleIds);

        // (2) QA1 natitirang piraso — (pcs_total - pcs_done); ipapakita lang kapag > 0.
        //     Mula sa ProductionCheckCountService (sale services = source of truth).
        $stlQa1Remaining = [];
        foreach (\App\Services\ProductionCheckCountService::forSales($stlSaleIds) as $sid => $cc) {
            $rem = (int) ($cc['qa1']['pcs_total'] ?? 0) - (int) ($cc['qa1']['pcs_done'] ?? 0);
            if ($rem > 0) { $stlQa1Remaining[(int) $sid] = $rem; }
        }

        return view('sales.prototype.set-time-list', compact('sales', 'agents', 'departments', 'statusToStage', 'tab', 'activeCount', 'doneCount', 'usedPriorities', 'canForcePriority', 'priorityMax', 'usedPrioritiesByDept', 'dispatchAt', 'stlBackjobSaleIds', 'stlQa1Remaining'));
    }

    /**
     * I-save ang arrangement order ng Set Time List (drag-and-drop).
     * Kinuha ang ordered na listahan ng sale IDs → set_time_sort = position.
     */
    public function setTimeReorder(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only managers can re-arrange the Set Time List.'], 403);
        }

        $order = $request->input('order', []);
        if (!is_array($order) || empty($order)) {
            return response()->json(['success' => false, 'message' => 'Invalid order.'], 422);
        }

        $i = 1;
        foreach ($order as $id) {
            \App\Models\PrototypeSale::where('id', (int) $id)->update(['set_time_sort' => $i]);
            $i++;
        }

        return response()->json(['success' => true, 'message' => 'Arrangement saved. ✅']);
    }

    /**
     * Prio Reminder (SEPARATE sa Manager List) — siguraduhing malinaw:
     * Hindi ito ang unique na Prio 1..15 slots. Simpleng reminder/flag lang:
     * "pinaprio pa ba ni Manager ang order na ito?"
     *   1 = Pinaprio pa, 0 = Hindi na, null = walang sagot.
     */
    public function setTimePrio(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only managers can set the Prio Reminder.'], 403);
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // Class-scoped manager: Class dept lang
        if ($user->isClassScoped() && (int) $sale->department_id !== 4) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $raw = $request->input('set_time_prio');
        if ($raw === null || $raw === '') {
            $sale->set_time_prio = null;
            $sale->set_time_prio_at = null;
            $label = 'Reminder cleared';
        } else {
            $sale->set_time_prio = ((int) $raw) === 1 ? 1 : 0;
            $sale->set_time_prio_at = now();
            $label = $sale->set_time_prio === 1 ? 'Pinaprio pa ✅' : 'Hindi na prio ❌';
        }
        $sale->save();

        return response()->json([
            'success' => true,
            'message' => $label,
            'set_time_prio' => $sale->set_time_prio,
            'set_time_prio_at' => $sale->set_time_prio_at ? $sale->set_time_prio_at->format('M j, Y g:i A') : null,
        ]);
    }

    /**
     * Set Time List "Done" place (Andrew 2026-09-24).
     *
     * done=1 → itago muna sa "Done" tab ng Set Time List (mawawala sa active list).
     * done=0 → i-restore pabalik sa active list (kapag nagkamali ang Manager).
     *
     * HINDI nito ginagalaw ang Manager Order List o production status — hiwalay
     * na flag lang ito (`set_time_done_at`) para sa Set Time List.
     */
    public function setTimeDone(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only managers can mark Set Time List as done.'], 403);
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);

        // Class-scoped manager: Class dept lang
        if ($user->isClassScoped() && (int) $sale->department_id !== 4) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $done = (int) $request->input('done', 1) === 1;
        if ($done) {
            $sale->set_time_done_at = now();
            $sale->set_time_done_by = $user->id;
            $label = 'Naka-Done na — wala na sa active list (nasa Done tab).';
        } else {
            $sale->set_time_done_at = null;
            $sale->set_time_done_by = null;
            $label = 'Na-restore — nasa active list na ulit.';
        }
        $sale->save();

        return response()->json([
            'success' => true,
            'message' => $label,
            'done' => $done,
            'set_time_done_at' => $sale->set_time_done_at ? $sale->set_time_done_at->format('M j, Y g:i A') : null,
        ]);
    }

    /**
     * Delay review page — manager/admin reviews the agent's delay feedback
     * along with the project details.
     */
    public function delayReview($id)
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->role === 'manager' || $user->isCoo() || $user->isClassScoped())) {
            abort(403, 'Only managers can view delay reviews.');
        }

        $sale = \App\Models\PrototypeSale::with(['payments', 'refunds', 'salesAgent'])->findOrFail($id);

        // Class Production Manager: Class department only
        if ($user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Unauthorized access.');
        }

        // Order items breakdown (same pattern as other views)
        $items = [];
        $services = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
        $services = is_array($services) ? $services : [];
        foreach ($services as $s) {
            if (is_string($s)) {
                $items[] = ['name' => $s, 'qty' => 1];
            } elseif (is_array($s)) {
                $items[] = $s;
            }
        }

        // Mockup thumbnail (main cover first)
        $mockups = is_string($sale->mockup_images) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
        $mainMockup = null;
        foreach ($mockups as $m) {
            if (is_array($m) && !empty($m['is_main'])) { $mainMockup = $m; break; }
        }
        if (!$mainMockup && !empty($mockups)) $mainMockup = $mockups[0];
        $mainMockupUrl = is_string($mainMockup) ? $mainMockup : ($mainMockup['url'] ?? '');

        // Stage colors (reuse same map as list view)
        $stageColors = [
            'FOR SAMPLE' => '#6f42c1',
            'FOR APPROVAL' => '#fd7e14',
            'FOR FORMAT' => '#0d6efd',
            'PRINTING' => '#198754',
            'PRESSING' => '#20c997',
            'CUTTING' => '#6c757d',
            'SEWING' => '#dc3545',
            'QA' => '#ffc107',
            'HOLD' => '#6c757d',
            'DISPATCH' => '#0dcaf0',
            'UNPAID' => '#d63384',
            'DONE' => '#198754',
        ];

        // Append-only review history — so every review (who/when/status/notes) is kept
        // and nothing gets overwritten when another manager re-saves (Andrew/CEO 2026-09-14).
        $reviewHistory = \DB::table('prototype_sale_audit_logs')
            ->where('sale_id', $sale->id)
            ->where('action', 'delay_reviewed')
            ->leftJoin('users', 'prototype_sale_audit_logs.user_id', '=', 'users.id')
            ->select('prototype_sale_audit_logs.*', 'users.name as user_name', 'users.position as user_position')
            ->orderBy('prototype_sale_audit_logs.created_at', 'asc')
            ->get();

        return view('sales.prototype.delay-review', compact('sale', 'items', 'mainMockupUrl', 'stageColors', 'reviewHistory'));
    }

    /**
     * Save the manager/COO/CEO review of a delayed sale.
     * Status: acknowledged | resolved | dismissed. Sends a notification to the agent.
     */
    public function submitDelayReview(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->role === 'manager' || $user->isCoo() || $user->isClassScoped())) {
            abort(403, 'Only managers can review delays.');
        }

        $sale = \App\Models\PrototypeSale::findOrFail($id);
        $status = $request->input('delay_review_status');
        if (!in_array($status, ['acknowledged', 'resolved', 'dismissed'])) {
            return back()->with('error', 'Invalid review status.');
        }

        $newNotes = trim((string) $request->input('delay_review_notes'));
        $isFirstReview = empty($sale->delay_review_status);
        $oldStatus = $sale->delay_review_status;
        $oldNotes = $sale->delay_review_notes;

        $sale->delay_review_status = $status;
        // Notes: only overwrite kapag may bagong nilagay — para hindi mabura ang naunang notes.
        if ($newNotes !== '') {
            $sale->delay_review_notes = $newNotes;
        }
        // Preserve the ORIGINAL reviewer attribution; huling re-save = tracked sa Review History.
        if ($isFirstReview) {
            $sale->delay_reviewed_by = $user->id;
            $sale->delay_reviewed_at = now();
        }
        $sale->save();

        // Append a review-history entry (never overwrite a previous review).
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'action' => 'delay_reviewed',
            'description' => 'Delay review: ' . ucfirst($status)
                . (!$isFirstReview ? ' (updated from ' . ucfirst((string) $oldStatus) . ')' : '')
                . ($newNotes !== '' ? ' — ' . $newNotes : ' (walang binagong notes)'),
            'details' => json_encode([
                'status_before' => $oldStatus,
                'status_after' => $status,
                'notes_before' => $oldNotes,
                'notes_after' => $newNotes !== '' ? $newNotes : $oldNotes,
                'first_review' => $isFirstReview,
            ]),
            'created_at' => now(),
        ]);

        // Notify the agent who owns this sale
        if ($sale->sales_agent_id) {
            $statusLabels = ['acknowledged' => 'Acknowledged', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'];
            \App\Models\SaleNotification::create([
                'sale_id' => $sale->id,
                'from_user_id' => $user->id,
                'to_user_id' => $sale->sales_agent_id,
                'type' => 'delay_review',
                'title' => 'Delay reviewed: ' . $statusLabels[$status],
                'message' => $sale->sales_number . ' — ' . $statusLabels[$status] . '. ' . ($sale->delay_review_notes ?: 'Walang notes.') . ' (Reviewer: ' . $user->display_label . ')',
                'is_read' => false,
            ]);
        }

        return back()->with('success', 'Delay review saved — na-notify na ang agent. ✅');
    }

    /**
     * My Delays — compiles ALL delays reported by the logged-in agent,
     * with review status + reviewer feedback so they can quickly see
     * if their delay was acknowledged, resolved, or dismissed.
     */
    public function agentDelays()
    {
        $user = auth()->user();
        if (!$user || !($user->isSalesAgent() || $user->isSalesRepresentative() || $user->isAdmin() || $user->isCoo() || $user->isCpo() || $user->isCmo() || ($user->isGa() && !$user->isExternalGa()) || $user->isQa())) {
            abort(403, 'Unauthorized access.');
        }

        $query = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->where('is_delayed', 1);

        // Agents/COO/CPO/CMO see only their own delays
        if (($user->isSalesAgent() || $user->isSalesRepresentative() || $user->isCoo() || $user->isCpo() || $user->isCmo() || $user->isGa() || $user->isQa()) && !$user->isAdmin()) {
            $query->where('sales_agent_id', $user->id);
        }

        $delays = $query->orderBy('delayed_at', 'desc')->get();

        // Reviewer name cache
        $reviewerNames = [];
        $reviewerIds = $delays->pluck('delay_reviewed_by')->filter()->unique()->values();
        if ($reviewerIds->isNotEmpty()) {
            $reviewerNames = \App\Models\User::whereIn('id', $reviewerIds)->pluck('display_label', 'id')->toArray();
        }

        $statusLabels = [
            'acknowledged' => ['Acknowledged', '#f59e0b'],
            'resolved' => ['Resolved', '#22c55e'],
            'dismissed' => ['Dismissed', '#ef4444'],
        ];

        return view('sales.prototype.agent-delays', compact('delays', 'reviewerNames', 'statusLabels'));
    }

    /**
     * Delay list — all delayed sales in one page (with or without feedback),
     * so managers can review every delay in a single view.
     */
    public function delayList()
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->role === 'manager' || $user->isCoo() || $user->isClassScoped())) {
            abort(403, 'Only managers can view the delay list.');
        }

        // Delays still ON the production floor lang ang binibilang. Kapag na-tag nang
        // DISPATCH (o UNPAID/DONE) — nakalabas na ang order — hindi na delay
        // (Andrew 2026-11-07). Nasa ibaba sila sa "Na-dispatch na" section, hindi
        // binibilang sa stats, at hindi binubura ang history.
        $base = \App\Models\PrototypeSale::with(['payments', 'refunds', 'salesAgent'])
            ->where('is_delayed', 1);

        // Class Production Manager: Class department only
        if ($user->isClassScoped()) {
            $base->where('department_id', 4);
        }

        $query = (clone $base)->notDispatched()
            ->orderByRaw('CASE WHEN delay_feedback IS NOT NULL AND delay_feedback != \'\' THEN 0 ELSE 1 END')
            ->orderBy('delayed_at', 'desc');

        $sales = $query->paginate(100);

        // Na-dispatch na pero flagged pa rin — para may audit trail, hindi counted.
        $dispatchedSales = (clone $base)
            ->whereIn('production_stage', ['DISPATCH', 'UNPAID', 'DONE'])
            ->orderBy('delayed_at', 'desc')
            ->limit(50)
            ->get();

        return view('sales.prototype.delay-list', compact('sales', 'dispatchedSales'));
    }

    /**
     * Backjob List — all sales with ACTIVE (pending) backjob comments from
     * production slips (main slip ga_notes + per-project additional_comments).
     * Looks like the manager order list so managers can see who still needs backjobs.
     */
    public function backjobList()
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->role === 'manager' || $user->isCoo() || $user->isClassScoped() || $user->isTrimmerQa() || $user->isDeptManager() || ($user->isGa() && !$user->isExternalGa()))) {
            abort(403, 'Only managers and GA can view the backjob list.');
        }

        $departmentLabels = [
            1 => "iPrint",
            2 => "Consol",
            3 => "Cinco",
            4 => "Class",
            5 => "MTO",
            6 => "Other",
        ];

        // (admin/board) ay may switcher; ang dept manager (users.department = 'iPrint'
        // o 'Consol') ay naka-lock sa sariling department at walang switcher.
        // Walang ?dept sa URL = 'all' -> eksaktong dating behaviour, walang nabago.
        $deptCodeMap = ['iprint' => 1, 'consol' => 2, 'cinco' => 3, 'class' => 4, 'mto' => 5, 'other' => 6];
        $deptLabels  = ['iprint' => 'iPrint', 'consol' => 'Consol', 'cinco' => 'Cinco', 'class' => 'Class', 'mto' => 'MTO'];
        $userDeptScope = ($user && method_exists($user, 'productionDeptScope')) ? $user->productionDeptScope() : null;
        if ($userDeptScope === null) {
            $allowedDepts = ['iprint', 'consol'];           // switcher options for unrestricted users
        } else {
            $allowedDepts = array_values(array_intersect(array_keys($deptCodeMap), $userDeptScope));
            if (empty($allowedDepts)) { $allowedDepts = ['iprint']; }
        }
        if ($userDeptScope !== null) {
            $activeDept = $allowedDepts[0];                 // locked, walang switcher
        } else {
            $reqDept = strtolower(trim((string) request()->dept));
            $activeDept = in_array($reqDept, $allowedDepts, true) ? $reqDept : 'all';
        }
        $activeDeptId = ($activeDept === 'all') ? null : ($deptCodeMap[$activeDept] ?? null);
        $deptLocked = ($userDeptScope !== null);   // locked dept manager: walang "Overview" option

        // All checklists that have any backjob comments
        $checklists = \App\Models\ProductionChecklist::where(function ($q) {
            $q->whereNotNull('ga_notes')->where('ga_notes', '!=', '')
              ->orWhereNotNull('additional_comments')->where('additional_comments', '!=', '')
              ->orWhereNotNull('product_comments')->where('product_comments', '!=', '');
        })->get();

        // Build one row per ACTIVE backjob comment (not done, not deleted)
        $rows = [];
        // Two-stage backjob (Andrew 2026-10-21): pag na-DONE ng GA, hindi agad nawawala —
        // lumilipat sa QA Verification queue (done && !verified). Pag na-verify ng QA/COO/PM, saka lang fully closed.
        $qaRows = [];
        $mockupCache = [];
        $getMockup = function ($sale) use (&$mockupCache) {
            if (isset($mockupCache[$sale->id])) return $mockupCache[$sale->id];
            $mockups = is_string($sale->mockup_images ?? null) ? json_decode($sale->mockup_images, true) : ($sale->mockup_images ?? []);
            $mainMockup = null;
            if (is_array($mockups)) {
                foreach ($mockups as $m) {
                    if (is_array($m) && !empty($m['is_main'])) { $mainMockup = $m; break; }
                }
                if (!$mainMockup && !empty($mockups)) $mainMockup = $mockups[0];
            }
            $url = $mainMockup ? (is_string($mainMockup) ? $mainMockup : ($mainMockup['url'] ?? '')) : '';
            $mockupCache[$sale->id] = $url;
            return $url;
        };
        foreach ($checklists as $chk) {
            $sale = \DB::table('prototype_sales')->find($chk->sale_id);
            if (!$sale) continue;

            // Class Production Manager: Class department only
            if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
                continue;
            }

            // Main slip comments (ga_notes) — FIFO: isang active row + isang for-QA row kada section
            $mainNotes = [];
            try { $mainNotes = json_decode($chk->ga_notes ?? '', true) ?: []; } catch (\Exception $e) { $mainNotes = []; }
            if (is_array($mainNotes)) {
                $seenActive = false;
                $seenQa = false;
                foreach ($mainNotes as $ci => $c) {
                    if (!is_array($c) || !empty($c['deleted'])) continue;
                    $base = [
                        'sale_id' => $chk->sale_id,
                        'sales_number' => $sale->sales_number,
                        'customer' => $sale->customer_name,
                        'agent' => $sale->sales_agent_name,
                        'department_id' => $sale->department_id,
                        'project' => 'Main Production Slip',
                        'text' => $c['text'] ?? '',
                        'at' => $c['at'] ?? '',
                        'mockup_url' => $getMockup($sale),
                        'priority' => $sale->priority ?? '',
                        'needed_by' => $sale->needed_by ?? '',
                        'section' => 'main',
                        'item_id' => '',
                        'ci' => $ci,
                    ];
                    if (empty($c['done'])) {
                        if ($seenActive) continue;
                        $rows[] = $base + ['done' => false];
                        $seenActive = true;
                    } elseif (empty($c['verified']) && !$seenQa) {
                        $qaRows[] = $base + [
                            'done' => true,
                            'done_by' => $c['done_by'] ?? '',
                            'done_at' => $c['done_at'] ?? '',
                        ];
                        $seenQa = true;
                    }
                }
            }

            // Resolve item id → project name/mockup from sale services (shared by additional & product comments)
            $svcItems = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
            $nameById = [];
            foreach ((array) $svcItems as $svc) {
                if (is_array($svc) && !empty($svc['id'])) {
                    $nameById[(string) $svc['id']] = $svc['name'] ?? 'Additional Project';
                }
            }
            $mockupByItem = [];
            foreach ((array) $svcItems as $svc) {
                if (!is_array($svc) || empty($svc['id'])) continue;
                $sf = $svc['sublimationForm'] ?? [];
                $mock = $sf['mockup'] ?? $sf['mockupData'] ?? $sf['mockupUrl'] ?? null;
                if ($mock) {
                    $mockupByItem[(string) $svc['id']] = is_string($mock) ? $mock : (is_array($mock) && !empty($mock[0]['url']) ? $mock[0]['url'] : '');
                }
            }

            // Per-project comments (additional_comments keyed by item id)
            $addMap = [];
            try { $addMap = json_decode($chk->additional_comments ?? '', true) ?: []; } catch (\Exception $e) { $addMap = []; }
            if (is_array($addMap)) {
                foreach ($addMap as $itemId => $comments) {
                    if (!is_array($comments)) continue;
                    $projName = $nameById[(string) $itemId] ?? 'Additional Project';
                    $projMockup = $mockupByItem[(string) $itemId] ?? $getMockup($sale);
                    $seenActive = false;
                    $seenQa = false;
                    foreach ($comments as $ci => $c) {
                        if (!is_array($c) || !empty($c['deleted'])) continue;
                        $base = [
                            'sale_id' => $chk->sale_id,
                            'sales_number' => $sale->sales_number,
                            'customer' => $sale->customer_name,
                            'agent' => $sale->sales_agent_name,
                            'department_id' => $sale->department_id,
                            'project' => $projName,
                            'text' => $c['text'] ?? '',
                            'at' => $c['at'] ?? '',
                            'mockup_url' => $projMockup,
                            'priority' => $sale->priority ?? '',
                            'needed_by' => $sale->needed_by ?? '',
                            'section' => 'additional',
                            'item_id' => (string) $itemId,
                            'ci' => $ci,
                        ];
                        if (empty($c['done'])) {
                            if ($seenActive) continue;
                            $rows[] = $base + ['done' => false];
                            $seenActive = true;
                        } elseif (empty($c['verified']) && !$seenQa) {
                            $qaRows[] = $base + [
                                'done' => true,
                                'done_by' => $c['done_by'] ?? '',
                                'done_at' => $c['done_at'] ?? '',
                            ];
                            $seenQa = true;
                        }
                    }
                }
            }

            // Per-product comments (product_comments keyed by item id — main production slip)
            $prodMap = [];
            try { $prodMap = json_decode($chk->product_comments ?? '', true) ?: []; } catch (\Exception $e) { $prodMap = []; }
            if (is_array($prodMap) && !empty($prodMap)) {
                foreach ($prodMap as $itemId => $comments) {
                    if (!is_array($comments)) continue;
                    $projName = $nameById[(string) $itemId] ?? 'Main Product';
                    $projMockup = $mockupByItem[(string) $itemId] ?? $getMockup($sale);
                    $seenActive = false;
                    $seenQa = false;
                    foreach ($comments as $ci => $c) {
                        if (!is_array($c) || !empty($c['deleted'])) continue;
                        $base = [
                            'sale_id' => $chk->sale_id,
                            'sales_number' => $sale->sales_number,
                            'customer' => $sale->customer_name,
                            'agent' => $sale->sales_agent_name,
                            'department_id' => $sale->department_id,
                            'project' => $projName,
                            'text' => $c['text'] ?? '',
                            'at' => $c['at'] ?? '',
                            'mockup_url' => $projMockup,
                            'priority' => $sale->priority ?? '',
                            'needed_by' => $sale->needed_by ?? '',
                            'kind' => 'backjob',
                            'section' => 'product',
                            'item_id' => (string) $itemId,
                            'ci' => $ci,
                        ];
                        if (empty($c['done'])) {
                            if ($seenActive) continue;
                            $rows[] = $base + ['done' => false];
                            $seenActive = true;
                        } elseif (empty($c['verified']) && !$seenQa) {
                            $qaRows[] = $base + [
                                'done' => true,
                                'done_by' => $c['done_by'] ?? '',
                                'done_at' => $c['done_at'] ?? '',
                            ];
                            $seenQa = true;
                        }
                    }
                }
            }
        }

        // OPEN FREEBIE SLIPS — approved freebie slips na hindi pa done (hanggang ma-done,
        // naka-display sa backjob list bilang reminder sa production).
        $freebieSlips = \DB::table('freebie_slips')
            ->join('freebie_requests', 'freebie_slips.freebie_request_id', '=', 'freebie_requests.id')
            ->join('prototype_sales', 'freebie_slips.sale_id', '=', 'prototype_sales.id')
            ->where('freebie_slips.status', 'open')
            ->select('freebie_slips.*', 'freebie_requests.requested_by', 'prototype_sales.sales_number',
                'prototype_sales.customer_name', 'prototype_sales.sales_agent_name',
                'prototype_sales.department_id', 'prototype_sales.priority', 'prototype_sales.needed_by')
            ->get();

        foreach ($freebieSlips as $fs) {
            // Class Production Manager: Class department only
            if ($user && $user->isClassScoped() && (int) $fs->department_id !== 4) {
                continue;
            }
            // Skip sales na wala na (cancelled/archived etc. — consistent sa checklists)
            $sale = \DB::table('prototype_sales')->find($fs->sale_id);
            if (!$sale) continue;

            $items = \DB::table('freebie_request_items')
                ->where('freebie_request_id', $fs->freebie_request_id)
                ->get();
            $summary = $items->map(fn($it) => $it->quantity . '× ' . $it->description)->join(', ');
            if ($summary === '') $summary = 'Freebie slip (open)';

            $rows[] = [
                'sale_id' => $fs->sale_id,
                'sales_number' => $fs->sales_number,
                'customer' => $fs->customer_name,
                'agent' => $fs->sales_agent_name,
                'department_id' => $fs->department_id,
                'project' => '🎁 Freebie Slip',
                'text' => $summary,
                'at' => \Carbon\Carbon::parse($fs->created_at)->format('M d, g:i A'),
                'done' => false,
                'mockup_url' => '',
                'priority' => $fs->priority ?? '',
                'needed_by' => $fs->needed_by ?? '',
                'kind' => 'freebie',
            ];
        }

        // Sort: newest backjob comment first
        usort($rows, function ($a, $b) {
            return strcmp($b['at'], $a['at']);
        });

        // For-QA queue: pinakabagong na-done ng GA ang nauuna
        usort($qaRows, function ($a, $b) {
            $ta = strtotime($a['done_at'] ?: $a['at']) ?: 0;
            $tb = strtotime($b['done_at'] ?: $b['at']) ?: 0;
            return $tb <=> $ta;
        });

        // Attach sale created date for display
        foreach ($rows as $i => $r) {
            $s = \DB::table('prototype_sales')->select('created_at', 'status', 'kanban_status')->find($r['sale_id']);
            $rows[$i]['created_at'] = $s->created_at ?? null;
            $rows[$i]['status'] = $s->status ?? '';
            $rows[$i]['kanban_status'] = $s->kanban_status ?? '';
        }

        // ===================== BACKJOB HISTORY (read-only, additive) =====================
        // Simpleng audit trail: sino ang nag-DONE / nag-DELETE ng backjob comment,
        // kailan naidagdag ang comment, at kailan natapos — para may makita ang team sa baba ng page.
        // Hindi ito nagbabago ng anumang data; pagpapakita lang ng existing fields.
        $history = [];
        $userNames = \DB::table('users')->pluck('name', 'id')->all();

        $parseWhen = function ($s) {
            if (!$s) return 0;
            $s = trim((string) $s);
            // comment timestamps: "MM/DD HH:MM"
            if (preg_match('#^(\d{1,2})/(\d{1,2})\s+(\d{1,2}):(\d{2})#', $s, $m)) {
                $ts = mktime((int) $m[3], (int) $m[4], 0, (int) $m[1], (int) $m[2], (int) date('Y'));
                return $ts ?: 0;
            }
            $ts = strtotime($s);
            return $ts ?: 0;
        };

        $pushHist = function ($project, $c) use (&$history, &$chk, &$sale, $parseWhen) {
            if (!is_array($c)) return;
            $isDone = !empty($c['done']);
            $isDel = !empty($c['deleted']);
            if (!$isDone && !$isDel) return;
            $when = $isDel ? ($c['deleted_at'] ?? '') : ($c['done_at'] ?? '');
            $by = $isDel ? ($c['deleted_by'] ?? '') : ($c['done_by'] ?? '');
            $history[] = [
                'sale_id' => $chk->sale_id,
                'sales_number' => $sale->sales_number,
                'customer' => $sale->customer_name,
                'agent' => $sale->sales_agent_name,
                'department_id' => $sale->department_id,
                'project' => $project,
                'text' => $c['text'] ?? '',
                'added_at' => $c['at'] ?? '',
                'action' => $isDel ? 'deleted' : 'done',
                'by' => $by ?: '—',
                'verified_by' => !empty($c['verified_by']) ? $c['verified_by'] : '',
                'verified_at' => !empty($c['verified_at']) ? $c['verified_at'] : '',
                'at' => $when ?: ($c['at'] ?? ''),
                'sort_ts' => $parseWhen($when ?: ($c['at'] ?? '')),
            ];
        };

        foreach ($checklists as $chk) {
            $sale = \DB::table('prototype_sales')->find($chk->sale_id);
            if (!$sale) continue;
            if ($activeDeptId && (int) $sale->department_id !== $activeDeptId) continue;

            $svcItemsH = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
            $nameByIdH = [];
            foreach ((array) $svcItemsH as $svc) {
                if (is_array($svc) && !empty($svc['id'])) {
                    $nameByIdH[(string) $svc['id']] = $svc['name'] ?? 'Project';
                }
            }

            // Main slip (ga_notes)
            $mainNotes = [];
            try { $mainNotes = json_decode($chk->ga_notes ?? '', true) ?: []; } catch (\Exception $e) { $mainNotes = []; }
            foreach ((array) $mainNotes as $c) { $pushHist('Main Production Slip', $c); }

            // Per-project (additional_comments)
            $addMap = [];
            try { $addMap = json_decode($chk->additional_comments ?? '', true) ?: []; } catch (\Exception $e) { $addMap = []; }
            foreach ((array) $addMap as $itemId => $comments) {
                $pn = $nameByIdH[(string) $itemId] ?? 'Additional Project';
                foreach ((array) $comments as $c) { $pushHist($pn, $c); }
            }

            // Per-product (product_comments)
            $prodMap = [];
            try { $prodMap = json_decode($chk->product_comments ?? '', true) ?: []; } catch (\Exception $e) { $prodMap = []; }
            foreach ((array) $prodMap as $itemId => $comments) {
                $pn = $nameByIdH[(string) $itemId] ?? 'Main Product';
                foreach ((array) $comments as $c) { $pushHist($pn, $c); }
            }
        }

        // Freebie slips na na-DONE na
        $doneSlips = \DB::table('freebie_slips')
            ->join('prototype_sales', 'freebie_slips.sale_id', '=', 'prototype_sales.id')
            ->where('freebie_slips.status', 'done')
            ->select('freebie_slips.*', 'prototype_sales.sales_number', 'prototype_sales.customer_name',
                'prototype_sales.sales_agent_name', 'prototype_sales.department_id')
            ->get();
        foreach ($doneSlips as $fs) {
            if ($user && $user->isClassScoped() && (int) $fs->department_id !== 4) continue;
            $history[] = [
                'sale_id' => $fs->sale_id,
                'sales_number' => $fs->sales_number,
                'customer' => $fs->customer_name,
                'agent' => $fs->sales_agent_name,
                'department_id' => $fs->department_id,
                'project' => '🎁 Freebie Slip',
                'text' => 'Freebie slip completed',
                'added_at' => $fs->created_at ? \Carbon\Carbon::parse($fs->created_at)->format('m/d H:i') : '',
                'action' => 'done',
                'by' => $userNames[$fs->done_by] ?? '—',
                'at' => $fs->done_at ? \Carbon\Carbon::parse($fs->done_at)->format('m/d H:i') : '',
                'sort_ts' => $fs->done_at ? \Carbon\Carbon::parse($fs->done_at)->timestamp : 0,
            ];
        }

        // Pinakabago muna
        usort($history, function ($a, $b) { return $b['sort_ts'] <=> $a['sort_ts']; });
        $history = array_slice($history, 0, 500);

        return view('sales.prototype.backjob-list', compact('rows', 'qaRows', 'departmentLabels', 'history'));
    }

    /**
     * Stage 2 ng backjob — VERIFY (Andrew 2026-10-21).
     * Pag na-DONE ng GA ang backjob comment, lumilipat ito sa QA Verification queue.
     * Sino ang pwedeng mag-verify: QA, CEO/COO, Prod Manager (at admin/manager).
     * Kapag na-verify na → fully closed: wala na sa Backjob List at QA List, nasa History na.
     * Additive lang: bagong JSON keys (verified / verified_by / verified_at), walang schema change.
     */
    public function verifyBackjob(Request $request)
    {
        $user = auth()->user();
        $canVerify = $user && (
            $user->isAdmin()
            || $user->isCoo()
            || $user->isProdManager()
            || $user->isQa()
            || $user->isTrimmerQa()
            || $user->role === 'manager'
        );
        if (!$canVerify) {
            abort(403, 'QA, CEO/COO, o Production Manager lang ang pwedeng mag-verify ng backjob.');
        }

        $saleId = (int) $request->input('sale_id');
        $section = (string) $request->input('section');
        $itemId = (string) $request->input('item_id', '');
        $ci = (int) $request->input('ci', -1);

        $sale = \DB::table('prototype_sales')->find($saleId);
        if (!$sale) {
            abort(404);
        }
        if ($user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Class department only.');
        }

        $chk = \App\Models\ProductionChecklist::where('sale_id', $saleId)->first();
        if (!$chk) {
            return back()->with('error', 'Walang production checklist ang order na ito.');
        }

        $decode = function ($raw) {
            try { return json_decode($raw ?? '', true) ?: []; } catch (\Exception $e) { return []; }
        };

        $arr = [];
        if ($section === 'main') {
            $arr = $decode($chk->ga_notes);
        } elseif ($section === 'additional') {
            $map = $decode($chk->additional_comments);
            $arr = is_array($map) ? ($map[$itemId] ?? []) : [];
        } elseif ($section === 'product') {
            $map = $decode($chk->product_comments);
            $arr = is_array($map) ? ($map[$itemId] ?? []) : [];
        } else {
            return back()->with('error', 'Invalid section.');
        }

        if (!isset($arr[$ci]) || !is_array($arr[$ci])) {
            return back()->with('error', 'Hindi mahanap ang backjob comment (nabago na siguro — refresh lang).');
        }
        // Guard: kung iba na ang comment sa index na ito (may nagdagdag/nagbago), huwag i-verify.
        $sentAt = (string) $request->input('at', '');
        if ($sentAt !== '' && (string) ($arr[$ci]['at'] ?? '') !== $sentAt) {
            return back()->with('error', 'Nagbago ang listahan — refresh at ulitin ang verify.');
        }
        if (!empty($arr[$ci]['deleted'])) {
            return back()->with('error', 'Deleted na ang comment na ito.');
        }
        if (empty($arr[$ci]['done'])) {
            return back()->with('error', 'Hindi pa na-done ng GA ang backjob na ito — wala pa sa QA queue.');
        }
        if (!empty($arr[$ci]['verified'])) {
            return back()->with('success', 'Verified na ito dati — closed na.');
        }

        $arr[$ci]['verified'] = true;
        $arr[$ci]['verified_by'] = $user->name;
        $arr[$ci]['verified_at'] = now()->format('m/d H:i');

        if ($section === 'main') {
            $chk->ga_notes = json_encode(array_values($arr));
        } elseif ($section === 'additional') {
            $map = $decode($chk->additional_comments);
            $map[$itemId] = array_values($arr);
            $chk->additional_comments = json_encode($map);
        } else {
            $map = $decode($chk->product_comments);
            $map[$itemId] = array_values($arr);
            $chk->product_comments = json_encode($map);
        }
        $chk->save();

        // Audit trail — additive, read-only sa History section
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $saleId,
            'user_id' => $user->id,
            'action' => 'backjob_verified',
            'description' => 'Backjob verified (QA stage): ' . ($arr[$ci]['text'] ?? '')
                . ' — GA done by ' . ($arr[$ci]['done_by'] ?? '?') . ', verified by ' . $user->name,
            'details' => json_encode([
                'section' => $section,
                'item_id' => $itemId,
                'index' => $ci,
                'done_by' => $arr[$ci]['done_by'] ?? null,
                'done_at' => $arr[$ci]['done_at'] ?? null,
            ]),
            'created_at' => now(),
        ]);

        return back()->with('success', 'Backjob verified — fully closed na. ✅');
    }

    /**
     * Production Dashboard — live Class production overview.
     * Pulls together manager-list, kanban, calendar, delay, backjob & feedback data
     * for the Production (Class) dashboard. Prod managers see Class only.
     */
    public function productionDashboard(Request $request)
    {
        $user = auth()->user();

        // ---- Department dashboard scope (Andrew 2026-11-08) ----
        // iPrint at Consol ay may sariling production dashboard. Ang unrestricted user
        // (admin/board) ay may switcher; ang dept manager (users.department = 'iPrint'
        // o 'Consol') ay naka-lock sa sariling department at walang switcher.
        // Walang ?dept sa URL = 'all' -> eksaktong dating behaviour, walang nabago.
        $deptCodeMap = ['iprint' => 1, 'consol' => 2, 'cinco' => 3, 'class' => 4, 'mto' => 5, 'other' => 6];
        $deptLabels  = ['iprint' => 'iPrint', 'consol' => 'Consol', 'cinco' => 'Cinco', 'class' => 'Class', 'mto' => 'MTO'];
        $userDeptScope = ($user && method_exists($user, 'productionDeptScope')) ? $user->productionDeptScope() : null;
        if ($userDeptScope === null) {
            $allowedDepts = ['iprint', 'consol', 'class'];
        } else {
            $allowedDepts = array_values(array_intersect(array_keys($deptCodeMap), $userDeptScope));
            if (empty($allowedDepts)) { $allowedDepts = ['iprint']; }
        }
        if ($userDeptScope !== null) {
            $activeDept = $allowedDepts[0];
        } else {
            $reqDept = strtolower(trim((string) $request->dept));
            $activeDept = in_array($reqDept, $allowedDepts, true) ? $reqDept : 'all';
        }
        $activeDeptId = ($activeDept === 'all') ? null : ($deptCodeMap[$activeDept] ?? null);
        $deptLocked = ($userDeptScope !== null);

        // ---- Filters (date range, kanban status, search, archived) ----
        $filters = [
            'date_from' => $request->date_from ?? '',
            'date_to'   => $request->date_to ?? '',
            'kanban'    => $request->kanban ?? '',
            'search'    => trim($request->search ?? ''),
            // ARCHIVED FILTER (Andrew 2026-09-18): this dashboard is a REPORT — by default
            // it INCLUDES archived projects so totals stay complete (hindi bumababa ang
            // numbers kapag may na-archive). Toggle to view active-only or archived-only.
            'archived'  => in_array($request->archived, ['active', 'archived'], true) ? $request->archived : 'all',
        ];

        // Scope: Prod Manager → Class only; Admin/COO/Manager → all departments.
        // $archivedMode: 'all' (default, include archived) | 'active' | 'archived'.
        $deptFilter = function ($q, $archivedMode = null) use ($user, $filters, $activeDeptId) {
            $arch = $archivedMode ?? ($filters['archived'] ?? 'all');
            $q->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed']);
            if ($arch === 'active') {
                $q->whereNull('archived_at');
            } elseif ($arch === 'archived') {
                $q->whereNotNull('archived_at');
            }
            if ($user && $user->isClassScoped()) {
                $q->where('department_id', 4);
            }
            // Active department dashboard (iPrint / Consol switcher)
            if ($activeDeptId) {
                $q->where('department_id', $activeDeptId);
            }
            if (!empty($filters['date_from'])) {
                $q->where('created_at', '>=', $filters['date_from'] . ' 00:00:00');
            }
            if (!empty($filters['date_to'])) {
                $q->where('created_at', '<=', $filters['date_to'] . ' 23:59:59');
            }
            if (!empty($filters['kanban'])) {
                $q->where('kanban_status', $filters['kanban']);
            }
            if (!empty($filters['search'])) {
                $q->where(function ($sq) use ($filters) {
                    $sq->where('sales_number', 'like', '%' . $filters['search'] . '%')
                       ->orWhere('customer_name', 'like', '%' . $filters['search'] . '%')
                       ->orWhere('sales_agent_name', 'like', '%' . $filters['search'] . '%');
                });
            }
        };

        // ---- KPI: total orders & revenue (same scope as manager list) ----
        $kpiQuery = \App\Models\PrototypeSale::query();
        $deptFilter($kpiQuery);
        $kpiSales = $kpiQuery->get(['id', 'total_amount', 'created_at', 'services']);
        $totalOrders = $kpiSales->count();
        $totalRevenue = $kpiSales->sum('total_amount');

        // ---- TOTAL PCS (Andrew 2026-12-28) ----
        // Kaparehong rule ng released/formatted/printed pcs: suma ng `quantity` sa services JSON.
        $pcsOfSale = function ($services) {
            if (is_string($services)) { $services = json_decode($services, true) ?: []; }
            if (!is_array($services)) { return 0; }
            $n = 0;
            foreach ($services as $one) { if (is_array($one)) { $n += (int) ($one['quantity'] ?? 0); } }
            return $n;
        };
        $totalPcs = 0;
        foreach ($kpiSales as $ks) { $totalPcs += $pcsOfSale($ks->services); }

        // ---- Period comparison (Andrew 2026-12-26) ----
        // Base: kapag may date filter (date_from/date_to) -> yun ang "kasalukuyang panahon",
        // at ang ihahambing ay ang KAPAREHONG haba bago nito (previous period).
        // Kapag walang date filter -> last 7 days vs the 7 days before that.
        // Read-only; parehong scope sa KPI (dept switcher / class-scope).
        $scopeOnly = function ($q) use ($user, $activeDeptId) {
            $q->whereIn('status', ['confirmed', 'in_production', 'pending', 'completed']);
            if ($user && $user->isClassScoped()) {
                $q->where('department_id', 4);
            }
            if ($activeDeptId) {
                $q->where('department_id', $activeDeptId);
            }
        };

        // Current window
        $hasFrom = !empty($filters['date_from']);
        $hasTo   = !empty($filters['date_to']);
        if ($hasFrom || $hasTo) {
            $curStart = $hasFrom
                ? \Illuminate\Support\Carbon::parse($filters['date_from'])->startOfDay()
                : \Illuminate\Support\Carbon::parse($filters['date_to'])->subDays(6)->startOfDay();
            $curEnd = $hasTo
                ? \Illuminate\Support\Carbon::parse($filters['date_to'])->endOfDay()
                : now()->endOfDay();
            if ($curEnd->lt($curStart)) { $curEnd = $curStart->copy()->endOfDay(); }
            $periodLabel = 'date filter';
        } else {
            $curStart = now()->subDays(6)->startOfDay();   // rolling last 7 days
            $curEnd   = now()->endOfDay();
            $periodLabel = '7d';
        }
        // Bilang ng ARAW sa current window (integer!). Dati float ang diffInDays (+1) at
        // humahaba ng isang araw ang previous window (Dec 16–27 vs Dec 03–15 = 13 araw).
        $periodDays = max((int) $curStart->diffInDays($curEnd->copy()->startOfDay()) + 1, 1);
        // Previous window: same length, immediately before the current one.
        $prevEnd   = $curStart->copy()->subDay()->endOfDay();
        $prevStart = $prevEnd->copy()->subDays($periodDays - 1)->startOfDay();
        $prevLabel = $prevStart->format('M d') . '–' . $prevEnd->format('M d');

        // Percent change helper. Kapag walang previous value: null (walang "%", huwag mag-imbento).
        $pctChange = function ($current, $previous) {
            if ($previous == 0) {
                return ($current > 0) ? null : 0;
            }
            return (int) round((($current - $previous) / $previous) * 100);
        };
        // Build a delta descriptor for one flow metric.
        $mkDelta = function ($cur, $prev, $isMoney = false) use ($pctChange) {
            $pct = $pctChange($cur, $prev);
            return [
                'cur' => $isMoney ? round($cur, 2) : (int) $cur,
                'prev' => $isMoney ? round($prev, 2) : (int) $prev,
                'pct' => $pct,
                'no_baseline' => ($prev == 0 && $cur > 0),
            ];
        };

        // Read-only sales in both windows (same scope) — isang query para sa orders/revenue.
        $cmpQuery = \App\Models\PrototypeSale::query();
        $scopeOnly($cmpQuery);
        $cmpSales = $cmpQuery->where('created_at', '>=', $prevStart)
            ->where('created_at', '<=', $curEnd)
            ->get(['id', 'total_amount', 'created_at', 'services']);
        $curOrders = 0; $curRevenue = 0.0; $prevOrders = 0; $prevRevenue = 0.0;
        $curPcs = 0; $prevPcs = 0;
        foreach ($cmpSales as $cs) {
            $t = $cs->created_at;
            if (!$t) continue;
            if ($t->gte($curStart) && $t->lte($curEnd)) {
                $curOrders++; $curRevenue += (float) $cs->total_amount;
                $curPcs += $pcsOfSale($cs->services);
            } elseif ($t->gte($prevStart) && $t->lte($prevEnd)) {
                $prevOrders++; $prevRevenue += (float) $cs->total_amount;
                $prevPcs += $pcsOfSale($cs->services);
            }
        }
        $diffOrders  = $mkDelta($curOrders, $prevOrders);
        $diffRevenue = $mkDelta($curRevenue, $prevRevenue, true);
        $diffPcs     = $mkDelta($curPcs, $prevPcs);

        // Pending requests (manager-only) — same windows.
        $diffPendingReqs = null;

        // ---- Archived count (report badge — ilan ang archived sa scope) ----
        $archivedCountQuery = \App\Models\PrototypeSale::query();
        $deptFilter($archivedCountQuery, 'archived');
        $archivedCount = $archivedCountQuery->count();

        // ---- Money KPIs: pa-sisingilin (remaining balance) + pending verification amount (same scope as above) ----
        $moneyScope = \App\Models\PrototypeSale::query();
        $deptFilter($moneyScope);
        $moneySales = $moneyScope->get(['id', 'total_amount', 'deposit_paid', 'payment_status', 'review_settled_amount']);
        $moneySaleIds = $moneySales->pluck('id');
        $verifiedStatuses = ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified'];

        $paidBySale = collect();
        $pendingBySale = collect();
        $refundedBySale = collect();
        $salesWithPayments = collect();
        if ($moneySaleIds->isNotEmpty()) {
            $paidBySale = \DB::table('prototype_payments')
                ->whereIn('prototype_sale_id', $moneySaleIds)
                ->whereIn('payment_status', $verifiedStatuses)
                ->groupBy('prototype_sale_id')
                ->selectRaw('prototype_sale_id, SUM(amount) as amt')
                ->pluck('amt', 'prototype_sale_id');

            $pendingBySale = \DB::table('prototype_payments')
                ->whereIn('prototype_sale_id', $moneySaleIds)
                ->where('payment_status', 'pending')
                ->groupBy('prototype_sale_id')
                ->selectRaw('prototype_sale_id, SUM(amount) as amt')
                ->pluck('amt', 'prototype_sale_id');

            $refundedBySale = \DB::table('prototype_refunds')
                ->whereIn('prototype_sale_id', $moneySaleIds)
                ->where('refund_status', 'completed')
                ->groupBy('prototype_sale_id')
                ->selectRaw('prototype_sale_id, SUM(refund_amount) as amt')
                ->pluck('amt', 'prototype_sale_id');

            $salesWithPayments = \DB::table('prototype_payments')
                ->whereIn('prototype_sale_id', $moneySaleIds)
                ->distinct()
                ->pluck('prototype_sale_id');
        }

        $totalCollectible = 0.0;
        $totalPaidAmount = 0.0;
        $pendingVerificationAmount = 0.0;
        $collectibleOrders = 0;
        foreach ($moneySales as $ms) {
            // Legacy fallback: no payment records yet → deposit_paid counts as paid (mirrors getTotalPaidAttribute)
            $paid = $salesWithPayments->contains($ms->id)
                ? (float) ($paidBySale[$ms->id] ?? 0)
                : (float) ($ms->deposit_paid ?? 0);
            $refunded = (float) ($refundedBySale[$ms->id] ?? 0);
            $netPaid = max($paid - $refunded, 0);
            $totalPaidAmount += $netPaid;
            // review_settled_amount = accepted close-out (EWT/tax/deduction) → settled/written-off,
            // hindi na dapat sisingilin. Align sa PrototypeSale::balance_due_computed (Board page).
            $due = max((float) $ms->total_amount - $netPaid - (float) ($ms->review_settled_amount ?? 0), 0);
            if ($due > 0.009) {
                $totalCollectible += $due;
                $collectibleOrders++;
            }
            // Pending verification: pending payment rows, + legacy initial deposits na wala pang payment record
            if ($salesWithPayments->contains($ms->id)) {
                $pendingVerificationAmount += (float) ($pendingBySale[$ms->id] ?? 0);
            } elseif ((float) ($ms->deposit_paid ?? 0) > 0 && in_array($ms->payment_status, ['pending', null], true)) {
                $pendingVerificationAmount += (float) $ms->deposit_paid;
            }
        }
        $totalCollectible = round($totalCollectible, 2);
        $totalPaidAmount = round($totalPaidAmount, 2);
        $pendingVerificationAmount = round($pendingVerificationAmount, 2);

        // ---- Kanban status counts ----
        $kanbanOrder = ['new', 'sample_approval', 'design', 'production', 'quality_check', 'ready_for_delivery', 'delivered', 'completed'];
        $kanbanLabels = [
            'new'                => 'New',
            'sample_approval'    => 'Sample/Approval',
            'design'             => 'Design',
            'production'         => 'Production',
            'quality_check'      => 'Quality Check',
            'ready_for_delivery' => 'Ready for Delivery',
            'delivered'          => 'Delivered',
            'completed'          => 'Completed',
        ];
        $kanbanCounts = [];
        foreach ($kanbanOrder as $k) { $kanbanCounts[$k] = 0; }
        $kbQuery = \App\Models\PrototypeSale::query();
        $deptFilter($kbQuery);
        foreach ($kbQuery->get(['kanban_status'])->groupBy('kanban_status') as $k => $grp) {
            if (isset($kanbanCounts[$k])) $kanbanCounts[$k] = $grp->count();
        }
        $kanbanTotal = array_sum($kanbanCounts);

        // ---- Production stages (same map as manager list) ----
        // Andrew 2026-11-13: department-aware na. Ang iPrint/Consol ay may SARILING print flow
        // (sample print -> stock prep -> printing -> pressing -> dispatch) at hindi pareho sa
        // Class garment flow (cutting/sewing/QA). Kapag Class o all ang view, dating map pa rin.
        $isPrintDept = in_array($activeDept, ['iprint', 'consol'], true);
        $stageLabels = $isPrintDept
            ? [
                'FOR SAMPLE'        => 'Sample Print',
                'SAMPLE PRINT MUNA' => 'Sample Print',
                'FOR APPROVAL'      => 'For Approval',
                'STOCK PREPARATION' => 'Stock Preparation',
                'PRINTING'          => 'Printing',
                'FOR FORMAT'        => 'For Format',
                'PRESSING'          => 'Pressing',
                'CUTTING'           => 'Cutting',
                'SEWING'            => 'Sewing',
                'QA'                => 'Quality Check',
                'HOLD'              => 'Hold',
                'DISPATCH'          => 'Ready for Delivery',
                'UNPAID'            => 'Delivered',
                'DONE'              => 'Completed',
            ]
            : [
                'FOR SAMPLE'        => 'Sample/Approval',
                'SAMPLE PRINT MUNA' => 'Sample Print',
                'FOR APPROVAL'      => 'Sample/Approval',
                'STOCK PREPARATION' => 'Stock Preparation',
                'FOR FORMAT'        => 'Design',
                'PRINTING'          => 'Design',
                'PRESSING'          => 'Production',
                'CUTTING'           => 'Production',
                'SEWING'            => 'Production',
                'SUBCON'            => 'Subcon',
                'QA'                => 'Quality Check',
                'HOLD'              => 'Hold',
                'DISPATCH'          => 'Ready for Delivery',
                'UNPAID'            => 'Delivered',
                'DONE'              => 'Completed',
            ];
        $stageCounts = [];
        $stageQuery = \App\Models\PrototypeSale::query();
        $deptFilter($stageQuery);
        foreach ($stageQuery->get(['production_stage'])->groupBy('production_stage') as $st => $grp) {
            $label = $stageLabels[$st] ?? ($st ?: 'No Stage');
            $stageCounts[$label] = ($stageCounts[$label] ?? 0) + $grp->count();
        }
        arsort($stageCounts);

        // ---- Delayed count ----
        $delayedQuery = \App\Models\PrototypeSale::query();
        $deptFilter($delayedQuery);
        $delayedCount = $delayedQuery->where('is_delayed', 1)->count();

        // ---- Priority count ----
        $prioQuery = \App\Models\PrototypeSale::query();
        $deptFilter($prioQuery);
        $prioCount = $prioQuery->whereNotNull('priority')->where('priority', '>', 0)->count();

        // ---- Needed-by / due soon (calendar data) ----
        $dueQuery = \App\Models\PrototypeSale::query();
        $deptFilter($dueQuery);
        $dueSales = $dueQuery->whereNotNull('needed_by')
            ->orderBy('needed_by', 'asc')
            ->get(['id', 'sales_number', 'customer_name', 'needed_by', 'kanban_status', 'priority', 'is_delayed']);
        $upcomingDue = $dueSales->filter(fn ($s) => $s->needed_by >= now()->startOfDay())->take(8);
        $overdueDue = $dueSales->filter(fn ($s) => $s->needed_by < now()->startOfDay());
        $dueCount = $dueSales->count();

        // ---- Open production feedbacks (not yet resolved: open + acknowledged) ----
        $fbQuery = \DB::table('production_feedbacks')->whereIn('status', ['open', 'acknowledged']);
        if ($activeDeptId) {
            $fbQuery->whereIn('sale_id', \DB::table('prototype_sales')->where('department_id', $activeDeptId)->pluck('id'));
        }
        $openFeedbackCount = $fbQuery->count();

        // ---- Active backjobs (pending comments) ----
        $checklists = \App\Models\ProductionChecklist::where(function ($q) {
            $q->whereNotNull('ga_notes')->where('ga_notes', '!=', '')
              ->orWhereNotNull('additional_comments')->where('additional_comments', '!=', '')
              ->orWhereNotNull('product_comments')->where('product_comments', '!=', '');
        })->get();
        $backjobCount = 0;
        foreach ($checklists as $chk) {
            $sale = \DB::table('prototype_sales')->select('department_id')->find($chk->sale_id);
            if (!$sale) continue;
            if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) continue;
            $active = 0;
            $mainNotes = json_decode($chk->ga_notes ?? '', true) ?: [];
            foreach ((array) $mainNotes as $c) {
                if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $active++; break; }
            }
            if (!$active) {
                $addMap = json_decode($chk->additional_comments ?? '', true) ?: [];
                foreach ((array) $addMap as $comments) {
                    foreach ((array) $comments as $c) {
                        if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $active++; break; }
                    }
                    if ($active) break;
                }
            }
            if (!$active) {
                $prodMap = json_decode($chk->product_comments ?? '', true) ?: [];
                foreach ((array) $prodMap as $comments) {
                    foreach ((array) $comments as $c) {
                        if (is_array($c) && empty($c['deleted']) && (empty($c['done']) || empty($c['verified']))) { $active++; break; }
                    }
                    if ($active) break;
                }
            }
            $backjobCount += $active;
        }

        // 🎁 Open freebie slips count (consistent sa backjobList rows)
        $fbSlipQ = \DB::table('freebie_slips')
            ->join('prototype_sales', 'freebie_slips.sale_id', '=', 'prototype_sales.id')
            ->where('freebie_slips.status', 'open');
        if ($activeDeptId) {
            $fbSlipQ->where('prototype_sales.department_id', $activeDeptId);
        }
        $backjobCount += $fbSlipQ->count();

        // ---- Pending change requests & addon requests ----
        $pendingChanges = 0;
        $pendingAddons = 0;
        if ($user && $user->isManager()) {
            $saleIds = \App\Models\PrototypeSale::query();
            $deptFilter($saleIds);
            $saleIds = $saleIds->pluck('id');
            $pendingChanges = \DB::table('prototype_sale_changes')->where('status', 'pending')->whereIn('sale_id', $saleIds)->count();
            $pendingAddons = \DB::table('sale_addon_requests')->where('status', 'pending')->whereIn('sale_id', $saleIds)->count();
        }

        // ---- Recent orders ----
        $recentQuery = \App\Models\PrototypeSale::query();
        $deptFilter($recentQuery);
        $recentSales = $recentQuery->orderBy('created_at', 'desc')
            ->limit(8)
            ->get(['id', 'sales_number', 'customer_name', 'created_at', 'total_amount', 'kanban_status', 'priority', 'is_delayed', 'needed_by']);

        // ---- Chart data: daily orders & revenue trend ----
        // (Andrew 2026-12-26) Kapag may date filter, sundin ang range na yun; kapag wala,
        // last 14 days (dating behavior). May kasamang previous-period series para sa
        // "versus" comparison sa graph.
        $trendStart = $curStart->copy();
        $trendEnd   = $curEnd->copy();
        if ($trendStart->diffInDays($trendEnd) > 62) {
            $trendStart = $trendEnd->copy()->subDays(62)->startOfDay();
        }
        $trendQuery = \App\Models\PrototypeSale::query();
        $deptFilter($trendQuery);
        $trendFrom = $prevStart->copy();
        $trendSales = $trendQuery->where('created_at', '>=', $trendFrom)
            ->where('created_at', '<=', $trendEnd)
            ->get(['id', 'total_amount', 'created_at']);
        $trendByDay = [];
        for ($d = $trendStart->copy(); $d->lte($trendEnd); $d->addDay()) {
            $trendByDay[$d->format('Y-m-d')] = ['label' => $d->format('M d'), 'orders' => 0, 'revenue' => 0];
        }
        foreach ($trendSales as $s) {
            $day = $s->created_at->format('Y-m-d');
            if (isset($trendByDay[$day])) {
                $trendByDay[$day]['orders'] += 1;
                $trendByDay[$day]['revenue'] += (float) $s->total_amount;
            }
        }
        $trendLabels = array_column($trendByDay, 'label');
        $trendOrders = array_column($trendByDay, 'orders');
        $trendRevenue = array_map(fn ($v) => round($v, 2), array_column($trendByDay, 'revenue'));

        // Previous-period series, naka-align sa parehong index (day 1, day 2, ...) para
        // madaling ihambing sa graph kahit ibang petsa ang label.
        $prevTrendByDay = [];
        for ($d = $prevStart->copy(); $d->lte($prevEnd); $d->addDay()) {
            $prevTrendByDay[$d->format('Y-m-d')] = ['orders' => 0, 'revenue' => 0];
        }
        foreach ($trendSales as $s) {
            $day = $s->created_at->format('Y-m-d');
            if (isset($prevTrendByDay[$day])) {
                $prevTrendByDay[$day]['orders'] += 1;
                $prevTrendByDay[$day]['revenue'] += (float) $s->total_amount;
            }
        }
        $prevTrendOrders = array_column($prevTrendByDay, 'orders');
        $prevTrendRevenue = array_map(fn ($v) => round($v, 2), array_column($prevTrendByDay, 'revenue'));

        // ---- Chart data: kanban distribution (pie) ----
        $pieLabels = [];
        $pieValues = [];
        $pieColors = [];
        $pieColorMap = ['new' => '#94a3b8', 'sample_approval' => '#f43f5e', 'design' => '#8b5cf6', 'production' => '#3b82f6', 'quality_check' => '#f59e0b', 'ready_for_delivery' => '#10b981', 'delivered' => '#14b8a6', 'completed' => '#22c55e'];
        foreach ($kanbanCounts as $key => $cnt) {
            if ($cnt > 0) {
                $pieLabels[] = $kanbanLabels[$key] ?? ucfirst($key);
                $pieValues[] = $cnt;
                $pieColors[] = $pieColorMap[$key] ?? '#94a3b8';
            }
        }

        // ---- Chart data: production stages (bar) ----
        $stageLabels = array_keys($stageCounts);
        $stageValues = array_values($stageCounts);

        // ---- Product aggregation by base garment type (Andrew 2026-09-09) ----
        // Same grouping as the sales dashboard: sum pieces across projects/GSM/fabric
        // so "POLO BUTTON" from different orders adds up into one row.
        $prodAggQuery = \App\Models\PrototypeSale::query();
        $deptFilter($prodAggQuery);
        $prodAggSales = $prodAggQuery->get(['id', 'services']);

        $productMap = []; // garment => qty / revenue / orders (distinct sales) / projects
        $totalProductPcs = 0;
        foreach ($prodAggSales as $psale) {
            $pItems = $psale->services;
            if (is_string($pItems)) $pItems = json_decode($pItems, true) ?: [];
            $pItems = is_array($pItems) ? $pItems : [];
            foreach ($pItems as $pItem) {
                if (!is_array($pItem)) continue;
                $pRawName = $pItem['name'] ?? ($pItem['garment']['name'] ?? null);
                if (!$pRawName) continue;
                $pSf = $pItem['sublimationForm'] ?? [];
                $pGarment = trim((string) ($pSf['garment']['name'] ?? ''));
                if ($pGarment !== '') {
                    $pName = strtoupper($pGarment);
                } else {
                    $pSpec = \App\Models\PrototypeSale::itemSpecSummary($pItem);
                    $pName = ($pSpec && $pSpec !== 'Item') ? $pSpec : $pRawName;
                }
                $pQty = (int) ($pItem['quantity'] ?? 0);
                $pUnit = (float) ($pItem['unitPrice'] ?? 0);
                $pLineTotal = (float) ($pItem['totalPrice'] ?? ($pUnit * $pQty));
                if (!isset($productMap[$pName])) {
                    $productMap[$pName] = ['qty' => 0, 'revenue' => 0, 'saleIds' => [], 'projects' => []];
                }
                $productMap[$pName]['qty'] += $pQty;
                $productMap[$pName]['revenue'] += $pLineTotal;
                $productMap[$pName]['saleIds'][$psale->id] = true;
                if (!in_array($pRawName, $productMap[$pName]['projects'])) {
                    $productMap[$pName]['projects'][] = $pRawName;
                }
                $totalProductPcs += $pQty;
            }
        }
        foreach ($productMap as $pName => $pData) {
            $productMap[$pName]['orders'] = count($pData['saleIds']);
            unset($productMap[$pName]['saleIds']);
        }
        uasort($productMap, fn ($a, $b) => $b['qty'] <=> $a['qty']);
        $topProductNames = array_slice(array_keys($productMap), 0, 10);
        $topProductPcs = array_map(fn ($n) => $productMap[$n]['qty'], $topProductNames);

        // ---- Print Production info (Andrew 2026-11-13) ----
        // Ang iPrint/Consol sales ay may printing block sa bawat item:
        //   printing.printType  (Dtf Print / Sublimation Print)
        //   printing.printSizes (Logo, A4, A3, Half A4)
        //   printing.printQty   (ilang piraso ang ipi-print)
        //   printing.printSubtotal (halaga ng printing service)
        // Ito ang TOTOONG information na kailangan ng print production, hindi ang
        // garment name (na "Garment Order" lang ang label sa lahat ng iPrint sales).
        $printTypeMap = [];   // print type => qty / orders / revenue
        $printSizeMap = [];   // print size => qty / orders
        $printTotalQty = 0;
        $printTotalRevenue = 0.0;
        $printItemsWithoutBlock = 0;
        foreach ($prodAggSales as $pSale2) {
            $pItems2 = $pSale2->services;
            if (is_string($pItems2)) $pItems2 = json_decode($pItems2, true) ?: [];
            if (!is_array($pItems2)) continue;
            foreach ($pItems2 as $pItem2) {
                if (!is_array($pItem2)) continue;
                $pr = $pItem2['printing'] ?? null;
                if (!is_array($pr) || empty($pr['printType'])) { $printItemsWithoutBlock++; continue; }
                $pType = trim((string) $pr['printType']);
                $pQty  = (int) ($pr['printQty'] ?? 0) ?: (int) ($pItem2['quantity'] ?? 0);
                $pRev  = (float) ($pr['printSubtotal'] ?? 0);
                if (!isset($printTypeMap[$pType])) $printTypeMap[$pType] = ['qty' => 0, 'revenue' => 0.0, 'saleIds' => []];
                $printTypeMap[$pType]['qty'] += $pQty;
                $printTypeMap[$pType]['revenue'] += $pRev;
                $printTypeMap[$pType]['saleIds'][$pSale2->id] = true;
                $printTotalQty += $pQty;
                $printTotalRevenue += $pRev;
                foreach ((array) ($pr['printSizes'] ?? []) as $pSz) {
                    $pSz = trim((string) $pSz);
                    if ($pSz === '') continue;
                    if (!isset($printSizeMap[$pSz])) $printSizeMap[$pSz] = ['qty' => 0, 'orders' => []];
                    // printQty ay para sa BUONG item, kaya hatiin sa dami ng sizes para hindi doble
                    $szCount = max(count((array) ($pr['printSizes'] ?? [])), 1);
                    $printSizeMap[$pSz]['qty'] += (int) round($pQty / $szCount);
                    $printSizeMap[$pSz]['orders'][$pSale2->id] = true;
                }
            }
        }
        foreach ($printTypeMap as $t => $d) {
            $printTypeMap[$t]['orders'] = count($d['saleIds']);
            unset($printTypeMap[$t]['saleIds']);
        }
        uasort($printTypeMap, fn ($a, $b) => $b['qty'] <=> $a['qty']);
        foreach ($printSizeMap as $s => $d) {
            $printSizeMap[$s]['orders'] = count($d['orders']);
        }
        uasort($printSizeMap, fn ($a, $b) => $b['qty'] <=> $a['qty']);

        $isProdManager = $user && $user->isClassScoped();

        // ---- Period delta helper: Released / Formatted / Printed (Andrew 2026-12-26) ----
        // Kinukuha ang unang valid na stage-day bawat sale sa loob ng isang window,
        // gamit ang PAREHONG rules ng charts sa ibaba (revert guard + jump tagging).
        // Read-only; ginagamit lang para sa previous-period comparison.
        $fpStageIdxCmp = [
            'HOLD' => 0, 'FOR SAMPLE' => 1, 'FOR APPROVAL' => 2, 'FOR FORMAT' => 3,
            'PRINTING' => 4, 'PRESSING' => 5, 'CUTTING' => 6, 'SEWING' => 7,
            'QA' => 8, 'DISPATCH' => 9, 'UNPAID' => 10, 'DONE' => 11,
        ];
        $stageFirstDaysInWindow = function ($winStart, $winEnd) use ($activeDeptId, $fpStageIdxCmp) {
            $out = ['released' => [], 'formatted' => [], 'printed' => []];
            if (!\Illuminate\Support\Facades\Schema::hasTable('production_stage_logs')) return $out;
            $q = \DB::table('production_stage_logs')
                ->join('prototype_sales', 'production_stage_logs.prototype_sale_id', '=', 'prototype_sales.id')
                ->whereIn('production_stage_logs.to_stage', ['DISPATCH', 'UNPAID', 'PRINTING', 'PRESSING'])
                ->where('production_stage_logs.created_at', '>=', $winStart)
                ->where('production_stage_logs.created_at', '<=', $winEnd);
            if ($activeDeptId) {
                $q->where('prototype_sales.department_id', $activeDeptId);
            }
            $ids = $q->pluck('production_stage_logs.prototype_sale_id')->unique()->values()->all();
            if (empty($ids)) return $out;
            $logs = \DB::table('production_stage_logs')
                ->whereIn('prototype_sale_id', $ids)
                ->orderBy('created_at')
                ->get(['prototype_sale_id', 'to_stage', 'created_at'])
                ->groupBy('prototype_sale_id');
            foreach ($logs as $sid => $saleLogs) {
                $firstRel = null; $firstFmt = null; $firstPrt = null;
                foreach ($saleLogs as $l) {
                    $target = $l->to_stage;
                    $tagDay = \Illuminate\Support\Carbon::parse($l->created_at);
                    if ($tagDay->lt($winStart) || $tagDay->gt($winEnd)) continue;
                    $dayEnd = $tagDay->copy()->endOfDay();
                    $stageAtEnd = null;
                    foreach ($saleLogs as $l2) {
                        if (\Illuminate\Support\Carbon::parse($l2->created_at)->lte($dayEnd)) { $stageAtEnd = $l2->to_stage; } else { break; }
                    }
                    if (in_array($target, ['DISPATCH', 'UNPAID'], true)) {
                        if ($firstRel === null && in_array($stageAtEnd, ['DISPATCH', 'UNPAID', 'DONE'], true)) {
                            $firstRel = $tagDay->format('Y-m-d');
                        }
                    } elseif ($target === 'PRINTING' || $target === 'PRESSING') {
                        $needIdx = $fpStageIdxCmp[$target] ?? 99;
                        $endIdx  = $fpStageIdxCmp[$stageAtEnd] ?? -1;
                        if ($endIdx >= $needIdx) {
                            if ($target === 'PRINTING' && $firstFmt === null) $firstFmt = $tagDay->format('Y-m-d');
                            if ($target === 'PRESSING' && $firstPrt === null) $firstPrt = $tagDay->format('Y-m-d');
                        }
                    }
                }
                if ($firstRel !== null) $out['released'][$sid] = $firstRel;
                if ($firstFmt !== null) $out['formatted'][$sid] = $firstFmt;
                if ($firstPrt !== null) $out['printed'][$sid] = $firstPrt;
            }
            return $out;
        };

        // ---- Released per day (Andrew 2026-09-23; rule refined 2026-10-09) ----
        // "Released" = na-tag na DISPATCH (ready_for_delivery) NGAYONG ARAW, at DAPAT
        // NAKA-STAY pa ring DISPATCH sa pagtatapos ng araw (end of day). Kapag na-undo /
        // binalik sa QA pababa bago maghatinggabi -> HINDI counted. QA pababa = hindi pa counted.
        // Source: production_stage_logs. Day boundary = Asia/Manila (app timezone).
        // Window: kapag may date filter, sundin ang nalagay na range (Andrew 2026-10-15).
        // Kapag wala, manatili sa last 14 days. Sunday excluded pa rin sa lahat (walang trabaho).
        $relWindowStart = !empty($filters['date_from'])
            ? \Illuminate\Support\Carbon::parse($filters['date_from'])->startOfDay()
            : now()->subDays(13)->startOfDay();
        $relWindowEnd = !empty($filters['date_to'])
            ? \Illuminate\Support\Carbon::parse($filters['date_to'])->endOfDay()
            : now()->endOfDay();
        if ($relWindowEnd->lt($relWindowStart)) { $relWindowEnd = $relWindowStart->copy()->endOfDay(); }
        // Guard: huwag lumampas sa ~62 araw para hindi magulo/sobrang bagal ang chart.
        if ($relWindowStart->diffInDays($relWindowEnd) > 62) {
            $relWindowStart = $relWindowEnd->copy()->subDays(62)->startOfDay();
        }

        $releasedByDay = [];
        $releasedDayCount = 0; // bilang ng LINGGO-hindi kasamang araw (para sa tamang per-day avg)
        for ($d = $relWindowStart->copy(); $d->lte($relWindowEnd); $d->addDay()) {
            if ($d->dayOfWeek === 0) { continue; } // SUNDAY — walang trabaho, hindi isinasama sa bilang/avg (Andrew 2026-10-13)
            $day = $d->format('Y-m-d');
            $releasedByDay[$day] = ['label' => $d->format('M d'), 'count' => 0, 'pcs' => 0];
            $releasedDayCount++;
        }
        $releasedSaleIdsByDay = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('production_stage_logs')) {
            // Candidates: sales na may DISPATCH log sa loob ng window.
            // (2026-12-04, Andrew) RELEASE = DISPATCH **o** UNPAID. Minsan deretso QA -> UNPAID
            // ang tagging, kaya walang DISPATCH log at dati hindi nacocount. Parehong araw
            // ng paglabas ng order ang turing sa kanila.
            $releaseCandidateQuery = \DB::table('production_stage_logs')
                ->join('prototype_sales', 'production_stage_logs.prototype_sale_id', '=', 'prototype_sales.id')
                ->whereIn('production_stage_logs.to_stage', ['DISPATCH', 'UNPAID'])
                ->where('production_stage_logs.created_at', '>=', $relWindowStart)
                ->where('production_stage_logs.created_at', '<=', $relWindowEnd);
            if ($activeDeptId) {
                $releaseCandidateQuery->where('prototype_sales.department_id', $activeDeptId);
            }
            $candidateIds = $releaseCandidateQuery->pluck('production_stage_logs.prototype_sale_id')->unique()->values()->all();

            if (!empty($candidateIds)) {
                // Lahat ng stage logs ng candidates (para malaman ang stage sa END OF DAY).
                $allReleaseLogs = \DB::table('production_stage_logs')
                    ->whereIn('prototype_sale_id', $candidateIds)
                    ->orderBy('created_at')
                    ->get(['prototype_sale_id', 'to_stage', 'created_at'])
                    ->groupBy('prototype_sale_id');

                foreach ($allReleaseLogs as $sid => $saleLogs) {
                    // Hanapin ang PINAKAUNA (earliest) na araw kung kailan:
                    //  (1) na-tag DISPATCH ngayong araw, at
                    //  (2) hindi bumalik pabalik sa end of day (DISPATCH/UNPAID/DONE).
                    // Isang beses lang bibilangin ang bawat order (first valid release lang) —
                    // hindi na mabibilang muli ang re-release/rework.
                    $firstReleaseDay = null;
                    foreach ($saleLogs as $l) {
                        // (2026-12-04, Andrew) DISPATCH o UNPAID — alinman ang mauna.
                        if (!in_array($l->to_stage, ['DISPATCH', 'UNPAID'], true)) { continue; }
                        $tagDay = \Illuminate\Support\Carbon::parse($l->created_at);
                        $dayEnd = $tagDay->copy()->endOfDay();
                        $stageAtEnd = null;
                        foreach ($saleLogs as $l2) {
                            $t2 = \Illuminate\Support\Carbon::parse($l2->created_at);
                            if ($t2 <= $dayEnd) { $stageAtEnd = $l2->to_stage; } else { break; }
                        }
                        if (in_array($stageAtEnd, ['DISPATCH', 'UNPAID', 'DONE'], true)) {
                            $firstReleaseDay = $tagDay->format('Y-m-d');
                            break; // earliest qualifying na (naka-order by created_at)
                        }
                    }
                    if ($firstReleaseDay !== null && isset($releasedByDay[$firstReleaseDay])) {
                        $releasedSaleIdsByDay[$firstReleaseDay][$sid] = true;
                    }
                }
            }
        }

        // Pieces per released sale — suma ng `quantity` sa services JSON (kaparehas ng product aggregation).
        $releasedAllSaleIds = [];
        foreach ($releasedSaleIdsByDay as $ids) {
            foreach ($ids as $sid => $_) { $releasedAllSaleIds[$sid] = true; }
        }
        $releasedPiecesBySale = [];
        if (!empty($releasedAllSaleIds)) {
            foreach (\App\Models\PrototypeSale::whereIn('id', array_keys($releasedAllSaleIds))->get(['id', 'services']) as $rs) {
                $rItems = $rs->services;
                if (is_string($rItems)) $rItems = json_decode($rItems, true) ?: [];
                $rItems = is_array($rItems) ? $rItems : [];
                $pcs = 0;
                foreach ($rItems as $rItem) {
                    if (!is_array($rItem)) continue;
                    $pcs += (int) ($rItem['quantity'] ?? 0);
                }
                $releasedPiecesBySale[$rs->id] = $pcs;
            }
        }
        foreach ($releasedSaleIdsByDay as $day => $ids) {
            if (!isset($releasedByDay[$day])) continue;
            $releasedByDay[$day]['count'] = count($ids);
            $pcs = 0;
            foreach (array_keys($ids) as $sid) { $pcs += (int) ($releasedPiecesBySale[$sid] ?? 0); }
            $releasedByDay[$day]['pcs'] = $pcs;
        }
        $releasedToday = $releasedByDay[now()->format('Y-m-d')]['count'] ?? 0;
        $releasedYesterday = $releasedByDay[now()->subDay()->format('Y-m-d')]['count'] ?? 0;
        $releasedPcsToday = $releasedByDay[now()->format('Y-m-d')]['pcs'] ?? 0;
        $releasedPcsYesterday = $releasedByDay[now()->subDay()->format('Y-m-d')]['pcs'] ?? 0;
        $releasedLabels = array_column($releasedByDay, 'label');
        $releasedCounts = array_column($releasedByDay, 'count');
        $releasedPcsCounts = array_column($releasedByDay, 'pcs');
        $releasedTotal14 = array_sum($releasedCounts);
        $releasedPcsTotal14 = array_sum($releasedPcsCounts);
        $releasedAvgPerDay = $releasedDayCount > 0 ? round($releasedTotal14 / $releasedDayCount, 1) : 0;
        $releasedPcsAvgPerDay = $releasedDayCount > 0 ? round($releasedPcsTotal14 / $releasedDayCount, 1) : 0;

        // ---- Previous-period deltas for Released / Formatted / Printed ----
        // Gamit ang parehong rules (scope + revert guard), kunin ang totals sa prev window.
        $prevStageDays = $stageFirstDaysInWindow($prevStart, $prevEnd);
        // Previous released totals
        $prevReleasedOrders = count($prevStageDays['released']);
        $prevReleasedPcs = 0;
        if ($prevReleasedOrders > 0) {
            $prevRelIds = array_keys($prevStageDays['released']);
            $relItems = \App\Models\PrototypeSale::whereIn('id', $prevRelIds)->get(['id', 'services']);
            foreach ($relItems as $ri) {
                $it = $ri->services;
                if (is_string($it)) $it = json_decode($it, true) ?: [];
                if (!is_array($it)) continue;
                foreach ($it as $one) { if (is_array($one)) { $prevReleasedPcs += (int) ($one['quantity'] ?? 0); } }
            }
        }
        // Current-window released totals (from the existing per-day map)
        $curReleasedOrdersWin = array_sum($releasedCounts);
        $curReleasedPcsWin = array_sum($releasedPcsCounts);
        $diffReleased    = $mkDelta($curReleasedOrdersWin, $prevReleasedOrders);
        $diffReleasedPcs = $mkDelta($curReleasedPcsWin, $prevReleasedPcs);


        // Label para sa chart subtitle: ipakita ang aktwal na window kapag may date filter.
        $releasedHasDateFilter = !empty($filters['date_from']) || !empty($filters['date_to']);
        $releasedWindowLabel = $releasedHasDateFilter
            ? $relWindowStart->format('M d, Y') . ' – ' . $relWindowEnd->format('M d, Y')
            : 'last 14 days';

        // ---- Formatted & Printed per day (Andrew 2026-09-28) ----
        // FORMATTED = umabot na sa PRINTING (iyong "format → printing or onwards").
        // PRINTED   = PRINTING -> PRESSING transition (kailangang galing PRINTING ang PRESSING tag).
        // Source: production_stage_logs (to_stage = 'PRINTING' / 'PRESSING'), distinct sale kada araw.
        $formattedByDay = [];
        $printedByDay = [];
        // (Andrew 2026-12-26) Kapag may date filter, sundin ang range; kapag wala, last 14 days.
        // Kasama ang previous window sa day map para sa "versus" na comparison sa graph.
        $fpStart = $curStart->copy();
        $fpEnd   = $curEnd->copy();
        if ($fpStart->diffInDays($fpEnd) > 62) { $fpStart = $fpEnd->copy()->subDays(62)->startOfDay(); }
        for ($d = $fpStart->copy(); $d->lte($fpEnd); $d->addDay()) {
            $day = $d->format('Y-m-d');
            $formattedByDay[$day] = ['label' => $d->format('M d'), 'count' => 0, 'pcs' => 0];
            $printedByDay[$day]   = ['label' => $d->format('M d'), 'count' => 0, 'pcs' => 0];
        }
        $formattedSaleIdsByDay = [];
        $printedSaleIdsByDay = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('production_stage_logs')) {
            // Isang beses lang bibilangin ang bawat order (first valid occurrence) —
            // hindi na mabibilang muli kapag na-reprocess/rework at na-PRINTING/PRESSING ulit.
            // Valid = na-tag ngayong araw AT sa end of day ay hindi bumalik pabalik sa ilalim
            // ng na-tag na stage (hal. PRINTING -> FOR FORMAT = revert).
            $fpStageIdx = [
                'HOLD' => 0, 'FOR SAMPLE' => 1, 'FOR APPROVAL' => 2, 'FOR FORMAT' => 3,
                'PRINTING' => 4, 'PRESSING' => 5, 'CUTTING' => 6, 'SEWING' => 7,
                'QA' => 8, 'DISPATCH' => 9, 'UNPAID' => 10, 'DONE' => 11,
            ];
            $fpCandidateQuery = \DB::table('production_stage_logs')
                ->join('prototype_sales', 'production_stage_logs.prototype_sale_id', '=', 'prototype_sales.id')
                ->whereIn('production_stage_logs.to_stage', ['PRINTING', 'PRESSING'])
                ->where('production_stage_logs.created_at', '>=', $fpStart)->where('production_stage_logs.created_at', '<=', $fpEnd);
            if ($activeDeptId) {
                $fpCandidateQuery->where('prototype_sales.department_id', $activeDeptId);
            }
            $fpCandidateIds = $fpCandidateQuery->pluck('production_stage_logs.prototype_sale_id')->unique()->values()->all();

            if (!empty($fpCandidateIds)) {
                $allFpLogs = \DB::table('production_stage_logs')
                    ->whereIn('prototype_sale_id', $fpCandidateIds)
                    ->orderBy('created_at')
                    ->get(['prototype_sale_id', 'from_stage', 'to_stage', 'created_at'])
                    ->groupBy('prototype_sale_id');

                foreach ($allFpLogs as $sid => $saleLogs) {
                    $firstFormatted = null;
                    $firstPrinted = null;
                    foreach ($saleLogs as $l) {
                        $target = $l->to_stage;
                        if ($target !== 'PRINTING' && $target !== 'PRESSING') { continue; }
                        // JUMP TAGGING (Andrew 2026-11-20): hindi kailangang dumaan sa
                        // PRINTING bago ma-count na PRINTED. Kahit tumalon ang tagging
                        // (FOR FORMAT -> PRESSING, o FOR FORMAT -> CUTTING/SEWING/QA/DISPATCH/
                        // DONE), ituturing pa rin na dumaan sa printing. Kaya tinanggal ang
                        // dating `from_stage !== 'PRINTING'` na hadlang.
                        if ($target === 'PRINTING' && $firstFormatted !== null) { continue; }
                        if ($target === 'PRESSING' && $firstPrinted !== null) { continue; }
                        $tagDay = \Illuminate\Support\Carbon::parse($l->created_at);
                        $dayEnd = $tagDay->copy()->endOfDay();
                        $stageAtEnd = null;
                        foreach ($saleLogs as $l2) {
                            $t2 = \Illuminate\Support\Carbon::parse($l2->created_at);
                            if ($t2 <= $dayEnd) { $stageAtEnd = $l2->to_stage; } else { break; }
                        }
                        $needIdx = $fpStageIdx[$target] ?? 99;
                        $endIdx  = $fpStageIdx[$stageAtEnd] ?? -1;
                        // Revert guard: kapag sa end of day ay BUMALIK pababa sa ilalim ng
                        // stage na ni-tag (hal. PRINTING -> FOR FORMAT), hindi counted.
                        if ($endIdx >= $needIdx) {
                            if ($target === 'PRINTING') { $firstFormatted = $tagDay->format('Y-m-d'); }
                            else { $firstPrinted = $tagDay->format('Y-m-d'); }
                        }
                    }
                    if ($firstFormatted !== null && isset($formattedByDay[$firstFormatted])) {
                        $formattedSaleIdsByDay[$firstFormatted][$sid] = true;
                    }
                    if ($firstPrinted !== null && isset($printedByDay[$firstPrinted])) {
                        $printedSaleIdsByDay[$firstPrinted][$sid] = true;
                    }
                }
            }
        }
        // Pieces per formatted/printed sale — suma ng `quantity` sa services JSON (kaparehas ng released).
        $fpAllSaleIds = [];
        foreach ($formattedSaleIdsByDay as $ids) {
            foreach ($ids as $sid => $_) { $fpAllSaleIds[$sid] = true; }
        }
        foreach ($printedSaleIdsByDay as $ids) {
            foreach ($ids as $sid => $_) { $fpAllSaleIds[$sid] = true; }
        }
        $piecesBySale = [];
        if (!empty($fpAllSaleIds)) {
            foreach (\App\Models\PrototypeSale::whereIn('id', array_keys($fpAllSaleIds))->get(['id', 'services']) as $rs) {
                $rItems = $rs->services;
                if (is_string($rItems)) $rItems = json_decode($rItems, true) ?: [];
                $rItems = is_array($rItems) ? $rItems : [];
                $pcs = 0;
                foreach ($rItems as $rItem) {
                    if (!is_array($rItem)) continue;
                    $pcs += (int) ($rItem['quantity'] ?? 0);
                }
                $piecesBySale[$rs->id] = $pcs;
            }
        }
        foreach ($formattedSaleIdsByDay as $day => $ids) {
            if (!isset($formattedByDay[$day])) continue;
            $formattedByDay[$day]['count'] = count($ids);
            $pcs = 0;
            foreach (array_keys($ids) as $sid) { $pcs += (int) ($piecesBySale[$sid] ?? 0); }
            $formattedByDay[$day]['pcs'] = $pcs;
        }
        foreach ($printedSaleIdsByDay as $day => $ids) {
            if (!isset($printedByDay[$day])) continue;
            $printedByDay[$day]['count'] = count($ids);
            $pcs = 0;
            foreach (array_keys($ids) as $sid) { $pcs += (int) ($piecesBySale[$sid] ?? 0); }
            $printedByDay[$day]['pcs'] = $pcs;
        }
        $formattedToday = $formattedByDay[now()->format('Y-m-d')]['count'] ?? 0;
        $formattedPcsToday = $formattedByDay[now()->format('Y-m-d')]['pcs'] ?? 0;
        $formattedYesterday = $formattedByDay[now()->subDay()->format('Y-m-d')]['count'] ?? 0;
        $printedToday = $printedByDay[now()->format('Y-m-d')]['count'] ?? 0;
        $printedPcsToday = $printedByDay[now()->format('Y-m-d')]['pcs'] ?? 0;
        $printedYesterday = $printedByDay[now()->subDay()->format('Y-m-d')]['count'] ?? 0;
        $fpLabels = array_column($formattedByDay, 'label');
        $formattedCounts = array_column($formattedByDay, 'count');
        $formattedPcsCounts = array_column($formattedByDay, 'pcs');
        $printedCounts = array_column($printedByDay, 'count');
        $printedPcsCounts = array_column($printedByDay, 'pcs');
        $formattedTotal14 = array_sum($formattedCounts);
        $formattedPcsTotal14 = array_sum($formattedPcsCounts);
        $printedTotal14 = array_sum($printedCounts);
        $printedPcsTotal14 = array_sum($printedPcsCounts);

        // Average per day (Andrew 2026-11-22) — parehong base sa Released:
        // huwag isama ang SUNDAY (walang trabaho) para hindi bumaba ang average.
        $fpDayCount = 0;
        foreach ($formattedByDay as $dKey => $_) {
            if (\Illuminate\Support\Carbon::parse($dKey)->dayOfWeek === 0) { continue; }
            $fpDayCount++;
        }
        $formattedAvgPerDay    = $fpDayCount > 0 ? round($formattedTotal14 / $fpDayCount, 1) : 0;
        $formattedPcsAvgPerDay = $fpDayCount > 0 ? round($formattedPcsTotal14 / $fpDayCount, 1) : 0;
        $printedAvgPerDay      = $fpDayCount > 0 ? round($printedTotal14 / $fpDayCount, 1) : 0;
        $printedPcsAvgPerDay   = $fpDayCount > 0 ? round($printedPcsTotal14 / $fpDayCount, 1) : 0;

        // ---- Previous-period + today-vs-yesterday deltas (Formatted / Printed) ----
        $prevFormattedOrders = count($prevStageDays['formatted']);
        $prevPrintedOrders   = count($prevStageDays['printed']);
        $prevFormattedPcs = 0; $prevPrintedPcs = 0;
        $prevFpIds = array_unique(array_merge(array_keys($prevStageDays['formatted']), array_keys($prevStageDays['printed'])));
        if (!empty($prevFpIds)) {
            $fpPieces = [];
            foreach (\App\Models\PrototypeSale::whereIn('id', $prevFpIds)->get(['id', 'services']) as $fs) {
                $fit = $fs->services;
                if (is_string($fit)) $fit = json_decode($fit, true) ?: [];
                if (!is_array($fit)) continue;
                $n = 0;
                foreach ($fit as $one) { if (is_array($one)) { $n += (int) ($one['quantity'] ?? 0); } }
                $fpPieces[$fs->id] = $n;
            }
            foreach (array_keys($prevStageDays['formatted']) as $sid) { $prevFormattedPcs += (int) ($fpPieces[$sid] ?? 0); }
            foreach (array_keys($prevStageDays['printed']) as $sid) { $prevPrintedPcs += (int) ($fpPieces[$sid] ?? 0); }
        }
        $diffFormatted    = $mkDelta($formattedTotal14, $prevFormattedOrders);
        $diffFormattedPcs = $mkDelta($formattedPcsTotal14, $prevFormattedPcs);
        $diffPrinted      = $mkDelta($printedTotal14, $prevPrintedOrders);
        $diffPrintedPcs   = $mkDelta($printedPcsTotal14, $prevPrintedPcs);

        // Today vs yesterday (para sa "Released/Formatted/Printed Today" tiles)
        $diffReleasedToday    = $mkDelta($releasedToday, $releasedYesterday);
        $diffFormattedToday   = $mkDelta($formattedToday, $formattedYesterday);
        $diffPrintedToday     = $mkDelta($printedToday, $printedYesterday);
        // Comparison label para sa tooltip / legend
        $cmpPeriodText = $curStart->format('M d') . '–' . $curEnd->format('M d') . ' vs ' . $prevLabel;


        // ---- Stage Timing (Andrew 2026-09-18): gaano katagal ang bawat production stage ----
        // Read-only mula sa ga_assignment_logs; exclusive sa dept scope (Class=4) para sa prod manager.
        $stageDeptId = $activeDeptId ?: ($isProdManager ? 4 : null);
        $stageTiming = \App\Services\ProductionStageTimingService::stageAverages($stageDeptId);

        return view('production.tracking', compact(
            'totalOrders', 'totalRevenue', 'archivedCount', 'totalCollectible', 'totalPaidAmount', 'collectibleOrders', 'pendingVerificationAmount',
            'totalPcs', 'diffPcs',
            'diffOrders', 'diffRevenue', 'diffReleased', 'diffReleasedPcs', 'diffFormatted', 'diffFormattedPcs',
            'diffPrinted', 'diffPrintedPcs', 'diffReleasedToday', 'diffFormattedToday', 'diffPrintedToday',
            'cmpPeriodText', 'periodLabel', 'curStart', 'curEnd', 'prevStart', 'prevEnd',
            'kanbanCounts', 'kanbanLabels', 'kanbanTotal',
            'stageCounts', 'delayedCount', 'prioCount', 'dueCount', 'upcomingDue', 'overdueDue',
            'openFeedbackCount', 'backjobCount', 'pendingChanges', 'pendingAddons',
            'recentSales', 'isProdManager', 'filters',
            'allowedDepts', 'activeDept', 'deptLabels', 'deptLocked',
            'trendLabels', 'trendOrders', 'trendRevenue', 'prevTrendOrders', 'prevTrendRevenue',
            'pieLabels', 'pieValues', 'pieColors',
            'stageLabels', 'stageValues',
            'productMap', 'totalProductPcs', 'topProductNames', 'topProductPcs',
            'releasedToday', 'releasedYesterday', 'releasedLabels', 'releasedCounts', 'releasedTotal14', 'releasedAvgPerDay',
            'releasedWindowLabel',
            'releasedPcsToday', 'releasedPcsYesterday', 'releasedPcsCounts', 'releasedPcsTotal14', 'releasedPcsAvgPerDay',
            'formattedToday', 'formattedYesterday', 'formattedPcsToday', 'printedToday', 'printedPcsToday', 'printedYesterday',
            'fpLabels', 'formattedCounts', 'formattedPcsCounts', 'printedCounts', 'printedPcsCounts',
            'formattedTotal14', 'formattedPcsTotal14', 'printedTotal14', 'printedPcsTotal14',
            'formattedAvgPerDay', 'formattedPcsAvgPerDay', 'printedAvgPerDay', 'printedPcsAvgPerDay', 'fpDayCount',
            'stageTiming'
            , 'isPrintDept', 'printTypeMap', 'printSizeMap', 'printTotalQty', 'printTotalRevenue', 'printItemsWithoutBlock'
        ));
    }

    public function agentCreate()
    {
        $user = auth()->user();
        if (!$user->isSalesAgent() && !$user->isSalesRepresentative() && !$user->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }
        
        $departments = \DB::table('sales_departments')->where('is_active', true)->get()->toArray();
        return view('sales.prototype.agent-create', compact('departments'));
    }

    /**
     * Store a simplified sale created by an agent.
     */
    public function agentStore(Request $request)
    {
        $user = auth()->user();
        if (!$user->isSalesAgent() && !$user->isSalesRepresentative() && !$user->isAdmin()) {
            abort(403, 'Unauthorized access.');
        }

        $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'services' => 'required|string',
            'total_amount' => 'required|numeric|min:0',
            'deposit_paid' => 'nullable|numeric|min:0',
            'department_id' => 'required|exists:sales_departments,id',
            'payment_method' => 'nullable|string',
            'payment_screenshot' => 'nullable|image|max:5120',
            'notes' => 'nullable|string',
        ]);

        // Get department
        $department = \DB::table('sales_departments')->find($request->department_id);
        if (!$department) {
            return back()->withErrors(['department_id' => 'Invalid department'])->withInput();
        }

        // Generate sales number
        $salesNumber = 'SALE-' . date('Ymd') . '-' . strtoupper(uniqid());

        // Handle payment screenshot upload
        $paymentScreenshotPath = null;
        if ($request->hasFile('payment_screenshot')) {
            $file = $request->file('payment_screenshot');
            $filename = 'payment_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $filePath = ImageOptimizer::storeAs($file, 'uploads/payments', $filename, 'public');
            $paymentScreenshotPath = '/storage/' . $filePath;
        }

        $depositPaid = $request->deposit_paid ?? 0;

        // PO (purchase order) handling: no payment now, only PO reference + PO form photo
        $isPo = ($request->payment_method === 'po');
        $poReference = $isPo ? ($request->po_reference ?: null) : null;
        if ($isPo) {
            $depositPaid = 0;
        }

        \DB::table('prototype_sales')->insert([
            'sales_number' => $salesNumber,
            'customer_id' => null,
            'customer_name' => $request->customer_name,
            'customer_email' => null,
            'customer_phone' => $request->customer_phone,
            'customer_address' => null,
            'sales_agent_id' => $user->id,
            'sales_agent_name' => $user->name,
            'department_id' => $department->id,
            'department_name' => $department->name,
            'services' => json_encode([['name' => $request->services, 'qty' => 1]]),
            'subtotal' => $request->total_amount,
            'tax' => 0,
            'total_amount' => $request->total_amount,
            'deposit_paid' => $depositPaid,
            'balance_due' => $request->total_amount - $depositPaid,
            'payment_method' => $isPo ? 'po' : ($request->payment_method ?? 'cash'),
            'payment_owner' => 'company',
            'payment_account_id' => null,
            'payment_date' => $depositPaid > 0 ? now() : null,
            'reference_number' => null,
            'po_reference' => $poReference,
            'payment_status' => $isPo ? 'po' : ($depositPaid > 0 ? 'pending' : 'unpaid'),
            'payment_screenshot_path' => $paymentScreenshotPath,
            'customer_notes' => $request->notes,
            'internal_notes' => null,
            'estimated_completion_date' => null,
            'kanban_status' => 'new',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('sales.prototype.list')
            ->with('success', 'Sale submitted successfully!');
    }

    /**
     * Show "Add Payment" form for a sale (agent-facing).
     */
    public function agentAddPayment($id)
    {
        $user = auth()->user();
        // QA also acts as a Sales Agent (see CheckQaAccess allowlist); scope still
        // enforced by the own-sales ownership check below.
        if (!$user->isSalesAgent() && !$user->isSalesRepresentative() && !$user->isAdmin() && !$user->isQa()) {
            abort(403, 'Unauthorized access.');
        }

        $sale = \App\Models\PrototypeSale::with(['payments', 'refunds'])->find($id);
        if (!$sale) {
            abort(404, 'Sale not found.');
        }

        // Non-admin can only add payments to their own sales
        if (!$user->isAdmin() && $sale->sales_agent_id != $user->id) {
            abort(403, 'You can only add payments to your own sales.');
        }

        return view('sales.prototype.agent-add-payment', compact('sale'));
    }

    /**
     * Process adding a payment to an existing sale (agent-facing).
     */
    public function agentPaymentStore(Request $request, $id)
    {
        $user = auth()->user();
        // QA also acts as a Sales Agent (see CheckQaAccess allowlist); scope still
        // enforced by the own-sales ownership check below.
        if (!$user->isSalesAgent() && !$user->isSalesRepresentative() && !$user->isAdmin() && !$user->isQa()) {
            abort(403, 'Unauthorized access.');
        }

        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            abort(404, 'Sale not found.');
        }

        // REPLACEMENT (Andrew 2026-10-26): approved replacement = ZERO / no payment.
        if (($sale->replacement_status ?? '') === 'approved') {
            return back()->with('error', '♻️ Replacement approved ang order na ito — ZERO ang balance at disabled ang Pay Balance.');
        }

        // Non-admin can only add payments to their own sales
        if (!$user->isAdmin() && $sale->sales_agent_id != $user->id) {
            abort(403, 'You can only add payments to your own sales.');
        }

        $request->validate([
            'payment_amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_method' => 'nullable|string',
            'payment_type' => 'required|string|in:additional,fullpayment',
            'payment_account_id' => 'nullable|integer|exists:payment_accounts,id',
            'reference_number' => 'nullable|string|max:255',
            'payment_screenshot' => 'nullable|image|max:5120',
            'notes' => 'nullable|string|max:500',
        ]);

        // Handle payment screenshot
        $paymentScreenshotPath = null;
        if ($request->hasFile('payment_screenshot')) {
            $file = $request->file('payment_screenshot');
            $filename = 'payment_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $filePath = ImageOptimizer::storeAs($file, 'uploads/payments', $filename, 'public');
            $paymentScreenshotPath = '/storage/' . $filePath;
        }

        // Save payment status: 'pending' always (requires verifier approval)
        $paymentStatus = 'pending';

        // Create a separate payment record
        $payment = \App\Models\PrototypePayment::create([
            'prototype_sale_id' => $id,
            'payment_type' => $request->payment_type,
            'amount' => $request->payment_amount,
            'payment_method' => $request->payment_method ?? 'online',
            'payment_account_id' => $request->payment_account_id ?? $sale->payment_account_id,
            'reference_number' => $request->reference_number,
            'screenshot_path' => $paymentScreenshotPath,
            'payment_status' => $paymentStatus,
            'payment_date' => $request->payment_date,
            'notes' => $request->notes,
        ]);

        // Mark sale as having a pending payment
        \DB::table('prototype_sales')->where('id', $id)->update([
            'payment_status' => 'pending',
            'verify_requested_at' => now(),
            'verify_requested_by' => $user->id,
            'updated_at' => now(),
        ]);

        // Log payment addition
        try {
            \App\Models\PaymentAuditLog::create([
                'prototype_sale_id' => $id,
                'payment_id' => $payment->id,
                'payment_account_id' => $request->payment_account_id ?? $sale->payment_account_id,
                'user_id' => $user->id,
                'action' => 'balance_payment_' . $request->payment_type,
                'remarks' => ($request->payment_type === 'fullpayment' ? 'Full payment' : 'Additional payment') . ' of ₱' . number_format($request->payment_amount, 2) . ' via ' . $request->payment_method . ($request->notes ? ' — ' . $request->notes : ''),
            ]);
        } catch (\Exception $e) {
            // Non-critical — don't break the flow
        }

        return redirect()->route('sales.prototype.show', $id)
            ->with('success', 'Payment added successfully!');
    }

    /**
     * Submit a refund request for a prototype sale.
     * Auto-detected from reprocess overpayment or manual cancellation.
     */
    public function submitRefund(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !$user->isManager()) {
            return response()->json(['success' => false, 'message' => 'Only managers can request refunds.']);
        }

        $sale = \DB::table('prototype_sales')->find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        // Prod manager is Class-only
        if ($user && $user->isClassScoped() && (int) $sale->department_id !== 4) {
            abort(403, 'Unauthorized access.');
        }

        // Check if refund already exists for this sale
        $existingRefund = \DB::table('prototype_refunds')
            ->where('prototype_sale_id', $id)
            ->whereIn('refund_status', ['pending', 'accepted', 'approved'])
            ->first();
        if ($existingRefund) {
            return response()->json(['success' => false, 'message' => 'There is already a pending or active refund for this sale.']);
        }

        $request->validate([
            'refund_amount' => 'required|numeric|min:0.01',
            'refund_reason' => 'required|in:reprocess_overpayment,cancellation,other',
            'reason_details' => 'required|string|max:1000',
            'refund_method' => 'required|in:cash,bank_transfer,gcash,paymaya,credit_card,other',
            'refund_account_id' => 'nullable|integer|exists:payment_accounts,id',
            'refund_account_name' => 'required|string|max:255',
            'refund_account_number' => 'required|string|max:255',
        ]);

        $refundId = \DB::table('prototype_refunds')->insertGetId([
            'prototype_sale_id' => $id,
            'refund_amount' => $request->refund_amount,
            'refund_reason' => $request->refund_reason,
            'reason_details' => $request->reason_details,
            'refund_method' => $request->refund_method,
            'refund_account_id' => $request->refund_account_id,
            'refund_account_name' => $request->refund_account_name,
            'refund_account_number' => $request->refund_account_number,
            'refund_status' => 'pending',
            'requested_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Audit log
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $id,
            'user_id' => $user->id,
            'action' => 'refund_requested',
            'description' => 'Refund of ₱' . number_format($request->refund_amount, 2) . ' requested (' . $request->refund_reason . ').',
            'details' => json_encode([
                'refund_id' => $refundId,
                'refund_amount' => $request->refund_amount,
                'refund_reason' => $request->refund_reason,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Refund request submitted successfully.', 'refund_id' => $refundId]);
    }

    /**
     * Process a refund (approve, complete, or reject).
     */
    public function processRefund(Request $request, $id)
    {
        $user = auth()->user();
        if (!$user || !$user->isManager()) {
            return response()->json(['success' => false, 'message' => 'Only managers can process refunds.']);
        }

        $refund = \DB::table('prototype_refunds')->find($id);
        if (!$refund) {
            return response()->json(['success' => false, 'message' => 'Refund not found.'], 404);
        }

        $request->validate([
            'refund_action' => 'required|in:accept,complete,reject',
            'admin_notes' => 'nullable|string|max:1000',
            'refund_reference' => 'nullable|string|max:255',
            'refund_proof' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'refund_amount' => 'nullable|numeric|min:0',
        ]);

        $action = $request->refund_action;

        // For complete action, require extra fields
        if ($action === 'complete') {
            // Check proof screenshot
            if (!$request->hasFile('refund_proof')) {
                return response()->json(['success' => false, 'message' => 'Refund proof screenshot is required to complete the refund.']);
            }
            if (!$request->filled('refund_amount')) {
                return response()->json(['success' => false, 'message' => 'Refund amount is required to complete the refund.']);
            }
            if (!$request->filled('refund_reference')) {
                return response()->json(['success' => false, 'message' => 'Reference number is required to complete the refund.']);
            }
            if (!$request->filled('admin_notes')) {
                return response()->json(['success' => false, 'message' => 'Notes are required to complete the refund.']);
            }
        }

        $now = now();
        $updateData = ['updated_at' => $now];
        $auditAction = '';
        $auditDesc = '';

        switch ($action) {
            case 'accept':
                if ($refund->refund_status !== 'pending') {
                    return response()->json(['success' => false, 'message' => 'Only pending refunds can be accepted.']);
                }
                // Check if someone already accepted
                if ($refund->accepted_by) {
                    $acceptor = \DB::table('users')->find($refund->accepted_by);
                    $acceptorName = $acceptor ? $acceptor->name : 'Unknown';
                    return response()->json(['success' => false, 'message' => 'This refund was already accepted by ' . $acceptorName . '.']);
                }
                $updateData['refund_status'] = 'accepted';
                $updateData['accepted_by'] = $user->id;
                $updateData['accepted_at'] = $now;
                $auditAction = 'refund_accepted';
                $auditDesc = 'Refund of ₱' . number_format($refund->refund_amount, 2) . ' accepted by ' . $user->name . '.';
                break;
            case 'complete':
                if ($refund->refund_status !== 'accepted') {
                    return response()->json(['success' => false, 'message' => 'Only accepted refunds can be marked as completed.']);
                }
                // Only the acceptor can mark as complete
                if ($refund->accepted_by !== $user->id) {
                    $acceptor = \DB::table('users')->find($refund->accepted_by);
                    $acceptorName = $acceptor ? $acceptor->name : 'Another manager';
                    return response()->json(['success' => false, 'message' => 'Only ' . $acceptorName . ' (who accepted this refund) can mark it as completed.']);
                }
                $updateData['refund_status'] = 'completed';
                $updateData['completed_by'] = $user->id;
                $updateData['completed_at'] = $now;
                $updateData['refund_reference'] = $request->refund_reference;
                $updateData['refund_amount'] = $request->refund_amount;
                $actualAmount = $request->refund_amount;
                $auditAction = 'refund_completed';
                $auditDesc = 'Refund of ₱' . number_format($actualAmount, 2) . ' completed.';

                // Handle proof screenshot upload
                if ($request->hasFile('refund_proof')) {
                    $proofPath = ImageOptimizer::store($request->file('refund_proof'), 'refund-proofs', 'public');
                    $updateData['refund_proof_path'] = $proofPath;
                    $auditDesc .= ' Proof attached.';
                }

                if ($request->refund_reference) {
                    $auditDesc .= ' Reference: ' . $request->refund_reference;
                }

                // Clear overpayment if completed
                \DB::table('prototype_sales')
                    ->where('id', $refund->prototype_sale_id)
                    ->update(['overpayment' => 0, 'updated_at' => $now]);
                break;
            case 'reject':
                if ($refund->refund_status !== 'pending') {
                    return response()->json(['success' => false, 'message' => 'Only pending refunds can be rejected.']);
                }
                $updateData['refund_status'] = 'rejected';
                $auditAction = 'refund_rejected';
                $auditDesc = 'Refund of ₱' . number_format($refund->refund_amount, 2) . ' rejected.';
                break;
        }

        if ($request->admin_notes) {
            $updateData['admin_notes'] = $request->admin_notes;
            $auditDesc .= ' Notes: ' . $request->admin_notes;
        }

        \DB::table('prototype_refunds')->where('id', $id)->update($updateData);

        // Audit log
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $refund->prototype_sale_id,
            'user_id' => $user->id,
            'action' => $auditAction,
            'description' => $auditDesc,
            'details' => json_encode([
                'refund_id' => $id,
                'action' => $action,
                'refund_amount' => $refund->refund_amount,
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json(['success' => true, 'message' => 'Refund ' . $action . 'd successfully.']);
    }

    /**
     * Show refund list page for managers.
     */
    public function refundList(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isManager() || $user->isCoo() || $user->isCpo() || $user->isCmo())) {
            abort(403, 'Unauthorized access.');
        }

        $query = \DB::table('prototype_refunds')
            ->join('prototype_sales', 'prototype_refunds.prototype_sale_id', '=', 'prototype_sales.id')
            ->join('users', 'prototype_refunds.requested_by', '=', 'users.id')
            ->leftJoin('users as acceptors', 'prototype_refunds.accepted_by', '=', 'acceptors.id')
            ->select(
                'prototype_refunds.*',
                'prototype_sales.sales_number',
                'prototype_sales.customer_name',
                'prototype_sales.total_amount',
                'prototype_sales.deposit_paid',
                'users.name as requested_by_name',
                'users.position as requested_by_position',
                'acceptors.name as accepted_by_name',
                'acceptors.position as accepted_by_position'
            );

        // Filter by status
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('prototype_refunds.refund_status', $request->status);
        }

        // Filter by reason type
        if ($request->filled('reason') && $request->reason !== 'all') {
            $query->where('prototype_refunds.refund_reason', $request->reason);
        }

        $refunds = $query->orderBy('prototype_refunds.created_at', 'desc')->paginate(20);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'refunds' => $refunds,
            ]);
        }

        return view('sales.prototype.refunds', compact('refunds'));
    }

    /**
     * Upload a design file screenshot or approved sample color screenshot for a sale.
     * Types: 'file_screenshot' | 'sample_color'
     */
    public function uploadDesignImage(Request $request, $id)
    {
        $request->validate([
            'design_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'type' => 'required|in:file_screenshot,sample_color',
        ]);

        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        // QA / Sales Agent: sariling benta lang — huwag gagalaw sa benta ng iba
        $user = $request->user();
        if ($user && $user->isQa() && (int) $sale->sales_agent_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: you can only manage your own sales.'], 403);
        }

        $file = $request->file('design_image');
        $filename = 'design_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $filePath = ImageOptimizer::storeAs($file, 'uploads/sales/' . $id, $filename, 'public');
        $url = '/storage/' . $filePath;

        $images = $sale->design_images ?? [];
        $images[] = [
            'type' => $request->type,
            'url' => $url,
            'name' => $file->getClientOriginalName(),
            'uploaded_by' => auth()->user()->name ?? 'Unknown',
            'uploaded_at' => now()->toDateTimeString(),
        ];
        $sale->design_images = $images;
        $sale->save();

        // Audit history entry — upload trail (parallel sa delete trail sa ibaba).
        // Wrapped: audit write must NEVER break the upload itself.
        try {
            $typeLabel = $request->type === 'sample_color' ? 'Approved Sample Color' : 'File Screenshot';
            \DB::table('prototype_sale_audit_logs')->insert([
                'sale_id' => $sale->id,
                'user_id' => auth()->id() ?? 1,
                'action' => 'design_image_uploaded',
                'description' => 'Uploaded ' . $typeLabel . ' ("' . $file->getClientOriginalName() . '")',
                'details' => json_encode([
                    'type' => $request->type,
                    'url' => $url,
                    'name' => $file->getClientOriginalName(),
                    'uploaded_by' => auth()->user()->name ?? 'Unknown',
                    'uploaded_at' => now()->toDateTimeString(),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('design_image_uploaded audit failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Image uploaded successfully.',
            'image' => [
                'type' => $request->type,
                'url' => $url,
                'name' => $file->getClientOriginalName(),
                'uploaded_by' => auth()->user()->name ?? 'Unknown',
                'uploaded_at' => now()->toDateTimeString(),
            ],
        ]);
    }

    /**
     * Delete a design image (file screenshot or approved sample color).
     * Records the deletion in the audit history so accidental deletes can be traced.
     */
    public function deleteDesignImage(Request $request, $id)
    {
        $request->validate([
            'type' => 'required|in:file_screenshot,sample_color',
            'url' => 'required|string',
            'reason' => 'nullable|string|max:500',
        ]);

        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        // QA / Sales Agent: sariling benta lang — huwag gagalaw sa benta ng iba
        $user = $request->user();
        if ($user && $user->isQa() && (int) $sale->sales_agent_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: you can only manage your own sales.'], 403);
        }

        $images = is_array($sale->design_images) ? $sale->design_images : (is_string($sale->design_images) ? (json_decode($sale->design_images, true) ?: []) : []);
        $targetUrl = $request->url;
        $removed = null;
        $kept = [];

        foreach ($images as $img) {
            $url = $img['url'] ?? '';
            if (($img['type'] ?? '') === $request->type && $url === $targetUrl) {
                $removed = $img;
                continue;
            }
            $kept[] = $img;
        }

        if (!$removed) {
            return response()->json(['success' => false, 'message' => 'Image not found.'], 404);
        }

        // Remove the physical file (best-effort; keep going even if file already gone)
        try {
            $rel = ltrim(str_replace('/storage/', '', $targetUrl), '/');
            if ($rel) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($rel);
            }
        } catch (\Throwable $e) {
            // ignore file deletion errors — the DB record is what matters
        }

        $sale->design_images = $kept;
        $sale->save();

        // Audit history entry
        $typeLabel = $request->type === 'sample_color' ? 'Approved Sample Color' : 'File Screenshot';
        $reasonText = $request->reason ? ' Reason: ' . $request->reason : '';
        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => auth()->id() ?? 1,
            'action' => 'design_image_deleted',
            'description' => 'Deleted ' . $typeLabel . ' ("' . ($removed['name'] ?? 'image') . '")' . $reasonText,
            'details' => json_encode([
                'type' => $request->type,
                'url' => $targetUrl,
                'name' => $removed['name'] ?? null,
                'uploaded_by' => $removed['uploaded_by'] ?? null,
                'uploaded_at' => $removed['uploaded_at'] ?? null,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => $typeLabel . ' deleted.',
        ]);
    }

    /**
     * Upload an additional mockup image to a sale. The first mockup on a sale
     * automatically becomes the main cover; later uploads default to non-main.
     */
    public function uploadMockup(Request $request, $id)
    {
        $request->validate([
            'mockup_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        // QA / Sales Agent: sariling benta lang — huwag gagalaw sa benta ng iba
        $user = $request->user();
        if ($user && $user->isQa() && (int) $sale->sales_agent_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: you can only manage your own sales.'], 403);
        }

        $file = $request->file('mockup_image');
        $filename = 'mockup_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $filePath = ImageOptimizer::storeAs($file, 'uploads/mockups/' . $id, $filename, 'public');
        $url = '/storage/' . $filePath;

        $images = is_array($sale->mockup_images) ? $sale->mockup_images : [];
        $isFirst = empty($images);
        $images[] = [
            'name' => $file->getClientOriginalName(),
            'url' => $url,
            'type' => 'upload',
            'is_main' => $isFirst,
            'uploaded_by' => auth()->user()->name ?? 'Unknown',
            'uploaded_at' => now()->toDateTimeString(),
        ];
        $sale->mockup_images = $images;
        $sale->save();

        // Audit history entry — upload trail. Wrapped: audit write must NEVER break the upload.
        try {
            \DB::table('prototype_sale_audit_logs')->insert([
                'sale_id' => $sale->id,
                'user_id' => auth()->id() ?? 1,
                'action' => 'mockup_uploaded',
                'description' => 'Uploaded mockup "' . $file->getClientOriginalName() . '"' . ($isFirst ? ' (set as main cover)' : ''),
                'details' => json_encode([
                    'url' => $url,
                    'name' => $file->getClientOriginalName(),
                    'is_main' => $isFirst,
                    'uploaded_by' => auth()->user()->name ?? 'Unknown',
                    'uploaded_at' => now()->toDateTimeString(),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('mockup_uploaded audit failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Mockup uploaded successfully.',
            'image' => $images[count($images) - 1],
        ]);
    }

    /**
     * Delete a mockup image. If the deleted mockup was the main cover,
     * the first remaining mockup is promoted to main. Records an audit log.
     */
    public function deleteMockup(Request $request, $id)
    {
        $request->validate([
            'url' => 'required|string',
            'reason' => 'nullable|string|max:500',
        ]);

        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        // QA / Sales Agent: sariling benta lang — huwag gagalaw sa benta ng iba
        $user = $request->user();
        if ($user && $user->isQa() && (int) $sale->sales_agent_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: you can only manage your own sales.'], 403);
        }

        $images = is_array($sale->mockup_images) ? $sale->mockup_images : [];

        // Guard: huwag pwedeng mag-delete kung isa na lang ang mockup
        if (count($images) <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Hindi na pwedeng mag-delete — kailangan ng kahit isang mockup. Mag-upload muna ng bago bago burahin ito.',
            ], 422);
        }

        $targetUrl = $request->url;
        $removed = null;
        $kept = [];
        $wasMain = false;

        foreach ($images as $img) {
            $url = is_array($img) ? ($img['url'] ?? '') : $img;
            if ($url === $targetUrl) {
                $removed = $img;
                $wasMain = is_array($img) && !empty($img['is_main']);
                continue;
            }
            $kept[] = $img;
        }

        if (!$removed) {
            return response()->json(['success' => false, 'message' => 'Mockup not found.'], 404);
        }

        // Promote first remaining mockup if we just deleted the main cover
        if ($wasMain && !empty($kept) && is_array($kept[0])) {
            $kept[0]['is_main'] = true;
        }

        // Remove the physical file (best-effort)
        try {
            $rel = ltrim(str_replace('/storage/', '', $targetUrl), '/');
            if ($rel) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($rel);
            }
        } catch (\Throwable $e) {
            // ignore file deletion errors
        }

        $sale->mockup_images = $kept;
        $sale->save();

        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => auth()->id() ?? 1,
            'action' => 'mockup_deleted',
            'description' => 'Deleted mockup ("' . ($removed['name'] ?? 'image') . '")' . ($request->reason ? ' Reason: ' . $request->reason : ''),
            'details' => json_encode([
                'url' => $targetUrl,
                'name' => $removed['name'] ?? null,
                'was_main' => $wasMain,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Mockup deleted.',
            'promoted' => $wasMain,
        ]);
    }

    /**
     * Set which mockup is used as the main cover on the kanban board,
     * manager order list, and calendar. Other mockups stay as alternates.
     */
    public function setMainMockup(Request $request, $id)
    {
        $request->validate([
            'url' => 'required|string',
        ]);

        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        // QA / Sales Agent: sariling benta lang — huwag gagalaw sa benta ng iba
        $user = $request->user();
        if ($user && $user->isQa() && (int) $sale->sales_agent_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: you can only manage your own sales.'], 403);
        }

        $images = is_array($sale->mockup_images) ? $sale->mockup_images : [];
        $found = false;
        foreach ($images as &$img) {
            if (is_array($img)) {
                $img['is_main'] = ($img['url'] ?? '') === $request->url;
                if (($img['url'] ?? '') === $request->url) {
                    $found = true;
                }
            }
        }
        unset($img);

        if (!$found) {
            return response()->json(['success' => false, 'message' => 'Mockup not found.'], 404);
        }

        $sale->mockup_images = $images;
        $sale->save();

        \DB::table('prototype_sale_audit_logs')->insert([
            'sale_id' => $sale->id,
            'user_id' => auth()->id() ?? 1,
            'action' => 'mockup_main_changed',
            'description' => 'Set mockup as main cover.',
            'details' => json_encode(['url' => $request->url]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Main cover updated.',
        ]);
    }

    /**
     * Notify the sales agent assigned to a sale (photo upload reminder or payment reminder).
     * Types: 'photo_reminder' | 'payment_reminder'
     */
    public function notifyAgent(Request $request, $id)
    {
        $request->validate([
            'type' => 'required|in:photo_reminder,payment_reminder',
            'urgent' => 'nullable|boolean',
        ]);

        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        // Dept scope (Andrew 2026-11-08): Class manager → Class; iPrint/Consol manager → sariling dept
        $user = auth()->user();
        if ($user) {
            $__nDept = $user->scopedDepartmentId();
            if ($__nDept && (int) $sale->department_id !== $__nDept) {
                abort(403, 'Unauthorized — sariling department lang.');
            }
        }

        $agentId = $sale->sales_agent_id;
        if (!$agentId) {
            return response()->json(['success' => false, 'message' => 'No sales agent assigned to this sale.']);
        }

        $from = auth()->user();
        $type = $request->type;
        $isUrgent = (bool) $request->boolean('urgent');

        // Cooldown check: if last notification for this sale+type is within 24h and not urgent, block it
        $lastNotif = \App\Models\SaleNotification::where('sale_id', $sale->id)
            ->where('type', $type)
            ->orderBy('created_at', 'desc')
            ->first();
        if ($lastNotif && !$isUrgent) {
            $minutesSince = (int) $lastNotif->created_at->diffInMinutes(now());
            if ($minutesSince < 1440) {
                $remainingMin = 1440 - $minutesSince;
                $agoText = $minutesSince < 60 ? $minutesSince . ' min' : round($minutesSince / 60) . 'h';
                $remainingText = $remainingMin < 60 ? $remainingMin . ' min' : round($remainingMin / 60) . 'h';
                return response()->json([
                    'success' => false,
                    'cooldown' => true,
                    'message' => "Na-notify na ang agent {$agoText} ago. Pwede ulit i-notify pagkatapos ng {$remainingText}, o gamitin ang urgent reminder.",
                ]);
            }
        }

        // Reminder count: how many times has this agent been notified for this sale+type
        $reminderCount = \App\Models\SaleNotification::where('sale_id', $sale->id)
            ->where('type', $type)
            ->count() + 1;

        $customer = $sale->customer_name ?: 'customer';
        if ($type === 'photo_reminder') {
            $baseTitle = '📸 Photo upload needed: ' . $sale->sales_number;
            $message = "May kulang pang photos (File Screenshot / Approved Sample Color) para sa order ni {$customer}. Pakiupload na lang po.";
        } else {
            $baseTitle = '💰 Payment needed: ' . $sale->sales_number;
            $message = 'May balance due na ₱' . number_format($sale->balance_due_computed, 2) . " para sa order ni {$customer}. Pakipag-ayos na lang po ang payment.";
        }

        if ($isUrgent && $reminderCount > 1) {
            $title = "🚨 URGENT ({$reminderCount}nd reminder): " . substr($baseTitle, strpos($baseTitle, ':') + 2);
            $message = "⚠️ URGENT — {$message}";
        } else {
            $title = $baseTitle;
        }

        \App\Models\SaleNotification::create([
            'sale_id' => $sale->id,
            'from_user_id' => $from ? $from->id : null,
            'to_user_id' => $agentId,
            'type' => $type,
            'is_urgent' => $isUrgent,
            'reminder_count' => $reminderCount,
            'title' => $title,
            'message' => $message,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Agent notified! ✅',
            'title' => $title,
            'reminder_count' => $reminderCount,
        ]);
    }

    /**
     * Agent requests payment verification from verifiers (24h cooldown per sale).
     */
    public function notifyVerifier(Request $request, $id)
    {
        $sale = \App\Models\PrototypeSale::find($id);
        if (!$sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 404);
        }

        $from = auth()->user();

        // Cooldown check: last verification_request for this sale within 24h blocks it
        $lastNotif = \App\Models\SaleNotification::where('sale_id', $sale->id)
            ->where('type', 'verification_request')
            ->orderBy('created_at', 'desc')
            ->first();
        if ($lastNotif) {
            $minutesSince = (int) $lastNotif->created_at->diffInMinutes(now());
            if ($minutesSince < 1440) {
                $remainingMin = 1440 - $minutesSince;
                $remainingText = $remainingMin < 60 ? $remainingMin . ' min' : round($remainingMin / 60) . 'h';
                $agoText = $minutesSince < 60 ? $minutesSince . ' min' : round($minutesSince / 60) . 'h';
                return response()->json([
                    'success' => false,
                    'cooldown' => true,
                    'message' => "Na-request na ang verification {$agoText} ago. Pwede ulit mag-request pagkatapos ng {$remainingText}.",
                ]);
            }
        }

        // Verifiers = account owner of the tagged payment account (fallback: admin/staff)
        $ownerId = null;
        $pendingPayment = \App\Models\PrototypePayment::where('prototype_sale_id', $sale->id)
            ->where('payment_status', 'pending')
            ->orderBy('created_at', 'desc')
            ->first();
        $accountId = $pendingPayment ? $pendingPayment->payment_account_id : $sale->payment_account_id;
        if ($accountId) {
            $ownerId = \DB::table('payment_accounts')->where('id', $accountId)->value('user_id');
        }

        $verifiers = collect();
        if ($ownerId) {
            $verifiers = \App\Models\User::where('id', $ownerId)->get();
        }
        if ($verifiers->isEmpty()) {
            $verifiers = \App\Models\User::whereIn('role', ['admin', 'staff'])->get();
        }
        if ($verifiers->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Walang available na verifier ngayon.']);
        }

        $customer = $sale->customer_name ?: 'customer';
        $title = '🔔 Verification requested: ' . $sale->sales_number;
        $message = 'May pending payment para sa order ni ' . $customer . '. Pakiverify na lang po.';

        $notifCount = \App\Models\SaleNotification::where('sale_id', $sale->id)
            ->where('type', 'verification_request')
            ->count() + 1;

        foreach ($verifiers as $verifier) {
            \App\Models\SaleNotification::create([
                'sale_id' => $sale->id,
                'from_user_id' => $from ? $from->id : null,
                'to_user_id' => $verifier->id,
                'type' => 'verification_request',
                'is_urgent' => false,
                'reminder_count' => $notifCount,
                'title' => $title,
                'message' => $message,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Verifier notified! ✅',
            'title' => $title,
            'reminder_count' => $notifCount,
        ]);
    }

    /**
     * Mark a single sale notification as read.
     */
    public function notificationRead($id)
    {
        $notif = \App\Models\SaleNotification::where('id', $id)
            ->where('to_user_id', auth()->id())
            ->first();
        if ($notif) {
            $notif->update(['is_read' => true, 'read_at' => now()]);
        }
        return response()->json(['success' => true]);
    }

    /**
     * Mark all sale notifications for the current user as read.
     */
    public function notificationsReadAll()
    {
        \App\Models\SaleNotification::where('to_user_id', auth()->id())
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);
        return response()->json(['success' => true]);
    }

    /**
     * Special Price Review List — read-only page listing all orders whose
     * services JSON contains a special price override (sublimation hasSpecialPrice
     * or garment printing isSpecialPrice). Shows the stored reason + project for
     * manager/admin review. Purely additive; no existing feature/logic touched.
     */
    public function specialPriceList()
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isCoo())) {
            abort(403, 'Only the CEO (admin) and COO can view the special price review list.');
        }

        $request = request();
        $q = trim($request->get('q', ''));

        // Candidates: services JSON mentioning either special-price flag (raw LIKE is
        // safest here — the flag can live at item level, sublimationForm, or printing).
        $query = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->whereNull('archived_at')
            ->where(function ($sub) {
                $sub->whereRaw("services LIKE '%hasSpecialPrice%'")
                    ->orWhereRaw("services LIKE '%isSpecialPrice%'")
                    ->orWhereRaw("services LIKE '%specialPriceReason%'");
            })
            ->when($user->isClassScoped(), function ($query) {
                $query->where('department_id', 4);
            })
            ->when(filled($q), function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('sales_number', 'like', '%' . $q . '%')
                        ->orWhere('customer_name', 'like', '%' . $q . '%');
                });
            })
            ->orderByDesc('created_at');

        // Walang pagination dito (dati paginate(100)) — para TUGMA ang scope ng page sa sidebar
        // badge (NotificationComposer::specialPriceUncheckedCount, na ALL sales). Dati: badge =
        // lahat (89 lines) pero page 1 = 51 lines lang → badge=2 / page=0. Maliit lang naman ang set.
        // Andrew 2026-10-01.
        $sales = $query->get();

        $lines = $this->buildSpecialPriceLines($sales);

        // Unmapped = sales na may TUNAY na special-price flag (hindi lang "false"
        // o "0" na naka-store sa JSON) pero hindi natin na-extract bilang line.
        $mapped = $lines->pluck('sale.id')->unique()->flip();
        $unmapped = $sales->filter(function ($s) use ($mapped) {
            if ($mapped->has($s->id)) {
                return false;
            }
            $svc = is_string($s->services) ? json_decode($s->services, true) : ($s->services ?? []);
            return $this->hasTruthySpecialFlag($svc);
        });

        $departmentLabels = [1 => 'iPrint', 2 => 'Consol', 3 => 'Cinco', 4 => 'Class', 5 => 'MTO', 6 => 'Other'];

        return view('sales.prototype.special-price-list', compact('sales', 'lines', 'unmapped', 'q', 'departmentLabels'));
    }

    /**
     * Shared builder: extract special-price lines from a set of sales (services JSON)
     * and attach the CEO/COO "checked" state. Used by BOTH the list page and the
     * dashboard so the two can never diverge. (Extracted verbatim from specialPriceList().)
     */
    private function buildSpecialPriceLines($sales): \Illuminate\Support\Collection
    {
        // Extract special price lines from each sale's services JSON.
        // NOTE: "Additional Order" items store specialPrice as an OBJECT
        // { price, reason } instead of a plain number — unwrap it so the review
        // list shows the real price + reason (not a bogus ₱1.00 from casting).
        $lines = collect();
        foreach ($sales as $sale) {
            $svc = is_string($sale->services) ? json_decode($sale->services, true) : ($sale->services ?? []);
            $agent = trim((string) ($sale->sales_agent_name ?? ''));
            foreach ((array) $svc as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $sub = $item['sublimationForm'] ?? [];
                $print = $item['printing'] ?? [];

                $subSpecial = !empty($sub['hasSpecialPrice']) || !empty($item['hasSpecialPrice']);
                $printSpecial = !empty($print['isSpecialPrice']) || !empty($item['isSpecialPrice']);

                if ($subSpecial) {
                    $spRaw = $sub['specialPrice'] ?? $item['specialPrice'] ?? null;
                    if (is_array($spRaw)) {
                        $price = $spRaw['price'] ?? null;
                        $reason = $spRaw['reason'] ?? ($sub['specialPriceReason'] ?? $item['specialPriceReason'] ?? '');
                    } else {
                        $price = $spRaw;
                        $reason = $sub['specialPriceReason'] ?? $item['specialPriceReason'] ?? '';
                    }
                    $lines->push([
                        'sale'      => $sale,
                        'kind'      => 'Sublimation',
                        'itemName'  => $item['name'] ?? (is_array($sub['garment'] ?? null) ? ($sub['garment']['name'] ?? '—') : ($sub['garment'] ?? '—')),
                        'project'   => $sub['projectName'] ?? $item['projectName'] ?? '',
                        'qty'       => (int) ($item['quantity'] ?? $item['totalQty'] ?? 0),
                        'price'     => $price,
                        'reason'    => (string) $reason,
                        'agent'     => $agent,
                        'lineKey'   => (string) ($item['id'] ?? ('n' . crc32(($item['name'] ?? '') . '|Sublimation'))) . '|Sublimation',
                        'reviewed'  => null,
                    ]);
                }
                if ($printSpecial) {
                    $spRaw = $print['specialTotal'] ?? $item['specialPrice'] ?? null;
                    if (is_array($spRaw)) {
                        $price = $spRaw['price'] ?? null;
                        $reason = $spRaw['reason'] ?? ($print['specialReason'] ?? $item['specialReason'] ?? '');
                    } else {
                        $price = $spRaw;
                        $reason = $print['specialReason'] ?? $item['specialReason'] ?? '';
                    }
                    $lines->push([
                        'sale'      => $sale,
                        'kind'      => 'Garment Print',
                        'itemName'  => $item['name'] ?? ($print['printType'] ?? '—'),
                        'project'   => $item['projectName'] ?? '',
                        'qty'       => (int) ($item['totalQty'] ?? $item['quantity'] ?? $print['printQty'] ?? 0),
                        'price'     => $price,
                        'reason'    => (string) $reason,
                        'agent'     => $agent,
                        'lineKey'   => (string) ($item['id'] ?? ('n' . crc32(($item['name'] ?? '') . '|Garment Print'))) . '|Garment Print',
                        'reviewed'  => null,
                    ]);
                }
            }
        }

        // Attach existing CEO/COO review ("checked") state to each line
        if ($lines->isNotEmpty()) {
            $mappedSaleIds = $lines->pluck('sale.id')->unique()->values();
            $reviewRows = \DB::table('prototype_special_price_reviews')
                ->whereIn('sale_id', $mappedSaleIds)
                ->get()
                ->keyBy(fn ($r) => $r->sale_id . '|' . $r->line_key);
            $reviewerIds = $reviewRows->pluck('reviewed_by')->unique()->filter()->values();
            $reviewerNames = \App\Models\User::whereIn('id', $reviewerIds)->get()->pluck('display_label', 'id');
            $lines = $lines->map(function ($line) use ($reviewRows, $reviewerNames) {
                $key = $line['sale']->id . '|' . $line['lineKey'];
                $row = $reviewRows->get($key);
                if ($row) {
                    $line['reviewed'] = [
                        'by' => $reviewerNames[$row->reviewed_by] ?? ('User #' . $row->reviewed_by),
                        'at' => \Carbon\Carbon::parse($row->reviewed_at)->format('M d, g:i A'),
                    ];
                }
                return $line;
            });
        }

        return $lines;
    }

    /**
     * Recursive check: does a decoded services JSON node contain a REAL (truthy)
     * special-price flag? ("false"/"0" strings and 0 are ignored.)
     * Extracted from specialPriceList() so the dashboard can reuse it.
     */
    private function hasTruthySpecialFlag($node): bool
    {
        if (!is_array($node)) {
            return false;
        }
        foreach ($node as $k => $v) {
            if (is_string($k)) {
                $lk = strtolower($k);
                if ($lk === 'hasspecialprice' || $lk === 'isspecialprice') {
                    if ($v === true) {
                        return true;
                    }
                    if (is_string($v) && trim($v) !== '' && strtolower(trim($v)) !== 'false' && trim($v) !== '0') {
                        return true;
                    }
                    if (is_numeric($v) && (float) $v > 0) {
                        return true;
                    }
                }
            }
            if ($this->hasTruthySpecialFlag($v)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Special Price Review DASHBOARD — read-only analytics for CEO/COO.
     * Additive: reuses buildSpecialPriceLines(); does not touch the list page,
     * the review endpoint, or any DB schema.
     */
    public function specialPriceDashboard()
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isCoo())) {
            abort(403, 'Only the CEO (admin) and COO can view the special price dashboard.');
        }

        $departmentLabels = [1 => 'iPrint', 2 => 'Consol', 3 => 'Cinco', 4 => 'Class', 5 => 'MTO', 6 => 'Other'];

        $sales = \App\Models\PrototypeSale::with(['payments', 'refunds'])
            ->whereNull('archived_at')
            ->where(function ($sub) {
                $sub->whereRaw("services LIKE '%hasSpecialPrice%'")
                    ->orWhereRaw("services LIKE '%isSpecialPrice%'")
                    ->orWhereRaw("services LIKE '%specialPriceReason%'");
            })
            ->when($user->isClassScoped(), function ($query) {
                $query->where('department_id', 4);
            })
            ->orderByDesc('created_at')
            ->get();

        $lines = $this->buildSpecialPriceLines($sales);

        $totalLines   = $lines->count();
        $checkedCount = $lines->filter(fn ($l) => !empty($l['reviewed']))->count();
        $pendingCount = $totalLines - $checkedCount;
        $noReason     = $lines->filter(fn ($l) => $l['reason'] === '')->count();
        $pctChecked   = $totalLines > 0 ? (int) round($checkedCount / $totalLines * 100) : 0;

        $byKind = $lines->groupBy('kind')->map(function ($group, $kind) {
            return [
                'label'   => $kind,
                'total'   => $group->count(),
                'checked' => $group->filter(fn ($l) => !empty($l['reviewed']))->count(),
                'qty'     => (int) $group->sum('qty'),
            ];
        })->sortByDesc('total')->values();

        $byDept = $lines->groupBy(fn ($l) => (int) ($l['sale']->department_id ?? 0))->map(function ($group, $deptId) use ($departmentLabels) {
            return [
                'label'   => $departmentLabels[$deptId] ?? ('Dept ' . $deptId),
                'total'   => $group->count(),
                'checked' => $group->filter(fn ($l) => !empty($l['reviewed']))->count(),
            ];
        })->sortByDesc('total')->values();

        $byAgent = $lines->groupBy(fn ($l) => $l['agent'] !== '' ? $l['agent'] : '—')->map(function ($group, $agent) {
            return [
                'label'   => $agent,
                'total'   => $group->count(),
                'checked' => $group->filter(fn ($l) => !empty($l['reviewed']))->count(),
            ];
        })->sortByDesc('total')->take(10)->values();

        // Lines na walang reason (kailangan ng pansin)
        $noReasonLines = $lines->filter(fn ($l) => $l['reason'] === '')->take(15)->values();

        // Recent checks (tunay na reviewed_at order)
        $lineMap = $lines->keyBy(fn ($l) => $l['sale']->id . '|' . $l['lineKey']);
        $reviewRows = \DB::table('prototype_special_price_reviews')
            ->whereNotNull('reviewed_at')
            ->orderByDesc('reviewed_at')
            ->take(12)
            ->get();
        $reviewerIds = $reviewRows->pluck('reviewed_by')->unique()->filter()->values();
        $reviewerNames = \App\Models\User::whereIn('id', $reviewerIds)->get()->pluck('display_label', 'id');
        $recent = $reviewRows->map(function ($r) use ($lineMap, $reviewerNames) {
            $line = $lineMap->get($r->sale_id . '|' . $r->line_key);
            return [
                'sale' => $line ? $line['sale'] : null,
                'item' => $line ? $line['itemName'] : '',
                'kind' => $line ? $line['kind'] : '',
                'by'   => $reviewerNames[$r->reviewed_by] ?? ('User #' . $r->reviewed_by),
                'at'   => \Carbon\Carbon::parse($r->reviewed_at)->format('M d, g:i A'),
            ];
        })->filter(fn ($r) => $r['sale'] !== null)->values();

        // Unmapped = may tunay na flag pero hindi na-extract bilang line
        $mappedIds = $lines->pluck('sale.id')->unique();
        $unmappedCount = $sales->filter(function ($s) use ($mappedIds) {
            if ($mappedIds->contains($s->id)) {
                return false;
            }
            $svc = is_string($s->services) ? json_decode($s->services, true) : ($s->services ?? []);
            return $this->hasTruthySpecialFlag($svc);
        })->count();

        return view('sales.prototype.special-price-dashboard', compact(
            'sales', 'totalLines', 'checkedCount', 'pendingCount', 'noReason', 'pctChecked',
            'byKind', 'byDept', 'byAgent', 'noReasonLines', 'recent', 'unmappedCount', 'departmentLabels'
        ));
    }

    /**
     * Toggle the CEO/COO "checked" review state of one special-price line.
     * Additive only — no other logic is touched.
     */
    public function toggleSpecialPriceReview(Request $request)
    {
        $user = auth()->user();
        if (!$user || !($user->isAdmin() || $user->isCoo())) {
            return response()->json(['success' => false, 'message' => 'Only the CEO (admin) and COO can mark special prices as checked.'], 403);
        }

        $data = $request->validate([
            'sale_id'  => 'required|integer',
            'line_key' => 'required|string|max:255',
        ]);

        $existing = \DB::table('prototype_special_price_reviews')
            ->where('sale_id', $data['sale_id'])
            ->where('line_key', $data['line_key'])
            ->first();

        if ($existing) {
            \DB::table('prototype_special_price_reviews')
                ->where('id', $existing->id)
                ->delete();

            return response()->json(['success' => true, 'checked' => false]);
        }

        \DB::table('prototype_special_price_reviews')->insert([
            'sale_id'     => $data['sale_id'],
            'line_key'    => $data['line_key'],
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return response()->json(['success' => true, 'checked' => true]);
    }
}
