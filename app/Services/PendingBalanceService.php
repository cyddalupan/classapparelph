<?php

namespace App\Services;

use App\Models\PrototypeSale;
use Illuminate\Support\Facades\Cache;

/**
 * Pending Balance per Department — Andrew 2026-11-13
 *
 * Ipinapakita sa /sales/team (sa ilalim ng Team Board floating card) ang
 * natitirang balanse ng agent, hati-hati kada department (iPrint / Consol / Class).
 * Layunin: reminder para mabayaran agad at hindi magkaproblema.
 *
 * MAHALAGA:
 *  - Read-only. Walang binabago sa sales o payments.
 *  - Ang balance ay galing sa PrototypeSale::balance_due_computed — parehong
 *    formula na ginagamit ng Board page, para hindi magkaiba ang numero.
 *  - Sariling sales lang (sales_agent_id = kasalukuyang user), active lang
 *    (hindi archived), at hindi kasama ang cancelled.
 */
class PendingBalanceService
{
    private const CACHE_MINUTES = 1;

    /** Dept id => label. Tanging ito ang ipapakita (iPrint / Consol / Class). */
    private const DEPTS = [
        1 => ['key' => 'iprint', 'label' => 'iPrint', 'icon' => 'fa-print',       'color' => '#6f42c1'],
        2 => ['key' => 'consol', 'label' => 'Consol', 'icon' => 'fa-file-signature', 'color' => '#0ea5e9'],
        4 => ['key' => 'class',  'label' => 'Class',  'icon' => 'fa-tshirt',      'color' => '#2563eb'],
    ];

    public static function forCurrentUser(): ?array
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }

        return Cache::remember('pending_balance:' . $user->id, now()->addMinutes(self::CACHE_MINUTES), function () use ($user) {
            $sales = PrototypeSale::with(['payments', 'completedRefunds'])
                ->where('sales_agent_id', $user->id)
                ->whereNull('archived_at')
                ->where('status', '!=', 'cancelled')
                ->get(['id', 'department_id', 'total_amount', 'deposit_paid', 'review_settled_amount']);

            $bucket = [];
            foreach ($sales as $s) {
                $deptId = (int) $s->department_id;
                if (!isset(self::DEPTS[$deptId])) {
                    continue; // iPrint / Consol / Class lang ang ipapakita
                }
                $due = (float) $s->balance_due_computed;
                if ($due <= 0.009) {
                    continue;
                }
                if (!isset($bucket[$deptId])) {
                    $bucket[$deptId] = ['amount' => 0.0, 'orders' => 0];
                }
                $bucket[$deptId]['amount'] += $due;
                $bucket[$deptId]['orders']++;
            }

            if (empty($bucket)) {
                return null; // malinis ang account — walang ipapakitang reminder
            }

            $rows = [];
            foreach ($bucket as $deptId => $data) {
                $meta = self::DEPTS[$deptId];
                $rows[] = [
                    'key'    => $meta['key'],
                    'label'  => $meta['label'],
                    'icon'   => $meta['icon'],
                    'color'  => $meta['color'],
                    'amount' => round($data['amount'], 2),
                    'orders' => $data['orders'],
                ];
            }
            // Pinakamalaki ang una
            usort($rows, fn ($a, $b) => $b['amount'] <=> $a['amount']);

            return [
                'rows'   => $rows,
                'total'  => round(array_sum(array_column($rows, 'amount')), 2),
                'orders' => array_sum(array_column($rows, 'orders')),
            ];
        });
    }
}
