<?php

namespace Tests\Feature;

use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchasePricingGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_submission_blocks_replays_and_reviews_separate_duplicate_invoices(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $this->actingAs($user);
        $token = fn () => (string) \Illuminate\Support\Str::uuid();
        $data = [
            'supplier_id' => $this->createSupplier($clientId, 'Repeat Supplier'),
            'invoice_number' => 'INV-DOUBLE', 'purchase_date' => today()->toDateString(),
            'payment_type' => 'cash', 'amount_paid' => 50,
            'product_id' => [$this->createProduct($clientId, $branchId, 'Test Medicine', 10, 15, 12)],
            'batch_number' => ['B-1'], 'expiry_date' => [today()->addYear()->toDateString()],
            'ordered_quantity' => [5], 'received_now_quantity' => [1],
            'unit_cost' => [10], 'retail_price' => [15], 'wholesale_price' => [12],
        ];
        $url = route('purchases.store');
        $this->post($url, $data)->assertSessionHasErrors('submission_token');
        $data['submission_token'] = $token();
        $this->post($url, $data)->assertRedirect(route('purchases.index'));
        $this->post($url, $data)->assertSessionHasErrors('submission_token');
        $purchase = Purchase::sole();
        $this->assertDatabaseCount('supplier_payments', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('product_batches', 1);

        $data['submission_token'] = $token();
        $data['invoice_number'] = 'inv-double';
        $this->post($url, $data)->assertSessionHasErrors('invoice_number')->assertSessionMissing('invoice_review');
        $data['batch_number'] = ['B-2'];
        $this->post($url, $data)->assertSessionHasErrors('invoice_number')->assertSessionHas('invoice_review');
        $this->assertDatabaseCount('inventory_submissions', 1);
        $this->assertDatabaseCount('supplier_payments', 1);
        $data['confirm_existing_invoice'] = session('invoice_review');
        $this->get(route('purchases.create'))->assertOk()->assertSee('separate purchase');
        $data['batch_number'] = ['b-1'];
        $this->post($url, $data)->assertSessionHasErrors('invoice_number')->assertSessionMissing('invoice_review');
        $this->assertDatabaseCount('purchases', 1);
        $this->assertDatabaseCount('supplier_payments', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $data['batch_number'] = ['B-2'];
        $this->post($url, $data)->assertRedirect(route('purchases.index'));
        $this->assertDatabaseCount('purchases', 2);
        $data['submission_token'] = $token();
        $data['batch_number'] = ['B-1'];
        $this->post($url, $data)->assertSessionHasErrors('invoice_number')->assertSessionMissing('invoice_review');

        $this->get(route('purchases.receive', $purchase))->assertOk()->assertSee('previous_received[]', false);
        $receive = route('purchases.storeReceive', $purchase);
        $item = $purchase->items()->sole();
        $receipt = ['submission_token' => $token(), 'receipt_item' => [$item->id],
            'previous_received' => [1], 'received_quantity' => [1]];
        $this->post($receive, $receipt)->assertRedirect(route('purchases.show', $purchase));
        $this->post($receive, $receipt)->assertSessionHasErrors('submission_token');
        $receipt['submission_token'] = $token();
        $this->post($receive, $receipt)->assertSessionHasErrors('received_quantity');
        $this->assertEquals(2, $item->fresh()->received_quantity);
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseCount('inventory_submissions', 3);
    }

    public function test_used_purchase_form_recovers_new_invoice_without_reposting_existing_purchase(): void
    {
        [$user, $client, $branch] = $this->createUserContext();
        $this->actingAs($user);
        $url = route('purchases.store');
        $create = route('purchases.create');
        $data = [
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
            'supplier_id' => $this->createSupplier($client, 'Supplier'),
            'invoice_number' => 'FIRST', 'purchase_date' => today()->toDateString(),
            'payment_type' => 'cash', 'amount_paid' => 50,
            'product_id' => [$this->createProduct($client, $branch, 'Product', 10, 15, 12)],
            'batch_number' => ['B-1'], 'expiry_date' => [today()->addYear()->toDateString()],
            'ordered_quantity' => [5], 'received_now_quantity' => [5],
            'unit_cost' => [10], 'retail_price' => [15], 'wholesale_price' => [12],
        ];
        $this->post($url, $data)->assertRedirect(route('purchases.index'));
        $first = Purchase::sole();
        $this->post($url, $data)->assertRedirect($create)->assertSessionHasErrors('submission_token');
        $this->get($create)->assertOk()->assertSee("Check purchase #{$first->id}");

        $data['invoice_number'] = 'WINV-12421';
        $data['batch_number'] = ['B-2'];
        $this->post($url, $data + ['confirm_existing_invoice' => 'old-review'])
            ->assertRedirect($create)->assertSessionHasErrors('submission_token')
            ->assertSessionHasInput('batch_number', ['B-2'])
            ->assertSessionHasInput('product_id', $data['product_id']);
        $this->assertNull(session()->getOldInput('confirm_existing_invoice'));
        $this->assertDatabaseCount('purchases', 1);
        $page = $this->get($create)->assertOk()->assertSee('invoice WINV-12421 was not found');
        $this->assertSame(1, preg_match('/name="submission_token" value="([^"]+)"/', $page->getContent(), $tokens));
        $this->assertNotSame($data['submission_token'], $tokens[1]);
        $data['submission_token'] = $tokens[1];
        $this->post($url, $data)->assertRedirect(route('purchases.index'));
        $this->post($url, $data)->assertSessionHasErrors('submission_token');
        foreach (['purchases', 'inventory_submissions', 'supplier_payments', 'stock_movements', 'product_batches'] as $table) {
            $this->assertDatabaseCount($table, 2);
        }
    }

    public function test_purchase_store_rejects_wholesale_price_below_unit_cost(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Guard Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Panadol Tablets', 8, 10, 9);

        $response = $this->from(route('purchases.create'))
            ->actingAs($user)
            ->post(route('purchases.store'), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'invoice_number' => 'INV-GUARD-001',
                'supplier_id' => $supplierId,
                'purchase_date' => '2026-04-19',
                'payment_type' => 'credit',
                'amount_paid' => 0,
                'due_date' => '2026-04-25',
                'notes' => 'Should be blocked.',
                'product_id' => [$productId],
                'batch_number' => ['BATCH-GUARD-001'],
                'expiry_date' => ['2027-01-01'],
                'ordered_quantity' => [5],
                'received_now_quantity' => [5],
                'unit_cost' => [12],
                'retail_price' => [14],
                'wholesale_price' => [11],
            ]);

        $response->assertRedirect(route('purchases.create'));
        $response->assertSessionHasErrors('wholesale_price.0');

        $this->assertDatabaseMissing('purchases', [
            'invoice_number' => 'INV-GUARD-001',
        ]);
    }

    public function test_purchase_store_allows_inline_price_correction_and_updates_product_prices(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Corrected Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Amoxicillin Syrup', 8, 10, 9);

        $response = $this->actingAs($user)->post(route('purchases.store'), [
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
            'invoice_number' => 'INV-GUARD-002',
            'supplier_id' => $supplierId,
            'purchase_date' => '2026-04-19',
            'payment_type' => 'cash',
            'amount_paid' => 24,
            'due_date' => null,
            'notes' => 'Inline selling prices corrected before save.',
            'product_id' => [$productId],
            'batch_number' => ['BATCH-GUARD-002'],
            'expiry_date' => ['2027-02-01'],
            'ordered_quantity' => [2],
            'received_now_quantity' => [2],
            'unit_cost' => [12],
            'retail_price' => [16],
            'wholesale_price' => [13],
        ]);

        $response->assertRedirect(route('purchases.index'));

        $purchase = Purchase::query()->where('invoice_number', 'INV-GUARD-002')->firstOrFail();

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $productId,
            'unit_cost' => 12,
            'total_cost' => 24,
            'retail_price' => 16,
            'wholesale_price' => 13,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'purchase_price' => 12,
            'retail_price' => 16,
            'wholesale_price' => 13,
        ]);
    }

    public function test_purchase_store_can_be_entered_by_line_total_instead_of_unit_cost(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Line Total Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Cefuroxime Tabs', 8, 10, 9);

        $response = $this->actingAs($user)->post(route('purchases.store'), [
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
            'invoice_number' => 'INV-GUARD-LINE-001',
            'supplier_id' => $supplierId,
            'purchase_date' => '2026-04-19',
            'payment_type' => 'cash',
            'amount_paid' => 24,
            'due_date' => null,
            'notes' => 'Saved by line total entry mode.',
            'product_id' => [$productId],
            'batch_number' => ['BATCH-GUARD-LINE-001'],
            'expiry_date' => ['2027-02-01'],
            'ordered_quantity' => [2],
            'received_now_quantity' => [2],
            'unit_cost' => [''],
            'line_total' => [24],
            'cost_entry_mode' => ['line_total'],
            'retail_price' => [16],
            'wholesale_price' => [13],
        ]);

        $response->assertRedirect(route('purchases.index'));

        $purchase = Purchase::query()->where('invoice_number', 'INV-GUARD-LINE-001')->firstOrFail();

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $productId,
            'unit_cost' => 12,
            'total_cost' => 24,
            'retail_price' => 16,
            'wholesale_price' => 13,
        ]);
    }

    public function test_purchase_store_accepts_a_free_item_without_replacing_the_last_paid_purchase_price(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Free Item Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Free Sample Drug', 420, 700, 600);

        $response = $this->actingAs($user)->post(route('purchases.store'), [
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
            'invoice_number' => 'INV-FREE-001',
            'supplier_id' => $supplierId,
            'purchase_date' => '2026-04-19',
            'payment_type' => 'cash',
            'amount_paid' => 0,
            'due_date' => null,
            'notes' => 'Supplier promotional item.',
            'product_id' => [$productId],
            'batch_number' => ['BATCH-FREE-001'],
            'expiry_date' => ['2027-02-01'],
            'ordered_quantity' => [5],
            'received_now_quantity' => [5],
            'unit_cost' => [0],
            'line_total' => [0],
            'cost_entry_mode' => ['free_item'],
            'retail_price' => [700],
            'wholesale_price' => [600],
        ]);

        $response->assertRedirect(route('purchases.index'));

        $purchase = Purchase::query()->where('invoice_number', 'INV-FREE-001')->firstOrFail();
        $this->assertEquals(0, (float) $purchase->total_amount);

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $productId,
            'unit_cost' => 0,
            'total_cost' => 0,
            'received_quantity' => 5,
        ]);
        $this->assertDatabaseHas('product_batches', [
            'product_id' => $productId,
            'batch_number' => 'BATCH-FREE-001',
            'purchase_price' => 0,
            'quantity_available' => 5,
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'purchase_price' => 420,
        ]);
    }

    public function test_purchase_validation_keeps_all_entered_rows_for_correction(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Preserved Rows Supplier');
        $firstProductId = $this->createProduct($clientId, $branchId, 'First Preserved Drug', 8, 10, 9);
        $secondProductId = $this->createProduct($clientId, $branchId, 'Second Preserved Drug', 8, 10, 9);

        $response = $this->from(route('purchases.create'))
            ->actingAs($user)
            ->post(route('purchases.store'), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'invoice_number' => 'INV-PRESERVE-001',
                'supplier_id' => $supplierId,
                'purchase_date' => '2026-04-19',
                'payment_type' => 'cash',
                'amount_paid' => 999,
                'product_id' => [$firstProductId, $secondProductId],
                'batch_number' => ['KEEP-FIRST', 'KEEP-FREE'],
                'expiry_date' => ['2027-02-01', '2027-03-01'],
                'ordered_quantity' => [2, 3],
                'received_now_quantity' => [2, 3],
                'unit_cost' => [8, 0],
                'line_total' => [16, 0],
                'cost_entry_mode' => ['unit_cost', 'free_item'],
                'retail_price' => [10, 10],
                'wholesale_price' => [9, 9],
            ]);

        $response->assertRedirect(route('purchases.create'));
        $response->assertSessionHasErrors('amount_paid');
        $this->assertSame(
            ['KEEP-FIRST', 'KEEP-FREE'],
            session()->getOldInput('batch_number')
        );
        $this->assertSame(
            ['unit_cost', 'free_item'],
            session()->getOldInput('cost_entry_mode')
        );
    }

    public function test_purchase_store_rejects_expiry_date_that_is_already_past(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Expired Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Expired Guard Drug', 8, 10, 9);

        $response = $this->from(route('purchases.create'))
            ->actingAs($user)
            ->post(route('purchases.store'), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'invoice_number' => 'INV-GUARD-EXPIRED-001',
                'supplier_id' => $supplierId,
                'purchase_date' => '2026-04-19',
                'payment_type' => 'cash',
                'amount_paid' => 0,
                'due_date' => null,
                'notes' => 'Expired date should be blocked.',
                'product_id' => [$productId],
                'batch_number' => ['BATCH-EXPIRED-001'],
                'expiry_date' => ['2026-04-18'],
                'ordered_quantity' => [2],
                'received_now_quantity' => [2],
                'unit_cost' => [12],
                'retail_price' => [16],
                'wholesale_price' => [13],
            ]);

        $response->assertRedirect(route('purchases.create'));
        $response->assertSessionHasErrors('expiry_date.0');

        $this->assertDatabaseMissing('purchases', [
            'invoice_number' => 'INV-GUARD-EXPIRED-001',
        ]);
    }

    public function test_purchase_store_requires_expiry_date_for_tracked_products(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Tracked Expiry Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Tracked Expiry Drug', 8, 10, 9);

        $response = $this->from(route('purchases.create'))
            ->actingAs($user)
            ->post(route('purchases.store'), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'invoice_number' => 'INV-GUARD-EXP-REQ-001',
                'supplier_id' => $supplierId,
                'purchase_date' => '2026-04-19',
                'payment_type' => 'cash',
                'amount_paid' => 0,
                'due_date' => null,
                'notes' => 'Tracked expiry should be required.',
                'product_id' => [$productId],
                'batch_number' => ['BATCH-EXP-REQ-001'],
                'expiry_date' => [''],
                'ordered_quantity' => [2],
                'received_now_quantity' => [2],
                'unit_cost' => [12],
                'retail_price' => [16],
                'wholesale_price' => [13],
            ]);

        $response->assertRedirect(route('purchases.create'));
        $response->assertSessionHasErrors('expiry_date.0');

        $this->assertDatabaseMissing('purchases', [
            'invoice_number' => 'INV-GUARD-EXP-REQ-001',
        ]);
    }

    public function test_add_items_rejects_below_cost_selling_price(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Invoice Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Diclofenac Tabs', 7, 9, 8);
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId);

        $response = $this->from(route('purchases.add-items', $purchase))
            ->actingAs($user)
            ->post(route('purchases.storeAddedItems', $purchase), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'product_id' => [$productId],
                'batch_number' => ['BATCH-GUARD-003'],
                'expiry_date' => ['2027-03-01'],
                'ordered_quantity' => [3],
                'received_now_quantity' => [3],
                'unit_cost' => [11],
                'retail_price' => [15],
                'wholesale_price' => [10],
            ]);

        $response->assertRedirect(route('purchases.add-items', $purchase));
        $response->assertSessionHasErrors('wholesale_price.0');

        $this->assertDatabaseMissing('purchase_items', [
            'purchase_id' => $purchase->id,
            'batch_number' => 'BATCH-GUARD-003',
        ]);
    }

    public function test_add_items_rejects_expiry_date_that_is_already_past(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Invoice Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Expiry Added Drug', 7, 9, 8);
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId);

        $response = $this->from(route('purchases.add-items', $purchase))
            ->actingAs($user)
            ->post(route('purchases.storeAddedItems', $purchase), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'product_id' => [$productId],
                'batch_number' => ['BATCH-GUARD-EXPIRED-ADD'],
                'expiry_date' => ['2026-04-18'],
                'ordered_quantity' => [3],
                'received_now_quantity' => [3],
                'unit_cost' => [11],
                'retail_price' => [15],
                'wholesale_price' => [12],
            ]);

        $response->assertRedirect(route('purchases.add-items', $purchase));
        $response->assertSessionHasErrors('expiry_date.0');

        $this->assertDatabaseMissing('purchase_items', [
            'purchase_id' => $purchase->id,
            'batch_number' => 'BATCH-GUARD-EXPIRED-ADD',
        ]);
    }

    public function test_add_items_requires_expiry_date_for_tracked_products(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Invoice Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Tracked Add Expiry Drug', 7, 9, 8);
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId);

        $response = $this->from(route('purchases.add-items', $purchase))
            ->actingAs($user)
            ->post(route('purchases.storeAddedItems', $purchase), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'product_id' => [$productId],
                'batch_number' => ['BATCH-GUARD-EXP-REQ-ADD'],
                'expiry_date' => [''],
                'ordered_quantity' => [3],
                'received_now_quantity' => [3],
                'unit_cost' => [11],
                'retail_price' => [15],
                'wholesale_price' => [12],
            ]);

        $response->assertRedirect(route('purchases.add-items', $purchase));
        $response->assertSessionHasErrors('expiry_date.0');

        $this->assertDatabaseMissing('purchase_items', [
            'purchase_id' => $purchase->id,
            'batch_number' => 'BATCH-GUARD-EXP-REQ-ADD',
        ]);
    }

    public function test_add_items_can_be_entered_by_line_total_instead_of_unit_cost(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Invoice Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Line Total Added Drug', 7, 9, 8);
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId);

        $response = $this->actingAs($user)
            ->post(route('purchases.storeAddedItems', $purchase), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'product_id' => [$productId],
                'batch_number' => ['BATCH-GUARD-LINE-ADD'],
                'expiry_date' => ['2027-03-01'],
                'ordered_quantity' => [3],
                'received_now_quantity' => [3],
                'unit_cost' => [''],
                'line_total' => [33],
                'cost_entry_mode' => ['line_total'],
                'retail_price' => [15],
                'wholesale_price' => [12],
            ]);

        $response->assertRedirect(route('purchases.show', $purchase));

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $productId,
            'batch_number' => 'BATCH-GUARD-LINE-ADD',
            'unit_cost' => 11,
            'total_cost' => 33,
        ]);
    }

    public function test_add_items_rejects_a_product_and_batch_already_on_the_invoice(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Invoice Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Duplicate Guard Drug', 7, 15, 12);
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId);

        DB::table('purchase_items')->insert([
            'purchase_id' => $purchase->id,
            'product_id' => $productId,
            'batch_number' => 'DUPLICATE-001',
            'expiry_date' => '2027-03-01',
            'ordered_quantity' => 3,
            'received_quantity' => 3,
            'remaining_quantity' => 0,
            'quantity' => 3,
            'unit_cost' => 10,
            'total_cost' => 30,
            'retail_price' => 15,
            'wholesale_price' => 12,
            'line_status' => 'fully_received',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->from(route('purchases.add-items', $purchase))
            ->actingAs($user)
            ->post(route('purchases.storeAddedItems', $purchase), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'product_id' => [$productId],
                'batch_number' => [' duplicate-001 '],
                'expiry_date' => ['2027-03-01'],
                'ordered_quantity' => [3],
                'received_now_quantity' => [3],
                'unit_cost' => [10],
                'retail_price' => [15],
                'wholesale_price' => [12],
            ]);

        $response->assertRedirect(route('purchases.add-items', $purchase));
        $response->assertSessionHasErrors('batch_number.0');
        $this->assertSame(1, DB::table('purchase_items')->where('purchase_id', $purchase->id)->count());
        $this->assertSame(0, DB::table('product_batches')->where('client_id', $clientId)->count());
    }

    public function test_vip_add_items_keeps_typed_search_without_restoring_an_old_tab_draft(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        DB::table('clients')->where('id', $clientId)->update(['name' => 'VIP PHARMACY']);
        $supplierId = $this->createSupplier($clientId, 'Invoice Supplier');
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId);

        $response = $this->actingAs($user)->get(route('purchases.add-items', $purchase));

        $response->assertOk();
        $response->assertSee('kim-type-wrap', false);
        $response->assertDontSee('kimrx-tab-draft:v1:', false);
    }

    public function test_vip_new_purchase_starts_without_tab_draft_but_preserves_validation_input(): void
    {
        [$user, $clientId] = $this->createUserContext();
        DB::table('clients')->where('id', $clientId)->update(['name' => 'VIP PHARMACY']);

        $this->actingAs($user)->get(route('purchases.create'))
            ->assertOk()
            ->assertSee('id="purchase-form" autocomplete="off"', false)
            ->assertDontSee('data-kimrx-tab-draft-script', false)
            ->assertDontSee('INV-RECOVER-001');

        $this->withSession(['_old_input' => [
            'invoice_number' => 'INV-RECOVER-001',
            'product_id' => ['123'],
            'batch_number' => ['BATCH-RECOVER-001'],
        ]])->get(route('purchases.create'))
            ->assertOk()
            ->assertSee('value="INV-RECOVER-001"', false)
            ->assertSee('BATCH-RECOVER-001')
            ->assertDontSee('data-kimrx-tab-draft-script', false);
    }

    private function createUserContext(): array
    {
        $clientId = $this->createClient('KimRx Test Client');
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

    private function createProduct(
        int $clientId,
        int $branchId,
        string $name,
        float $purchasePrice,
        float $retailPrice,
        float $wholesalePrice
    ): int {
        return DB::table('products')->insertGetId([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'name' => $name,
            'purchase_price' => $purchasePrice,
            'retail_price' => $retailPrice,
            'wholesale_price' => $wholesalePrice,
            'track_batch' => true,
            'track_expiry' => true,
            'expiry_alert_days' => 90,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createPurchase(int $userId, int $clientId, int $branchId, int $supplierId): Purchase
    {
        return Purchase::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'supplier_id' => $supplierId,
            'invoice_number' => 'INV-BASE-001',
            'purchase_date' => '2026-04-18',
            'subtotal' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 0,
            'amount_paid' => 0,
            'balance_due' => 0,
            'payment_type' => 'credit',
            'payment_status' => 'pending',
            'due_date' => null,
            'invoice_status' => 'draft',
            'notes' => 'Seeded for pricing guard tests.',
            'created_by' => $userId,
            'is_active' => true,
        ]);
    }
}
