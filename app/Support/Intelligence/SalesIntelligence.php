<?php

namespace App\Support\Intelligence;

use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Internal aggregate queries, run only inside the authorized pilot snapshot. */
final class SalesIntelligence
{
    private const MAX_GROUPS = 10000;

    public function summarize(PilotScope $scope, array $baseline): array
    {
        $from = $scope->from;
        $end = $scope->through->addDay();
        $previous = $from->isStartOfMonth() && $end->equalTo($from->addMonth())
            ? $from->subMonth()
            : $from->subDays((int) $from->diffInDays($end));
        $approved = Sale::query()->operational()->where('client_id', $scope->clientId)
            ->where('branch_id', $scope->branchId)->where('status', 'approved')->where('is_active', true)
            ->where('sale_date', '>=', $previous)->where('sale_date', '<', $end);
        $current = (clone $approved)->where('sale_date', '>=', $from);

        // Match Reports: aggregate invoice headers before joining any product lines.
        $channelSql = "CASE WHEN LOWER(COALESCE(sale_type, '')) = 'wholesale' THEN 'wholesale' ELSE 'retail' END";
        $channels = [];
        foreach (['retail', 'wholesale'] as $channel) {
            $channels[$channel] = ['invoices' => 0, 'amount_minor' => 0];
        }
        foreach ((clone $current)->selectRaw("$channelSql AS channel, COUNT(*) AS invoices, SUM(total_amount) AS amount")
            ->groupByRaw($channelSql)->get() as $row) {
            $channels[$row->channel] = ['invoices' => (int) $row->invoices, 'amount_minor' => IntelligenceEngine::minorUnits($row->amount)];
        }
        if (array_sum(array_column($channels, 'amount_minor')) !== $baseline['amount_minor']
            || array_sum(array_column($channels, 'invoices')) !== $baseline['invoices']) {
            throw new RuntimeException('Channel totals differ from approved sales.');
        }
        $prior = IntelligenceEngine::minorUnits((clone $approved)->where('sale_date', '<', $from)->sum('total_amount'));
        $daily = $weekly = $monthly = [];
        for ($date = $from; $date < $end; $date = $date->addDay()) {
            $day = $date->toDateString();
            $amount = $baseline['daily'][$day]['amount_minor'] ?? 0;
            $daily[$day] = $amount;
            $week = $date->format('o-\WW');
            $month = $date->format('Y-m');
            $weekly[$week] = ($weekly[$week] ?? 0) + $amount;
            $monthly[$month] = ($monthly[$month] ?? 0) + $amount;
        }

        $period = 'CASE WHEN h.sale_date >= ? THEN 1 ELSE 0 END';
        $dateKey = [$from->toDateString()];
        $rows = DB::table('sale_items as i')
            ->joinSub($approved->select('id', 'sale_date'), 'h', 'h.id', '=', 'i.sale_id')
            ->leftJoin('products as p', function ($join) use ($scope) {
                $join->on('p.id', '=', 'i.product_id')->where('p.client_id', $scope->clientId)
                    ->where('p.branch_id', $scope->branchId);
            })
            ->selectRaw("$period AS in_window, p.id, p.name, COUNT(DISTINCT h.id) AS invoices,
                SUM(i.quantity) AS units, SUM(i.total_amount) AS revenue,
                ROUND(SUM(i.quantity * i.purchase_price), 2) AS cost,
                SUM(CASE WHEN i.purchase_price IS NULL OR i.purchase_price <= 0 THEN 1 ELSE 0 END) AS missing,
                SUM(CASE WHEN i.purchase_price IS NULL OR i.purchase_price <= 0 THEN i.total_amount ELSE 0 END) AS affected", $dateKey)
            ->groupBy('p.id', 'p.name', 'in_window')
            ->limit(self::MAX_GROUPS + 1)->get();
        if ($rows->count() > self::MAX_GROUPS) {
            throw new RuntimeException('Too many product groups.');
        }

        $items = $changes = [];
        $total = $missing = $affected = $unlinked = 0;
        foreach ($rows as $row) {
            $revenue = IntelligenceEngine::minorUnits($row->revenue);
            if ($row->in_window) {
                $total += $revenue;
                $missing += (int) $row->missing;
                $affected += IntelligenceEngine::minorUnits($row->affected);
            }
            if ($row->id === null) {
                $unlinked++;
                continue;
            }
            $id = (int) $row->id;
            $changes[$id]['name'] = $row->name;
            if (!$row->in_window) {
                $changes[$id]['prior'] = $revenue;
                $changes[$id]['invoices'] = (int) $row->invoices;
                continue;
            }
            $changes[$id]['current'] = $revenue;
            $profit = $row->missing ? null : $revenue - IntelligenceEngine::minorUnits($row->cost);
            $items[$id] = [
                'id' => $id, 'name' => $row->name, 'units' => (float) $row->units,
                'invoices' => (int) $row->invoices, 'revenue' => $revenue, 'missing' => (int) $row->missing,
                'profit' => $profit, 'margin' => $profit !== null && $revenue > 0 ? 100 * $profit / $revenue : null,
            ];
        }

        $alerts = [];
        foreach ($changes as $id => $change) {
            $before = $change['prior'] ?? 0;
            $after = $change['current'] ?? 0;
            if ($before <= 0 || ($change['invoices'] ?? 0) < 5 || abs($after - $before) * 100 < 30 * $before) {
                continue;
            }
            $alerts[] = ['id' => $id, 'name' => $change['name'], 'prior' => $before, 'current' => $after,
                'delta' => $after - $before, 'percent' => 100 * ($after - $before) / $before];
        }
        $unsold = DB::table('products')->where('client_id', $scope->clientId)->where('branch_id', $scope->branchId)
            ->where('is_active', true)->whereNotExists(function ($q) use ($current) {
                $q->selectRaw('1')->from('sale_items as i')->whereColumn('i.product_id', 'products.id')
                    ->whereIn('i.sale_id', $current->select('id')->toBase());
            });
        $sold = collect($items);
        $priced = $sold->whereNotNull('profit');
        $top = fn ($group, $field, $direction = 'desc') => $group->sortBy([[$field, $direction], ['id', 'asc']])->take(5)->values()->all();
        return [
            'previous_from' => $previous->toDateString(), 'previous_to' => $from->subDay()->toDateString(),
            'previous_minor' => $prior, 'channels' => $channels, 'daily' => $daily, 'weekly' => $weekly, 'monthly' => $monthly,
            'line_minus_header' => $total - $baseline['amount_minor'], 'unlinked_groups' => $unlinked,
            'missing_lines' => $missing, 'affected_minor' => $affected,
            'fast' => $top($sold, 'units'), 'slow' => $top($sold->where('units', '>', 0), 'units', 'asc'),
            'profitable' => $top($priced->where('profit', '>', 0), 'profit'),
            'low_margin' => $top($priced->whereNotNull('margin')->where('margin', '<', 10), 'revenue'),
            'missing' => $top($sold->where('missing', '>', 0), 'missing'),
            'unsold_count' => (clone $unsold)->count(),
            'unsold' => $unsold->orderBy('name')->orderBy('id')->limit(5)->get(['id', 'name'])->all(),
            'rising' => $top(collect($alerts)->where('delta', '>', 0), 'delta'),
            'falling' => $top(collect($alerts)->where('delta', '<', 0), 'delta', 'asc'),
        ];
    }
}
