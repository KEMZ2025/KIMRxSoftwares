<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockAdjustment;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\AccessControlBootstrapper;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportsViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_screen_renders_profit_loss_damage_and_balance_sections(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $customerId = $this->createCustomer($clientId, 'Birungi Pharmacy', 250000, 80);
        $supplierId = $this->createSupplier($clientId, 'Main Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Paracetamol Tabs');
        $purchaseMedicineId = $this->createProduct($clientId, $branchId, 'Purchase Report Capsule');
        $outOfStockProductId = $this->createProduct($clientId, $branchId, 'Out Of Stock Syrup');
        $criticalProductId = $this->createProduct($clientId, $branchId, 'Critical Painkiller');

        if (Schema::hasColumn('products', 'expiry_alert_days')) {
            DB::table('products')->where('id', $criticalProductId)->update(['expiry_alert_days' => 30]);
        }

        $batch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'supplier_id' => $supplierId,
            'batch_number' => 'RPT-BATCH-001',
            'purchase_price' => 18,
            'retail_price' => 30,
            'wholesale_price' => 25,
            'quantity_received' => 20,
            'quantity_available' => 18,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $outOfStockProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'RPT-OUT-001',
            'purchase_price' => 12,
            'retail_price' => 22,
            'wholesale_price' => 20,
            'expiry_date' => Carbon::today(config('app.timezone'))->copy()->addMonths(6)->toDateString(),
            'quantity_received' => 10,
            'quantity_available' => 0,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $criticalProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'RPT-CRIT-001',
            'purchase_price' => 15,
            'retail_price' => 28,
            'wholesale_price' => 24,
            'expiry_date' => Carbon::today(config('app.timezone'))->copy()->addDays(5)->toDateString(),
            'quantity_received' => 8,
            'quantity_available' => 4,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $sale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'served_by' => $user->id,
            'invoice_number' => 'RPT-SALE-001',
            'receipt_number' => 'RCP-RPT-001',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'credit',
            'payment_method' => 'MTN',
            'subtotal' => 150,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 150,
            'amount_paid' => 50,
            'amount_received' => 50,
            'balance_due' => 100,
            'sale_date' => $today,
            'notes' => 'Seeded report sale.',
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $productId,
            'product_batch_id' => $batch->id,
            'quantity' => 5,
            'purchase_price' => 18,
            'unit_price' => 30,
            'discount_amount' => 0,
            'total_amount' => 150,
        ]);

        $purchase = Purchase::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'supplier_id' => $supplierId,
            'invoice_number' => 'RPT-PUR-001',
            'purchase_date' => $today,
            'subtotal' => 220,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 220,
            'amount_paid' => 80,
            'balance_due' => 140,
            'payment_type' => 'credit',
            'payment_status' => 'partial',
            'invoice_status' => 'received',
            'notes' => 'Seeded report purchase.',
            'created_by' => $user->id,
            'is_active' => true,
        ]);

        PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $purchaseMedicineId,
            'batch_number' => 'RPT-PUR-LINE-001',
            'ordered_quantity' => 12,
            'received_quantity' => 12,
            'remaining_quantity' => 0,
            'quantity' => 12,
            'unit_cost' => 18,
            'total_cost' => 216,
            'retail_price' => 28,
            'wholesale_price' => 24,
            'line_status' => 'fully_received',
        ]);

        Payment::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'sale_id' => $sale->id,
            'customer_id' => $customerId,
            'received_by' => $user->id,
            'payment_method' => 'Bank',
            'amount' => 25,
            'reference_number' => 'BANK-RPT-001',
            'payment_date' => $today . ' 10:00:00',
            'status' => 'received',
            'notes' => 'Seeded report collection.',
        ]);

        SupplierPayment::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'supplier_id' => $supplierId,
            'purchase_id' => $purchase->id,
            'paid_by' => $user->id,
            'payment_method' => 'Cash',
            'amount' => 80,
            'reference_number' => 'SUP-RPT-001',
            'payment_date' => $today . ' 09:00:00',
            'status' => 'paid',
            'source' => 'manual',
            'notes' => 'Seeded supplier payment.',
        ]);

        StockAdjustment::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'product_batch_id' => $batch->id,
            'purchase_id' => $purchase->id,
            'direction' => 'decrease',
            'reason' => 'damaged',
            'quantity' => 2,
            'quantity_received_before' => 20,
            'quantity_received_after' => 18,
            'quantity_available_before' => 18,
            'quantity_available_after' => 16,
            'reserved_quantity_before' => 0,
            'reserved_quantity_after' => 0,
            'note' => 'Damaged in store',
            'adjusted_by' => $user->id,
            'adjustment_date' => $today . ' 11:00:00',
        ]);

        $this->actingAs($user);
        $section = fn ($name) => $this->get(route('reports.index', ['report' => $name, 'period' => 'today']))->assertOk();
        $overview = $section('overview')->assertSee('Retail Sales')->assertSee('Overall Net Profit');
        // The UGX 25 collection is already included in the cumulative UGX 50 paid.
        $this->assertEquals(50, collect($overview->viewData('headlineCards'))->pluck('value', 'label')['Money Received']);
        $profit = $section('profit_loss')->assertSee('Profit &amp; Loss Snapshot', false);
        $amounts = collect($profit->viewData('profitLossRows'))->pluck('amount', 'label');
        $this->assertEquals(150, $amounts['Sales Revenue']);
        $this->assertEquals(60, $amounts['Gross Profit']);
        $this->assertEquals(-36, $amounts['Damaged Goods Loss']);
        $this->assertEquals(24, $amounts['Net Profit After Expenses']);
        $section('damaged')->assertSee('Damaged Goods Report')->assertSee('Paracetamol Tabs')->assertSee('36.00');
        $section('receivables')->assertSee('Current Outstanding Receivables')->assertSee('RPT-SALE-001');
        $section('payables')->assertSee('Current Outstanding Payables')->assertSee('RPT-PUR-001');
        $section('staff')->assertSee('Gross Profit by Dispenser')->assertSee($user->name);
        $section('customers')->assertSee('Customer Sales Performance')->assertSee('Retail Customers');
        $section('sales')->assertSee('Range Sales Detail')->assertSee('RPT-SALE-001')->assertSee('150.00');
        $section('purchases')->assertSee('RPT-PUR-001')->assertDontSee('Purchase Report Capsule x 12');
        $section('adjustments')->assertSee('Money Impact By Reason')->assertSee('Damaged');
        $section('stock_risk')->assertSee('Out Of Stock Medicines')->assertSee('Likely Money To Lose')
            ->assertSee('Out Of Stock Syrup')->assertSee('Critical Painkiller')->assertSee('60.00');

    }

    public function test_staff_report_shows_profit_chart_and_accurate_derived_metrics(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $customerId = $this->createCustomer($clientId, 'Staff Metric Customer', 0, 0);
        $productId = $this->createProduct($clientId, $branchId, 'Staff Metric Medicine');
        $sale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'served_by' => $user->id,
            'invoice_number' => 'STAFF-METRIC-001',
            'receipt_number' => 'RCPT-STAFF-001',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Cash',
            'subtotal' => 160,
            'discount_amount' => 10,
            'tax_amount' => 0,
            'total_amount' => 150,
            'amount_paid' => 150,
            'amount_received' => 150,
            'balance_due' => 0,
            'sale_date' => Carbon::today(config('app.timezone'))->toDateString(),
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $productId,
            'quantity' => 5,
            'purchase_price' => 18,
            'unit_price' => 32,
            'discount_amount' => 10,
            'total_amount' => 150,
        ]);

        $response = $this->actingAs($user)->get(route('reports.index', [
            'report' => 'staff',
            'period' => 'today',
        ]));

        $response->assertOk();
        $response->assertSee('Gross Profit by Dispenser');
        $response->assertSee('Profit / Invoice');
        $response->assertSee('Named Customers');
        $response->assertSee('Retail Invoices');
        $response->assertViewHas('staffPerformance', function ($rows) use ($user) {
            $row = $rows->firstWhere('user_id', $user->id);

            return $row
                && $row['invoice_count'] === 1
                && $row['named_customer_count'] === 1
                && $row['retail_invoice_count'] === 1
                && $row['wholesale_invoice_count'] === 0
                && abs($row['revenue'] - 150.0) < 0.001
                && abs($row['gross_profit'] - 60.0) < 0.001
                && abs($row['profit_per_invoice'] - 60.0) < 0.001
                && abs($row['average_sale_value'] - 150.0) < 0.001
                && abs($row['gross_margin'] - 40.0) < 0.001
                && abs($row['discounts_given'] - 10.0) < 0.001;
        });

        $this->actingAs($user)->get(route('reports.print', [
            'report' => 'staff',
            'period' => 'today',
            'autoprint' => 0,
        ]))
            ->assertOk()
            ->assertSee('Profit / Invoice');

        $csvResponse = $this->actingAs($user)->get(route('reports.download', [
            'report' => 'staff',
            'period' => 'today',
            'format' => 'csv',
        ]));

        $csvResponse->assertOk();
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString('Profit Per Invoice', $csv);
        $this->assertStringContainsString('60', $csv);
    }

    public function test_reports_screen_filters_selected_window_for_sales_and_damage(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'));
        $supplierId = $this->createSupplier($clientId, 'Date Filter Supplier');
        $customerId = $this->createCustomer($clientId, 'Date Filter Customer', 50000, 0);
        $currentProductId = $this->createProduct($clientId, $branchId, 'Current Product');
        $oldProductId = $this->createProduct($clientId, $branchId, 'Old Product');

        $currentBatch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $currentProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'CUR-001',
            'purchase_price' => 10,
            'retail_price' => 20,
            'wholesale_price' => 18,
            'quantity_received' => 10,
            'quantity_available' => 9,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $oldBatch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $oldProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'OLD-001',
            'purchase_price' => 9,
            'retail_price' => 19,
            'wholesale_price' => 16,
            'quantity_received' => 10,
            'quantity_available' => 9,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $currentSale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'served_by' => $user->id,
            'invoice_number' => 'CUR-SALE-001',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Cash',
            'subtotal' => 40,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 40,
            'amount_paid' => 40,
            'amount_received' => 40,
            'balance_due' => 0,
            'sale_date' => $today->toDateString(),
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $currentSale->id,
            'product_id' => $currentProductId,
            'product_batch_id' => $currentBatch->id,
            'quantity' => 2,
            'purchase_price' => 10,
            'unit_price' => 20,
            'discount_amount' => 0,
            'total_amount' => 40,
        ]);

        $oldSale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'served_by' => $user->id,
            'invoice_number' => 'OLD-SALE-001',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Cash',
            'subtotal' => 38,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 38,
            'amount_paid' => 38,
            'amount_received' => 38,
            'balance_due' => 0,
            'sale_date' => $today->copy()->subDays(7)->toDateString(),
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $oldSale->id,
            'product_id' => $oldProductId,
            'product_batch_id' => $oldBatch->id,
            'quantity' => 2,
            'purchase_price' => 9,
            'unit_price' => 19,
            'discount_amount' => 0,
            'total_amount' => 38,
        ]);

        StockAdjustment::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $oldProductId,
            'product_batch_id' => $oldBatch->id,
            'direction' => 'decrease',
            'reason' => 'damaged',
            'quantity' => 1,
            'quantity_received_before' => 10,
            'quantity_received_after' => 9,
            'quantity_available_before' => 9,
            'quantity_available_after' => 8,
            'reserved_quantity_before' => 0,
            'reserved_quantity_after' => 0,
            'note' => 'Old damaged stock',
            'adjusted_by' => $user->id,
            'adjustment_date' => $today->copy()->subDays(7)->format('Y-m-d H:i:s'),
        ]);

        $response = $this->actingAs($user)->get(route('reports.index', [
            'report' => 'damaged', 'period' => 'custom',
            'date_from' => $today->toDateString(),
            'date_to' => $today->toDateString(),
        ]));

        $response->assertOk();
        $response->assertSee('No damaged-goods adjustments were recorded in this period.');
        $response->assertDontSee('Old Product');
        $oldDay = $today->copy()->subDays(7)->toDateString();
        $this->get(route('reports.index', [
            'report' => 'damaged', 'period' => 'custom', 'date_from' => $oldDay, 'date_to' => $oldDay,
        ]))->assertOk()->assertSee('Old Product')->assertDontSee('Current Product');
        $this->get(route('reports.index', ['report' => 'profit_detail', 'period' => 'today', 'profit_sale_type' => 'retail']))
            ->assertOk()->assertSee('Current Product')->assertDontSee('Old Product');
    }

    public function test_reports_screen_lists_legacy_unspecified_sales_separately(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $customerId = $this->createCustomer($clientId, 'Legacy Customer', 100000, 0);

        Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'served_by' => $user->id,
            'invoice_number' => 'LEGACY-RPT-001',
            'receipt_number' => 'LRCPT-001',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'credit',
            'payment_method' => 'Legacy Unspecified',
            'subtotal' => 80,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 80,
            'amount_paid' => 80,
            'amount_received' => 80,
            'balance_due' => 0,
            'sale_date' => $today,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get(route('reports.index', [
            'report' => 'sales', 'period' => 'today',
        ]));

        $response->assertOk();
        $response->assertSee('Legacy Unspecified Payment Review');
        $response->assertSee('LEGACY-RPT-001');
        $response->assertSee('LRCPT-001');
        $response->assertSee('Legacy Unspecified');
    }

    public function test_reports_section_download_exports_sales_csv(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $customerId = $this->createCustomer($clientId, 'CSV Customer', 50000, 0);

        Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'served_by' => $user->id,
            'invoice_number' => 'CSV-SALE-001',
            'receipt_number' => 'CSV-RCP-001',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Cash',
            'subtotal' => 90,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 90,
            'amount_paid' => 90,
            'amount_received' => 90,
            'balance_due' => 0,
            'sale_date' => $today,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get(route('reports.download', [
            'section' => 'sales',
            'format' => 'csv',
            'period' => 'today',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('CSV-SALE-001', $response->streamedContent());
        $this->assertStringContainsString('Sales Invoice', $response->streamedContent());
    }

    public function test_reports_print_renders_new_profitability_sections(): void
    {
        [$user] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $response = $this->actingAs($user)->get(route('reports.print', [
            'period' => 'today',
            'autoprint' => 0,
        ]));

        $response->assertOk();
        $response->assertSee('Retail And Wholesale Profit Summary');
        $response->assertSee('Business Mode:');
        $this->get(route('reports.print', ['report' => 'adjustments', 'period' => 'today', 'autoprint' => 0]))
            ->assertOk()->assertSee('Stock Adjustment Money Impact')->assertSee('Inventory Impact');
    }

    public function test_reports_screen_shows_retail_and_wholesale_profitability_with_net_profit_after_expenses(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $supplierId = $this->createSupplier($clientId, 'Mode Supplier');
        $retailCustomerId = $this->createCustomer($clientId, 'Retail Giant', 50000, 0);
        $wholesaleCustomerId = $this->createCustomer($clientId, 'Wholesale Giant', 50000, 0);
        $retailProductId = $this->createProduct($clientId, $branchId, 'Retail Product');
        $wholesaleProductId = $this->createProduct($clientId, $branchId, 'Wholesale Product');

        $retailBatch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $retailProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'RET-001',
            'purchase_price' => 10,
            'retail_price' => 25,
            'wholesale_price' => 20,
            'quantity_received' => 20,
            'quantity_available' => 20,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $wholesaleBatch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $wholesaleProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'WHO-001',
            'purchase_price' => 20,
            'retail_price' => 35,
            'wholesale_price' => 30,
            'quantity_received' => 20,
            'quantity_available' => 20,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $retailSale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $retailCustomerId,
            'served_by' => $user->id,
            'invoice_number' => 'RET-SALE-001',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Cash',
            'subtotal' => 100,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 100,
            'amount_paid' => 100,
            'amount_received' => 100,
            'balance_due' => 0,
            'sale_date' => $today,
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $retailSale->id,
            'product_id' => $retailProductId,
            'product_batch_id' => $retailBatch->id,
            'quantity' => 4,
            'purchase_price' => 10,
            'unit_price' => 25,
            'discount_amount' => 0,
            'total_amount' => 100,
        ]);

        $wholesaleSale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $wholesaleCustomerId,
            'served_by' => $user->id,
            'invoice_number' => 'WHO-SALE-001',
            'sale_type' => 'wholesale',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Bank',
            'subtotal' => 180,
            'discount_amount' => 10,
            'tax_amount' => 0,
            'total_amount' => 180,
            'amount_paid' => 180,
            'amount_received' => 180,
            'balance_due' => 0,
            'sale_date' => $today,
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $wholesaleSale->id,
            'product_id' => $wholesaleProductId,
            'product_batch_id' => $wholesaleBatch->id,
            'quantity' => 6,
            'purchase_price' => 20,
            'unit_price' => 30,
            'discount_amount' => 10,
            'total_amount' => 180,
        ]);

        DB::table('accounting_expenses')->insert([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'account_code' => '50100',
            'expense_date' => $today . ' 12:00:00',
            'amount' => 30,
            'payment_method' => 'Cash',
            'payee_name' => 'Power Utility',
            'description' => 'Electricity',
            'entered_by' => $user->id,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('reports.index', [
            'report' => 'overview', 'period' => 'today',
        ]));

        $response->assertOk();
        $response->assertSee('Retail Sales');
        $response->assertSee('Wholesale Sales');
        $response->assertSee('Overall Net Profit');
        $response = $this->get(route('reports.index', ['report' => 'customers', 'period' => 'today']))->assertOk();
        $response->assertSee('Retail Customers');
        $response->assertSee('Wholesale Customers');
        $response->assertSee('Retail Giant');
        $response->assertSee('Wholesale Giant');
        $response = $this->get(route('reports.index', ['report' => 'profit_loss', 'period' => 'today']))->assertOk();
        $response->assertSee('Operating Expenses');
        $amounts = collect($response->viewData('profitLossRows'))->pluck('amount', 'label');
        $this->assertEquals(-30, $amounts['Operating Expenses']);
        $this->assertEquals(90, $amounts['Net Profit After Expenses']);
    }

    public function test_reports_screen_hides_retail_channel_when_client_is_wholesale_only(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();

        DB::table('clients')
            ->where('id', $clientId)
            ->update([
                'business_mode' => 'wholesale_only',
                'updated_at' => now(),
            ]);

        $user = $user->fresh();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $supplierId = $this->createSupplier($clientId, 'Wholesale Supplier');
        $customerId = $this->createCustomer($clientId, 'Wholesale Customer', 100000, 0);
        $productId = $this->createProduct($clientId, $branchId, 'Wholesale Only Product');

        $batch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'supplier_id' => $supplierId,
            'batch_number' => 'WHO-ONLY-001',
            'purchase_price' => 14,
            'retail_price' => 20,
            'wholesale_price' => 18,
            'quantity_received' => 15,
            'quantity_available' => 15,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $sale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'served_by' => $user->id,
            'invoice_number' => 'WHO-ONLY-SALE',
            'sale_type' => 'wholesale',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Cash',
            'subtotal' => 90,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 90,
            'amount_paid' => 90,
            'amount_received' => 90,
            'balance_due' => 0,
            'sale_date' => $today,
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $productId,
            'product_batch_id' => $batch->id,
            'quantity' => 5,
            'purchase_price' => 14,
            'unit_price' => 18,
            'discount_amount' => 0,
            'total_amount' => 90,
        ]);

        $response = $this->actingAs($user)->get(route('reports.index', [
            'report' => 'overview', 'period' => 'today',
        ]));

        $response->assertOk();
        $response->assertSee('Wholesale Sales');
        $response->assertDontSee('Retail Sales');
        $response = $this->get(route('reports.index', ['report' => 'customers', 'period' => 'today']))->assertOk();
        $response->assertSee('Wholesale Customers');
        $response->assertDontSee('Retail Customers');
    }

    public function test_reports_screen_filters_adjustments_by_reason_and_direction_with_money_impact(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $supplierId = $this->createSupplier($clientId, 'Adjustment Supplier');
        $expiredProductId = $this->createProduct($clientId, $branchId, 'Expired Loss Product');
        $foundProductId = $this->createProduct($clientId, $branchId, 'Found Gain Product');

        $expiredBatch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $expiredProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'EXP-001',
            'purchase_price' => 15,
            'retail_price' => 20,
            'wholesale_price' => 18,
            'quantity_received' => 10,
            'quantity_available' => 8,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $foundBatch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $foundProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'FND-001',
            'purchase_price' => 12,
            'retail_price' => 18,
            'wholesale_price' => 16,
            'quantity_received' => 10,
            'quantity_available' => 8,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        StockAdjustment::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $expiredProductId,
            'product_batch_id' => $expiredBatch->id,
            'direction' => 'decrease',
            'reason' => 'expired',
            'quantity' => 2,
            'quantity_received_before' => 10,
            'quantity_received_after' => 8,
            'quantity_available_before' => 8,
            'quantity_available_after' => 6,
            'reserved_quantity_before' => 0,
            'reserved_quantity_after' => 0,
            'note' => 'Expired stock write-off',
            'adjusted_by' => $user->id,
            'adjustment_date' => $today . ' 09:00:00',
        ]);

        StockAdjustment::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $foundProductId,
            'product_batch_id' => $foundBatch->id,
            'direction' => 'increase',
            'reason' => 'found_stock',
            'quantity' => 1,
            'quantity_received_before' => 10,
            'quantity_received_after' => 11,
            'quantity_available_before' => 8,
            'quantity_available_after' => 9,
            'reserved_quantity_before' => 0,
            'reserved_quantity_after' => 0,
            'note' => 'Found one extra unit',
            'adjusted_by' => $user->id,
            'adjustment_date' => $today . ' 10:00:00',
        ]);

        $response = $this->actingAs($user)->get(route('reports.index', [
            'report' => 'adjustments', 'period' => 'custom',
            'date_from' => $today,
            'date_to' => $today,
            'adjustment_direction' => 'decrease',
            'adjustment_reason' => 'expired',
        ]));

        $response->assertOk();
        $response->assertSee('Money Impact By Reason');
        $response->assertSee('Expired Loss Product');
        $response->assertDontSee('Found Gain Product');
        $response->assertSee('Loss Affecting Profit');
        $response->assertSee('30.00');
    }

    public function test_reports_section_download_exports_purchase_csv_without_medicine_lines(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $supplierId = $this->createSupplier($clientId, 'CSV Purchase Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'CSV Purchase Medicine');

        $purchase = Purchase::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'supplier_id' => $supplierId,
            'invoice_number' => 'CSV-PUR-001',
            'purchase_date' => $today,
            'subtotal' => 240,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 240,
            'amount_paid' => 120,
            'balance_due' => 120,
            'payment_type' => 'credit',
            'payment_status' => 'partial',
            'invoice_status' => 'received',
            'created_by' => $user->id,
            'is_active' => true,
        ]);

        PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $productId,
            'batch_number' => 'CSV-PUR-LINE-001',
            'ordered_quantity' => 8,
            'received_quantity' => 8,
            'remaining_quantity' => 0,
            'quantity' => 8,
            'unit_cost' => 30,
            'total_cost' => 240,
            'retail_price' => 42,
            'wholesale_price' => 38,
            'line_status' => 'fully_received',
        ]);

        $response = $this->actingAs($user)->get(route('reports.download', [
            'section' => 'purchases',
            'format' => 'csv',
            'period' => 'today',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('Purchase Invoice', $response->streamedContent());
        $this->assertStringContainsString('CSV-PUR-001', $response->streamedContent());
        $this->assertStringNotContainsString('CSV Purchase Medicine', $response->streamedContent());
        $this->assertStringNotContainsString('Medicines Bought', $response->streamedContent());
    }

    public function test_purchase_report_includes_every_invoice_in_the_date_range_and_excludes_other_periods_and_clients(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);
        $supplierId = $this->createSupplier($clientId, 'September Supplier');
        $make = fn (array $attributes) => Purchase::create($attributes + [
            'client_id' => $clientId, 'branch_id' => $branchId, 'supplier_id' => $supplierId,
            'created_by' => $user->id, 'total_amount' => 100, 'subtotal' => 100,
            'amount_paid' => 100, 'balance_due' => 0, 'payment_type' => 'cash',
            'payment_status' => 'paid', 'is_active' => true,
        ]);
        $purchases = collect();
        foreach (range(1, 30) as $day) {
            $purchases->push($make(['invoice_number' => sprintf('SEPT-INVOICE-%02d', $day), 'purchase_date' => sprintf('2026-09-%02d', $day)]));
        }
        $purchases->first()->update(['total_amount' => 100.25, 'amount_paid' => 40.10, 'balance_due' => 60.15, 'payment_status' => 'partial']);
        $purchases->last()->update(['amount_paid' => 0, 'balance_due' => 100, 'payment_status' => 'pending']);
        $make(['invoice_number' => 'OUTSIDE-AUGUST', 'purchase_date' => '2026-08-31']);
        $make(['invoice_number' => 'OUTSIDE-OCTOBER', 'purchase_date' => '2026-10-01']);
        $make(['invoice_number' => 'INACTIVE-INVOICE', 'purchase_date' => '2026-09-15', 'is_active' => false]);
        $make(['invoice_number' => 'MIGRATED-INVOICE', 'purchase_date' => '2026-09-15', 'source' => Purchase::SOURCE_MIGRATED_HISTORY]);
        $otherClient = $this->createClient('Other client');
        $otherBranch = $this->createBranch($otherClient, 'Other branch');
        $make(['invoice_number' => 'OTHER-CLIENT-INVOICE', 'purchase_date' => '2026-09-15', 'client_id' => $otherClient, 'branch_id' => $otherBranch]);
        $sameClientBranch = $this->createBranch($clientId, 'Second branch');
        $make(['invoice_number' => 'OTHER-BRANCH-INVOICE', 'purchase_date' => '2026-09-15', 'branch_id' => $sameClientBranch]);
        $params = ['report' => 'purchases', 'period' => 'custom', 'date_from' => '2026-09-01', 'date_to' => '2026-09-30'];
        foreach (['reports.index', 'reports.print'] as $route) {
            $response = $this->actingAs($user)->get(route($route, $params))->assertOk();
            $response->assertViewHas('selectedPurchaseReport', fn ($rows) => $rows->count() === 30);
            $response->assertViewHas('purchaseReportTotals', fn ($totals) => $totals == ['purchased' => 3000.25, 'paid' => 2840.10, 'balance' => 160.15]);
            $response->assertSee('Total Purchased')->assertSee('Paid So Far')->assertSee('Outstanding Payables')
                ->assertSee('3,000.25')->assertSee('2,840.10')->assertSee('160.15')->assertSee('including later payments');
            $response->assertSee('30 invoices in this period.')->assertDontSee('Medicines Bought');
            foreach ($purchases as $purchase) {
                $response->assertSee($purchase->invoice_number)->assertSee(route('purchases.show', $purchase->id));
            }
            foreach (['OUTSIDE-AUGUST', 'OUTSIDE-OCTOBER', 'INACTIVE-INVOICE', 'MIGRATED-INVOICE', 'OTHER-CLIENT-INVOICE', 'OTHER-BRANCH-INVOICE'] as $excluded) {
                $response->assertDontSee($excluded);
            }
        }
        $csv = $this->actingAs($user)->get(route('reports.download', $params + ['format' => 'csv']))->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(32, $lines);
        $totalRow = str_getcsv(end($lines));
        $this->assertSame('TOTAL', $totalRow[0]);
        $this->assertEquals([3000.25, 2840.10, 160.15], array_map('floatval', array_slice($totalRow, 4, 3)));
        $this->assertStringNotContainsString('Medicines Bought', $csv);
        foreach ($purchases as $purchase) {
            $this->assertStringContainsString($purchase->invoice_number, $csv);
        }
        $this->actingAs($user)->get(route('reports.download', $params + ['format' => 'pdf']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_stock_aging_uses_available_batch_quantity(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $supplierId = $this->createSupplier($clientId, 'Stock Aging Supplier');
        $productId = $this->createProduct($clientId, $branchId, 'Stock Aging Medicine');

        ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'supplier_id' => $supplierId,
            'batch_number' => 'AGING-BATCH-001',
            'expiry_date' => Carbon::today(config('app.timezone'))->addYear()->toDateString(),
            'purchase_price' => 25,
            'retail_price' => 40,
            'wholesale_price' => 35,
            'quantity_received' => 10,
            'quantity_available' => 7,
            'reserved_quantity' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('reports.index', ['report' => 'stock_aging', 'period' => 'today']))
            ->assertOk()
            ->assertViewHas('stockAgingRows', function ($rows) {
                $row = collect($rows)->firstWhere('batch_number', 'AGING-BATCH-001');

                return $row !== null && (float) $row['quantity'] === 7.0;
            });
    }

    public function test_expired_stock_report_filters_by_expiry_date_and_calculates_loss(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $supplierId = $this->createSupplier($clientId, 'Expiry Report Supplier');
        $expiredProductId = $this->createProduct($clientId, $branchId, 'Expired Report Medicine');
        $futureProductId = $this->createProduct($clientId, $branchId, 'Future Report Medicine');
        $expiredOn = Carbon::today(config('app.timezone'))->subDays(3);

        ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $expiredProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'EXPIRED-RPT-001',
            'expiry_date' => $expiredOn->toDateString(),
            'purchase_price' => 250,
            'retail_price' => 400,
            'wholesale_price' => 350,
            'quantity_received' => 12,
            'quantity_available' => 7,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $futureProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'FUTURE-RPT-001',
            'expiry_date' => Carbon::today(config('app.timezone'))->addDays(3)->toDateString(),
            'purchase_price' => 100,
            'retail_price' => 200,
            'wholesale_price' => 180,
            'quantity_received' => 5,
            'quantity_available' => 5,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $parameters = [
            'report' => 'expired_stock',
            'period' => 'custom',
            'date_from' => $expiredOn->copy()->subDay()->toDateString(),
            'date_to' => Carbon::today(config('app.timezone'))->toDateString(),
        ];

        $this->actingAs($user)
            ->get(route('reports.index', $parameters))
            ->assertOk()
            ->assertSee('Expired Stock Report')
            ->assertSee('EXPIRED-RPT-001')
            ->assertViewHas('expiredStockRows', function ($rows) {
                return collect($rows)->contains('batch_number', 'EXPIRED-RPT-001')
                    && ! collect($rows)->contains('batch_number', 'FUTURE-RPT-001');
            })
            ->assertViewHas('expiredStockTotals', function (array $totals) {
                return (float) $totals['stock_expired'] === 7.0
                    && (float) $totals['loss_value'] === 1750.0;
            });

        $csv = $this->actingAs($user)->get(route('reports.download', $parameters + ['format' => 'csv']));
        $csv->assertOk();
        $csvContent = $csv->streamedContent();
        $this->assertStringContainsString('EXPIRED-RPT-001', $csvContent);
        $this->assertStringContainsString('1750', $csvContent);
    }

    public function test_sales_performance_exports_all_lines_in_selected_month_beyond_screen_preview(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);
        DB::table('clients')->where('id', $clientId)->update([
            'name' => 'VIP PHARMACY',
            'logo' => 'uploads/client-logos/client-1/vip-logo-phase-2.png',
        ]);
        $user->unsetRelation('client');
        $productId = $this->createProduct($clientId, $branchId, 'Monthly Report Drug');

        foreach ([['2026-09-01', 'RINV-EARLY', 1], ['2026-09-30', 'RINV-LATE', 1000]] as [$date, $invoice, $lineCount]) {
            $sale = Sale::create([
                'client_id' => $clientId,
                'branch_id' => $branchId,
                'served_by' => $user->id,
                'invoice_number' => $invoice,
                'sale_type' => 'retail',
                'status' => 'approved',
                'payment_type' => 'cash',
                'subtotal' => $lineCount * 20,
                'total_amount' => $lineCount * 20,
                'amount_paid' => $lineCount * 20,
                'balance_due' => 0,
                'sale_date' => $date,
                'is_active' => true,
            ]);

            for ($line = 0; $line < $lineCount; $line++) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $productId,
                    'quantity' => 1,
                    'purchase_price' => 10,
                    'unit_price' => 20,
                    'discount_amount' => 0,
                    'total_amount' => 20,
                ]);
            }
        }

        $filters = [
            'report' => 'profit_detail',
            'period' => 'custom',
            'date_from' => '2026-09-01',
            'date_to' => '2026-09-30',
            'profit_sale_type' => 'retail',
        ];

        $this->actingAs($user)->get(route('reports.index', $filters))
            ->assertOk()
            ->assertViewHas('profitDetailRows', fn ($rows) => $rows->count() === 80)
            ->assertViewHas('profitDetailTotals', fn ($totals) => (float) $totals['revenue'] === 20020.0);

        $this->actingAs($user)->get(route('reports.print', $filters + ['autoprint' => 0]))
            ->assertOk()
            ->assertViewHas('profitDetailRows', fn ($rows) => $rows->count() === 1001)
            ->assertSee('01 Sep 2026')
            ->assertSee('30 Sep 2026')
            ->assertSee('RINV-EARLY')
            ->assertDontSee('<th>Receipt</th>', false)
            ->assertDontSee('<th>Customer</th>', false)
            ->assertDontSee('<th>Batch</th>', false)
            ->assertDontSee('<th>Cost Amount</th>', false);

        $csv = $this->actingAs($user)->get(route('reports.download', $filters + ['format' => 'csv']));
        $csv->assertOk();
        $this->assertSame(1001, substr_count($csv->streamedContent(), 'Monthly Report Drug'));

        $pdf = $this->actingAs($user)->get(route('reports.download', $filters + ['format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('/Subtype /Image', $pdf->getContent());
    }

    public function test_sales_performance_can_filter_walk_in_sales_by_receipt_or_invoice_number(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $supplierId = $this->createSupplier($clientId, 'Document Search Supplier');
        $matchedProductId = $this->createProduct($clientId, $branchId, 'Matched Walk-in Product');
        $otherProductId = $this->createProduct($clientId, $branchId, 'Other Walk-in Product');

        $matchedBatch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $matchedProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'DOC-MATCH-001',
            'purchase_price' => 20,
            'retail_price' => 35,
            'wholesale_price' => 30,
            'quantity_received' => 20,
            'quantity_available' => 18,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $otherBatch = ProductBatch::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'product_id' => $otherProductId,
            'supplier_id' => $supplierId,
            'batch_number' => 'DOC-OTHER-001',
            'purchase_price' => 25,
            'retail_price' => 40,
            'wholesale_price' => 35,
            'quantity_received' => 20,
            'quantity_available' => 18,
            'reserved_quantity' => 0,
            'is_active' => true,
        ]);

        $matchedSale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => null,
            'served_by' => $user->id,
            'invoice_number' => 'RINV-DOC-0612',
            'receipt_number' => 'RCPT-DOC-0621',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Cash',
            'subtotal' => 70,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 70,
            'amount_paid' => 70,
            'amount_received' => 70,
            'balance_due' => 0,
            'sale_date' => $today,
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $matchedSale->id,
            'product_id' => $matchedProductId,
            'product_batch_id' => $matchedBatch->id,
            'quantity' => 2,
            'purchase_price' => 20,
            'unit_price' => 35,
            'discount_amount' => 0,
            'total_amount' => 70,
        ]);

        $otherSale = Sale::create([
            'client_id' => $clientId,
            'branch_id' => $branchId,
            'customer_id' => null,
            'served_by' => $user->id,
            'invoice_number' => 'RINV-DOC-0998',
            'receipt_number' => 'RCPT-DOC-0999',
            'sale_type' => 'retail',
            'status' => 'approved',
            'payment_type' => 'cash',
            'payment_method' => 'Cash',
            'subtotal' => 80,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 80,
            'amount_paid' => 80,
            'amount_received' => 80,
            'balance_due' => 0,
            'sale_date' => $today,
            'is_active' => true,
        ]);

        SaleItem::create([
            'sale_id' => $otherSale->id,
            'product_id' => $otherProductId,
            'product_batch_id' => $otherBatch->id,
            'quantity' => 2,
            'purchase_price' => 25,
            'unit_price' => 40,
            'discount_amount' => 0,
            'total_amount' => 80,
        ]);

        $parameters = [
            'report' => 'profit_detail',
            'period' => 'custom',
            'date_from' => $today,
            'date_to' => $today,
            'profit_sale_type' => 'retail',
        ];

        $this->actingAs($user)
            ->get(route('reports.index', $parameters + ['profit_document_search' => '0621']))
            ->assertOk()
            ->assertViewHas('filters', fn (array $filters) => $filters['profit_document_search'] === '0621')
            ->assertViewHas('profitDetailRows', function ($rows) {
                return $rows->count() === 1
                    && $rows->first()['receipt_number'] === 'RCPT-DOC-0621';
            })
            ->assertViewHas('profitDetailTotals', function (array $totals) {
                return (float) $totals['revenue'] === 70.0
                    && (float) $totals['cost'] === 40.0
                    && (float) $totals['gross_profit'] === 30.0;
            })
            ->assertSee('RCPT-DOC-0621')
            ->assertSee('Matched Walk-in Product')
            ->assertDontSee('Other Walk-in Product');

        $this->actingAs($user)
            ->get(route('reports.index', $parameters + ['profit_document_search' => 'RINV-DOC-0612']))
            ->assertOk()
            ->assertViewHas('profitDetailRows', fn ($rows) => $rows->count() === 1
                && $rows->first()['invoice_number'] === 'RINV-DOC-0612');

        $csv = $this->actingAs($user)->get(route('reports.download', $parameters + [
            'profit_document_search' => '0621',
            'format' => 'csv',
        ]));
        $csv->assertOk();
        $csvContent = $csv->streamedContent();
        $this->assertStringContainsString('RCPT-DOC-0621', $csvContent);
        $this->assertStringNotContainsString('RCPT-DOC-0999', $csvContent);
    }

    public function test_reports_module_toggle_blocks_reports_route(): void
    {
        [$user, $clientId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        DB::table('client_settings')->updateOrInsert(
            ['client_id' => $clientId],
            [
                'business_mode' => 'both',
                'reports_enabled' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $this->actingAs($user)
            ->get(route('reports.index'))
            ->assertForbidden();
    }

    public function test_stock_movement_report_classifies_approved_sales_without_changing_stock(): void
    {
        [$user, $clientId, $branchId] = $this->createUserContext();
        app(AccessControlBootstrapper::class)->ensureForUser($user);

        $today = Carbon::today(config('app.timezone'));
        $supplierId = $this->createSupplier($clientId, 'Movement Supplier');
        $customerId = $this->createCustomer($clientId, 'Movement Customer', 0, 0);
        $fastProductId = $this->createProduct($clientId, $branchId, 'Fast Moving Medicine');
        $slowProductId = $this->createProduct($clientId, $branchId, 'Slow Moving Medicine');
        $unsoldProductId = $this->createProduct($clientId, $branchId, 'Unsold Medicine');

        DB::table('products')->whereIn('id', [$fastProductId, $slowProductId, $unsoldProductId])->update([
            'created_at' => $today->copy()->subDays(180),
        ]);

        $makeBatch = function (int $productId, string $batchNumber, float $freeStock) use ($clientId, $branchId, $supplierId, $today): ProductBatch {
            $batch = ProductBatch::create([
                'client_id' => $clientId,
                'branch_id' => $branchId,
                'product_id' => $productId,
                'supplier_id' => $supplierId,
                'batch_number' => $batchNumber,
                'purchase_price' => 10,
                'retail_price' => 20,
                'wholesale_price' => 18,
                'expiry_date' => $today->copy()->addYear()->toDateString(),
                'quantity_received' => $freeStock + 100,
                'quantity_available' => $freeStock,
                'reserved_quantity' => 0,
                'is_active' => true,
            ]);

            DB::table('product_batches')->where('id', $batch->id)->update([
                'created_at' => $today->copy()->subDays(180),
            ]);

            return $batch;
        };

        $fastBatch = $makeBatch($fastProductId, 'MOVE-FAST', 10);
        $slowBatch = $makeBatch($slowProductId, 'MOVE-SLOW', 100);
        $makeBatch($unsoldProductId, 'MOVE-UNSOLD', 50);

        $makeApprovedSale = function (string $invoice, int $productId, ProductBatch $batch, float $quantity, Carbon $date) use ($clientId, $branchId, $customerId, $user): void {
            $sale = Sale::create([
                'client_id' => $clientId,
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'served_by' => $user->id,
                'invoice_number' => $invoice,
                'sale_type' => 'retail',
                'status' => 'approved',
                'payment_type' => 'cash',
                'payment_method' => 'Cash',
                'subtotal' => $quantity * 20,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'total_amount' => $quantity * 20,
                'amount_paid' => $quantity * 20,
                'amount_received' => $quantity * 20,
                'balance_due' => 0,
                'sale_date' => $date->toDateString(),
                'is_active' => true,
            ]);

            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $productId,
                'product_batch_id' => $batch->id,
                'quantity' => $quantity,
                'purchase_price' => 10,
                'unit_price' => 20,
                'discount_amount' => 0,
                'total_amount' => $quantity * 20,
            ]);
        };

        $makeApprovedSale('MOVE-FAST-1', $fastProductId, $fastBatch, 50, $today->copy()->subDays(10));
        $makeApprovedSale('MOVE-FAST-2', $fastProductId, $fastBatch, 50, $today->copy()->subDays(2));
        $makeApprovedSale('MOVE-SLOW-1', $slowProductId, $slowBatch, 1, $today->copy()->subDays(40));

        $response = $this->actingAs($user)->get(route('reports.index', [
            'report' => 'stock_movement',
            'period' => 'custom',
            'date_from' => $today->copy()->subDays(89)->toDateString(),
            'date_to' => $today->toDateString(),
        ]));

        $response->assertOk();
        $response->assertSee('Stock Movement Report');
        $response->assertSee('Fast Moving Medicine');
        $response->assertSee('Fast Moving');
        $response->assertSee('Slow Moving Medicine');
        $response->assertSee('Slow Moving');
        $response->assertSee('Unsold Medicine');
        $response->assertSee('No Movement');

        $printResponse = $this->actingAs($user)->get(route('reports.print', [
            'report' => 'stock_movement',
            'period' => 'custom',
            'date_from' => $today->copy()->subDays(89)->toDateString(),
            'date_to' => $today->toDateString(),
            'autoprint' => 0,
        ]));
        $printResponse->assertOk();
        $printResponse->assertSee('Fast Moving Medicine');

        $csvResponse = $this->actingAs($user)->get(route('reports.download', [
            'report' => 'stock_movement',
            'period' => 'custom',
            'date_from' => $today->copy()->subDays(89)->toDateString(),
            'date_to' => $today->toDateString(),
            'format' => 'csv',
        ]));
        $csvResponse->assertOk();
        $this->assertStringContainsString('Fast Moving Medicine', $csvResponse->streamedContent());

        $this->assertSame(10.0, (float) $fastBatch->fresh()->quantity_available);
        $this->assertSame(100.0, (float) $slowBatch->fresh()->quantity_available);
    }

    private function createUserContext(): array
    {
        $clientId = $this->createClient('Reports Client');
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
            'code' => 'RPT',
            'is_main' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createCustomer(int $clientId, string $name, float $creditLimit, float $outstandingBalance): int
    {
        return DB::table('customers')->insertGetId([
            'client_id' => $clientId,
            'name' => $name,
            'credit_limit' => $creditLimit,
            'outstanding_balance' => $outstandingBalance,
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

    private function createProduct(int $clientId, int $branchId, string $name): int
    {
        $data = [
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('products', 'client_id')) {
            $data['client_id'] = $clientId;
        }

        if (Schema::hasColumn('products', 'branch_id')) {
            $data['branch_id'] = $branchId;
        }

        if (Schema::hasColumn('products', 'purchase_price')) {
            $data['purchase_price'] = 10;
        }

        if (Schema::hasColumn('products', 'retail_price')) {
            $data['retail_price'] = 20;
        }

        if (Schema::hasColumn('products', 'wholesale_price')) {
            $data['wholesale_price'] = 18;
        }

        if (Schema::hasColumn('products', 'track_batch')) {
            $data['track_batch'] = true;
        }

        if (Schema::hasColumn('products', 'track_expiry')) {
            $data['track_expiry'] = true;
        }

        if (Schema::hasColumn('products', 'is_active')) {
            $data['is_active'] = true;
        }

        return DB::table('products')->insertGetId($data);
    }
}
