<?php

namespace App\Support\Intelligence;

use App\Models\Purchase;
use Illuminate\Support\Facades\DB;

final class PurchasingIntelligence
{
    public function summarize(PilotScope $scope, ?string $search): array
    {
        $branch = ['client_id' => $scope->clientId, 'branch_id' => $scope->branchId];
        $today = $scope->through;
        $from = $today->subDays(89);
        $live = Purchase::query()->operational()->where($branch)->where('is_active', true)
            ->whereDoesntHave('cancellation');
        $pending = DB::table('purchase_items as i')->whereIn('i.purchase_id', (clone $live)->select('id'))
            ->whereNull('i.deleted_at')->where('i.remaining_quantity', '>', 0)->distinct()->pluck('i.product_id')->flip();
        // Issued LPOs are not linked to fulfilment. Flag them; never count them as received units.
        $issued = DB::table('local_purchase_order_items as i')
            ->join('local_purchase_orders as o', 'o.id', '=', 'i.local_purchase_order_id')
            ->where('o.client_id', $scope->clientId)->where('o.branch_id', $scope->branchId)
            ->where('o.status', 'issued')->whereNotNull('i.product_id')->distinct()->pluck('i.product_id')->flip();
        $units = DB::table('units')->where('client_id', $scope->clientId)->pluck('name', 'id');
        $invoices = (clone $live)->where('purchase_date', '>=', $from)->where('purchase_date', '<', $today->addDay())
            ->whereIn('invoice_status', ['fully_received', 'partial_received'])
            ->select('id', 'supplier_id', 'invoice_number', 'purchase_date', 'discount_amount', 'tax_amount');
        $prices = DB::table('purchase_items as i')->joinSub($invoices, 'h', 'h.id', '=', 'i.purchase_id')
            ->join('suppliers as s', 's.id', '=', 'h.supplier_id')
            ->where('s.client_id', $scope->clientId)->where('s.is_active', true)
            ->whereNull('i.deleted_at')->where('i.received_quantity', '>', 0)
            ->groupBy('i.product_id', 'h.id', 'h.purchase_date', 'h.invoice_number', 's.id', 's.name',
                'h.discount_amount', 'h.tax_amount')
            ->select('i.product_id', 'h.id', 'h.purchase_date', 'h.invoice_number', 's.id as supplier_id', 's.name',
                'h.discount_amount', 'h.tax_amount')
            ->selectRaw('MIN(i.unit_cost) AS low, MAX(i.unit_cost) AS high, SUM(i.received_quantity) AS received')
            ->orderByDesc('h.purchase_date')->orderByDesc('h.id')->get()->groupBy('product_id');

        $inventory = new InventoryIntelligence();
        $stock = $inventory->stock($scope, details: true);
        $rows = [];
        $budget = $saving = $priced = $needed = $compared = 0;
        foreach ($inventory->products($scope) as $product) {
            $id = $product->id;
            if ($search !== null && (ctype_digit($search) ? (string) $id !== $search : mb_stripos($product->name, $search) === false)) {
                continue;
            }
            $item = $stock[$id] ?? [];
            $row = $inventory->coverage($product, $item);
            $history = $this->compare($prices[$id] ?? collect());
            $checks = $history['checks'];
            if ($row['group'] === 'review') {
                $checks[] = 'stock data';
            }
            foreach ($item['lots'] ?? [] as $lot) {
                if ($lot['expiry'] && $lot['expiry'] >= $today->toDateString() && $lot['expiry'] <= $today->addDays(30)->toDateString()) {
                    $checks[] = 'expiry within 30 days';
                    break;
                }
            }
            if (isset($pending[$id])) {
                $checks[] = 'outstanding receipt';
            }
            if (isset($issued[$id])) {
                $checks[] = 'verify issued LPO';
            }
            if (!$history['offers']) {
                $checks[] = 'no comparable price';
            }
            $qty = $row['suggest'];
            $needed += (int) ($qty !== null);
            $compared += (int) (count($history['offers']) > 1 && !$history['checks']);
            $cost = $delta = null;
            if ($qty && !$checks) {
                $cost = $qty * $history['offers'][0]['price'];
                $delta = $qty * $history['difference'];
                $budget += $cost;
                $saving += $delta;
                $priced++;
            }
            $rows[] = $row + ['unit' => $units[$product->unit_id] ?? 'stock unit', 'checks' => $checks,
                'budget' => $cost, 'saving' => $delta] + $history;
        }
        $all = collect($rows);
        $sources = collect();
        if ($search !== null && $rows) {
            $sources = DB::table('product_batches as b')
                ->leftJoin('purchase_items as i', fn ($join) => $join->on('i.id', '=', 'b.purchase_item_id')
                    ->on('i.product_id', '=', 'b.product_id')->whereNull('i.deleted_at'))
                ->leftJoinSub($live->select('id', 'supplier_id', 'invoice_number'), 'p', 'p.id', '=', 'i.purchase_id')
                ->leftJoin('suppliers as s', fn ($join) => $join->on('s.id', '=', DB::raw('COALESCE(p.supplier_id, b.supplier_id)'))
                    ->where('s.client_id', $scope->clientId))
                ->where('b.client_id', $scope->clientId)->where('b.branch_id', $scope->branchId)
                ->whereIn('b.product_id', $all->take(10)->pluck('id'))->where('b.is_active', true)
                ->where('b.quantity_available', '>', 0)->orderBy('b.expiry_date')->orderBy('b.id')
                ->get(['b.product_id', 'b.batch_number', 'b.expiry_date', 's.name', 'p.invoice_number',
                    'b.supplier_id as batch_supplier', 'p.supplier_id as invoice_supplier'])->groupBy('product_id');
        }

        return [
            'start' => $from->toDateString(), 'today' => $today->toDateString(), 'matched' => count($rows),
            'budget' => $budget, 'saving' => $saving, 'priced' => $priced, 'needed' => $needed, 'compared' => $compared,
            'results' => $search === null ? null : $all->take(10), 'sources' => $sources,
            'savings' => $all->where('saving', '>', 0)->sortByDesc('saving')->take(5),
            'urgent' => $all->whereNotNull('budget')->sortBy([['days', 'asc'], ['budget', 'desc']])->take(5),
            'alternatives' => $all->where('difference', '>', 0)->sortByDesc('difference')->take(5),
            'rises' => $all->where('rise', '>=', 10)->sortByDesc('rise')->take(5),
            'held' => $all->whereNotNull('suggest')->whereNull('budget')->sortBy('days')->take(5),
            'anomalies' => $all->where('suspect', true)->take(5),
            'excess' => $all->whereIn('group', ['excess', 'idle'])->sortByDesc('value_minor')->take(5),
        ];
    }

    private function compare($history): array
    {
        $seen = $offers = $checks = $numbers = [];
        $rise = $previous = null;
        $latest = $history->first();
        foreach ($history as $h) {
            $supplier = $h->supplier_id;
            $number = mb_strtoupper(trim((string) $h->invoice_number));
            if ($number !== '' && isset($numbers[$supplier][$number])) {
                $checks[] = 'repeated supplier invoice';
            }
            $numbers[$supplier][$number] = true;
            $price = IntelligenceEngine::minorUnits($h->low);
            $invalid = $price <= 0 || $price !== IntelligenceEngine::minorUnits($h->high)
                || (float) $h->discount_amount != 0 || (float) $h->tax_amount != 0;
            if (isset($seen[$supplier])) {
                if ($supplier === $latest->supplier_id && !$previous) {
                    $previous = $h;
                    if (!$invalid && isset($offers[$supplier])) {
                        $rise = 100 * ($offers[$supplier]['price'] - $price) / $price;
                    }
                }
                continue;
            }
            // Do not silently fall back to a cheaper older price when the latest invoice is ambiguous.
            $seen[$supplier] = true;
            if ($invalid) {
                $checks[] = 'mixed, missing or adjusted invoice price';
                continue;
            }
            $offers[$supplier] = ['supplier' => $supplier, 'name' => $h->name, 'price' => $price,
                'date' => substr($h->purchase_date, 0, 10), 'invoice' => $h->invoice_number, 'received' => $h->received];
        }
        $last = $offers[$latest->supplier_id ?? 0] ?? null;
        $offers = collect($offers)->sortBy('price')->values()->all();
        $suspect = $offers && (end($offers)['price'] >= 2 * $offers[0]['price']
            || ($rise !== null && ($rise >= 100 || $rise <= -50)));
        if ($suspect) {
            $checks[] = '2x price range: verify pack units';
        }

        return ['offers' => $offers, 'latest' => $last, 'checks' => array_unique($checks), 'suspect' => $suspect,
            'rise' => $rise, 'prior' => $rise === null ? null : IntelligenceEngine::minorUnits($previous->low),
            'difference' => $last && !$checks ? $last['price'] - $offers[0]['price'] : 0];
    }
}
