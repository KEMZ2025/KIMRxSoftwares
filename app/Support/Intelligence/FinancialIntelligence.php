<?php

namespace App\Support\Intelligence;

use App\Models\{AccountingExpense, InsurancePayment, Payment, Purchase, Sale, SupplierPayment, User};
use App\Support\Accounting\AccountingLedgerService;
use App\Support\MoneyReceivedReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Only invoked within the authorized, read-only pilot snapshot. Money is in UGX hundredths. */
final class FinancialIntelligence
{
    public function summarize(PilotScope $scope, User $actor): array
    {
        $branch = ['client_id' => $scope->clientId, 'branch_id' => $scope->branchId];
        $from = $scope->from;
        $end = $scope->through->addDay();
        $prior = $from->isStartOfMonth() && $end->equalTo($from->addMonth())
            ? $from->subMonth() : $from->subDays((int) $from->diffInDays($end));
        $current = $this->period($actor, $branch, $from, $end);
        $previous = $this->period($actor, $branch, $prior, $from);
        $changes = [];
        foreach ($current['accounts'] as $code => $account) {
            $before = $previous['accounts'][$code]['amount'] ?? 0;
            if ($account['amount'] > $before) {
                $changes[] = $account + ['before' => $before, 'increase' => $account['amount'] - $before];
            }
        }

        $today = CarbonImmutable::today(config('app.timezone'));
        $receivables = Sale::where($branch)->where('is_active', true)->where('status', 'approved')
            ->whereNotNull('customer_id')->where('payment_type', '!=', 'insurance')->where('balance_due', '>', 0);
        $payables = Purchase::where($branch)->where('is_active', true)->whereNotNull('supplier_id')->where('balance_due', '>', 0);
        $sales = Sale::where($branch)->operational()->where('is_active', true)->where('status', 'approved')
            ->where('sale_date', '>=', $from)->where('sale_date', '<', $end);
        $lines = DB::table('sale_items as i')->joinSub($sales->select('id'), 's', 's.id', '=', 'i.sale_id');
        $quality = (clone $lines)->selectRaw('SUM(i.total_amount) AS revenue,
            SUM(CASE WHEN i.purchase_price IS NULL OR i.purchase_price <= 0 THEN 1 ELSE 0 END) AS missing,
            SUM(CASE WHEN i.purchase_price IS NULL OR i.purchase_price <= 0 THEN i.total_amount ELSE 0 END) AS affected,
            SUM(CASE WHEN i.purchase_price > 0 AND i.total_amount < i.quantity * i.purchase_price THEN 1 ELSE 0 END) AS below_cost')
            ->first();
        $linked = $lines->join('products as p', 'p.id', '=', 'i.product_id')
            ->where('p.client_id', $scope->clientId)->where('p.branch_id', $scope->branchId);

        return [
            'current' => $current, 'previous' => $previous,
            'increases' => collect($changes)->sortByDesc('increase')->take(5)->values()->all(),
            'today' => $today->toDateString(),
            'receivables' => IntelligenceEngine::minorUnits((clone $receivables)->sum('balance_due')),
            'aged' => IntelligenceEngine::minorUnits($receivables->where('sale_date', '<', $today->subDays(30))->sum('balance_due')),
            'payables' => IntelligenceEngine::minorUnits((clone $payables)->sum('balance_due')),
            'overdue' => IntelligenceEngine::minorUnits($payables->where('due_date', '<', $today->toDateString())->sum('balance_due')),
            'missing' => (int) $quality->missing, 'affected' => IntelligenceEngine::minorUnits($quality->affected ?? 0),
            'below_cost' => (int) $quality->below_cost,
            'line_gap' => IntelligenceEngine::minorUnits($quality->revenue ?? 0) - $current['salesRevenue'],
            'products' => $this->rank(clone $linked, 'p'),
            'categories' => $this->rank($linked->join('categories as c', 'c.id', '=', 'p.category_id')
                ->where('c.client_id', $scope->clientId), 'c'),
        ];
    }

    private function rank($query, string $alias): array
    {
        return $query->select("$alias.id", "$alias.name")
            ->selectRaw('ROUND(SUM(i.total_amount - i.quantity * i.purchase_price), 2) AS profit')
            ->groupBy("$alias.id", "$alias.name")
            ->havingRaw('MIN(COALESCE(i.purchase_price, 0)) > 0 AND SUM(i.total_amount - i.quantity * i.purchase_price) > 0')
            ->orderByDesc('profit')->orderBy("$alias.id")->limit(5)->get()
            ->map(fn ($row) => ['name' => $row->name, 'amount' => IntelligenceEngine::minorUnits($row->profit)])->all();
    }

    private function period(User $actor, array $branch, CarbonImmutable $from, CarbonImmutable $end): array
    {
        $through = $end->subDay()->endOfDay();
        // Reports overview and Accounting share this streaming statement, including per-entry rounding.
        $statement = app(AccountingLedgerService::class)->profitAndLoss($actor, $from->toMutable(), $through->toMutable());
        $data = ['from' => $from->toDateString(), 'to' => $through->toDateString(), 'accounts' => []];
        foreach (['salesRevenue', 'costOfSales', 'grossProfit', 'otherIncome', 'inventoryGains', 'operatingExpenses',
            'depreciationExpense', 'stockLosses', 'expiredLoss', 'damagedLoss', 'donationLoss', 'beforeInventoryGains', 'netProfit'] as $key) {
            $data[$key] = IntelligenceEngine::minorUnits($statement[$key]);
        }
        foreach ($statement['sections']->firstWhere('key', 'operating_expenses')['rows'] as $row) {
            $data['accounts'][$row['code']] = ['name' => $row['name'], 'amount' => IntelligenceEngine::minorUnits($row['statement_amount'])];
        }
        $sales = Sale::where($branch)->operational()->where('status', 'approved')->where('is_active', true)
            ->where('sale_date', '>=', $from)->where('sale_date', '<', $end);
        $data['sales_gap'] = IntelligenceEngine::minorUnits((clone $sales)->sum('total_amount')) - $data['salesRevenue'];
        $costs = DB::table('sale_items as i')->joinSub((clone $sales)->select('id'), 's', 's.id', '=', 'i.sale_id')
            ->selectRaw('ROUND(SUM(i.quantity * i.purchase_price), 2) AS invoice_cost')->groupBy('i.sale_id');
        $postedCost = DB::query()->fromSub($costs, 'costs')->where('invoice_cost', '>', 0)->sum('invoice_cost');
        $data['cost_gap'] = IntelligenceEngine::minorUnits($postedCost) - $data['costOfSales'];
        $data['discounts'] = IntelligenceEngine::minorUnits((clone $sales)->sum('discount_amount'));
        $data['profit_gap'] = $data['salesRevenue'] - $data['costOfSales'] + $data['otherIncome']
            - $data['operatingExpenses'] - $data['stockLosses'] - $data['depreciationExpense'] - $data['netProfit'];

        $payments = Payment::where($branch)->where('status', '!=', 'pending')->whereBetween('payment_date', [$from, $through]);
        $receipts = MoneyReceivedReport::summarize($sales, $payments);
        $data['checkout'] = IntelligenceEngine::minorUnits($receipts['checkout']);
        $data['collections'] = IntelligenceEngine::minorUnits($receipts['collections']);
        $data['insurers'] = IntelligenceEngine::minorUnits(InsurancePayment::where($branch)->whereBetween('payment_date', [$from, $through])
            ->selectRaw('SUM(CASE WHEN reversal_of_payment_id IS NULL THEN amount ELSE -amount END) AS net_amount')->value('net_amount') ?? 0);
        // Supplier reversals are already stored as negative amounts.
        $data['supplier'] = IntelligenceEngine::minorUnits(SupplierPayment::where($branch)->whereBetween('payment_date', [$from, $through])->sum('amount'));
        $data['posted'] = IntelligenceEngine::minorUnits(AccountingExpense::where($branch)->where('is_active', true)
            ->whereBetween('expense_date', [$from, $through])->sum('amount'));
        $data['flow'] = $data['checkout'] + $data['collections'] + $data['insurers'] - $data['supplier'] - $data['posted'];

        return $data;
    }
}
