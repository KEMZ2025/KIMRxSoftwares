<?php

namespace Tests\Feature;

use App\Models\{ProductBatch, Purchase, PurchaseCancellation, PurchaseItem, StockMovement, SupplierPayment, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CorrectVipDuplicatePurchasesTest extends TestCase
{
    use RefreshDatabase;

    private const RUN = 'purchase:vip-stage-2g --execute --backup-confirmed --confirm="VIP 1984 2057"';

    private function fixture(): void
    {
        $client = DB::table('clients')->insertGetId(['name' => 'VIP PHARMACY', 'is_active' => true]);
        $branch = DB::table('branches')->insertGetId(['client_id' => $client, 'name' => 'Main Branch', 'code' => 'VIP', 'is_active' => true]);
        $scope = ['client_id' => $client, 'branch_id' => $branch];
        $user = User::factory()->create($scope + ['email' => 'vip@example.test', 'is_active' => true, 'is_super_admin' => true]);
        foreach ([
            [1984, 503, 8698, 5688, 191, '6439', '2026-11-21 16:22:09', 4067, '08', '2027-11-30', 3, 28500, 35000, 30000],
            [2057, 606, 9178, 6170, 228, 'CS\\5286', '2026-12-08 16:56:27', 4806, '1696153', '2028-07-30', 5, 15600, 30000, 18000],
        ] as [$id, $pay, $item, $batch, $supplier, $number, $at, $product, $lot, $expiry, $qty, $cost, $retail, $wholesale]) {
            DB::table('suppliers')->insert(['client_id' => $client, 'id' => $supplier, 'name' => "Supplier $supplier"]);
            DB::table('products')->insert($scope + ['id' => $product, 'name' => "Product $product"]);
            $date = substr($at, 0, 10);
            $total = $cost * $qty;
            $details = ['product_id' => $product, 'batch_number' => $lot, 'expiry_date' => $expiry];
            foreach ([1, 0] as $offset) {
                $purchase = $id - $offset;
                Purchase::forceCreate($scope + ['id' => $purchase, 'supplier_id' => $supplier, 'invoice_number' => $number,
                    'source' => 'live', 'purchase_date' => $date, 'created_at' => $at, 'subtotal' => $total, 'total_amount' => $total,
                    'amount_paid' => $total, 'balance_due' => 0, 'invoice_status' => 'fully_received', 'payment_status' => 'paid', 'is_active' => true]);
                PurchaseItem::forceCreate($details + ['id' => $item - $offset, 'purchase_id' => $purchase, 'quantity' => $qty,
                    'ordered_quantity' => $qty, 'received_quantity' => $qty, 'unit_cost' => $cost, 'total_cost' => $total,
                    'retail_price' => $retail, 'wholesale_price' => $wholesale]);
                ProductBatch::forceCreate($scope + $details + ['id' => $batch - $offset, 'purchase_item_id' => $item - $offset,
                    'supplier_id' => $supplier, 'quantity_received' => $qty, 'quantity_available' => $offset ? 0 : $qty,
                    'reserved_quantity' => 0, 'is_active' => true]);
                StockMovement::forceCreate($scope + ['product_id' => $product, 'product_batch_id' => $batch - $offset,
                    'movement_type' => 'purchase_in', 'reference_type' => 'purchase', 'reference_id' => $purchase,
                    'quantity_in' => $qty, 'quantity_out' => 0, 'balance_after' => $qty, 'created_at' => $at]);
                SupplierPayment::forceCreate($scope + ['id' => $pay - $offset, 'supplier_id' => $supplier, 'purchase_id' => $purchase,
                    'paid_by' => $user->id, 'amount' => $total, 'payment_method' => 'petty_cash', 'payment_date' => $date,
                    'status' => 'paid', 'source' => 'invoice_entry']);
            }
        }
    }

    private function executeCorrection(int $status): void
    {
        $this->artisan(self::RUN)->expectsQuestion('Your authorized VIP Main Branch account email', 'vip@example.test')->assertExitCode($status);
    }

    public function test_preview_apply_and_retry(): void
    {
        $this->fixture();
        $code = \Illuminate\Support\Facades\Artisan::call('purchase:vip-stage-2g');
        $this->assertSame(0, $code, \Illuminate\Support\Facades\Artisan::output());
        $this->assertDatabaseCount('purchase_cancellations', 0);
        $this->assertEquals(327000, SupplierPayment::sum('amount'));
        $this->executeCorrection(0);
        $this->executeCorrection(1);
        $this->assertSame([1983, 2056], Purchase::operational()->orderBy('id')->pluck('id')->all());
        $this->assertEquals(163500, SupplierPayment::sum('amount'));
        $this->assertDatabaseCount('purchase_cancellations', 2);
        $this->assertDatabaseCount('supplier_payments', 6);
        $this->assertEquals(8, StockMovement::sum('quantity_out'));
    }

    public function test_reserved_stock_blocks_both(): void
    {
        $this->fixture();
        ProductBatch::findOrFail(6170)->update(['reserved_quantity' => 1]);
        $this->executeCorrection(1);
        $this->assertDatabaseCount('purchase_cancellations', 0);
        $this->assertDatabaseCount('supplier_payments', 4);
    }

    public function test_second_failure_rolls_back_first(): void
    {
        $this->fixture();
        PurchaseCancellation::creating(function ($row) {
            if ($row->purchase_id === 2057) {
                throw new \RuntimeException('Simulated second cancellation failure');
            }
        });
        $this->executeCorrection(1);
        $this->assertDatabaseCount('purchase_cancellations', 0);
        $this->assertDatabaseCount('supplier_payments', 4);
        $this->assertEquals(8, ProductBatch::sum('quantity_available'));
        $this->assertEquals(4, PurchaseItem::count());
    }
}
