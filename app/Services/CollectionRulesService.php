<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * (2026-12-09, Andrew) Collection Rules — DRAFT.
 *
 * Read-only na kalkulasyon ng "gaano na katagal naka-DISPATCH/UNPAID" at kung
 * sino ang lalabag sa rules. WALANG notification na ipinapadala at WALANG lock
 * na ginagawa dito — hanggang sa i-activate ni Andrew.
 *
 * Pinagmulan ng datos:
 *  - prototype_sales.production_stage IN (DISPATCH, UNPAID)
 *  - production_stage_logs (ang pinakahuling to_stage na tumutugma sa kasalukuyang
 *    stage ang basehan ng "since")
 *  - prototype_payments (verified) para sa natitirang balanse
 */
class CollectionRulesService
{
    /**
     * (DRAFT) Iba-ibang paraan ng pagbilang ng "required" — pipiliin ni Andrew
     * kapag inaayos na ang settings. Lahat ay kinukuwenta para makita agad
     * ang epekto bago mag-activate.
     */
    public const MODES = [
        'percent_of_total' => 'Porsyento ng KABUUANG halaga ng lahat ng sale ng agent',
        'percent_of_unpaid' => 'Porsyento ng KABUUANG unpaid (mas mababa ang hihingin)',
        'flat_amount' => 'Fixed na halaga (₱) kada antas',
    ];

    public const DEFAULTS = [
        'is_active' => 0,
        'dry_run' => 1,
        'notify_after_days' => 7,
        'notify_repeat_days' => 7,
        'notify_hour' => 9,
        'basis' => 'percent_of_total',
        'enforcement' => 'warn',
        // Ang unang entry ang pinakamababang antas. `amount` = minimum na
        // kabuuang unpaid (₱) para umandar ang antas; `percent` = porsyento ng
        // kabuuan ng lahat ng sale ng agent na dapat bayaran na.
        'thresholds' => [
            ['day' => 14, 'percent' => 50, 'amount' => 10000],
            ['day' => 21, 'percent' => 75, 'amount' => 25000],
            ['day' => 30, 'percent' => 100, 'amount' => 50000],
        ],
    ];

    private const VERIFIED = [
        'verified', 'down_payment_verified',
        'additional_payment_verified', 'full_payment_verified',
    ];

    /** Settings mula sa DB (fallback sa DEFAULTS kapag wala pang row/table). */
    public static function settings(): array
    {
        $out = self::DEFAULTS;
        if (!Schema::hasTable('collection_rules_settings')) {
            return $out;
        }
        $row = DB::table('collection_rules_settings')->orderBy('id')->first();
        if (!$row) {
            return $out;
        }
        foreach ((array) $row as $k => $v) {
            if (!array_key_exists($k, $out)) {
                continue;
            }
            if ($k === 'thresholds') {
                $decoded = is_string($v) ? json_decode($v, true) : $v;
                if (is_array($decoded) && $decoded) {
                    $out[$k] = array_values($decoded);
                }
                continue;
            }
            $out[$k] = is_bool($out[$k]) ? (bool) (int) $v : (is_int($out[$k]) ? (int) $v : $v);
        }
        return $out;
    }

    /**
     * Buong snapshot ng DISPATCH/UNPAID na may balanse: tagal, antas na
     * naabot, at per-agent na kabuuan. Read-only.
     */
    public static function snapshot(): array
    {
        $settings = self::settings();
        $thresholds = $settings['thresholds'];
        usort($thresholds, fn ($a, $b) => ($a['day'] ?? 0) <=> ($b['day'] ?? 0));

        $sales = DB::table('prototype_sales')
            ->whereNull('archived_at')
            ->whereIn('production_stage', ['DISPATCH', 'UNPAID'])
            ->get([
                'id', 'sales_number', 'customer_name', 'sales_agent_id', 'sales_agent_name',
                'department_id', 'production_stage', 'total_amount', 'deposit_paid',
                'review_settled_amount',
            ]);

        if ($sales->isEmpty()) {
            return ['settings' => $settings, 'rows' => [], 'agents' => [], 'buckets' => [], 'totals' => []];
        }

        $ids = $sales->pluck('id');

        $paid = DB::table('prototype_payments')
            ->whereIn('prototype_sale_id', $ids)
            ->whereIn('payment_status', self::VERIFIED)
            ->groupBy('prototype_sale_id')
            ->selectRaw('prototype_sale_id, SUM(amount) AS a')
            ->pluck('a', 'prototype_sale_id');
        $hasPayment = DB::table('prototype_payments')
            ->whereIn('prototype_sale_id', $ids)
            ->distinct()
            ->pluck('prototype_sale_id')
            ->flip();

        // "since" = pinakahuling stage log na tumutugma sa kasalukuyang stage.
        $stageOf = $sales->pluck('production_stage', 'id');
        $since = [];
        $logs = DB::table('production_stage_logs')
            ->whereIn('prototype_sale_id', $ids)
            ->whereIn('to_stage', ['DISPATCH', 'UNPAID'])
            ->orderBy('id')
            ->get(['prototype_sale_id', 'to_stage', 'created_at']);
        foreach ($logs as $l) {
            if ((string) $l->to_stage === (string) ($stageOf[$l->prototype_sale_id] ?? '')) {
                $since[$l->prototype_sale_id] = (string) $l->created_at;
            }
        }

        $now = time();
        $rows = [];
        $buckets = ['0-6' => 0, '7-13' => 0, '14-20' => 0, '21-29' => 0, '30+' => 0];

        foreach ($sales as $s) {
            $paidAmt = $hasPayment->has($s->id)
                ? (float) ($paid[$s->id] ?? 0)
                : (float) ($s->deposit_paid ?? 0);
            $due = (float) $s->total_amount - $paidAmt - (float) ($s->review_settled_amount ?? 0);
            if ($due <= 0.009) {
                continue;   // bayad na — wala sa singilan
            }
            $sinceStr = $since[$s->id] ?? null;
            $days = $sinceStr ? max(0, (int) floor(($now - strtotime($sinceStr)) / 86400)) : null;

            if ($days !== null) {
                $k = $days < 7 ? '0-6' : ($days < 14 ? '7-13' : ($days < 21 ? '14-20' : ($days < 30 ? '21-29' : '30+')));
                $buckets[$k]++;
            }

            // Antas na naabot (pinakamataas na `day` na pasok).
            $level = null;
            foreach ($thresholds as $t) {
                if ($days !== null && $days >= (int) ($t['day'] ?? 0)) {
                    $level = $t;
                }
            }

            $rows[] = [
                'id' => $s->id,
                'number' => $s->sales_number,
                'customer' => $s->customer_name,
                'agent_id' => $s->sales_agent_id,
                'agent' => $s->sales_agent_name ?: 'Unassigned',
                'stage' => $s->production_stage,
                'since' => $sinceStr,
                'days' => $days,
                'total' => round((float) $s->total_amount, 2),
                'paid' => round($paidAmt, 2),
                'due' => round(max($due, 0), 2),
                'level_day' => $level['day'] ?? null,
                'level_percent' => $level['percent'] ?? null,
            ];
        }

        // Per-agent rollup + pass/fail sa pinakamataas na antas na naabot.
        $agents = [];
        foreach ($rows as $r) {
            $key = (string) ($r['agent_id'] ?: '0');
            if (!isset($agents[$key])) {
                $agents[$key] = [
                    'agent_id' => $r['agent_id'],
                    'agent' => $r['agent'],
                    'orders' => 0, 'due' => 0.0, 'total' => 0.0,
                    'oldest_days' => 0, 'due_14plus' => 0.0, 'due14' => 0.0, 'level' => null,
                    // Kapag walang naabot na antas (kulang pa sa 14 araw) may default
                    // na values para hindi null ang binabasa ng view.
                    'calc' => ['percent_of_total' => 0.0, 'percent_of_unpaid' => 0.0, 'flat_amount' => 0.0],
                    'required' => 0.0, 'gap' => 0.0, 'status' => 'ok',
                ];
            }
            $a = &$agents[$key];
            $a['orders']++;
            $a['due'] += $r['due'];
            $a['total'] += $r['total'];
            $a['oldest_days'] = max($a['oldest_days'], (int) ($r['days'] ?? 0));
            if ((int) ($r['days'] ?? 0) >= 14) {
                $a['due_14plus'] += $r['due'];
                $a['due14'] += $r['due'];
            }
            if ($r['level_day'] !== null
                && ($a['level'] === null || $r['level_day'] >= ($a['level']['day'] ?? 0))) {
                $a['level'] = ['day' => $r['level_day'], 'percent' => $r['level_percent']];
            }
            unset($a);
        }

        foreach ($agents as &$a) {
            if ($a['level'] === null) {
                $a['status'] = 'ok';          // wala pang 14 araw
                $a['required'] = 0.0;
                $a['gap'] = 0.0;
                $a['calc'] = ['percent_of_total' => 0.0, 'percent_of_unpaid' => 0.0, 'flat_amount' => 0.0];
                continue;
            }
            // (DRAFT) Tatlong paraan ng pagkukuwenta — nasa `$a['calc']` lahat,
            // at ang piniling `basis` (mode) ang ginagamit sa `required`/`status`.
            $calc = ['percent_of_total' => 0.0, 'percent_of_unpaid' => 0.0, 'flat_amount' => 0.0];
            foreach ($thresholds as $__t) {
                if ((int) ($__t['day'] ?? 0) > (int) ($a['level']['day'] ?? 0)) {
                    continue;
                }
                $__pct = (float) ($__t['percent'] ?? 0) / 100;
                $calc['percent_of_total'] = max($calc['percent_of_total'], (float) $a['total'] * $__pct);
                $calc['percent_of_unpaid'] = max($calc['percent_of_unpaid'], (float) $a['due14'] * $__pct);
                $calc['flat_amount'] = max($calc['flat_amount'], (float) ($__t['amount'] ?? 0));
            }
            $__mode = array_key_exists($settings['basis'], $calc) ? $settings['basis'] : 'percent_of_total';
            $required = $calc[$__mode];
            $a['calc'] = array_map(fn ($v) => round($v, 2), $calc);
            $a['required'] = round($required, 2);
            $a['gap'] = round(max($required - (float) $a['due'], 0), 2);
            $a['status'] = $required > 0.009 && $a['due'] >= $required ? 'breach' : ($required > 0.009 ? 'watch' : 'ok');
        }
        unset($a);

        uasort($agents, fn ($x, $y) => [$y['due'] <=> $x['due']]);

        $totals = [
            'orders' => count($rows),
            'agents' => count(array_filter($agents, fn ($a) => (int) $a['orders'] > 0)),
            'due' => round(array_sum(array_column($rows, 'due')), 2),
            'due_14plus' => round(array_sum(array_map(
                fn ($r) => ((int) ($r['days'] ?? 0) >= 14) ? $r['due'] : 0,
                $rows
            )), 2),
            'breach' => count(array_filter($agents, fn ($a) => $a['status'] === 'breach')),
            'watch' => count(array_filter($agents, fn ($a) => $a['status'] === 'watch')),
        ];

        return [
            'settings' => $settings,
            'rows' => $rows,
            'agents' => array_values($agents),
            'buckets' => $buckets,
            'totals' => $totals,
        ];
    }
}
