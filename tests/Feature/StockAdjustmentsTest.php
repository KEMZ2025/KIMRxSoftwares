<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockAdjustmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_matching_receipt_or_increase_needs_fresh_confirmation(): void
    {
        [$user] = $this->createUserContext();
        $batch = $this->createBatchForUser($user);
        $this->actingAs($user);
        $route = route('stock.adjust.store', $batch->id);
        $input = ['submission_token' => (string) \Illuminate\Support\Str::uuid(), 'direction' => 'increase', 'reason' => 'count_gain', 'quantity' => 10, 'adjustment_date' => now()->format('Y-m-d\TH:i')];
        \App\Models\StockMovement::create([
            'client_id' => $user->client_id, 'branch_id' => $user->branch_id,
            'product_id' => $batch->product_id, 'product_batch_id' => $batch->id,
            'movement_type' => 'purchase_in', 'reference_type' => 'purchase',
            'reference_id' => $batch->purchaseItem->purchase_id, 'quantity_in' => 10,
            'quantity_out' => 0, 'balance_after' => 20, 'created_by' => $user->id,
        ]);
        $this->post($route, $input)->assertSessionHasErrors('quantity')->assertSessionHas('adjustment_review');
        $this->assertEquals(20, $batch->fresh()->quantity_available);
        $input['confirm_adjustment'] = session('adjustment_review');
        $this->get(route('stock.adjust.create', $batch))->assertSee('I verified');
        $this->post($route, $input)->assertRedirect(route('stock.index'));
        $this->post($route, $input)->assertSessionHasErrors('submission_token');
        $input['submission_token'] = (string) \Illuminate\Support\Str::uuid();
        $this->post($route, $input)->assertSessionHasErrors('quantity');
        $this->assertEquals(30, $batch->fresh()->quantity_available);
        $this->assertDatabaseCount('stock_adjustments', 1);
    }

    public function test_repeated_decreases_from_different_forms_require_review(): void
    {
        [$user] = $this->createUserContext();
        $batch = $this->createBatchForUser($user);
        $this->actingAs($user);
        $url = route('stock.adjust.store', $batch);
        $input = ['direction' => 'decrease', 'quantity' => 5, 'reason' => 'count_loss',
            'submission_token' => (string) \Illuminate\Support\Str::uuid(), 'adjustment_date' => now()->toDateTimeString()];
        $this->post($url, $input)->assertRedirect(route('stock.index'));
        $this->post($url, $input)->assertSessionHasErrors('submission_token');
        $input['submission_token'] = (string) \Illuminate\Support\Str::uuid();
        $this->post($url, $input)->assertSessionHas('adjustment_review');
        $this->assertEquals(15, $batch->fresh()->quantity_available);
        $input['confirm_adjustment'] = session('adjustment_review');
        $this->post($url, $input)->assertRedirect(route('stock.index'));
        $this->assertEquals(10, $batch->fresh()->quantity_available);
    }

    public function test_profit_reports_match_ledger_and_show_gain_separately(): void
    {
        [$user] = $this->createUserContext();
        app(\App\Support\AccessControlBootstrapper::class)->ensureForUser($user);
        $batch = $this->createBatchForUser($user);
        $this->actingAs($user);
        $route = route('stock.adjust.store', $batch);
        $input = ['submission_token' => (string) \Illuminate\Support\Str::uuid(), 'quantity' => 3, 'adjustment_date' => now()->toDateTimeString(), 'direction' => 'increase', 'reason' => 'count_gain'];
        $this->post($route, $input)->assertRedirect(route('stock.index'));
        $input['submission_token'] = (string) \Illuminate\Support\Str::uuid();
        $this->post($route, $input)->assertSessionHasErrors('quantity');
        $this->post($route, ['quantity' => 1, 'direction' => 'decrease', 'reason' => 'damaged'] + $input)
            ->assertRedirect(route('stock.index'));
        $ledger = app(\App\Support\Accounting\AccountingLedgerService::class);
        $profit = $ledger->profitAndLoss($user, today(), today()->endOfDay());
        $this->assertEquals(200, $profit['netProfit']);
        $report = $this->get(route('reports.index', ['report' => 'profit_loss']))->assertOk();
        $rows = collect($report->viewData('profitLossRows'))->pluck('amount', 'label');
        $this->assertEquals(300, $rows['Inventory Adjustment Gains']);
        $this->assertEquals(-100, $rows['Profit Before Inventory Gains']);
        $this->assertEquals($profit['netProfit'], $rows['Net Profit After Expenses']);
        $this->get(route('reports.index'))->assertOk()->assertViewHas('overallNetProfitCard', fn ($card) => $card['value'] == 200);
    }

    public function test_admin_cost_alert_scopes_stock_and_approved_sales(): void
    {
        [$user] = $this->createUserContext();
        app(\App\Support\AccessControlBootstrapper::class)->ensureForUser($user);
        $batch = $this->createBatchForUser($user, ['purchase_price' => 0]);
        $this->createPendingSaleForBatch($user, $batch, 1);
        DB::table('sale_items')->where('product_batch_id', $batch->id)->update(['purchase_price' => 0]);
        [$other] = $this->createUserContext();
        $foreign = $this->createBatchForUser($other, ['purchase_price' => 0]);
        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertViewHas('costWarnings', fn ($data) => $data['batches'] === 1 && $data['lines'] == 0);
        DB::table('sales')->where('client_id', $user->client_id)->update(['status' => 'approved', 'sale_date' => now()]);
        $this->get(route('dashboard'))->assertOk()->assertSee('Missing or zero purchase cost')
            ->assertSee($batch->batch_number)->assertDontSee($foreign->batch_number)
            ->assertViewHas('costWarnings', fn ($data) => $data['lines'] == 1);
    }

    public function test_adjustment_reasons_are_limited_to_the_selected_direction(): void
    {
        [$user] = $this->createUserContext();
        $batch = $this->createBatchForUser($user);
        $form = $this->actingAs($user)->get(route('stock.adjust.create', $batch->id))
            ->assertOk()->assertSee('Select direction first');
        $options = $form->viewData('reasonsByDirection');
        $this->assertSame(['count_gain', 'found_stock', 'customer_return', 'other'], array_keys($options['increase']));
        $this->assertSame([
            'supplier_return', 'count_loss', 'damaged', 'expired', 'theft_loss', 'sample_use', 'donation', 'other',
        ], array_keys($options['decrease']));

        foreach (['increase' => 'decrease', 'decrease' => 'increase'] as $direction => $opposite) {
            foreach (array_diff_key($options[$opposite], $options[$direction]) as $reason => $label) {
                $this->post(route('stock.adjust.store', $batch->id), [
                    'direction' => $direction, 'reason' => $reason,
                    'quantity' => 1, 'adjustment_date' => now()->toDateTimeString(),
                ])->assertSessionHasErrors('reason');
            }
        }
        $this->assertDatabaseCount('stock_adjustments', 0);
    }

    public function test_donations_reduce_stock_and_profit_once_at_the_original_cost(): void
    {
        [$user] = $this->createUserContext();
        app(\App\Support\AccessControlBootstrapper::class)->ensureForUser($user);
        $batch = $this->createBatchForUser($user);
        $this->actingAs($user);
        $route = route('stock.adjust.store', $batch->id);
        $input = ['submission_token' => (string) \Illuminate\Support\Str::uuid(), 'reason' => 'donation', 'quantity' => 3, 'adjustment_date' => now()->toDateTimeString()];
        $this->post($route, ['direction' => 'increase'] + $input)->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('stock_adjustments', 0);
        $this->post($route, ['direction' => 'decrease'] + $input)->assertRedirect(route('stock.index'));
        $this->assertEquals(17, $batch->fresh()->quantity_available);
        $batch->refresh()->update(['purchase_price' => 120]);

        $ledger = app(\App\Support\Accounting\AccountingLedgerService::class);
        $this->assertEquals(300, $ledger->profitAndLoss($user, today(), today()->endOfDay())['stockLosses']);
        $report = $this->get(route('reports.index', ['report' => 'profit_loss']))->assertOk();
        $lines = collect($report->viewData('profitLossRows'))->pluck('amount', 'label');
        $this->assertEquals(-300, $lines['Stock Donations (at cost)']);
        $this->assertEquals(0, $lines['Other Stock Losses']);
        $this->assertEquals(-300, $lines['Net Profit After Expenses']);

        $entry = \App\Models\StockAdjustment::sole();
        for ($i = 0; $i < 15; $i++) {
            $entry->replicate()->save();
        }
        $filters = ['report' => 'adjustments', 'adjustment_reason' => 'donation'];
        $this->get(route('reports.index', $filters))->assertOk()->assertSee('4,800.00');
        $print = $this->get(route('reports.print', $filters))->assertOk()->assertSee('4,800.00');
        $this->assertCount(16, $print->viewData('selectedAdjustmentReport'));
        $csv = $this->get(route('reports.download', $filters))->assertOk()->streamedContent();
        $this->assertStringContainsString('4800', $csv);
        $this->get(route('reports.index', ['report' => 'adjustments', 'adjustment_reason' => 'expired']))
            ->assertViewHas('donationLoss', 0);
    }

    public function test_stock_routes_are_unblocked(): void
    {
        [$user] = $this->createUserContext();
        $batch = $this->createBatchForUser($user, [
            'batch_number' => 'BATCH-OPEN-001',
        ]);

        $this->actingAs($user)
            ->get(route('stock.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('stock.adjust.create', $batch->id))
            ->assertOk()
            ->assertSee('id="quantity"', false)
            ->assertSee("quantityInput?.addEventListener('wheel'", false)
            ->assertSee('event.preventDefault()', false);
    }

    public function test_stock_increase_adjustment_updates_batch_and_logs_history(): void
    {
        [$user] = $this->createUserContext();
        $batch = $this->createBatchForUser($user, [
            'batch_number' => 'BATCH-INC-001',
            'quantity_received' => 50,
            'quantity_available' => 50,
            'reserved_quantity' => 5,
        ]);
        $this->createPendingSaleForBatch($user, $batch, 5);

        $response = $this->actingAs($user)->post(route('stock.adjust.store', $batch->id), [
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
            'direction' => 'increase',
            'reason' => 'count_gain',
            'quantity' => 10,
            'adjustment_date' => '2026-04-19 15:00:00',
            'note' => 'Physical count found extra stock.',
        ]);

        $response->assertRedirect(route('stock.index'));

        $this->assertDatabaseHas('product_batches', [
            'id' => $batch->id,
            'quantity_received' => 60,
            'quantity_available' => 60,
            'reserved_quantity' => 5,
        ]);

        $this->assertDatabaseHas('stock_adjustments', [
            'product_batch_id' => $batch->id,
            'direction' => 'increase',
            'reason' => 'count_gain',
            'quantity' => 10,
            'quantity_available_before' => 50,
            'quantity_available_after' => 60,
            'adjusted_by' => $user->id,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'product_batch_id' => $batch->id,
            'movement_type' => 'adjustment_in',
            'reference_type' => 'stock_adjustment',
            'quantity_in' => 10,
            'quantity_out' => 0,
            'balance_after' => 60,
            'created_by' => $user->id,
        ]);
    }

    public function test_stock_decrease_adjustment_cannot_touch_reserved_stock(): void
    {
        [$user] = $this->createUserContext();
        $batch = $this->createBatchForUser($user, [
            'batch_number' => 'BATCH-DEC-001',
            'quantity_received' => 40,
            'quantity_available' => 40,
            'reserved_quantity' => 15,
        ]);
        $this->createPendingSaleForBatch($user, $batch, 15);

        $response = $this->from(route('stock.adjust.create', $batch->id))
            ->actingAs($user)
            ->post(route('stock.adjust.store', $batch->id), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'direction' => 'decrease',
                'reason' => 'damaged',
                'quantity' => 30,
                'adjustment_date' => '2026-04-19 16:00:00',
                'note' => 'Should fail because only 25 is free.',
            ]);

        $response->assertRedirect(route('stock.adjust.create', $batch->id));
        $response->assertSessionHasErrors('quantity');

        $this->assertDatabaseMissing('stock_adjustments', [
            'product_batch_id' => $batch->id,
            'direction' => 'decrease',
            'quantity' => 30,
        ]);

        $this->assertDatabaseHas('product_batches', [
            'id' => $batch->id,
            'quantity_received' => 40,
            'quantity_available' => 40,
            'reserved_quantity' => 15,
        ]);
    }

    public function test_stock_and_sale_batch_views_sync_stale_reserved_quantity_when_no_pending_sale_exists(): void
    {
        [$user] = $this->createUserContext();
        $batch = $this->createBatchForUser($user, [
            'batch_number' => 'BATCH-STALE-001',
            'quantity_received' => 25,
            'quantity_available' => 25,
            'reserved_quantity' => 12,
        ]);

        $this->actingAs($user)
            ->get(route('stock.index'))
            ->assertOk();

        $this->assertDatabaseHas('product_batches', [
            'id' => $batch->id,
            'reserved_quantity' => 0,
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('products.sale-batches', $batch->product_id));

        $response->assertOk();
        $response->assertJsonFragment([
            'id' => $batch->id,
            'reserved_quantity' => 0,
            'free_stock' => 25,
        ]);
    }

    public function test_stock_search_shows_matching_active_product_without_a_batch(): void
    {
        [$user] = $this->createUserContext();

        $product = Product::create([
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'name' => 'Missing Stock Medicine',
            'strength' => '250mg',
            'barcode' => 'NO-STOCK-250',
            'purchase_price' => 100,
            'retail_price' => 180,
            'wholesale_price' => 150,
            'track_batch' => true,
            'track_expiry' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('stock.index', ['search' => 'Missing Stock']))
            ->assertOk()
            ->assertSee('Missing Stock Medicine')
            ->assertSee('No batch')
            ->assertSee('No Stock')
            ->assertSee(route('stock.adjust.create', ['batch' => 'new', 'product' => $product->id]), false);
    }

    public function test_first_stock_adjustment_creates_a_dispensing_batch_for_product_without_stock(): void
    {
        [$user] = $this->createUserContext();
        $product = Product::create([
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'name' => 'Found Sample Medicine',
            'strength' => '100mg',
            'purchase_price' => 420,
            'retail_price' => 800,
            'wholesale_price' => 650,
            'track_batch' => true,
            'track_expiry' => true,
            'is_active' => true,
        ]);

        $createUrl = route('stock.adjust.create', ['batch' => 'new', 'product' => $product->id]);
        $this->actingAs($user)->get($createUrl)
            ->assertOk()
            ->assertSee('Start Stock Batch')
            ->assertSee('Found Sample Medicine')
            ->assertSee('Batch Number');

        $response = $this->from($createUrl)
            ->actingAs($user)
            ->post(route('stock.adjust.store', 'new'), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'product_id' => $product->id,
                'batch_number' => 'FOUND-SAMPLE-001',
                'expiry_date' => '2027-08-31',
                'direction' => 'increase',
                'reason' => 'found_stock',
                'quantity' => 12,
                'adjustment_date' => '2026-09-04 11:30:00',
                'note' => 'Samples found during physical count.',
            ]);

        $response->assertRedirect(route('stock.index'))
            ->assertSessionHasNoErrors();

        $batch = ProductBatch::query()->where('product_id', $product->id)->sole();
        $this->assertSame('FOUND-SAMPLE-001', $batch->batch_number);
        $this->assertSame('2027-08-31', $batch->expiry_date?->format('Y-m-d'));
        $this->assertEquals(12, $batch->quantity_received);
        $this->assertEquals(12, $batch->quantity_available);
        $this->assertEquals(0, $batch->reserved_quantity);
        $this->assertEquals(420, $batch->purchase_price);
        $this->assertEquals(800, $batch->retail_price);
        $this->assertEquals(650, $batch->wholesale_price);

        $this->assertDatabaseHas('stock_adjustments', [
            'product_batch_id' => $batch->id,
            'direction' => 'increase',
            'reason' => 'found_stock',
            'quantity' => 12,
            'quantity_available_before' => 0,
            'quantity_available_after' => 12,
            'adjusted_by' => $user->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_batch_id' => $batch->id,
            'movement_type' => 'adjustment_in',
            'reference_type' => 'stock_adjustment',
            'quantity_in' => 12,
            'balance_after' => 12,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->getJson(route('products.sale-batches', $product->id))
            ->assertOk()
            ->assertJsonFragment([
                'id' => $batch->id,
                'batch_number' => 'FOUND-SAMPLE-001',
                'free_stock' => 12,
            ]);
    }

    public function test_first_stock_batch_rejects_missing_expiry_decrease_and_foreign_product(): void
    {
        [$user] = $this->createUserContext();
        $product = Product::create([
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'name' => 'Protected Zero Stock Medicine',
            'purchase_price' => 100,
            'retail_price' => 180,
            'wholesale_price' => 150,
            'track_batch' => true,
            'track_expiry' => true,
            'is_active' => true,
        ]);
        [, $foreignClientId, $foreignBranchId] = $this->createUserContext();
        $foreignProduct = Product::create([
            'client_id' => $foreignClientId,
            'branch_id' => $foreignBranchId,
            'name' => 'Foreign Zero Stock Medicine',
            'purchase_price' => 100,
            'retail_price' => 180,
            'wholesale_price' => 150,
            'track_batch' => true,
            'track_expiry' => true,
            'is_active' => true,
        ]);
        $payload = [
            'product_id' => $product->id,
            'batch_number' => 'PROTECTED-001',
            'expiry_date' => '2027-08-31',
            'direction' => 'increase',
            'reason' => 'found_stock',
            'quantity' => 5,
            'adjustment_date' => '2026-09-04 12:00:00',
        ];

        $this->actingAs($user)
            ->post(route('stock.adjust.store', 'new'), array_replace($payload, ['expiry_date' => '']))
            ->assertSessionHasErrors('expiry_date');
        $this->actingAs($user)
            ->post(route('stock.adjust.store', 'new'), array_replace($payload, ['direction' => 'decrease']))
            ->assertSessionHasErrors('direction');
        $this->actingAs($user)
            ->post(route('stock.adjust.store', 'new'), array_replace($payload, ['product_id' => $foreignProduct->id]))
            ->assertSessionHasErrors('product_id');

        $this->assertDatabaseMissing('product_batches', ['product_id' => $product->id]);
        $this->assertDatabaseMissing('product_batches', ['product_id' => $foreignProduct->id]);
        $this->assertDatabaseCount('stock_adjustments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stock_screen_matches_dispensing_prices_for_copied_import_prices(): void
    {
        [$user] = $this->createUserContext();

        $copiedBatch = $this->createBatchForUser($user, [
            'batch_number' => 'COPIED-PRICE-001',
            'retail_price' => 2500,
            'wholesale_price' => 2500,
        ]);
        $copiedBatch->product->update([
            'name' => 'Copied Import Price Medicine',
            'retail_price' => 2500,
            'wholesale_price' => 2100,
        ]);

        $specificBatch = $this->createBatchForUser($user, [
            'batch_number' => 'SPECIFIC-PRICE-001',
            'retail_price' => 2700,
            'wholesale_price' => 2300,
        ]);
        $specificBatch->product->update([
            'name' => 'Batch Specific Price Medicine',
            'retail_price' => 2500,
            'wholesale_price' => 2100,
        ]);

        $response = $this->actingAs($user)->get(route('stock.index'));

        $response->assertOk()
            ->assertSeeInOrder([
                'Copied Import Price Medicine',
                'Retail:</span> 2,500.00',
                'Wholesale:</span> 2,100.00',
            ], false)
            ->assertSeeInOrder([
                'Batch Specific Price Medicine',
                'Retail:</span> 2,700.00',
                'Wholesale:</span> 2,300.00',
            ], false);
    }

    public function test_stock_values_match_quantities_and_batch_prices(): void
    {
        [$user] = $this->createUserContext();
        $batch = $this->createBatchForUser($user, [
            'quantity_available' => 10,
            'reserved_quantity' => 2,
            'purchase_price' => 100,
            'retail_price' => 150,
            'wholesale_price' => 130,
        ]);
        $this->createPendingSaleForBatch($user, $batch, 2);
        $this->actingAs($user)->get(route('stock.index'))
            ->assertOk()
            ->assertViewHas('stockValues', function ($values) {
                return $values['available'] == ['purchase' => 1000, 'retail' => 1500, 'wholesale' => 1300]
                    && $values['reserved'] == ['purchase' => 200, 'retail' => 300, 'wholesale' => 260]
                    && $values['free'] == ['purchase' => 800, 'retail' => 1200, 'wholesale' => 1040];
            })
            ->assertSee('Purchase value: 1,000.00')
            ->assertSee('Retail value: 1,500.00')
            ->assertSee('Wholesale value: 1,300.00');
    }
    private function createUserContext(): array
    {
        $clientId = $this->createClient('KimRx Stock Test Client');
        $branchId = $this->createBranch($clientId, 'Main Branch');

        $user = User::factory()->create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'is_active' => true,
        ]);

        return [$user, $clientId, $branchId];
    }

    private function createClient(string $name): int
    {
        return DB::table('clients')->insertGetId([
            'name' => $name,
            'business_mode' => 'both',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createBranch(int $clientId, string $name): int
    {
        return DB::table('branches')->insertGetId([
            'client_id' => $clientId,
            'name' => $name,
            'code' => strtoupper(substr($name, 0, 3)),
            'is_main' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createSupplier(int $clientId, string $name): int
    {
        return DB::table('suppliers')->insertGetId([
            'client_id' => $clientId,
            'name' => $name,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createBatchForUser(User $user, array $overrides = []): ProductBatch
    {
        $supplierId = $this->createSupplier($user->client_id, 'Stock Supplier ' . fake()->unique()->numerify('###'));

        $product = Product::create([
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'name' => 'Stock Product ' . fake()->unique()->numerify('###'),
            'strength' => '500mg',
            'barcode' => fake()->unique()->numerify('########'),
            'purchase_price' => 100,
            'retail_price' => 150,
            'wholesale_price' => 130,
            'track_batch' => true,
            'track_expiry' => true,
            'is_active' => true,
        ]);

        $purchase = Purchase::create([
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'supplier_id' => $supplierId,
            'invoice_number' => 'STK-PINV-' . fake()->unique()->numerify('###'),
            'purchase_date' => '2026-04-19',
            'subtotal' => 5000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 5000,
            'amount_paid' => 0,
            'balance_due' => 5000,
            'payment_type' => 'credit',
            'payment_status' => 'pending',
            'due_date' => '2026-04-30',
            'invoice_status' => 'fully_received',
            'notes' => 'Seeded for stock tests.',
            'created_by' => $user->id,
            'is_active' => true,
        ]);

        $purchaseItem = PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'batch_number' => $overrides['batch_number'] ?? 'BATCH-' . fake()->unique()->numerify('###'),
            'expiry_date' => '2026-12-31',
            'ordered_quantity' => $overrides['quantity_received'] ?? 20,
            'received_quantity' => $overrides['quantity_received'] ?? 20,
            'remaining_quantity' => 0,
            'quantity' => $overrides['quantity_received'] ?? 20,
            'unit_cost' => 100,
            'total_cost' => 2000,
            'retail_price' => 150,
            'wholesale_price' => 130,
            'line_status' => 'fully_received',
        ]);

        return ProductBatch::create(array_merge([
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'product_id' => $product->id,
            'purchase_item_id' => $purchaseItem->id,
            'supplier_id' => $supplierId,
            'batch_number' => $purchaseItem->batch_number,
            'expiry_date' => '2026-12-31',
            'purchase_price' => 100,
            'retail_price' => 150,
            'wholesale_price' => 130,
            'quantity_received' => 20,
            'quantity_available' => 20,
            'reserved_quantity' => 0,
            'is_active' => true,
        ], $overrides));
    }

    private function createPendingSaleForBatch(User $user, ProductBatch $batch, float $quantity): void
    {
        $saleId = DB::table('sales')->insertGetId([
            'client_id' => $user->client_id,
            'branch_id' => $user->branch_id,
            'served_by' => $user->id,
            'invoice_number' => 'STK-SALE-' . fake()->unique()->numerify('###'),
            'sale_type' => 'retail',
            'status' => 'pending',
            'payment_type' => 'cash',
            'payment_method' => null,
            'subtotal' => $quantity * 15,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => $quantity * 15,
            'amount_paid' => 0,
            'amount_received' => 0,
            'balance_due' => $quantity * 15,
            'sale_date' => '2026-04-19',
            'notes' => 'Pending sale reserving stock for adjustment test.',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('sale_items')->insert([
            'sale_id' => $saleId,
            'product_id' => $batch->product_id,
            'product_batch_id' => $batch->id,
            'quantity' => $quantity,
            'purchase_price' => 100,
            'unit_price' => 150,
            'discount_amount' => 0,
            'total_amount' => $quantity * 150,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
