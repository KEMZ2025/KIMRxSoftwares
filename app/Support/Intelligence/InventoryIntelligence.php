<?php

namespace App\Support\Intelligence;

use App\Models\Sale;
use Illuminate\Support\Facades\DB;

final class InventoryIntelligence
{
    public function products(PilotScope $scope): iterable
    {
        $today = $scope->through;
        $branch = ['client_id' => $scope->clientId, 'branch_id' => $scope->branchId];
        $sales = Sale::query()->where($branch)->where('is_active', true)->where('status', 'approved')
            ->operational()->where('sale_date', '>=', $today->subDays(90))->where('sale_date', '<', $today)
            ->select('id', 'sale_date');
        $demand = DB::table('sale_items as i')->joinSub($sales, 's', 's.id', '=', 'i.sale_id')
            ->select('i.product_id')->groupBy('i.product_id')
            ->selectRaw('SUM(CASE WHEN s.sale_date >= ? THEN i.quantity ELSE 0 END) AS q30', [$today->subDays(30)])
            ->selectRaw('SUM(CASE WHEN s.sale_date >= ? THEN i.quantity ELSE 0 END) AS q60', [$today->subDays(60)])
            ->selectRaw('SUM(i.quantity) AS q90, COUNT(DISTINCT DATE(s.sale_date)) AS selling_days');
        return DB::table('products as p')->where('p.client_id', $scope->clientId)
            ->where('p.branch_id', $scope->branchId)->where('p.is_active', true)
            ->leftJoinSub($demand, 'd', 'd.product_id', '=', 'p.id')
            ->select('p.id', 'p.name', 'p.unit_id', 'd.q30', 'd.q60', 'd.q90', 'd.selling_days')->orderBy('p.id')->cursor();
    }

    public function summarize(PilotScope $scope): array
    {
        $today = $scope->through;
        $branch = ['client_id' => $scope->clientId, 'branch_id' => $scope->branchId];
        $requests = DB::table('stock_requests')->where($branch)->where('created_at', '>=', $today->subDays(90))
            ->where('created_at', '<', $today)->whereIn('status', ['pending', 'ordered'])
            ->groupBy('product_id')->selectRaw('product_id, COUNT(*) AS open_count')->pluck('open_count', 'product_id');
        $stock = $this->stock($scope);

        $groups = array_fill_keys(['review', 'out', 'urgent', 'low', 'covered', 'excess', 'idle', 'empty'], []);
        $signals = [];
        $known = $unknown = $count = 0;
        foreach ($this->products($scope) as $p) {
            $count++;
            $batch = $stock[$p->id] ?? [];
            $free = $batch['free'] ?? 0;
            $value = $batch['value'] ?? 0;
            $known += $value;
            $unknown += $batch['unknown'] ?? 0;
            $row = $this->coverage($p, $batch, (int) ($requests[$p->id] ?? 0));
            $group = $row['group'];
            $groups[$group][] = $row;
            if (!$free && $row['requests'] && $group !== 'review') {
                $signals[] = $row;
            }
        }

        $summary = [];
        foreach ($groups as $key => $rows) {
            $priority = match ($key) {
                'out' => [['requests', 'desc'], ['selling_days', 'desc']],
                'urgent', 'low' => [['days', 'asc'], ['selling_days', 'desc']],
                default => [['value_minor', 'desc']],
            };
            $summary[$key] = [
                'count' => count($rows), 'value_minor' => array_sum(array_column($rows, 'value_minor')),
                'top' => $this->top($rows, $priority),
            ];
        }

        return [
            'today' => $today->toDateString(), 'start' => $today->subDays(90)->toDateString(),
            'end' => $today->subDay()->toDateString(), 'products' => $count, 'known_minor' => $known,
            'unknown_batches' => $unknown, 'groups' => $summary, 'unlisted_requests' => (int) ($requests[''] ?? 0),
            'requested_count' => count($signals), 'requested' => $this->top($signals, [['requests', 'desc']]),
        ];
    }

    public function coverage(object $p, array $batch, int $requests = 0): array
    {
        $free = $batch['free'] ?? 0;
        $value = $batch['value'] ?? 0;
        $q30 = IntelligenceEngine::minorUnits($p->q30 ?? 0);
        $q60 = IntelligenceEngine::minorUnits($p->q60 ?? 0);
        $q90 = IntelligenceEngine::minorUnits($p->q90 ?? 0);
        // Quantities in hundredths. Summing cumulative windows weights successive 30-day blocks 3:2:1.
        $weighted = $q30 + $q60 + $q90;
        $days = $weighted > 0 ? $free * 180 / $weighted : null;
        $group = match (true) {
            !empty($batch['review']), $q30 < 0, $q60 < $q30, $q90 < $q60 => 'review',
            !$q90 => $free ? 'idle' : 'empty',
            !$free => 'out',
            $days <= 7 => 'urgent',
            $days < 30 => 'low',
            $days > 90 => 'excess',
            default => 'covered',
        };
        return [
            'group' => $group,
            'id' => $p->id, 'name' => $p->name, 'sold' => [$q30 / 100, $q60 / 100, $q90 / 100],
            'free' => $free / 100, 'days' => $group === 'review' ? null : $days,
            'requests' => $requests, 'selling_days' => (int) $p->selling_days,
            'value_minor' => $value, 'unknown' => $batch['unknown'] ?? 0,
            'suggest' => in_array($group, ['out', 'urgent', 'low'], true) && $p->selling_days >= 3 && $q30 > 0
                ? (int) ceil(($weighted - 6 * $free) / 600) : null,
        ];
    }

    private function top(array $rows, array $priority): array
    {
        $priority[] = ['id', 'asc'];

        return collect($rows)->sortBy($priority)->take(5)->values()->all();
    }

    public function stock(PilotScope $scope, bool $details = false): array
    {
        $pending = DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')
            ->where('s.client_id', $scope->clientId)->where('s.branch_id', $scope->branchId)
            ->where('s.is_active', true)->where('s.status', 'pending')
            ->groupBy('i.product_batch_id')->selectRaw('i.product_batch_id, SUM(i.quantity) AS held');
        $batches = DB::table('product_batches as b')->join('products as p', 'p.id', '=', 'b.product_id')
            ->leftJoinSub($pending, 'r', 'r.product_batch_id', '=', 'b.id')
            ->where('b.client_id', $scope->clientId)->where('b.branch_id', $scope->branchId)
            ->where('p.client_id', $scope->clientId)->where('p.branch_id', $scope->branchId)
            ->where('b.is_active', true)->where('p.is_active', true)
            ->select('b.product_id', 'b.quantity_available', 'b.purchase_price', 'b.reserved_quantity',
                'b.expiry_date', 'p.track_expiry', 'r.held');
        if ($details) {
            $batches->addSelect('b.id', 'b.batch_number', 'b.supplier_id')
                ->orderBy('b.product_id')->orderBy('b.expiry_date')->orderBy('b.id');
        }
        $stock = [];
        foreach ($batches->cursor() as $b) {
            $id = $b->product_id;
            $stock[$id] ??= ['free' => 0, 'value' => 0, 'unknown' => 0];
            $qty = IntelligenceEngine::minorUnits($b->quantity_available);
            $held = IntelligenceEngine::minorUnits($b->held ?? 0);
            $stored = IntelligenceEngine::minorUnits($b->reserved_quantity);
            if ($held !== $stored || $held < 0 || $held > $qty || ($qty > 0 && !$b->expiry_date && $b->track_expiry)) {
                $stock[$id]['review'] = true;
                continue;
            }
            if ($qty <= $held) {
                continue;
            }
            $free = $qty - $held;
            $cost = IntelligenceEngine::minorUnits($b->purchase_price ?? 0);
            if ($details) {
                $stock[$id]['lots'][] = [
                    'id' => $b->id, 'number' => $b->batch_number, 'supplier' => $b->supplier_id,
                    'expiry' => $b->expiry_date, 'free' => $free, 'cost' => $cost > 0 ? $cost : null,
                ];
            }
            if ($b->expiry_date && $b->expiry_date < $scope->through->toDateString()) {
                continue;
            }
            $stock[$id]['free'] += $free;
            if ($cost > 0) {
                $stock[$id]['value'] += (int) round($free * $cost / 100);
            } else {
                $stock[$id]['unknown']++;
            }
        }

        return $stock;
    }
}
