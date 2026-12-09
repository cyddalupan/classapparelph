<?php

namespace App\Services;

use App\Models\SalesBoardSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Team Board Spotlight — Andrew 2026-11-13
 *
 * Ipinapakita sa /sales/team (agent dashboard) ang TOP 1 at TOP 3 ng Team Board
 * bilang "announcement" banner tuwing mag-o-open/reload. Layunin: inspiration —
 * makita agad ng agent kung sino ang nangunguna ngayong buwan.
 *
 * MAHALAGA:
 *  - Read-only ito. Walang binabago sa Team Board o sa sales data.
 *  - Ang ranking ay EKSAKTONG pareho ng TeamBoardController (revenue desc,
 *    visible agents lang) para hindi magkaiba ang numero sa dalawang page.
 *  - Kapag naka-off ang show_leaderboard sa board settings, hindi rin lalabas.
 */
class TeamBoardSpotlightService
{
    /** Maikling cache — sariwa pa rin pag nag-reload. */
    private const CACHE_MINUTES = 2;

    public static function standings(): ?array
    {
        if (!Schema::hasTable('sales_board_settings')) {
            return null;
        }

        $settings = SalesBoardSetting::current();
        if (!$settings || !$settings->show_leaderboard) {
            return null;
        }

        $meId = (int) (auth()->id() ?? 0);

        return Cache::remember('team_board_spotlight:' . $meId, now()->addMinutes(self::CACHE_MINUTES), function () use ($settings) {
            [$start, $end] = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];

            $rows = self::rankedAgents($start, $end);
            if (count($rows) < 1) {
                return null;
            }

            $top3 = array_slice($rows, 0, 3);

            // Top Mover + Week Leader (Andrew 2026-11-13) — parehong rules ng Team Board:
            //  - Week Leader: pinakamalaking WEEKLY revenue ngayong linggo (Mon–ngayon)
            //  - Top Mover: pinakamalaking week-over-week INCREASE (ngayong linggo vs nakaraan)
            $weekLeader = null;
            $topMover  = null;
            foreach ($rows as $r) {
                if ($weekLeader === null || $r['week_revenue'] > $weekLeader['week_revenue']) {
                    $weekLeader = $r;
                }
                if ($r['week_delta'] > 0 && ($topMover === null || $r['week_delta'] > $topMover['week_delta'])) {
                    $topMover = $r;
                }
            }

            return [
                'period_label' => now()->format('F Y'),
                'top3'         => $top3,
                'champion'     => $top3[0],
                'show_amounts' => (bool) $settings->show_amounts,
                'team_revenue' => array_sum(array_column($rows, 'revenue')),
                'days_left'    => (int) now()->startOfDay()->diffInDays(now()->endOfMonth()->startOfDay()) + 1,
                'week_leader'  => $weekLeader && $weekLeader['week_revenue'] > 0 ? [
                    'name'     => $weekLeader['name'],
                    'initials' => $weekLeader['initials'],
                    'avatar_path' => $weekLeader['avatar_path'],
                    'amount'   => $weekLeader['week_revenue'],
                    'range'    => now()->startOfWeek()->format('M j') . ' – ' . now()->format('M j'),
                ] : null,
                'top_mover'    => $topMover ? [
                    'name'     => $topMover['name'],
                    'initials' => $topMover['initials'],
                    'avatar_path' => $topMover['avatar_path'],
                    'delta'    => $topMover['week_delta'],
                ] : null,
            ];
        });
    }

    /**
     * Ranking base — kaparehong logic sa TeamBoardController::buildPayload():
     * revenue desc, visible agents lang.
     */
    private static function rankedAgents(string $start, string $end): array
    {
        // Agent list — pareho sa TeamBoardController::agentUsers()
        // (role-based + kung may sale man siya), para tugma sa board.
        $roleIds = DB::table('users')
            ->whereIn('role', ['sales_agent', 'sales_representative'])
            ->pluck('id');

        $sellerIds = DB::table('prototype_sales')
            ->whereNotNull('sales_agent_id')
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelled')
            ->distinct()
            ->pluck('sales_agent_id');

        $ids = $roleIds->merge($sellerIds)->unique()->filter()->values()->all();
        if (empty($ids)) {
            return [];
        }

        $agents = DB::table('users')->whereIn('id', $ids)->get(['id', 'name', 'avatar']);

        $visible = Schema::hasTable('sales_board_member_groups')
            ? DB::table('sales_board_member_groups')->pluck('visible', 'user_id')
            : collect();

        // Revenue — pareho sa TeamBoardController::revenueByAgent():
        // hindi kasama ang cancelled/deleted. HINDI ini-filter ang archived,
        // dahil hindi rin ito ini-filter ng board (para tugma ang totals).
        $rev = DB::table('prototype_sales')
            ->whereNotNull('sales_agent_id')
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelled')
            ->whereDate('created_at', '>=', $start)
            ->whereDate('created_at', '<=', $end)
            ->whereIn('sales_agent_id', $ids)
            ->groupBy('sales_agent_id')
            ->selectRaw('sales_agent_id, SUM(total_amount) as revenue, COUNT(*) as orders')
            ->get()
            ->keyBy('sales_agent_id');

        $rows = [];
        foreach ($agents as $a) {
            if (isset($visible[$a->id]) && !$visible[$a->id]) {
                continue; // hidden sa board -> wala rin dito
            }
            $revenue = (float) ($rev[$a->id]->revenue ?? 0);
            if ($revenue <= 0) {
                continue;
            }
            $rows[] = [
                'user_id'  => $a->id,
                'name'     => $a->name,
                'initials' => self::initials($a->name),
                // HUWAG i-cache ang absolute URL — nakadepende ito sa request host.
                // I-store lang ang RAW path, at sa view/request time gawin ang asset().
                'avatar_path' => $a->avatar ?: null,
                'avatar'      => null,
                'revenue'  => $revenue,
                'orders'   => (int) ($rev[$a->id]->orders ?? 0),
            ];
        }

        usort($rows, fn ($x, $y) => $y['revenue'] <=> $x['revenue']);
        $rank = 0;
        foreach ($rows as &$r) {
            $r['rank'] = ++$rank;
        }
        unset($r);

        // Weekly momentum para sa Week Leader / Top Mover — parehong
        // rules ng TeamBoardController::buildPayload().
        $thisWeek = self::revenueByRange($start, $end, now()->startOfWeek()->toDateString(), now()->toDateString());
        $lastWeek = self::revenueByRange($start, $end, now()->subWeek()->startOfWeek()->toDateString(), now()->subWeek()->endOfWeek()->toDateString());
        foreach ($rows as &$r) {
            $tw = (float) ($thisWeek[$r['user_id']] ?? 0);
            $lw = (float) ($lastWeek[$r['user_id']] ?? 0);
            $r['week_revenue'] = $tw;
            $r['week_delta']   = $tw - $lw;
        }
        unset($r);

        return $rows;
    }

    /** Revenue per agent sa isang date range: [user_id => revenue]. */
    private static function revenueByRange(string $start, string $end, string $from, string $to): array
    {
        return DB::table('prototype_sales')
            ->whereNotNull('sales_agent_id')
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelled')
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->groupBy('sales_agent_id')
            ->selectRaw('sales_agent_id, SUM(total_amount) as rev')
            ->pluck('rev', 'sales_agent_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $out = '';
        foreach ($parts as $p) {
            if ($p === '') {
                continue;
            }
            $out .= strtoupper(mb_substr($p, 0, 1));
            if (mb_strlen($out) >= 2) {
                break;
            }
        }

        return $out ?: '?';
    }
}
