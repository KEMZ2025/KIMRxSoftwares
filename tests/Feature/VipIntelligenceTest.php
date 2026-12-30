<?php

namespace Tests\Feature;

use App\Models\{ClientSetting, Sale, User};
use App\Support\AccessControlBootstrapper;
use App\Support\Intelligence\IntelligenceEngine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VipIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $name = 'VIP PHARMACY'): User
    {
        $client = DB::table('clients')->insertGetId(['name' => $name, 'is_active' => true]);
        $branch = DB::table('branches')->insertGetId(['name' => 'Main Branch', 'client_id' => $client,
            'code' => 'M'.$client, 'is_active' => true]);
        $user = User::factory()->create(['client_id' => $client, 'branch_id' => $branch, 'is_active' => true, 'is_super_admin' => false]);
        app(AccessControlBootstrapper::class)->ensureForUser($user);
        ClientSetting::updateOrCreate(['client_id' => $client], ['reports_enabled' => true]);

        return $user;
    }

    private function sale(User $user, array $changes = []): Sale
    {
        $id = 'TEST'.(Sale::count() + 1);
        return Sale::create($changes + ['client_id' => $user->client_id, 'branch_id' => $user->branch_id, 'served_by' => $user->id,
            'invoice_number' => $id, 'receipt_number' => $id, 'sale_type' => 'retail', 'status' => 'approved',
            'payment_type' => 'cash', 'payment_method' => 'cash', 'subtotal' => 105.04, 'total_amount' => 105.04,
            'sale_date' => '2025-11-01', 'is_active' => true]);
    }

    public function test_off_by_default(): void
    {
        DB::enableQueryLog();
        $this->artisan('intelligence:check')->expectsOutputToContain('is off')->assertSuccessful();
        $this->artisan('intelligence:check --sales')->expectsOutputToContain('is off')->assertSuccessful();
        $this->artisan('intelligence:check --inventory')->expectsOutputToContain('is off')->assertSuccessful();
        $this->artisan('intelligence:check --expiry')->expectsOutputToContain('is off')->assertSuccessful();
        $this->artisan('intelligence:check --purchasing')->expectsOutputToContain('is off')->assertSuccessful();
        $this->artisan('intelligence:check --finance')->expectsOutputToContain('is off')->assertSuccessful();
        $this->assertEmpty(DB::getQueryLog());
    }

    public function test_finance_reconciles_the_shared_statement_and_separates_cash_and_current_balances(): void
    {
        $user = $this->admin();
        $other = $this->admin('OTHER');
        $scope = $user->only('client_id', 'branch_id');
        $category = DB::table('categories')->insertGetId(['client_id' => $user->client_id, 'name' => 'Supplies']);
        $pid = DB::table('products')->insertGetId($scope + ['category_id' => $category, 'name' => 'Item A']);
        $batch = DB::table('product_batches')->insertGetId($scope + ['product_id' => $pid, 'batch_number' => 'A', 'purchase_price' => 10]);
        $sale = $this->sale($user, ['amount_paid' => 80, 'amount_received' => 80, 'discount_amount' => 2]);
        $this->sale($other);
        $this->sale($user, ['status' => 'pending']);
        $this->sale($user, ['source' => Sale::SOURCE_OPENING_BALANCE_IMPORT]);
        $this->sale($user, ['sale_date' => '2025-10-01', 'total_amount' => 40]);
        DB::table('sale_items')->insert(['sale_id' => $sale->id, 'product_id' => $pid, 'quantity' => 2,
            'purchase_price' => 20, 'unit_price' => 52.52, 'total_amount' => 105.04]);
        $payment = $scope + ['sale_id' => $sale->id, 'payment_method' => 'cash', 'payment_date' => '2025-11-02'];
        $first = DB::table('payments')->insertGetId($payment + ['amount' => 25]);
        DB::table('payments')->insert($payment + ['amount' => 5, 'reversal_of_payment_id' => $first, 'status' => 'reversal']);
        foreach (['increase' => 'count_gain', 'decrease' => 'donation'] as $direction => $reason) {
            DB::table('stock_adjustments')->insert($scope + ['product_id' => $pid, 'product_batch_id' => $batch,
                'adjustment_date' => '2025-11-03', 'direction' => $direction, 'reason' => $reason,
                'quantity' => 1, 'donation_unit_cost' => $reason === 'donation' ? 4 : null]);
        }
        foreach ([true, false] as $active) {
            DB::table('accounting_expenses')->insert($scope + ['account_code' => '50100', 'amount' => 12,
                'expense_date' => '2025-11-30 23:59:59', 'payment_method' => 'cash', 'description' => 'Rent', 'is_active' => $active]);
        }
        $supplier = DB::table('suppliers')->insertGetId(['client_id' => $user->client_id, 'name' => 'Vendor']);
        DB::table('purchases')->insert($scope + ['supplier_id' => $supplier, 'invoice_number' => 'FIN',
            'purchase_date' => '2025-09-02', 'due_date' => '2025-09-30', 'total_amount' => 90, 'balance_due' => 70]);
        foreach ([25, -5] as $amount) {
            DB::table('supplier_payments')->insert($scope + ['supplier_id' => $supplier, 'amount' => $amount,
                'payment_method' => 'petty_cash', 'payment_date' => '2025-11-04']);
        }
        DB::enableQueryLog();
        $report = app(IntelligenceEngine::class)->finance($user, '2025-11-01', '2025-11-30');
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        $this->assertSame('2025-10-01', $report['previous']['from']);
        $this->assertSame(4000, $report['previous']['salesRevenue']);
        $this->assertSame(7000, $report['overdue']);
        $this->assertSame(1200, $report['increases'][0]['increase']);
        $this->assertSame(6504, $report['categories'][0]['amount']);
        $this->assertSame(6504, $report['products'][0]['amount']);
        foreach (['salesRevenue' => 10504, 'netProfit' => 5904, 'beforeInventoryGains' => 4904, 'donationLoss' => 400,
            'stockLosses' => 400, 'sales_gap' => 0, 'profit_gap' => 0, 'checkout' => 6000, 'collections' => 2000,
            'supplier' => 2000, 'flow' => 4800, 'discounts' => 200] as $key => $value) {
            $this->assertSame($value, $report['current'][$key], $key);
        }
        $this->artisan('intelligence:check --pilot --finance --from=2025-11-01 --to=2025-11-30')
            ->expectsQuestion('VIP administrator email', $user->email)
            ->expectsOutputToContain('READ-ONLY FINANCE COMPLETE')->assertSuccessful();
    }

    public function test_finance_restricts_access_and_flags_missing_costs(): void
    {
        $admin = $this->admin();
        $other = $this->admin('OTHER');
        $this->artisan('intelligence:check --pilot --finance --inventory')->assertExitCode(2);
        $this->artisan('intelligence:check --pilot --finance --sales')->assertExitCode(2);
        $this->artisan('intelligence:check --pilot --finance')->expectsQuestion('VIP administrator email', $other->email)->assertFailed();
        $customer = DB::table('customers')->insertGetId(['client_id' => $admin->client_id, 'name' => 'Credit customer']);
        $sale = $this->sale($admin, ['customer_id' => $customer, 'payment_type' => 'credit', 'balance_due' => 105.04]);
        $pid = DB::table('products')->insertGetId($admin->only('client_id', 'branch_id') + ['name' => 'Unknown cost']);
        DB::table('sale_items')->insert(['sale_id' => $sale->id, 'product_id' => $pid, 'quantity' => 1, 'purchase_price' => 0,
            'unit_price' => 105.04, 'total_amount' => 105.04]);
        $report = app(IntelligenceEngine::class)->finance($admin, '2025-11-01', '2025-11-02');
        $this->assertSame('2025-10-30', $report['previous']['from']);
        $this->assertSame(1, $report['missing']);
        $this->assertSame(10504, $report['affected']);
        $this->assertSame(10504, $report['receivables']);
        $this->assertSame(10504, $report['aged']);
        $this->assertEmpty($report['products']);
        ClientSetting::where('client_id', $admin->client_id)->update(['accounts_enabled' => false]);
        $this->expectException(AuthorizationException::class);
        app(IntelligenceEngine::class)->finance($admin);
    }

    public function test_purchasing_uses_latest_received_price_per_supplier_with_branch_scoped_budget_and_trace(): void
    {
        $user = $this->admin();
        $other = $this->admin('OTHER');
        $scope = $user->only('client_id', 'branch_id');
        $pid = DB::table('products')->insertGetId($scope + ['name' => 'Ocid test', 'is_active' => true]);
        $supplier = fn ($name) => DB::table('suppliers')->insertGetId(['name' => $name, 'client_id' => $user->client_id, 'is_active' => true]);
        $a = $supplier('Alpha');
        $b = $supplier('Beta');
        $buy = function ($vendor, $price, $days, $header = [], $line = []) use ($scope, $pid) {
            $id = DB::table('purchases')->insertGetId($header + $scope + [
                'supplier_id' => $vendor, 'purchase_date' => today()->subDays($days), 'invoice_number' => "REF-$days",
                'invoice_status' => 'fully_received', 'source' => 'live', 'is_active' => true,
            ]);
            return DB::table('purchase_items')->insertGetId($line + [
                'purchase_id' => $id, 'product_id' => $pid, 'batch_number' => 'Lot', 'ordered_quantity' => 100,
                'received_quantity' => 100, 'quantity' => 100, 'unit_cost' => $price, 'total_cost' => 100 * $price,
                'remaining_quantity' => 0,
            ]);
        };
        $buy($a, 80, 30);
        $buy($a, 100, 10);
        $buy($b, 105, 15);
        $source = $buy($b, 120, 2);
        $buy($a, 1, 1, ['invoice_status' => 'returned_refunded']);
        $buy($a, 2, 1, ['source' => 'migrated_purchase_history']);
        $buy($a, 3, 1, [], ['received_quantity' => 0]);
        $buy($a, 4, 1, $other->only('client_id', 'branch_id'));
        $buy($a, 5, 1, [], ['deleted_at' => now()]);
        DB::table('product_batches')->insert($scope + ['product_id' => $pid, 'batch_number' => 'Lot',
            'purchase_item_id' => $source, 'expiry_date' => today()->addYear(), 'quantity_available' => 5]);
        foreach ([1, 2, 3] as $days) {
            $sale = $this->sale($user, ['sale_date' => today()->subDays($days)]);
            DB::table('sale_items')->insert(['sale_id' => $sale->id, 'product_id' => $pid,
                'quantity' => 10, 'unit_price' => 200, 'purchase_price' => 120, 'total_amount' => 2000]);
        }
        $engine = app(IntelligenceEngine::class);
        DB::enableQueryLog();
        $data = $engine->purchasing($user, 'ocid');
        $this->assertLessThanOrEqual(11, count(DB::getQueryLog()));
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        $this->assertSame(1, $data['compared']);
        $this->assertSame(100000, $data['budget']);
        $this->assertSame(20000, $data['saving']);
        $this->assertSame('Alpha', $data['results']->first()['offers'][0]['name']);
        $this->assertSame('Beta', $data['sources'][$pid]->first()->name);
        $this->assertSame(1, $data['rises']->count());
        $this->artisan("intelligence:check --pilot --purchasing --product=$pid")->expectsQuestion('VIP administrator email', $user->email)
            ->expectsOutputToContain('Lowest recorded | Alpha')->expectsOutputToContain('Below latest purchase by UGX 20.00')
            ->expectsOutputToContain('READ-ONLY PURCHASING COMPLETE')->assertSuccessful();
        DB::table('product_batches')->where('product_id', $pid)->update(['expiry_date' => today()->addDays(20)]);
        $this->assertSame(0, $engine->purchasing($user)['priced']);
        DB::table('product_batches')->where('product_id', $pid)->update(['expiry_date' => today()->addYear()]);
        $order = DB::table('local_purchase_orders')->insertGetId($scope + [
            'status' => 'issued', 'supplier_name' => 'Alpha', 'order_date' => today(), 'submission_token' => uniqid(),
        ]);
        DB::table('local_purchase_order_items')->insert(['local_purchase_order_id' => $order, 'line_number' => 1,
            'product_id' => $pid, 'description' => 'Ocid test', 'quantity' => 10, 'unit_price' => 100, 'line_total' => 1000]);
        $this->assertSame(0, $engine->purchasing($user)['priced']);
        DB::table('local_purchase_orders')->where('id', $order)->update(['status' => 'cancelled']);
        $this->assertSame(1, $engine->purchasing($user)['priced']);
        DB::table('purchase_items')->where('id', $source)->update(['remaining_quantity' => 5]);
        $this->assertSame(0, $engine->purchasing($user)['priced']);
        DB::table('purchase_items')->where('id', $source)->update(['remaining_quantity' => 0]);
        $buy($a, 20, 0);
        $this->assertSame(1, $engine->purchasing($user)['anomalies']->count());
        $this->assertSame(0, $engine->purchasing($user)['saving']);
        $buy($b, 0, 0);
        $this->assertSame(0, $engine->purchasing($user)['priced']);
        $this->assertSame(0, $engine->purchasing($user, 'not in catalogue')['matched']);
    }

    public function test_purchasing_history_is_reference_only_and_lists_reconcile_to_the_budget(): void
    {
        $user = $this->admin();
        $scope = $user->only('client_id', 'branch_id');
        $pid = DB::table('products')->insertGetId($scope + ['name' => 'History product', 'is_active' => true]);
        $supplier = fn ($name) => DB::table('suppliers')->insertGetId(['client_id' => $user->client_id, 'name' => $name, 'is_active' => true]);
        $a = $supplier('Alpha');
        $b = $supplier('Beta');
        $c = $supplier('Historical supplier');
        $buy = function ($vendor, $price, $days, $number = null) use ($scope, $pid) {
            $id = DB::table('purchases')->insertGetId($scope + [
                'supplier_id' => $vendor, 'purchase_date' => today()->subDays($days), 'invoice_number' => $number ?? "INV$days",
                'invoice_status' => 'fully_received', 'source' => 'live', 'is_active' => true,
            ]);
            DB::table('purchase_items')->insert(['purchase_id' => $id, 'product_id' => $pid, 'batch_number' => 'Lot',
                'ordered_quantity' => 10, 'received_quantity' => 10, 'quantity' => 10, 'unit_cost' => $price,
                'total_cost' => 10 * $price, 'remaining_quantity' => 0]);
        };
        foreach ([1, 2, 3] as $days) {
            $sale = $this->sale($user, ['sale_date' => today()->subDays($days)]);
            DB::table('sale_items')->insert(['sale_id' => $sale->id, 'product_id' => $pid,
                'quantity' => 10, 'unit_price' => 200, 'purchase_price' => 120, 'total_amount' => 2000]);
        }
        DB::table('stock_movements')->insert($scope + ['product_id' => $pid, 'movement_type' => 'import_opening_in']);
        $report = fn () => app(IntelligenceEngine::class)->purchasing($user, (string) $pid);
        $buy($c, 1, 365);
        $buy($c, 40, 364);
        $buy($c, 60, 180);
        $buy($c, 5, 170, 'DUP');
        $buy($c, 5, 160, 'dup');
        $buy($a, 90, 90);
        $data = $report();
        $this->assertSame(0, $data['budget']);
        $this->assertSame(1, $data['excluded']->count());
        $this->assertSame(1, $data['reasons']['older prices only: request fresh quotes']);
        $this->assertSame(1, $data['reasons']['opening import recorded: not a supplier quote']);
        $refs = $data['results']->first()['references'];
        $this->assertSame(['older 181-365d', 'historical 91-180d'], array_column($refs, 'age'));
        $this->assertSame(2, $refs[0]['count']);
        $this->assertSame(4000, $refs[0]['min']);
        $this->assertSame(5000, $refs[0]['average']);
        $this->assertSame('INV364', $refs[0]['low_invoice']);
        $this->assertSame(6000, $refs[0]['max']);
        $this->assertEquals(50, $refs[0]['spread']);
        $this->assertNull($refs[1]['spread']);
        $buy($a, 110, 89);
        $buy($b, 110, 29);
        $data = $report();
        $this->assertSame(165000, $data['budget']);
        $this->assertSame($data['budget'], $data['lists']->sum('budget'));
        $this->assertSame([$b], $data['lists']->keys()->all());
        $this->assertSame(0, $data['saving']);
        $this->assertSame(1, $data['compared']);
        $this->assertEmpty($data['results']->first()['checks']);
        $second = DB::table('products')->insertGetId($scope + ['name' => 'Second item', 'is_active' => true]);
        DB::table('purchase_items')->insert(['purchase_id' => DB::table('purchases')->where('invoice_number', 'INV89')->value('id'),
            'product_id' => $second, 'batch_number' => 'Second', 'ordered_quantity' => 1,
            'received_quantity' => 1, 'quantity' => 1, 'unit_cost' => 700, 'total_cost' => 700, 'remaining_quantity' => 0]);
        $secondRow = app(IntelligenceEngine::class)->purchasing($user, 'Second')['results'];
        $this->assertSame(70000, $secondRow->first()['references'][0]['price']);
        $this->artisan("intelligence:check --pilot --purchasing --lists --product=$pid")
            ->expectsQuestion('VIP administrator email', $user->email)
            ->expectsOutputToContain('15 stock unit x 110.00 = 1,650.00')
            ->expectsOutputToContain('min/mean/max 40.00/50.00/60.00')->assertSuccessful();
        $buy($b, 300, 15);
        $buy($b, 100, 1);
        $data = $report();
        $this->assertSame(0, $data['budget']);
        $this->assertSame(['2x change at same supplier: verify pack units'], $data['results']->first()['checks']);
        $this->artisan("intelligence:check --pilot --purchasing --product=$pid")
            ->expectsQuestion('VIP administrator email', $user->email)
            ->expectsOutputToContain('invoice INV15 | 300.00 -> 100.00 (-66.7%)')->assertSuccessful();
        $this->artisan('intelligence:check --pilot --lists')->assertExitCode(2);
    }

    public function test_purchasing_requires_authorized_vip_purchasing_and_supplier_access(): void
    {
        $user = $this->admin();
        $other = $this->admin('OTHER');
        $this->artisan('intelligence:check --pilot --purchasing --sales')->assertExitCode(2);
        $this->artisan('intelligence:check --pilot --product=123')->assertExitCode(2);
        $this->artisan('intelligence:check --pilot --purchasing')->expectsQuestion('VIP administrator email', $other->email)->assertFailed();
        foreach (['purchases_enabled', 'suppliers_enabled'] as $setting) {
            ClientSetting::where('client_id', $user->client_id)->update([$setting => false]);
            $this->artisan('intelligence:check --pilot --purchasing')->expectsQuestion('VIP administrator email', $user->email)
                ->expectsOutputToContain('Pilot unavailable')->assertFailed();
            ClientSetting::where('client_id', $user->client_id)->update([$setting => true]);
        }
    }

    public function test_expiry_shares_demand_across_lots_without_using_reserved_or_expired_units(): void
    {
        $user = $this->admin();
        $scope = $user->only('client_id', 'branch_id');
        $pid = DB::table('products')->insertGetId($scope + ['name' => 'A', 'is_active' => true]);
        $batch = fn ($days, $qty, $held = 0) => DB::table('product_batches')->insertGetId($scope + [
            'product_id' => $pid, 'batch_number' => "B$days", 'expiry_date' => today()->addDays($days),
            'quantity_available' => $qty, 'reserved_quantity' => $held, 'purchase_price' => 10,
        ]);
        $batch(60, 40);
        $batch(-1, 50);
        $batch(30, 30);
        $first = $batch(10, 17, 2);
        foreach (['approved' => 60, 'pending' => 2] as $status => $qty) {
            $sale = $this->sale($user, ['sale_date' => today()->subDay(), 'status' => $status]);
            DB::table('sale_items')->insert(['sale_id' => $sale->id, 'product_id' => $pid, 'product_batch_id' => $first,
                'quantity' => $qty, 'unit_price' => 20, 'purchase_price' => 10, 'total_amount' => 20 * $qty]);
        }
        DB::enableQueryLog();
        $result = app(IntelligenceEngine::class)->expiry($user);
        $this->assertLessThanOrEqual(6, count(DB::getQueryLog()));
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        // One unit per day: 10, then 20, then 30 units sold. Never reuse those days.
        $groups = $result['groups'];
        $this->assertSame(50000, $groups['expired']['known']);
        $this->assertSame(85000, $result['known_free']);
        $this->assertSame(45000, $groups['0-30']['known']);
        $this->assertSame([1000, 500], array_column($groups['0-30']['top'], 'left'));
        $this->assertSame(10000, $groups['31-60']['risk']);
        $this->assertSame(25000, $result['risk']);
        $this->assertSame(3, $result['at_risk']);
        $this->assertEmpty($result['holds']);
        $this->artisan('intelligence:check --pilot --expiry')->expectsQuestion('VIP administrator email', $user->email)
            ->expectsOutputToContain('known UGX 250.00')->expectsOutputToContain('READ-ONLY EXPIRY COMPLETE')->assertSuccessful();
    }

    public function test_expiry_windows_unknown_cost_and_excluded_products(): void
    {
        $user = $this->admin();
        $other = $this->admin('OTHER');
        $scope = $user->only('client_id', 'branch_id');
        $pid = DB::table('products')->insertGetId($scope + ['name' => 'Idle', 'is_active' => true]);
        foreach ([0, 30, 31, 60, 61, 90, 91, 180, 181] as $days) {
            DB::table('product_batches')->insert($scope + [
                'product_id' => $pid, 'batch_number' => "B$days", 'expiry_date' => today()->addDays($days),
                'quantity_available' => 1.5, 'purchase_price' => $days === 180 ? 0 : 20,
            ]);
        }
        foreach ([$other, $user] as $actor) {
            $branch = $actor->only('client_id', 'branch_id');
            $id = DB::table('products')->insertGetId($branch + ['name' => 'Check', 'is_active' => true, 'track_expiry' => true]);
            DB::table('product_batches')->insert($branch + ['product_id' => $id, 'batch_number' => 'X',
                'quantity_available' => 5, 'reserved_quantity' => 1, 'expiry_date' => today(), 'purchase_price' => 100]);
        }
        $result = app(IntelligenceEngine::class)->expiry($user);
        foreach (['0-30', '31-60', '61-90', '91-180'] as $period) {
            $this->assertSame(2, $result['groups'][$period]['at_risk']);
        }
        $this->assertSame(1, $result['groups']['later']['batches']);
        $this->assertSame(21000, $result['risk']);
        $this->assertSame(1, $result['unknown_risk']);
        $this->assertSame(1200, $result['holds'][0]['exposed']);
        $this->assertSame(21000, $result['holds'][0]['known_risk']);
        $this->assertCount(1, $result['review']);
        $this->artisan('intelligence:check --pilot --expiry --inventory')->assertExitCode(2);
        $this->artisan('intelligence:check --pilot --expiry --to=2025-01-01')->assertExitCode(2);
        $this->artisan('intelligence:check --pilot --expiry')->expectsQuestion('VIP administrator email', $other->email)->assertFailed();
        ClientSetting::where('client_id', $user->client_id)->update(['inventory_enabled' => false]);
        $this->expectException(AuthorizationException::class);
        app(IntelligenceEngine::class)->expiry($user);
    }

    public function test_inventory_uses_completed_days_current_free_stock_and_separate_request_counts(): void
    {
        $admin = $this->admin();
        $other = $this->admin('OTHER');
        $scope = $admin->only('client_id', 'branch_id');
        $product = fn ($name) => DB::table('products')->insertGetId($scope + [
            'name' => $name, 'is_active' => true, 'track_expiry' => true,
        ]);
        $a = $product('A');
        $b = $product('B');
        $c = $product('C');
        $d = $product('D');
        DB::table('products')->insert($other->only('client_id', 'branch_id') + ['name' => 'Other tenant', 'is_active' => true]);
        $batch = fn ($pid, $qty, $reserved, $days, $cost = 10) => DB::table('product_batches')->insertGetId($scope + [
            'product_id' => $pid, 'batch_number' => uniqid(), 'quantity_available' => $qty,
            'reserved_quantity' => $reserved, 'purchase_price' => $cost, 'expiry_date' => today()->addDays($days),
        ]);
        $id = $batch($a, 6, 2, 100);
        $batch($a, 1, 0, 0);
        $batch($b, 20, 0, -1);
        $batch($c, 7, 0, 100, 0);
        $batch($d, 8, 2, 100);
        $line = fn ($sale, $pid, $qty, $bid = null) => DB::table('sale_items')->insert([
            'sale_id' => $sale->id, 'product_id' => $pid, 'product_batch_id' => $bid,
            'quantity' => $qty, 'purchase_price' => 1, 'unit_price' => 2, 'total_amount' => 2 * $qty,
        ]);
        foreach ([0, 30, 60, 90, 91] as $days) {
            $line($this->sale($admin, ['sale_date' => today()->subDays($days)]), $a, 30);
        }
        $yesterday = today()->subDay();
        $line($this->sale($admin, ['status' => 'pending', 'sale_date' => $yesterday]), $a, 2, $id);
        $line($this->sale($other, ['sale_date' => $yesterday]), $a, 100);
        $line($this->sale($admin, ['sale_date' => $yesterday]), $b, 1);
        foreach (['pending', 'ordered', 'closed'] as $status) {
            DB::table('stock_requests')->insert($scope + ['product_id' => $b, 'medicine_name' => 'B',
                'request_key' => 'test', 'submission_token' => uniqid(), 'status' => $status, 'created_at' => $yesterday]);
        }
        DB::enableQueryLog();
        $report = app(IntelligenceEngine::class)->inventory($admin);
        $this->assertLessThanOrEqual(8, count(DB::getQueryLog()));
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        $this->assertSame(4, $report['products']);
        $this->assertSame(5000, $report['known_minor']);
        $this->assertSame(1, $report['unknown_batches']);
        $row = $report['groups']['urgent']['top'][0];
        $this->assertEquals([30, 60, 90], $row['sold']);
        $this->assertEquals(5, $row['days']);
        $this->assertSame(25, $row['suggest']);
        $this->assertSame($b, $report['groups']['out']['top'][0]['id']);
        $this->assertNull($report['requested'][0]['suggest']);
        $this->assertSame(2, $report['requested'][0]['requests']);
        $this->assertSame($c, $report['groups']['idle']['top'][0]['id']);
        $this->assertSame($d, $report['groups']['review']['top'][0]['id']);
        $this->artisan('intelligence:check --pilot --inventory')->expectsQuestion('VIP administrator email', $admin->email)
            ->expectsOutputToContain('READ-ONLY INVENTORY COMPLETE')->assertSuccessful();
    }

    public function test_inventory_weights_recent_demand_and_ranks_excess_by_known_value(): void
    {
        $admin = $this->admin();
        $scope = $admin->only('client_id', 'branch_id');
        $sales = [];
        foreach ([1, 2, 3] as $day) {
            $sales[] = $this->sale($admin, ['sale_date' => today()->subDays($day)]);
        }
        foreach ([10, 15, 45, 46, 60] as $units) {
            $id = DB::table('products')->insertGetId($scope + ['name' => "Stock $units", 'is_active' => true]);
            DB::table('product_batches')->insert($scope + ['product_id' => $id, 'batch_number' => 'B',
                'quantity_available' => $units, 'purchase_price' => 50, 'expiry_date' => today()->addYear()]);
            foreach ($sales as $sale) {
                DB::table('sale_items')->insert(['sale_id' => $sale->id, 'product_id' => $id,
                    'quantity' => 10, 'unit_price' => 70, 'purchase_price' => 50, 'total_amount' => 700]);
            }
        }
        $groups = app(IntelligenceEngine::class)->inventory($admin)['groups'];
        $this->assertEquals(20, $groups['low']['top'][0]['days']);
        $this->assertSame(5, $groups['low']['top'][0]['suggest']);
        $this->assertSame(2, $groups['covered']['count']);
        $this->assertEquals([60, 46], array_column($groups['excess']['top'], 'free'));
        $this->assertSame(530000, $groups['excess']['value_minor']);
    }

    public function test_inventory_requires_vip_inventory_access_and_current_mode(): void
    {
        $user = $this->admin();
        $other = $this->admin('OTHER');
        $this->artisan('intelligence:check --pilot --inventory --sales')->assertExitCode(2);
        $this->artisan('intelligence:check --pilot --inventory --from=2025-11-01')->assertExitCode(2);
        $this->artisan('intelligence:check --pilot --inventory')->expectsQuestion('VIP administrator email', $other->email)->assertFailed();
        ClientSetting::where('client_id', $user->client_id)->update(['inventory_enabled' => false]);
        $this->expectException(AuthorizationException::class);
        app(IntelligenceEngine::class)->inventory($user);
    }

    public function test_sales_analysis_distinguishes_header_totals_product_costs_and_trends(): void
    {
        $user = $this->admin();
        $other = $this->admin('ELOHIM DRUGSHOP');
        $product = fn ($owner, $name) => DB::table('products')->insertGetId(['name' => $name, 'is_active' => true,
            'client_id' => $owner->client_id, 'branch_id' => $owner->branch_id]);
        $a = $product($user, 'A');
        $b = $product($user, 'B');
        $c = $product($user, 'C');
        $d = $product($user, 'D');
        $foreign = $product($other, 'Other client only');
        $line = fn ($sale, $pid, $qty, $cost, $amount) => DB::table('sale_items')->insert([
            'sale_id' => $sale->id, 'product_id' => $pid, 'quantity' => $qty,
            'purchase_price' => $cost, 'unit_price' => $amount / $qty, 'total_amount' => $amount,
        ]);
        for ($i = 0; $i < 5; $i++) {
            $prior = $this->sale($user, ['sale_date' => '2025-10-01', 'total_amount' => 30]);
            $line($prior, $a, 1, 5, 10);
            $line($prior, $d, 1, 5, 20);
        }
        $sale = $this->sale($user, ['total_amount' => 210.04]);
        $line($sale, $a, 10, 5, 100.04);
        $line($sale, $b, 2, 48, 100);
        $line($sale, $c, 1, 1, 10);
        $line($this->sale($user, ['sale_type' => 'wholesale', 'total_amount' => 500,
            'sale_date' => '2025-11-30']), $c, 4, 0, 500);
        $line($this->sale($user, ['status' => 'pending']), $d, 1, 5, 100);
        $line($this->sale($other), $foreign, 100, 0, 500);
        DB::enableQueryLog();
        $report = app(IntelligenceEngine::class)->verifySales($user, '2025-11-01', '2025-11-30', true);
        $this->assertLessThanOrEqual(12, count(DB::getQueryLog()));
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        $data = $report['analysis'];
        $this->assertSame(71004, $report['amount_minor']);
        $this->assertSame(21004, $data['channels']['retail']['amount_minor']);
        $this->assertSame(50000, $data['channels']['wholesale']['amount_minor']);
        $this->assertSame(0, $data['line_minus_header']);
        $this->assertSame(0, $data['daily']['2025-11-02']);
        $this->assertSame(71004, array_sum($data['weekly']));
        $this->assertSame(71004, $data['monthly']['2025-11']);
        $this->assertSame(15000, $data['previous_minor']);
        $this->assertSame($a, $data['fast'][0]['id']);
        $this->assertSame($b, $data['slow'][0]['id']);
        $this->assertSame(5004, $data['profitable'][0]['profit']);
        $this->assertSame([$a, $b], array_column($data['profitable'], 'id'));
        $this->assertSame($b, $data['low_margin'][0]['id']);
        $this->assertSame($c, $data['missing'][0]['id']);
        $this->assertNull($data['missing'][0]['profit']);
        $this->assertSame(50000, $data['affected_minor']);
        $this->assertSame(1, $data['unsold_count']);
        $this->assertSame($d, $data['unsold'][0]->id);
        $this->assertSame($a, $data['rising'][0]['id']);
        $this->assertSame($d, $data['falling'][0]['id']);
        $this->assertStringNotContainsString('Other client only', json_encode($report));
        $this->artisan('intelligence:check --pilot --sales --from=2025-11-01 --to=2025-11-30')
            ->expectsQuestion('VIP administrator email', $user->email)
            ->expectsOutputToContain('Missing/zero cost lines: 1')->assertSuccessful();
        $this->artisan('intelligence:check --pilot --sales')
            ->expectsQuestion('VIP administrator email', $other->email)->assertFailed();
    }

    public function test_sales_window_empty_days_and_unmatched_lines_are_visible(): void
    {
        $admin = $this->admin();
        $engine = app(IntelligenceEngine::class);
        $empty = $engine->verifySales($admin, '2025-01-31', '2025-02-01', true)['analysis'];
        $this->assertSame('2025-01-29', $empty['previous_from']);
        $this->assertSame(['2025-01' => 0, '2025-02' => 0], $empty['monthly']);
        $this->assertSame([], $empty['profitable']);
        $this->sale($admin);
        $this->assertSame(-10504, $engine->verifySales($admin, '2025-11-01', null, true)['analysis']['line_minus_header']);
    }

    public function test_only_authorized_approved_sales_are_aggregated_without_writes(): void
    {
        $admin = $this->admin();
        $this->sale($admin);
        $this->sale($admin, ['sale_date' => '2025-11-30']);
        $this->sale($admin, ['sale_date' => '2025-12-01']);
        $this->sale($admin, ['is_active' => false]);
        $this->sale($admin, ['status' => 'pending']);
        $this->sale($admin, ['source' => Sale::SOURCE_OPENING_BALANCE_IMPORT]);
        $this->sale($this->admin('ELOHIM DRUGSHOP'));
        $other = DB::table('branches')->insertGetId(['client_id' => $admin->client_id, 'name' => 'Other', 'code' => 'X', 'is_active' => true]);
        $this->sale($admin, ['branch_id' => $other]);

        DB::enableQueryLog();
        $result = app(IntelligenceEngine::class)->verifySales($admin, '2025-11-01', '2025-11-30');
        $this->assertTrue($result['matches']);
        $this->assertSame(21008, $result['amount_minor']);
        $this->assertSame(2, $result['invoices']);
        $this->assertSame(['2025-11-01', '2025-11-30'], array_keys($result['daily']));
        $this->assertLessThanOrEqual(6, count(DB::getQueryLog()));
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        $this->artisan('intelligence:check --pilot --from=2025-11-01 --to=2025-11-30')
            ->expectsQuestion('VIP administrator email', $admin->email)
            ->expectsOutput('Sales Value (UGX): 210.08')->assertSuccessful();
    }

    public function test_access_is_rechecked_without_seeding_missing_roles_or_settings(): void
    {
        $admin = $this->admin();
        $engine = app(IntelligenceEngine::class);
        $this->assertSame(0, $engine->verifySales($admin)['invoices']);
        $reject = function ($actor) use ($engine) {
            try {
                $engine->verifySales($actor);
                $this->fail('Unexpected pilot access');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        };
        $other = $this->admin('ELOHIM DRUGSHOP');
        $reject($other);
        $reject($other->setActingContext($admin->client_id, $admin->branch_id));
        $reject($admin->setActingContext($other->homeClientId(), $other->homeBranchId()));
        $admin->clearActingContext();
        User::whereKey($admin->id)->update(['is_active' => false]);
        $reject($admin);
        User::whereKey($admin->id)->update(['is_active' => true]);
        $admin->roles()->detach();
        $reject($admin);
        $this->assertFalse($admin->roles()->exists());
        $admin->roles()->attach($other->roles()->first()->id);
        $reject($admin);
        $admin->roles()->sync(DB::table('roles')->where('client_id', $admin->client_id)->where('name', 'Admin')->pluck('id'));
        ClientSetting::where('client_id', $admin->client_id)->update(['reports_enabled' => false]);
        $reject($admin);
        ClientSetting::where('client_id', $admin->client_id)->delete();
        $reject($admin);
        $this->assertFalse(ClientSetting::where('client_id', $admin->client_id)->exists());
    }

    public function test_invalid_ranges_are_rejected_before_reading_sales(): void
    {
        $admin = $this->admin();
        foreach ([['2025-02-29', null], ['2025-01-01', '2025-02-01'], ['2025-01-02', '2025-01-01'], ['2999-01-01', null]] as [$from, $to]) {
            try {
                app(IntelligenceEngine::class)->verifySales($admin, $from, $to);
                $this->fail('Invalid date accepted');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
