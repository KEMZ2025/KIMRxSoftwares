<?php

namespace Tests\Feature;

use App\Models\{AuditLog, ProductBatch, Purchase, PurchaseItem};
use App\Support\AuditTrail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CorrectVipAspirinExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_and_execution_are_scoped_and_repeatable(): void
    {
        $batch = $this->batch();
        $elohim = $this->batch('ELOHIM DRUGSHOP');
        $otherBatch = $batch->replicate();
        $otherBatch->batch_number = 'OTHER';
        $otherBatch->save();
        $before = $batch->fresh()->getAttributes();
        $this->artisan('stock:correct-vip-aspirin-expiry')->assertSuccessful();
        $this->assertEquals($before, $batch->fresh()->getAttributes());
        $this->assertDatabaseCount('audit_logs', 0);
        $this->execute()->assertSuccessful();
        $this->assertSame('2027-07-31', $batch->fresh()->expiry_date->toDateString());
        foreach (['quantity_received', 'quantity_available', 'reserved_quantity', 'purchase_price', 'retail_price', 'wholesale_price', 'is_active', 'batch_number'] as $key) {
            $this->assertEquals($before[$key], $batch->fresh()->getAttributes()[$key]);
        }
        $this->assertSame('2026-12-01', $elohim->fresh()->expiry_date->toDateString());
        $this->assertSame('2026-12-01', $otherBatch->fresh()->expiry_date->toDateString());
        $log = AuditLog::sole();
        $this->assertEquals($batch->client_id, $log->client_id);
        $this->assertSame('2026-12-01', $log->old_values['expiry_date']);
        $this->assertSame('2027-07-31', $log->new_values['expiry_date']);
        $this->execute()->assertSuccessful();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_linked_purchase_item_is_corrected_without_changing_costs(): void
    {
        $batch = $this->batch();
        [$purchase, $item] = $this->link($batch);
        $this->execute()->assertSuccessful();
        $this->assertSame('2027-07-31', $item->fresh()->expiry_date->toDateString());
        $this->assertEquals(10000, $item->fresh()->total_cost);
        $this->assertEquals(10000, $purchase->fresh()->total_amount);
    }

    public function test_unexpected_expiry_or_ambiguous_batch_is_rejected(): void
    {
        $batch = $this->batch();
        $batch->update(['expiry_date' => '2026-11-30']);
        $this->execute()->assertFailed();
        $this->artisan('stock:correct-vip-aspirin-expiry')->assertFailed();
        $this->artisan('stock:correct-vip-aspirin-expiry', [
            '--execute' => true, '--confirm' => 'VIP PHARMACY', '--current-expiry' => '2026-11-30',
        ])->assertFailed();
        $this->assertSame('2026-11-30', $batch->fresh()->expiry_date->toDateString());
        $batch->update(['expiry_date' => '2026-12-01']);
        $batch->replicate()->save();
        $this->execute()->assertFailed();
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_confirmation_is_required(): void
    {
        $batch = $this->batch();
        $this->artisan('stock:correct-vip-aspirin-expiry', ['--execute' => true])->assertFailed();
        $this->artisan('stock:correct-vip-aspirin-expiry', ['--execute' => true, '--confirm' => 'VIP PHARMACY'])->assertFailed();
        $this->assertSame('2026-12-01', $batch->fresh()->expiry_date->toDateString());
    }

    public function test_audit_failure_rolls_back_both_expiry_dates(): void
    {
        $batch = $this->batch();
        [, $item] = $this->link($batch);
        $this->mock(AuditTrail::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit unavailable'));
        $this->execute()->assertFailed();
        $this->assertSame('2026-12-01', $batch->fresh()->expiry_date->toDateString());
        $this->assertSame('2026-12-01', $item->fresh()->expiry_date->toDateString());
    }

    public function test_shared_or_mismatched_purchase_item_is_rejected(): void
    {
        $batch = $this->batch();
        [, $item] = $this->link($batch);
        $item->update(['expiry_date' => '2027-12-30']);
        $this->execute()->assertFailed();
        $item->update(['expiry_date' => '2026-12-01']);
        $other = $batch->replicate();
        $other->batch_number = 'OTHER';
        $other->save();
        $this->execute()->assertFailed();
        $this->assertSame('2026-12-01', $batch->fresh()->expiry_date->toDateString());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    private function execute()
    {
        return $this->artisan('stock:correct-vip-aspirin-expiry', ['--execute' => true, '--confirm' => 'VIP PHARMACY', '--current-expiry' => '2026-12-01']);
    }

    private function batch(string $clientName = 'VIP PHARMACY'): ProductBatch
    {
        $client = DB::table('clients')->insertGetId(['name' => $clientName, 'business_mode' => 'both', 'is_active' => true]);
        $branch = DB::table('branches')->insertGetId(['client_id' => $client, 'name' => 'Main Branch', 'code' => 'MAIN', 'is_active' => true]);
        $product = DB::table('products')->insertGetId(['client_id' => $client, 'branch_id' => $branch, 'name' => 'Aspirin 300mg tabs 10x10']);
        return ProductBatch::create(['client_id' => $client, 'branch_id' => $branch, 'product_id' => $product,
            'batch_number' => '1', 'expiry_date' => '2026-12-01', 'quantity_received' => 100,
            'quantity_available' => 90, 'reserved_quantity' => 2, 'purchase_price' => 100,
            'retail_price' => 150, 'wholesale_price' => 120, 'is_active' => true]);
    }

    private function link(ProductBatch $batch): array
    {
        $supplier = DB::table('suppliers')->insertGetId(['client_id' => $batch->client_id, 'name' => 'Supplier']);
        $purchase = Purchase::create(['client_id' => $batch->client_id, 'branch_id' => $batch->branch_id,
            'supplier_id' => $supplier, 'invoice_number' => 'ASPIRIN-TEST', 'purchase_date' => '2026-11-01', 'total_amount' => 10000]);
        $item = PurchaseItem::create(['purchase_id' => $purchase->id, 'product_id' => $batch->product_id,
            'batch_number' => '1', 'expiry_date' => '2026-12-01', 'quantity' => 100, 'unit_cost' => 100, 'total_cost' => 10000]);
        $batch->update(['purchase_item_id' => $item->id]);
        return [$purchase, $item];
    }
}
