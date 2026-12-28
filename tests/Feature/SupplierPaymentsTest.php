<?php

namespace Tests\Feature;

use App\Models\Purchase;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupplierPaymentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_routes_are_unblocked(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Alpha Medics');

        $this->actingAs($user)
            ->get(route('suppliers.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('suppliers.statement'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('suppliers.payables'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('suppliers.payments.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('suppliers.show', $supplierId))
            ->assertOk();
    }

    public function test_payables_and_payment_form_link_to_purchase_instead_of_listing_items(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Invoice Link Supplier');
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId, [
            'invoice_number' => 'PINV-LINK-001',
            'total_amount' => 100,
            'amount_paid' => 0,
            'balance_due' => 100,
        ]);
        $purchaseLink = 'href="' . route('purchases.show', $purchase->id) . '"';

        $this->actingAs($user)->get(route('suppliers.payables'))
            ->assertOk()
            ->assertSee('PINV-LINK-001')
            ->assertSee($purchaseLink, false)
            ->assertDontSee('Items Supplied');

        $this->actingAs($user)->get(route('suppliers.payments.create', $purchase->id))
            ->assertOk()
            ->assertSee('PINV-LINK-001')
            ->assertSee($purchaseLink, false)
            ->assertDontSee('Invoice Items')
            ->assertSee('Save Payment');
    }

    public function test_payables_pdf_and_csv_export_all_filtered_invoices_without_other_clients(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'City Medics');
        $otherSupplierId = $this->createSupplier($clientId, 'Other Medics');

        for ($number = 1; $number <= 15; $number++) {
            $this->createPurchase($user->id, $clientId, $branchId, $supplierId, [
                'invoice_number' => sprintf('PINV-EXPORT-%02d', $number),
                'total_amount' => 100,
                'amount_paid' => 25,
                'balance_due' => 75,
            ]);
        }
        $this->createPurchase($user->id, $clientId, $branchId, $otherSupplierId, [
            'invoice_number' => 'PINV-OTHER-SUPPLIER',
            'total_amount' => 50,
            'balance_due' => 50,
        ]);

        [$foreignUser, $foreignClientId, $foreignBranchId] = $this->createUserContext();
        $foreignSupplierId = $this->createSupplier($foreignClientId, 'City Medics Foreign');
        $this->createPurchase($foreignUser->id, $foreignClientId, $foreignBranchId, $foreignSupplierId, [
            'invoice_number' => 'PINV-FOREIGN',
            'total_amount' => 200,
            'balance_due' => 200,
        ]);

        $filters = ['search' => 'City Medics'];
        $this->actingAs($user)->get(route('suppliers.payables', $filters))
            ->assertOk()
            ->assertViewHas('payables', fn ($purchases) => $purchases->count() === 12)
            ->assertViewHas('outstandingAmount', fn ($amount) => $amount === 1125.0)
            ->assertSee(route('suppliers.payables', $filters + ['format' => 'pdf']))
            ->assertSee(route('suppliers.payables', $filters + ['format' => 'csv']));

        $csv = $this->actingAs($user)->get(route('suppliers.payables', $filters + ['format' => 'csv']));
        $csv->assertOk();
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $csv->streamedContent());
        rewind($stream);
        $headers = fgetcsv($stream);
        $rows = [];
        while (($row = fgetcsv($stream)) !== false) {
            $rows[] = $row;
        }
        fclose($stream);
        $this->assertSame(['Supplier', 'Phone', 'Invoice', 'Purchase Date', 'Total', 'Paid', 'Balance Due', 'Due Date', 'Last Payment'], $headers);
        $this->assertCount(15, $rows);
        $this->assertSame(1125.0, array_sum(array_map(fn ($row) => (float) $row[6], $rows)));
        $this->assertNotContains('PINV-FOREIGN', array_column($rows, 2));
        $this->assertNotContains('PINV-OTHER-SUPPLIER', array_column($rows, 2));

        $pdf = $this->actingAs($user)->get(route('suppliers.payables', $filters + ['format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('supplier-payables-', $pdf->headers->get('Content-Disposition'));
    }

    public function test_supplier_payment_is_applied_to_the_selected_invoice_only(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Beta Pharma Supply');

        $olderPurchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId, [
            'invoice_number' => 'PINV-001',
            'total_amount' => 100,
            'amount_paid' => 0,
            'balance_due' => 100,
        ]);

        $selectedPurchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId, [
            'invoice_number' => 'PINV-002',
            'total_amount' => 50,
            'amount_paid' => 0,
            'balance_due' => 50,
        ]);

        $input = [
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
            'payment_method' => 'bank',
            'amount' => 20,
            'reference_number' => 'SUP-BNK-001',
            'payment_date' => '2026-04-19 09:15:00',
            'notes' => 'Paid against second invoice only.',
        ];
        $url = route('suppliers.payments.store', $selectedPurchase);
        $response = $this->actingAs($user)->post($url, $input);
        $this->post($url, $input)->assertSessionHasErrors('submission_token');

        $response->assertRedirect(route('suppliers.show', $supplierId));

        $this->assertDatabaseHas('supplier_payments', [
            'purchase_id' => $selectedPurchase->id,
            'supplier_id' => $supplierId,
            'paid_by' => $user->id,
            'payment_method' => 'bank',
            'amount' => 20,
            'reference_number' => 'SUP-BNK-001',
            'source' => 'manual',
        ]);

        $this->assertDatabaseHas('purchases', [
            'id' => $olderPurchase->id,
            'amount_paid' => 0,
            'balance_due' => 100,
        ]);

        $this->assertDatabaseHas('purchases', [
            'id' => $selectedPurchase->id,
            'amount_paid' => 20,
            'balance_due' => 30,
            'payment_status' => 'partial',
        ]);
    }

    public function test_same_day_equal_instalments_need_confirmation_and_a_fresh_token(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplier = $this->createSupplier($clientId, 'Instalments');
        $invoice = $this->createPurchase($user->id, $clientId, $branchId, $supplier, [
            'invoice_number' => 'INST-1', 'total_amount' => 100, 'amount_paid' => 0, 'balance_due' => 100,
        ]);
        $this->actingAs($user);
        $url = route('suppliers.payments.store', $invoice);
        $form = route('suppliers.payments.create', $invoice);
        $input = ['submission_form' => 'suppliers.payments.store', 'amount' => 20,
            'payment_method' => 'bank', 'payment_date' => now()->format('Y-m-d\TH:i')];
        $this->from($form)->post($url, $input)->assertSessionHasErrors('submission_token');
        $input['submission_token'] = (string) \Illuminate\Support\Str::uuid();
        $this->post($url, $input)->assertSessionHasNoErrors();
        $input['submission_token'] = (string) \Illuminate\Support\Str::uuid();
        $this->post($url, $input)->assertSessionHasErrors('confirm_match');
        $this->assertEquals(80, $invoice->fresh()->balance_due);
        $input['confirm_match'] = session('transaction_review.key');
        $this->get($form)->assertOk()->assertSee('separate transaction')->assertSee($input['submission_token']);
        $this->post($url, $input)->assertSessionHasNoErrors();
        $this->post($url, $input)->assertSessionHasErrors('submission_token');
        $this->assertEquals(60, $invoice->fresh()->balance_due);
        $this->assertDatabaseCount('supplier_payments', 2);
    }

    public function test_supplier_overpayment_is_rejected_for_a_single_invoice(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Gamma Distributors');
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId, [
            'invoice_number' => 'PINV-OVER-001',
            'total_amount' => 30,
            'amount_paid' => 0,
            'balance_due' => 30,
        ]);

        $response = $this->from(route('suppliers.payments.create', $purchase))
            ->actingAs($user)
            ->post(route('suppliers.payments.store', $purchase), [
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
                'payment_method' => 'mtn',
                'amount' => 35,
                'reference_number' => 'SUP-MTN-123',
                'payment_date' => '2026-04-19 10:00:00',
                'notes' => 'Should fail.',
            ]);

        $response->assertRedirect(route('suppliers.payments.create', $purchase));
        $response->assertSessionHasErrors('amount');

        $this->assertDatabaseMissing('supplier_payments', [
            'purchase_id' => $purchase->id,
            'reference_number' => 'SUP-MTN-123',
        ]);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'amount_paid' => 0,
            'balance_due' => 30,
        ]);
    }

    public function test_supplier_delete_deactivates_when_purchase_history_exists(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'History Supplier');
        $this->createPurchase($user->id, $clientId, $branchId, $supplierId, [
            'invoice_number' => 'PINV-HISTORY',
            'total_amount' => 80,
            'amount_paid' => 0,
            'balance_due' => 80,
        ]);

        $response = $this->actingAs($user)->delete(route('suppliers.destroy', $supplierId));

        $response->assertRedirect(route('suppliers.index'));

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplierId,
            'is_active' => false,
        ]);
    }

    public function test_purchase_header_update_syncs_invoice_entry_supplier_payment(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Sync Supplier');
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId, [
            'invoice_number' => 'PINV-SYNC-001',
            'purchase_date' => '2026-04-19',
            'total_amount' => 60,
            'amount_paid' => 0,
            'balance_due' => 60,
            'payment_type' => 'credit',
            'payment_status' => 'pending',
        ]);

        $response = $this->actingAs($user)->put(route('purchases.update', $purchase), [
            'invoice_number' => 'PINV-SYNC-001',
            'supplier_id' => $supplierId,
            'purchase_date' => '2026-04-19',
            'payment_type' => 'mixed',
            'amount_paid' => 25,
            'due_date' => '2026-04-30',
            'notes' => 'Updated amount paid from header.',
        ]);

        $response->assertRedirect(route('purchases.show', $purchase->id));

        $this->assertDatabaseHas('supplier_payments', [
            'purchase_id' => $purchase->id,
            'supplier_id' => $supplierId,
            'amount' => 25,
            'payment_method' => 'petty_cash',
            'source' => 'invoice_entry',
        ]);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'amount_paid' => 25,
            'balance_due' => 35,
            'payment_status' => 'partial',
        ]);
    }

    public function test_invoice_entry_method_correction_does_not_change_manual_cheque_payments(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        $supplierId = $this->createSupplier($clientId, 'Method Correction Supplier');
        $purchase = $this->createPurchase($user->id, $clientId, $branchId, $supplierId, [
            'invoice_number' => 'PINV-METHOD-CORRECTION',
            'total_amount' => 100,
            'amount_paid' => 100,
            'balance_due' => 0,
        ]);

        foreach (['invoice_entry', 'manual'] as $source) {
            SupplierPayment::create([
                'client_id' => $clientId,
                'branch_id' => $branchId,
                'supplier_id' => $supplierId,
                'purchase_id' => $purchase->id,
                'paid_by' => $user->id,
                'payment_method' => 'cheque',
                'amount' => 50,
                'payment_date' => '2026-04-19 12:00:00',
                'status' => 'paid',
                'source' => $source,
            ]);
        }

        $migration = require database_path('migrations/2026_09_09_130000_correct_invoice_entry_supplier_payments_to_petty_cash.php');
        $migration->up();

        $this->assertDatabaseHas('supplier_payments', [
            'purchase_id' => $purchase->id,
            'source' => 'invoice_entry',
            'payment_method' => 'petty_cash',
        ]);
        $this->assertDatabaseHas('supplier_payments', [
            'purchase_id' => $purchase->id,
            'source' => 'manual',
            'payment_method' => 'cheque',
        ]);
    }

    private function createUserContext(): array
    {
        $clientId = $this->createClient('KimRx Supplier Test Client');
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

    private function createPurchase(int $userId, int $clientId, int $branchId, int $supplierId, array $attributes): Purchase
    {
        return Purchase::create(array_merge([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'supplier_id' => $supplierId,
            'invoice_number' => 'PINV-' . fake()->unique()->numerify('###'),
            'purchase_date' => '2026-04-19',
            'subtotal' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 0,
            'amount_paid' => 0,
            'balance_due' => 0,
            'payment_type' => 'credit',
            'payment_status' => 'pending',
            'due_date' => '2026-04-30',
            'invoice_status' => 'draft',
            'notes' => 'Seeded for supplier payment tests.',
            'created_by' => $userId,
            'is_active' => true,
        ], $attributes));
    }
}
