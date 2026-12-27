<?php

namespace App\Http\Controllers;

use App\Models\AccountingExpense;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\StockAdjustment;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\MoneyReceivedReport;
use App\Support\StockMovementReport;
use App\Support\StockReconciliationReport;
use App\Support\Printing\CsvDownload;
use App\Support\Printing\DocumentBranding;
use App\Support\Printing\PdfDownload;
use App\Support\Printing\SalesPerformancePdfDownload;
use App\Support\Printing\StockReconciliationPdfDownload;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    private const LOSS_REASONS = [
        'count_loss',
        'damaged',
        'expired',
        'theft_loss',
        'sample_use',
        'donation',
        'other',
    ];

    // Preserve the original cost of donated stock even if the batch is repriced.
    private const ADJUSTMENT_VALUE_SQL = 'SUM(CASE WHEN stock_adjustments.donation_unit_cost IS NOT NULL
        THEN ROUND(stock_adjustments.quantity * stock_adjustments.donation_unit_cost, 2)
        ELSE stock_adjustments.quantity * COALESCE(product_batches.purchase_price, 0) END) as total_value';

    public function index(Request $request)
    {
        return view('reports.index', $this->reportViewData($request));
    }

    public function print(Request $request)
    {
        $data = $this->reportViewData($request, $this->reportSection($request) === 'profit_detail', $this->reportSection($request) === 'adjustments');
        $data['branding'] = DocumentBranding::forUser($request->user());
        $data['autoPrint'] = $request->boolean('autoprint', true);

        return view('prints.reports.index', $data);
    }

    public function download(Request $request)
    {
        $section = $this->downloadSection($request);
        $data = $this->reportViewData(
            $request,
            $section === 'profit_detail' || $this->reportSection($request) === 'profit_detail',
            $section === 'adjustments' || $this->reportSection($request) === 'adjustments'
        );

        if ($this->downloadFormat($request) === 'pdf') {
            $data['branding'] = DocumentBranding::forUser($request->user());

            if ($this->reportSection($request) === 'stock_reconciliation') {
                return StockReconciliationPdfDownload::make($data);
            }

            if ($this->reportSection($request) === 'profit_detail') {
                return SalesPerformancePdfDownload::make($data);
            }

            return PdfDownload::make(
                'reports-' . now()->format('Ymd-His') . '.pdf',
                'prints.reports.index',
                $data,
                'a4',
                'landscape'
            );
        }

        return CsvDownload::make(
            $this->downloadFileBase($section) . '-' . now()->format('Ymd-His') . '.csv',
            [],
            $this->buildDownloadRows($data, $section)
        );
    }

    private function downloadFormat(Request $request): string
    {
        return strtolower(trim($request->string('format')->toString())) === 'pdf'
            ? 'pdf'
            : 'csv';
    }

    private function downloadSection(Request $request): string
    {
        $section = strtolower(trim($request->string('section')->toString()));

        if ($section === '') {
            $section = $this->downloadSectionForReport($this->reportSection($request));
        }

        if ($section === 'full') {
            return 'full';
        }

        return in_array($section, [
            'overview',
            'sales',
            'purchases',
            'migrated_purchases',
            'customers',
            'stock_risk',
            'expired_stock',
            'performance',
            'adjustments',
            'profit_detail',
            'profit_loss',
            'money_methods',
            'top_products',
            'stock_movement',
            'stock_reconciliation',
            'stock_aging',
            'receivables_aging',
            'payables_aging',
            'receivables',
            'payables',
            'damaged_goods',
        ], true)
            ? $section
            : 'full';
    }

    private function downloadFileBase(string $section): string
    {
        return $section === 'full'
            ? 'reports'
            : 'reports-' . str_replace('_', '-', $section);
    }

    private function reportSection(Request $request): string
    {
        $report = strtolower(trim($request->string('report')->toString()));

        return array_key_exists($report, $this->reportSectionOptions())
            ? $report
            : 'overview';
    }

    private function reportSectionMeta(string $report): array
    {
        $sections = $this->reportSectionOptions();

        return $sections[$report] ?? $sections['overview'];
    }

    private function reportSectionOptions(): array
    {
        return [
            'overview' => ['label' => 'Business Summary', 'description' => 'Main sales, profit, stock, and money summary.'],
            'profit_detail' => ['label' => 'Sales Performance Report', 'description' => 'Product cost, selling price, and profit by dispenser or customer.'],
            'profit_loss' => ['label' => 'Profit Summary', 'description' => 'Sales, cost of goods, expenses, stock losses, and net profit.'],
            'money_methods' => ['label' => 'Collections By Payment Method', 'description' => 'Cash, mobile money, bank, and cheque receipts.'],
            'staff' => ['label' => 'Staff Sales Performance', 'description' => 'Invoices, units sold, revenue, and gross profit per staff member.'],
            'customers' => ['label' => 'Customer Sales Performance', 'description' => 'Retail and wholesale customer revenue, profit, paid, and balance.'],
            'sales' => ['label' => 'Sales Transactions', 'description' => 'Approved sales in the selected period.'],
            'purchases' => ['label' => 'Purchase Transactions', 'description' => 'Purchases and supplier-side movement in the selected period.'],
            'migrated_purchases' => ['label' => 'Migrated Purchase History', 'description' => 'Old paid purchase references imported from the previous system.'],
            'adjustments' => ['label' => 'Stock Movement Adjustments', 'description' => 'Inventory increases, decreases, losses, and book effect.'],
            'stock_risk' => ['label' => 'Stock Watchlist', 'description' => 'Out-of-stock medicines and expiry-risk stock value.'],
            'expired_stock' => ['label' => 'Expired Stock Report', 'description' => 'Expired batches, remaining stock, and loss value by expiry date.'],
            'damaged' => ['label' => 'Damaged Stock Review', 'description' => 'Damaged stock adjustments in the selected period.'],
            'top_products' => ['label' => 'Medicine Sales Ranking', 'description' => 'Fast-moving products by quantity, revenue, and margin.'],
            'stock_movement' => ['label' => 'Stock Movement Report', 'description' => 'Fast, normal, slow, new, and non-moving products based on approved sales.'],
            'stock_aging' => ['label' => 'Stock Aging', 'description' => 'Available stock grouped by age.'],
            'stock_reconciliation' => ['label' => 'Opening & Closing Stock', 'description' => 'Reconstructed batch quantities and purchase-cost values for a period.'],
            'receivables_aging' => ['label' => 'Receivables Aging', 'description' => 'Customer balances grouped by age.'],
            'payables_aging' => ['label' => 'Payables Aging', 'description' => 'Supplier balances grouped by age.'],
            'receivables' => ['label' => 'Customer Balances', 'description' => 'Customer balances still outstanding.'],
            'payables' => ['label' => 'Supplier Balances', 'description' => 'Supplier balances still outstanding.'],
        ];
    }
    private function downloadSectionForReport(string $report): string
    {
        return match ($report) {
            'overview' => 'overview',
            'profit_detail' => 'profit_detail',
            'profit_loss' => 'profit_loss',
            'money_methods' => 'money_methods',
            'staff' => 'performance',
            'customers' => 'customers',
            'sales' => 'sales',
            'purchases' => 'purchases',
            'migrated_purchases' => 'migrated_purchases',
            'adjustments' => 'adjustments',
            'stock_risk' => 'stock_risk',
            'expired_stock' => 'expired_stock',
            'damaged' => 'damaged_goods',
            'top_products' => 'top_products',
            'stock_movement' => 'stock_movement',
            'stock_reconciliation' => 'stock_reconciliation',
            'stock_aging' => 'stock_aging',
            'receivables_aging' => 'receivables_aging',
            'payables_aging' => 'payables_aging',
            'receivables' => 'receivables',
            'payables' => 'payables',
            default => 'overview',
        };
    }

    private function buildDownloadRows(array $data, string $section): array
    {
        return match ($section) {
            'overview' => $this->overviewDownloadRows($data),
            'sales' => $this->salesDownloadRows($data),
            'purchases' => $this->purchaseDownloadRows($data),
            'migrated_purchases' => $this->migratedPurchaseDownloadRows($data),
            'customers' => $this->customerDownloadRows($data),
            'stock_risk' => $this->stockRiskDownloadRows($data),
            'expired_stock' => $this->expiredStockDownloadRows($data),
            'performance' => $this->performanceDownloadRows($data),
            'adjustments' => $this->adjustmentsDownloadRows($data),
            'profit_detail' => $this->profitDetailDownloadRows($data),
            'profit_loss' => $this->profitLossDownloadRows($data),
            'money_methods' => $this->moneyMethodDownloadRows($data),
            'top_products' => $this->topProductsDownloadRows($data),
            'stock_movement' => $this->stockMovementDownloadRows($data),
            'stock_reconciliation' => app(StockReconciliationReport::class)->csvRows($data['stockReconciliation']),
            'stock_aging' => $this->stockAgingDownloadRows($data),
            'receivables_aging' => $this->receivablesAgingDownloadRows($data),
            'payables_aging' => $this->payablesAgingDownloadRows($data),
            'receivables' => $this->receivablesDownloadRows($data),
            'payables' => $this->payablesDownloadRows($data),
            'damaged_goods' => $this->damagedGoodsDownloadRows($data),
            default => $this->fullDownloadRows($data),
        };
    }

    private function overviewDownloadRows(array $data): array
    {
        $rows = [['Metric', 'Value', 'Notes']];

        foreach ($data['headlineCards'] as $card) {
            $rows[] = [$card['label'], (float) $card['value'], $card['meta']['label'] ?? ''];
        }

        $rows[] = [];
        $rows[] = ['Sales Channel', 'Revenue', 'COGS', 'Gross Profit', 'Discount', 'Invoices'];
        foreach ($data['salesChannelCards'] as $card) {
            $rows[] = [
                $card['label'],
                (float) $card['revenue'],
                (float) $card['cogs'],
                (float) $card['gross_profit'],
                (float) $card['discounts'],
                (int) $card['invoice_count'],
            ];
        }

        $rows[] = [];
        $rows[] = ['Risk Metric', 'Value', 'Notes'];
        foreach ($data['inventoryRiskCards'] as $card) {
            $rows[] = [$card['label'], (float) $card['value'], $card['subtitle'] ?? ''];
        }

        return $rows;
    }

    private function profitLossDownloadRows(array $data): array
    {
        $rows = [['Line', 'Amount']];

        foreach ($data['profitLossRows'] as $row) {
            $rows[] = [$row['label'], (float) $row['amount']];
        }

        return $rows;
    }

    private function moneyMethodDownloadRows(array $data): array
    {
        $rows = [['Money Received Method', 'Amount']];

        foreach ($data['moneyByMethod'] as $method) {
            $rows[] = [$method['label'], (float) $method['amount']];
        }

        return $rows;
    }

    private function topProductsDownloadRows(array $data): array
    {
        $rows = [['Product', 'Qty Sold', 'Revenue', 'Gross Margin']];

        foreach ($data['topSellingProducts'] as $row) {
            $rows[] = [
                $row->name,
                (float) $row->total_quantity,
                (float) $row->total_revenue,
                (float) $row->total_revenue - (float) $row->total_cost,
            ];
        }

        return $rows;
    }

    private function stockMovementDownloadRows(array $data): array
    {
        $rows = [[
            'Medicine',
            'Movement Class',
            'Free Stock',
            'Qty Sold',
            'Sales Invoices',
            'Average Daily Sales',
            'Estimated Stock Cover (Days)',
            'Last Sale',
            'Days Since Last Sale',
            'Nearest Expiry',
            'Stock Value',
        ]];

        foreach ($data['stockMovementRows'] as $row) {
            $rows[] = [
                $row['product_name'],
                $row['movement_label'],
                (float) $row['free_stock'],
                (float) $row['quantity_sold'],
                (int) $row['invoice_count'],
                (float) $row['average_daily_sales'],
                $row['days_of_stock'] ?? 'N/A',
                $row['last_sale_date']?->format('Y-m-d') ?? 'Never',
                $row['days_since_last_sale'] ?? 'N/A',
                $row['nearest_expiry']?->format('Y-m-d') ?? 'N/A',
                (float) $row['stock_value'],
            ];
        }

        return $rows;
    }

    private function receivablesDownloadRows(array $data): array
    {
        $rows = [['Invoice', 'Customer', 'Date', 'Total', 'Paid', 'Balance']];

        foreach ($data['receivables'] as $sale) {
            $rows[] = [
                $sale->invoice_number,
                $sale->customer?->name ?? 'Walk-in Customer',
                optional($sale->sale_date)->format('Y-m-d'),
                (float) $sale->total_amount,
                (float) $sale->amount_paid,
                (float) $sale->balance_due,
            ];
        }

        return $rows;
    }

    private function payablesDownloadRows(array $data): array
    {
        $rows = [['Invoice', 'Supplier', 'Date', 'Total', 'Paid', 'Balance', 'Entered By']];

        foreach ($data['payables'] as $purchase) {
            $rows[] = [
                $purchase->invoice_number,
                $purchase->supplier?->name ?? 'Unknown Supplier',
                optional($purchase->purchase_date)->format('Y-m-d'),
                (float) $purchase->total_amount,
                (float) $purchase->amount_paid,
                (float) $purchase->balance_due,
                $purchase->createdByUser?->name ?? 'System',
            ];
        }

        return $rows;
    }

    private function damagedGoodsDownloadRows(array $data): array
    {
        $rows = [['Date', 'Product', 'Batch', 'Qty', 'Unit Cost', 'Loss Value', 'Adjusted By']];

        foreach ($data['damagedGoods'] as $adjustment) {
            $unitCost = (float) ($adjustment->batch?->purchase_price ?? 0);
            $rows[] = [
                optional($adjustment->adjustment_date)->format('Y-m-d H:i'),
                $adjustment->product?->name ?? 'Unknown Product',
                $adjustment->batch?->batch_number ?? 'N/A',
                (float) $adjustment->quantity,
                $unitCost,
                (float) $adjustment->quantity * $unitCost,
                $adjustment->adjustedByUser?->name ?? 'System',
            ];
        }

        return $rows;
    }

    private function fullDownloadRows(array $data): array
    {
        $rows = [];

        $rows[] = ['Report', 'Value'];
        foreach ($data['headlineCards'] as $card) {
            $rows[] = [$card['label'], (float) $card['value']];
        }

        $rows[] = [];
        $rows[] = ['Sales Channel', 'Revenue', 'COGS', 'Gross Profit', 'Discount', 'Invoices'];
        foreach ($data['salesChannelCards'] as $card) {
            $rows[] = [
                $card['label'],
                (float) $card['revenue'],
                (float) $card['cogs'],
                (float) $card['gross_profit'],
                (float) $card['discounts'],
                (int) $card['invoice_count'],
            ];
        }

        $rows[] = [
            $data['overallNetProfitCard']['label'],
            (float) $data['overallNetProfitCard']['value'],
            'Expenses',
            (float) $data['overallNetProfitCard']['expenses'],
            'Margin %',
            (float) $data['overallNetProfitCard']['margin'],
        ];

        $rows[] = [];
        $rows[] = ['Performance Metric', 'Value'];
        foreach ($data['inventoryRiskCards'] as $card) {
            $rows[] = [$card['label'], (float) $card['value']];
        }

        $rows[] = [];
        $rows[] = ['Profit & Loss Snapshot', 'Amount'];
        foreach ($data['profitLossRows'] as $row) {
            $rows[] = [$row['label'], (float) $row['amount']];
        }

        $rows[] = [];
        $rows[] = ['Money Received Method', 'Amount'];
        foreach ($data['moneyByMethod'] as $method) {
            $rows[] = [$method['label'], (float) $method['amount']];
        }

        $rows[] = [];
        $rows = array_merge($rows, $this->performanceDownloadRows($data));
        $rows[] = [];
        $rows = array_merge($rows, $this->salesDownloadRows($data));
        $rows[] = [];
        $rows = array_merge($rows, $this->purchaseDownloadRows($data));
        $rows[] = [];
        $rows = array_merge($rows, $this->customerDownloadRows($data));
        $rows[] = [];
        $rows = array_merge($rows, $this->stockRiskDownloadRows($data));
        $rows[] = [];
        $rows = array_merge($rows, $this->adjustmentsDownloadRows($data));

        $rows[] = [];
        $rows[] = ['Top Selling Product', 'Qty Sold', 'Revenue', 'Gross Margin'];
        foreach ($data['topSellingProducts'] as $row) {
            $rows[] = [
                $row->name,
                (float) $row->total_quantity,
                (float) $row->total_revenue,
                (float) $row->total_revenue - (float) $row->total_cost,
            ];
        }

        $rows[] = [];
        $rows[] = ['Receivable Invoice', 'Customer', 'Date', 'Total', 'Balance'];
        foreach ($data['receivables'] as $sale) {
            $rows[] = [
                $sale->invoice_number,
                $sale->customer?->name ?? 'Walk-in Customer',
                optional($sale->sale_date)->format('Y-m-d'),
                (float) $sale->total_amount,
                (float) $sale->balance_due,
            ];
        }

        $rows[] = [];
        $rows[] = ['Payable Invoice', 'Supplier', 'Date', 'Total', 'Balance', 'Entered By'];
        foreach ($data['payables'] as $purchase) {
            $rows[] = [
                $purchase->invoice_number,
                $purchase->supplier?->name ?? 'Unknown Supplier',
                optional($purchase->purchase_date)->format('Y-m-d'),
                (float) $purchase->total_amount,
                (float) $purchase->balance_due,
                $purchase->createdByUser?->name ?? 'System',
            ];
        }

        return $rows;
    }

    private function performanceDownloadRows(array $data): array
    {
        $rows = [['Staff Performance', 'Invoices', 'Units Sold', 'Revenue', 'Gross Profit', 'Profit Per Invoice']];

        foreach ($data['staffPerformance'] as $row) {
            $rows[] = [
                $row['staff_name'],
                (int) $row['invoice_count'],
                (float) $row['units_sold'],
                (float) $row['revenue'],
                (float) $row['gross_profit'],
                (float) $row['profit_per_invoice'],
            ];
        }

        return $rows;
    }

    private function salesDownloadRows(array $data): array
    {
        $rows = [['Sales Invoice', 'Receipt', 'Channel', 'Customer', 'Date', 'Served By', 'Payment Method', 'Total', 'Gross Profit', 'Paid', 'Balance']];

        foreach ($data['selectedSalesReport'] as $sale) {
            $rows[] = [
                $sale->invoice_number,
                $sale->receipt_number ?? 'N/A',
                $sale->sale_type_label ?? $this->saleTypeLabel($this->normalizeSaleType($sale->sale_type)),
                $sale->customer?->name ?? 'Walk-in Customer',
                optional($sale->sale_date)->format('Y-m-d'),
                $sale->servedByUser?->name ?? 'System',
                $sale->payment_method,
                (float) $sale->total_amount,
                (float) ($sale->gross_profit ?? 0),
                (float) $sale->amount_paid,
                (float) $sale->balance_due,
            ];
        }

        return $rows;
    }

    private function purchaseDownloadRows(array $data): array
    {
        $rows = [['Purchase Invoice', 'Supplier', 'Date', 'Entered By', 'Total', 'Paid', 'Balance', 'Status']];

        foreach ($data['selectedPurchaseReport'] as $purchase) {
            $rows[] = [
                $purchase->invoice_number,
                $purchase->supplier?->name ?? 'Unknown Supplier',
                optional($purchase->purchase_date)->format('Y-m-d'),
                $purchase->createdByUser?->name ?? 'System',
                (float) $purchase->total_amount,
                (float) $purchase->amount_paid,
                (float) $purchase->balance_due,
                $purchase->payment_status,
            ];
        }

        $rows[] = [
            'TOTAL', '', '', '',
            $data['purchaseReportTotals']['purchased'],
            $data['purchaseReportTotals']['paid'],
            $data['purchaseReportTotals']['balance'],
            'Current paid and outstanding balances for invoices in the selected purchase-date range.',
        ];

        return $rows;
    }

    private function summarizePurchaseMedicines(Purchase $purchase): string
    {
        $items = $purchase->relationLoaded('items')
            ? $purchase->items
            : $purchase->items()->with('product:id,name')->get();

        $summary = $items
            ->map(function ($item) {
                $productName = trim((string) optional($item->product)->name);
                $productName = $productName !== '' ? $productName : 'Unknown Medicine';

                $ordered = $this->formatReportQuantity($item->ordered_quantity);
                $received = $this->formatReportQuantity($item->received_quantity);
                $fallback = $this->formatReportQuantity($item->quantity);

                if ($ordered !== null && $received !== null && $ordered !== $received) {
                    return $productName . ' (received ' . $received . ' of ' . $ordered . ')';
                }

                $quantity = $received ?? $ordered ?? $fallback;

                return $quantity !== null
                    ? $productName . ' x ' . $quantity
                    : $productName;
            })
            ->filter()
            ->values();

        return $summary->isNotEmpty()
            ? $summary->implode('; ')
            : 'No medicine lines recorded';
    }

    private function formatReportQuantity($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $numericValue = (float) $value;

        if (abs($numericValue - round($numericValue)) < 0.00001) {
            return number_format($numericValue, 0, '.', '');
        }

        return rtrim(rtrim(number_format($numericValue, 2, '.', ''), '0'), '.');
    }

    private function customerDownloadRows(array $data): array
    {
        $rows = [['Channel', 'Customer', 'Invoices', 'Revenue', 'Gross Profit', 'Amount Paid', 'Balance Due', 'Collection Rate (%)']];

        foreach ($data['customerPerformance'] as $row) {
            $rows[] = [
                $row['sale_type_label'],
                $row['customer_name'],
                (int) $row['invoice_count'],
                (float) $row['revenue'],
                (float) $row['gross_profit'],
                (float) $row['amount_paid'],
                (float) $row['balance_due'],
                (float) $row['collection_rate'],
            ];
        }

        return $rows;
    }

    private function stockRiskDownloadRows(array $data): array
    {
        $rows = [['Out Of Stock Products', 'Batches', 'Available Stock', 'Reserved Stock', 'Free Stock']];

        foreach ($data['outOfStockProducts'] as $row) {
            $rows[] = [
                trim($row['product_name'] . ' ' . ($row['strength'] ?? '')),
                (int) $row['batch_count'],
                (float) $row['available_stock'],
                (float) $row['reserved_stock'],
                (float) $row['free_stock'],
            ];
        }

        $rows[] = [];
        $rows[] = ['Critical Medicine', 'Batch', 'Supplier', 'Expiry Date', 'Days To Expiry', 'Free Stock', 'Unit Cost', 'Likely Loss'];

        foreach ($data['criticalMedicines'] as $row) {
            $rows[] = [
                trim($row['product_name'] . ' ' . ($row['strength'] ?? '')),
                $row['batch_number'],
                $row['supplier_name'],
                optional($row['expiry_date'])->format('Y-m-d'),
                (int) $row['days_to_expiry'],
                (float) $row['free_stock'],
                (float) $row['purchase_price'],
                (float) $row['loss_value'],
            ];
        }

        return $rows;
    }

    private function expiredStockDownloadRows(array $data): array
    {
        $rows = [['Medicine', 'Strength', 'Batch', 'Expiry Date', 'Quantity Received', 'Remaining Expired Stock', 'Written Off', 'Stock Expired', 'Purchase Price', 'Value Lost']];

        foreach ($data['expiredStockRows'] as $row) {
            $rows[] = [
                $row['product_name'],
                $row['strength'] ?: 'N/A',
                $row['batch_number'],
                optional($row['expiry_date'])->format('Y-m-d'),
                (float) $row['quantity_received'],
                (float) $row['remaining_expired'],
                (float) $row['quantity_written_off'],
                (float) $row['stock_expired'],
                (float) $row['purchase_price'],
                (float) $row['loss_value'],
            ];
        }

        $rows[] = [];
        $rows[] = ['TOTAL', '', '', '', '', (float) $data['expiredStockTotals']['remaining_expired'], (float) $data['expiredStockTotals']['quantity_written_off'], (float) $data['expiredStockTotals']['stock_expired'], '', (float) $data['expiredStockTotals']['loss_value']];

        return $rows;
    }

    private function adjustmentsDownloadRows(array $data): array
    {
        $rows = [['Date', 'Direction', 'Reason', 'Product', 'Batch', 'Adjusted By', 'Qty', 'Unit Cost', 'Inventory Impact', 'Loss Posted', 'Books Effect', 'Note']];

        foreach ($data['selectedAdjustmentReport'] as $adjustment) {
            $rows[] = [
                optional($adjustment->adjustment_date)->format('Y-m-d H:i'),
                $adjustment->direction_label,
                $adjustment->reason_label,
                trim(($adjustment->product?->name ?? 'Unknown Product') . ' ' . ($adjustment->product?->strength ?? '')),
                $adjustment->batch?->batch_number ?? 'N/A',
                $adjustment->adjustedByUser?->name ?? 'System',
                (float) $adjustment->quantity,
                (float) ($adjustment->unit_cost ?? 0),
                (float) ($adjustment->inventory_impact ?? 0),
                (float) ($adjustment->loss_amount ?? 0),
                (string) ($adjustment->books_effect ?? ''),
                (string) ($adjustment->note ?? ''),
            ];
        }

        $rows[] = ['Stock Donations (at cost)', '', '', '', '', '', '', '', '', $data['donationLoss'], '', ''];

        return $rows;
    }

    private function profitDetailDownloadRows(array $data): array
    {
        $rows = [[
            'Date',
            'Invoice',
            'Receipt',
            'Channel',
            'Dispenser',
            'Customer',
            'Product',
            'Batch',
            'Qty',
            'Cost Price',
            'Selling Price',
            'Net Sales',
            'Cost Amount',
            'Gross Profit',
            'Margin %',
        ]];

        foreach ($data['profitDetailRows'] as $row) {
            $rows[] = [
                ! empty($row['sale_date']) ? Carbon::parse($row['sale_date'])->format('Y-m-d') : '',
                $row['invoice_number'],
                $row['receipt_number'],
                $row['sale_type_label'],
                $row['dispenser_name'],
                $row['customer_name'],
                $row['product_name'],
                $row['batch_number'],
                $row['quantity'],
                $row['purchase_price'],
                $row['unit_price'],
                $row['total_amount'],
                $row['cost_amount'],
                $row['gross_profit'],
                $row['margin'],
            ];
        }

        $totals = $data['profitDetailTotals'];
        $rows[] = [];
        $rows[] = [
            'Totals',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            $totals['quantity'],
            '',
            '',
            $totals['revenue'],
            $totals['cost'],
            $totals['gross_profit'],
            $totals['margin'],
        ];

        return $rows;
    }
    private function agingBucketOptions(): array
    {
        return [
            'all' => 'All Ages',
            'current' => 'Current',
            '1_30' => '1 - 30 Days',
            '31_60' => '31 - 60 Days',
            '61_90' => '61 - 90 Days',
            'over_90' => 'Over 90 Days',
        ];
    }

    private function normalizeAgingBucket(string $bucket): string
    {
        return array_key_exists($bucket, $this->agingBucketOptions()) ? $bucket : 'all';
    }

    private function agingBucketKey(int $days): string
    {
        if ($days <= 0) {
            return 'current';
        }

        if ($days <= 30) {
            return '1_30';
        }

        if ($days <= 60) {
            return '31_60';
        }

        if ($days <= 90) {
            return '61_90';
        }

        return 'over_90';
    }

    private function agingBucketLabel(string $bucket): string
    {
        return $this->agingBucketOptions()[$bucket] ?? 'All Ages';
    }

    private function agingSummary($rows, string $amountKey, ?string $quantityKey = null): array
    {
        $rows = collect($rows);
        $bucketOptions = $this->agingBucketOptions();
        unset($bucketOptions['all']);

        $summary = [
            'total_amount' => (float) $rows->sum($amountKey),
            'total_quantity' => $quantityKey ? (float) $rows->sum($quantityKey) : null,
            'buckets' => [],
        ];

        foreach ($bucketOptions as $key => $label) {
            $bucketRows = $rows->where('bucket', $key);

            $summary['buckets'][$key] = [
                'label' => $label,
                'count' => $bucketRows->count(),
                'amount' => (float) $bucketRows->sum($amountKey),
                'quantity' => $quantityKey ? (float) $bucketRows->sum($quantityKey) : null,
            ];
        }

        return $summary;
    }

    private function stockAgingDownloadRows(array $data): array
    {
        $rows = collect($data['stockAgingRows'] ?? [])->map(function ($row) {
            return [
                'Medicine' => $row['product'] ?? '',
                'Batch' => $row['batch_number'] ?? '',
                'Expiry Date' => $row['expiry_date'] ?? '',
                'Received Date' => $row['received_date'] ?? '',
                'Age Days' => $row['days'] ?? 0,
                'Age Bucket' => $row['bucket_label'] ?? '',
                'Quantity' => $row['quantity'] ?? 0,
                'Unit Cost' => $row['unit_cost'] ?? 0,
                'Stock Value' => $row['stock_value'] ?? 0,
            ];
        });

        return $rows->values()->all();
    }

    private function receivablesAgingDownloadRows(array $data): array
    {
        $rows = collect($data['receivablesAgingRows'] ?? [])->map(function ($row) {
            return [
                'Invoice' => $row['invoice_number'] ?? '',
                'Customer' => $row['customer'] ?? '',
                'Sale Date' => $row['date'] ?? '',
                'Age Days' => $row['days'] ?? 0,
                'Age Bucket' => $row['bucket_label'] ?? '',
                'Total Amount' => $row['total_amount'] ?? 0,
                'Amount Paid' => $row['amount_paid'] ?? 0,
                'Balance Due' => $row['balance_due'] ?? 0,
            ];
        });

        return $rows->values()->all();
    }

    private function payablesAgingDownloadRows(array $data): array
    {
        $rows = collect($data['payablesAgingRows'] ?? [])->map(function ($row) {
            return [
                'Invoice' => $row['invoice_number'] ?? '',
                'Supplier' => $row['supplier'] ?? '',
                'Purchase Date' => $row['date'] ?? '',
                'Age Days' => $row['days'] ?? 0,
                'Age Bucket' => $row['bucket_label'] ?? '',
                'Total Amount' => $row['total_amount'] ?? 0,
                'Amount Paid' => $row['amount_paid'] ?? 0,
                'Balance Due' => $row['balance_due'] ?? 0,
            ];
        });

        return $rows->values()->all();
    }
    private function reportViewData(Request $request, bool $includeAllProfitDetailRows = false, bool $includeAllAdjustments = false): array
    {
        $user = Auth::user();
        $branch = $user->branch?->loadMissing('client');
        $client = $user->client;

        $clientId = (int) $user->client_id;
        $branchId = (int) $user->branch_id;

        [$period, $dateFrom, $dateTo] = $this->resolveDateRange($request);
        $activeReport = $this->reportSection($request);

        $stockReconciliation = null;
        if ($activeReport === 'stock_reconciliation') {
            $request->validate(['opening_imports_through' => ['nullable', 'date_format:Y-m-d']]);
            $cutoff = $request->filled('opening_imports_through')
                ? Carbon::parse($request->query('opening_imports_through'))->endOfDay()
                : $dateFrom->copy()->endOfDay();
            abort_if($cutoff->gt($dateTo), 422, 'Opening import cutoff cannot be after the report end date.');
            $stockReconciliation = app(StockReconciliationReport::class)->build($user, $dateFrom, $dateTo, $cutoff);
        }

        $businessMode = $branch?->effectiveBusinessMode();
        if (!in_array($businessMode, ['retail_only', 'wholesale_only', 'both'], true)) {
            $businessMode = in_array($client?->business_mode, ['retail_only', 'wholesale_only', 'both'], true)
                ? $client->business_mode
                : 'both';
        }

        $businessModeLabel = $branch?->effectiveBusinessModeLabel()
            ?? (Branch::businessModeLabels()[$businessMode] ?? 'Retail and Wholesale');
        $enabledSaleTypes = $this->enabledSaleTypesForBusinessMode($businessMode);

        $adjustmentDirectionOptions = $this->adjustmentDirectionOptions();
        $adjustmentReasonOptions = $this->adjustmentReasonOptions();

        $adjustmentDirection = strtolower(trim((string) $request->query('adjustment_direction', '')));
        if (!array_key_exists($adjustmentDirection, $adjustmentDirectionOptions)) {
            $adjustmentDirection = '';
        }

        $adjustmentReason = strtolower(trim((string) $request->query('adjustment_reason', '')));
        if (!array_key_exists($adjustmentReason, $adjustmentReasonOptions)) {
            $adjustmentReason = '';
        }

        $profitSaleTypeOptions = [
            'wholesale' => 'Wholesale Sales',
            'retail' => 'Retail Sales',
            'all' => 'All Sales Channels',
        ];

        $profitSaleType = strtolower(trim((string) $request->query('profit_sale_type', 'wholesale')));
        if (! array_key_exists($profitSaleType, $profitSaleTypeOptions)) {
            $profitSaleType = 'wholesale';
        }

        $profitDispenserId = (int) $request->query('profit_dispenser_id', 0);
        $profitCustomerId = (int) $request->query('profit_customer_id', 0);
        $profitDocumentSearch = trim((string) $request->query('profit_document_search', ''));
        $profitDocumentSearch = mb_substr($profitDocumentSearch, 0, 100);
        $staffDispenserId = (int) $request->query('staff_dispenser_id', 0);
        $customerDispenserId = (int) $request->query('customer_dispenser_id', 0);
        $customerFilterId = (int) $request->query('customer_filter_id', 0);
        $migratedPurchaseSearch = trim((string) $request->query('migrated_purchase_search', ''));
        $agingBucketOptions = $this->agingBucketOptions();
        $agingBucket = $this->normalizeAgingBucket((string) $request->query('aging_bucket', 'all'));

        try {
            $agingAsOf = Carbon::parse((string) $request->query('aging_as_of', $dateTo->toDateString()))->endOfDay();
        } catch (\Throwable $exception) {
            $agingAsOf = $dateTo->copy()->endOfDay();
        }

        $receivablesAgingCustomerId = (int) $request->query('receivables_aging_customer_id', 0);
        $payablesAgingSupplierId = (int) $request->query('payables_aging_supplier_id', 0);
        $stockAgingSearch = trim((string) $request->query('stock_aging_search', ''));
        $stockMovementClassOptions = StockMovementReport::CLASSIFICATIONS;
        $stockMovementClass = strtolower(trim((string) $request->query('stock_movement_class', 'all')));
        if (! array_key_exists($stockMovementClass, $stockMovementClassOptions)) {
            $stockMovementClass = 'all';
        }
        $stockMovementSearch = mb_substr(trim((string) $request->query('stock_movement_search', '')), 0, 100);
        $salesBase = Sale::query()
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->where('status', 'approved');
        $operationalSalesBase = (clone $salesBase)->operational();

        $purchasesBase = Purchase::query()
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->where('is_active', true);
        $operationalPurchasesBase = (clone $purchasesBase)->operational();
        $migratedPurchasesBase = (clone $purchasesBase)->migratedHistory();

        $paymentsBase = Payment::query()
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->where('status', '!=', 'pending');

        $supplierPaymentsBase = SupplierPayment::query()
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId);

        $adjustmentsBase = StockAdjustment::query()
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId);

        $selectedSales = (clone $operationalSalesBase)
            ->whereBetween('sale_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()]);

        $selectedPurchases = (clone $operationalPurchasesBase)
            ->whereDate('purchase_date', '>=', $dateFrom->toDateString())
            ->whereDate('purchase_date', '<=', $dateTo->toDateString());

        $selectedMigratedPurchases = (clone $migratedPurchasesBase);

        if ($migratedPurchaseSearch === '') {
            $selectedMigratedPurchases
                ->whereDate('purchase_date', '>=', $dateFrom->toDateString())
                ->whereDate('purchase_date', '<=', $dateTo->toDateString());
        } else {
            $migratedPurchaseLike = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $migratedPurchaseSearch) . '%';

            $selectedMigratedPurchases->whereHas('items', function ($itemQuery) use ($migratedPurchaseLike) {
                $itemQuery->where('batch_number', 'like', $migratedPurchaseLike)
                    ->orWhereHas('product', function ($productQuery) use ($migratedPurchaseLike) {
                        $productQuery->where('name', 'like', $migratedPurchaseLike)
                            ->orWhere('strength', 'like', $migratedPurchaseLike);
                    });
            });
        }

        $selectedPayments = (clone $paymentsBase)
            ->whereBetween('payment_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()]);

        $selectedSupplierPayments = (clone $supplierPaymentsBase)
            ->whereBetween('payment_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()]);

        $selectedAdjustments = (clone $adjustmentsBase)
            ->whereBetween('adjustment_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()]);
        $filteredAdjustments = $this->applyAdjustmentFilters(clone $selectedAdjustments, $adjustmentDirection, $adjustmentReason);

        $profitDispenserOptions = User::query()
            ->where('client_id', $clientId)
            ->where('is_active', true)
            ->where(function ($query) use ($branchId) {
                $query->where('branch_id', $branchId)
                    ->orWhereNull('branch_id');
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($profitDispenserId > 0 && ! $profitDispenserOptions->contains('id', $profitDispenserId)) {
            $profitDispenserId = 0;
        }

        $profitCustomerOptions = Customer::query()
            ->where('client_id', $clientId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $supplierOptions = Supplier::query()
            ->where('client_id', $clientId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
        if ($profitCustomerId > 0 && ! $profitCustomerOptions->contains('id', $profitCustomerId)) {
            $profitCustomerId = 0;
        }

        if ($staffDispenserId > 0 && ! $profitDispenserOptions->contains('id', $staffDispenserId)) {
            $staffDispenserId = 0;
        }

        if ($customerDispenserId > 0 && ! $profitDispenserOptions->contains('id', $customerDispenserId)) {
            $customerDispenserId = 0;
        }

        if ($customerFilterId > 0 && ! $profitCustomerOptions->contains('id', $customerFilterId)) {
            $customerFilterId = 0;
        }

        if ($receivablesAgingCustomerId > 0 && ! $profitCustomerOptions->contains('id', $receivablesAgingCustomerId)) {
            $receivablesAgingCustomerId = 0;
        }

        if ($payablesAgingSupplierId > 0 && ! $supplierOptions->contains('id', $payablesAgingSupplierId)) {
            $payablesAgingSupplierId = 0;
        }
        $profitDetailFilter = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('product_batches', 'product_batches.id', '=', 'sale_items.product_batch_id')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->leftJoin('users as dispensers', 'dispensers.id', '=', 'sales.served_by')
            ->where('sales.client_id', $clientId)
            ->where('sales.branch_id', $branchId)
            ->where('sales.is_active', true)
            ->where('sales.status', 'approved')
            ->where(function ($query) {
                $query->whereNull('sales.source')
                    ->orWhere('sales.source', Sale::SOURCE_LIVE);
            })
            ->whereBetween('sales.sale_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()]);

        if ($profitSaleType !== 'all') {
            $profitDetailFilter->whereRaw("LOWER(COALESCE(NULLIF(sales.sale_type, ''), 'retail')) = ?", [$profitSaleType]);
        }

        if ($profitDispenserId > 0) {
            $profitDetailFilter->where('sales.served_by', $profitDispenserId);
        }

        if ($profitCustomerId > 0) {
            $profitDetailFilter->where('sales.customer_id', $profitCustomerId);
        }

        if ($profitDocumentSearch !== '') {
            $profitDocumentLike = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $profitDocumentSearch) . '%';

            $profitDetailFilter->where(function ($query) use ($profitDocumentLike) {
                $query->where('sales.receipt_number', 'like', $profitDocumentLike)
                    ->orWhere('sales.invoice_number', 'like', $profitDocumentLike);
            });
        }

        $profitDetailTotalsRow = (clone $profitDetailFilter)
            ->selectRaw('
                COALESCE(SUM(sale_items.quantity), 0) as quantity,
                COALESCE(SUM(sale_items.total_amount), 0) as revenue,
                COALESCE(SUM(sale_items.quantity * sale_items.purchase_price), 0) as cost,
                COALESCE(SUM(sale_items.total_amount - (sale_items.quantity * sale_items.purchase_price)), 0) as gross_profit
            ')
            ->first();

        $profitDetailRevenue = (float) ($profitDetailTotalsRow->revenue ?? 0);
        $profitDetailProfit = (float) ($profitDetailTotalsRow->gross_profit ?? 0);
        $profitDetailTotals = [
            'quantity' => round((float) ($profitDetailTotalsRow->quantity ?? 0), 2),
            'revenue' => round($profitDetailRevenue, 2),
            'cost' => round((float) ($profitDetailTotalsRow->cost ?? 0), 2),
            'gross_profit' => round($profitDetailProfit, 2),
            'margin' => $profitDetailRevenue > 0 ? round(($profitDetailProfit / $profitDetailRevenue) * 100, 1) : 0.0,
        ];

        $profitDetailRows = (clone $profitDetailFilter)
            ->select([
                'sales.invoice_number',
                'sales.receipt_number',
                'sales.sale_date',
                'sales.sale_type',
                'products.name as product_name',
                'products.strength as product_strength',
                'product_batches.batch_number',
                'customers.name as customer_name',
                'dispensers.name as dispenser_name',
                'sale_items.quantity',
                'sale_items.purchase_price',
                'sale_items.unit_price',
                'sale_items.total_amount',
            ])
            ->selectRaw('(sale_items.quantity * sale_items.purchase_price) as cost_amount')
            ->selectRaw('(sale_items.total_amount - (sale_items.quantity * sale_items.purchase_price)) as gross_profit')
            ->orderByDesc('sales.sale_date')
            ->orderByDesc('sales.id')
            ->orderBy('products.name')
            ->when(! $includeAllProfitDetailRows, fn ($query) => $query->limit(80))
            ->get()
            ->map(function ($row) {
                $revenue = (float) $row->total_amount;
                $profit = (float) $row->gross_profit;

                return [
                    'invoice_number' => $row->invoice_number,
                    'receipt_number' => $row->receipt_number ?: 'N/A',
                    'sale_date' => $row->sale_date,
                    'sale_type' => $this->normalizeSaleType($row->sale_type),
                    'sale_type_label' => $this->saleTypeLabel($this->normalizeSaleType($row->sale_type)),
                    'customer_name' => $row->customer_name ?: 'Walk-in Customer',
                    'dispenser_name' => $row->dispenser_name ?: 'System',
                    'product_name' => trim(($row->product_name ?: 'Unknown Product') . ' ' . ($row->product_strength ?: '')),
                    'batch_number' => $row->batch_number ?: 'N/A',
                    'quantity' => round((float) $row->quantity, 2),
                    'purchase_price' => round((float) $row->purchase_price, 2),
                    'unit_price' => round((float) $row->unit_price, 2),
                    'total_amount' => round($revenue, 2),
                    'cost_amount' => round((float) $row->cost_amount, 2),
                    'gross_profit' => round($profit, 2),
                    'margin' => $revenue > 0 ? round(($profit / $revenue) * 100, 1) : 0.0,
                ];
            })
            ->values();
        $netSales = (float) (clone $selectedSales)->sum('total_amount');
        $salesDiscounts = (float) (clone $selectedSales)->sum('discount_amount');
        $salesCount = (int) (clone $selectedSales)->count();
        $purchaseValue = (float) (clone $selectedPurchases)->sum('total_amount');
        $purchaseCount = (int) (clone $selectedPurchases)->count();
        $supplierPaymentsTotal = (float) (clone $selectedSupplierPayments)->sum('amount');
        $receiptSummary = MoneyReceivedReport::summarize($selectedSales, $selectedPayments);
        $collectionsNet = $receiptSummary['collections'];
        $moneyByMethod = $receiptSummary['byMethod'];
        $totalMoneyReceived = $receiptSummary['total'];

        $costOfGoodsSold = (float) SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.client_id', $clientId)
            ->where('sales.branch_id', $branchId)
            ->where('sales.is_active', true)
            ->where('sales.status', 'approved')
            ->where(function ($query) {
                $query->whereNull('sales.source')
                    ->orWhere('sales.source', Sale::SOURCE_LIVE);
            })
            ->whereBetween('sales.sale_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->selectRaw('COALESCE(SUM(sale_items.quantity * sale_items.purchase_price), 0) as total_cost')
            ->value('total_cost');

        $operatingExpensesTotal = (float) AccountingExpense::query()
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->whereBetween('expense_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->sum('amount');

        $grossProfit = $netSales - $costOfGoodsSold;
        $lossBreakdown = $this->stockLossBreakdown($clientId, $branchId, $dateFrom, $dateTo);
        $adjustmentBreakdown = $this->adjustmentBreakdown($clientId, $branchId, $dateFrom, $dateTo, $adjustmentDirection, $adjustmentReason);
        $damagedGoodsLoss = (float) ($lossBreakdown['damaged'] ?? 0);
        $expiredGoodsLoss = (float) ($lossBreakdown['expired'] ?? 0);
        $otherStockLoss = collect($lossBreakdown)
            ->except(['damaged', 'expired', 'donation'])
            ->sum();
        $totalStockLoss = collect($lossBreakdown)->sum();
        $netResultAfterStockLoss = $grossProfit - $totalStockLoss;
        $netProfitAfterExpenses = $netResultAfterStockLoss - $operatingExpensesTotal;
        $netProfitMargin = $netSales > 0 ? round(($netProfitAfterExpenses / $netSales) * 100, 1) : 0.0;
        $openReceivables = (float) (clone $salesBase)->sum('balance_due');
        $openPayables = (float) (clone $purchasesBase)->sum('balance_due');

        $saleTypeExpression = $this->saleTypeSqlExpression();

        $saleChannelRevenueRows = (clone $selectedSales)
            ->selectRaw($saleTypeExpression . ' as sale_channel')
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as revenue')
            ->selectRaw('COALESCE(SUM(discount_amount), 0) as discounts')
            ->groupBy(DB::raw($saleTypeExpression))
            ->get()
            ->keyBy('sale_channel');

        $saleChannelCostRows = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.client_id', $clientId)
            ->where('sales.branch_id', $branchId)
            ->where('sales.is_active', true)
            ->where('sales.status', 'approved')
            ->where(function ($query) {
                $query->whereNull('sales.source')
                    ->orWhere('sales.source', Sale::SOURCE_LIVE);
            })
            ->whereBetween('sales.sale_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->selectRaw($saleTypeExpression . ' as sale_channel')
            ->selectRaw('COALESCE(SUM(sale_items.quantity * sale_items.purchase_price), 0) as cogs')
            ->groupBy(DB::raw($saleTypeExpression))
            ->get()
            ->keyBy('sale_channel');

        $salesChannelCards = collect($enabledSaleTypes)
            ->map(function (string $saleType) use ($saleChannelRevenueRows, $saleChannelCostRows) {
                $revenueRow = $saleChannelRevenueRows->get($saleType);
                $costRow = $saleChannelCostRows->get($saleType);
                $revenue = (float) ($revenueRow->revenue ?? 0);
                $cogs = (float) ($costRow->cogs ?? 0);
                $grossProfitForType = $revenue - $cogs;

                return [
                    'key' => $saleType,
                    'label' => $this->saleTypeLabel($saleType) . ' Sales',
                    'revenue' => round($revenue, 2),
                    'cogs' => round($cogs, 2),
                    'gross_profit' => round($grossProfitForType, 2),
                    'discounts' => round((float) ($revenueRow->discounts ?? 0), 2),
                    'invoice_count' => (int) ($revenueRow->invoice_count ?? 0),
                    'tone' => $saleType === 'wholesale' ? 'blue' : 'emerald',
                ];
            })
            ->values();

        $overallNetProfitCard = [
            'label' => 'Overall Net Profit',
            'value' => round($netProfitAfterExpenses, 2),
            'margin' => $netProfitMargin,
            'expenses' => round($operatingExpensesTotal, 2),
            'stock_loss' => round($totalStockLoss, 2),
            'tone' => $netProfitAfterExpenses >= 0 ? 'emerald' : 'rose',
        ];

        $cancelledSales = Sale::query()
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->operational()
            ->where('status', 'cancelled')
            ->whereBetween('cancelled_at', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()]);

        $cancelledSalesCount = (int) (clone $cancelledSales)->count();
        $cancelledSalesValue = (float) (clone $cancelledSales)->sum('total_amount');

        $headlineCards = [
            ['label' => 'Net Sales', 'value' => $netSales, 'kind' => 'money', 'tone' => 'emerald'],
            ['label' => 'Gross Profit', 'value' => $grossProfit, 'kind' => 'money', 'tone' => $grossProfit >= 0 ? 'teal' : 'rose'],
            [
                'label' => 'Net Profit After Expenses',
                'value' => $netProfitAfterExpenses,
                'kind' => 'money',
                'meta' => ['label' => 'Operating expenses', 'value' => $operatingExpensesTotal, 'kind' => 'money'],
                'tone' => $netProfitAfterExpenses >= 0 ? 'emerald' : 'rose',
            ],
            ['label' => 'Stock Loss Posted', 'value' => $totalStockLoss, 'kind' => 'money', 'tone' => 'rose'],
            ['label' => 'Money Received', 'value' => $totalMoneyReceived, 'kind' => 'money', 'tone' => 'blue'],
            ['label' => 'Supplier Paid', 'value' => $supplierPaymentsTotal, 'kind' => 'money', 'tone' => 'amber'],
            ['label' => 'Open Receivables', 'value' => $openReceivables, 'kind' => 'money', 'tone' => 'violet'],
            ['label' => 'Open Payables', 'value' => $openPayables, 'kind' => 'money', 'tone' => 'slate'],
            [
                'label' => 'Cancelled Sales',
                'value' => $cancelledSalesCount,
                'kind' => 'count',
                'meta' => ['label' => 'Cancelled value', 'value' => $cancelledSalesValue, 'kind' => 'money'],
                'tone' => 'rose',
            ],
        ];

        $profitLossRows = [
            ['label' => 'Sales Revenue', 'amount' => $netSales, 'tone' => 'positive'],
            ['label' => 'Cost of Goods Sold', 'amount' => $costOfGoodsSold * -1, 'tone' => 'negative'],
            ['label' => 'Gross Profit', 'amount' => $grossProfit, 'tone' => $grossProfit >= 0 ? 'positive' : 'negative', 'strong' => true],
            ['label' => 'Damaged Goods Loss', 'amount' => $damagedGoodsLoss * -1, 'tone' => 'negative'],
            ['label' => 'Expired Goods Loss', 'amount' => $expiredGoodsLoss * -1, 'tone' => 'negative'],
            ['label' => 'Stock Donations (at cost)', 'amount' => -(float) ($lossBreakdown['donation'] ?? 0), 'tone' => 'negative'],
            ['label' => 'Other Stock Losses', 'amount' => $otherStockLoss * -1, 'tone' => 'negative'],
            ['label' => 'Net Result After Stock Losses', 'amount' => $netResultAfterStockLoss, 'tone' => $netResultAfterStockLoss >= 0 ? 'positive' : 'negative', 'strong' => true],
            ['label' => 'Operating Expenses', 'amount' => $operatingExpensesTotal * -1, 'tone' => 'negative'],
            ['label' => 'Net Profit After Expenses', 'amount' => $netProfitAfterExpenses, 'tone' => $netProfitAfterExpenses >= 0 ? 'positive' : 'negative', 'strong' => true],
        ];

        $salesSummary = [
            ['label' => 'Approved Invoices', 'value' => $salesCount, 'kind' => 'count'],
            ['label' => 'Discounts Given', 'value' => $salesDiscounts, 'kind' => 'money'],
            ['label' => 'Customer Collections', 'value' => $collectionsNet, 'kind' => 'money'],
            ['label' => 'Cancelled Sales Value', 'value' => $cancelledSalesValue, 'kind' => 'money'],
        ];

        $purchaseSummary = [
            ['label' => 'Purchase Invoices', 'value' => $purchaseCount, 'kind' => 'count'],
            ['label' => 'Purchase Value', 'value' => $purchaseValue, 'kind' => 'money'],
            ['label' => 'Supplier Payments', 'value' => $supplierPaymentsTotal, 'kind' => 'money'],
            ['label' => 'Open Supplier Balance', 'value' => $openPayables, 'kind' => 'money'],
        ];

        $topSellingProducts = SaleItem::query()
            ->select(
                'sale_items.product_id',
                'products.name',
                DB::raw('SUM(sale_items.quantity) as total_quantity'),
                DB::raw('SUM(sale_items.total_amount) as total_revenue'),
                DB::raw('SUM(sale_items.quantity * sale_items.purchase_price) as total_cost')
            )
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.client_id', $clientId)
            ->where('sales.branch_id', $branchId)
            ->where('sales.is_active', true)
            ->where('sales.status', 'approved')
            ->where(function ($query) {
                $query->whereNull('sales.source')
                    ->orWhere('sales.source', Sale::SOURCE_LIVE);
            })
            ->whereBetween('sales.sale_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->groupBy('sale_items.product_id', 'products.name')
            ->orderByDesc(DB::raw('SUM(sale_items.quantity)'))
            ->orderByDesc(DB::raw('SUM(sale_items.total_amount)'))
            ->limit(8)
            ->get();

        $stockMovementReport = [
            'rows' => collect(),
            'summary' => collect($stockMovementClassOptions)
                ->except('all')
                ->mapWithKeys(fn ($label, $key) => [$key => ['label' => $label, 'count' => 0, 'stock_value' => 0]])
                ->all(),
            'analysis_days' => max(1, $dateFrom->copy()->startOfDay()->diffInDays($dateTo->copy()->startOfDay()) + 1),
        ];

        if ($activeReport === 'stock_movement') {
            $stockMovementReport = app(StockMovementReport::class)->build(
                $clientId,
                $branchId,
                $dateFrom,
                $dateTo,
                $stockMovementClass,
                $stockMovementSearch
            );
        }

        $receivables = (clone $salesBase)
            ->with(['customer:id,name', 'servedByUser:id,name'])
            ->where('balance_due', '>', 0)
            ->orderByDesc('balance_due')
            ->limit(8)
            ->get();

        $payables = (clone $purchasesBase)
            ->with(['supplier:id,name', 'createdByUser:id,name'])
            ->where('balance_due', '>', 0)
            ->orderByDesc('balance_due')
            ->limit(8)
            ->get();

        $selectedSalesReport = (clone $selectedSales)
            ->with(['customer:id,name', 'servedByUser:id,name', 'items:id,sale_id,quantity,purchase_price,total_amount'])
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(function (Sale $sale) {
                $normalizedSaleType = $this->normalizeSaleType($sale->sale_type);
                $grossProfitForSale = $sale->items->sum(function ($item) {
                    return (float) $item->total_amount - ((float) $item->quantity * (float) $item->purchase_price);
                });

                $sale->setAttribute('sale_type_label', $this->saleTypeLabel($normalizedSaleType));
                $sale->setAttribute('gross_profit', round((float) $grossProfitForSale, 2));

                return $sale;
            });

        $selectedPurchaseReport = (clone $selectedPurchases)
            ->with(['supplier:id,name', 'createdByUser:id,name'])
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get();

        $purchaseReportTotals = [];
        foreach (['purchased' => 'total_amount', 'paid' => 'amount_paid', 'balance' => 'balance_due'] as $key => $column) {
            $purchaseReportTotals[$key] = $selectedPurchaseReport
                ->sum(fn (Purchase $purchase) => (int) round((float) $purchase->{$column} * 100)) / 100;
        }

        $migratedPurchaseItemsRelation = function ($itemQuery) use ($migratedPurchaseSearch) {
            $itemQuery->with('product:id,name,strength');

            if ($migratedPurchaseSearch !== '') {
                $migratedPurchaseLike = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $migratedPurchaseSearch) . '%';

                $itemQuery->where(function ($query) use ($migratedPurchaseLike) {
                    $query->where('batch_number', 'like', $migratedPurchaseLike)
                        ->orWhereHas('product', function ($productQuery) use ($migratedPurchaseLike) {
                            $productQuery->where('name', 'like', $migratedPurchaseLike)
                                ->orWhere('strength', 'like', $migratedPurchaseLike);
                        });
                });
            }
        };

        $migratedPurchaseReport = (clone $selectedMigratedPurchases)
            ->with(['supplier:id,name', 'createdByUser:id,name', 'items' => $migratedPurchaseItemsRelation])
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get();

        $staffPerformance = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('users', 'users.id', '=', 'sales.served_by')
            ->where('sales.client_id', $clientId)
            ->where('sales.branch_id', $branchId)
            ->where('sales.is_active', true)
            ->where('sales.status', 'approved')
            ->where(function ($query) {
                $query->whereNull('sales.source')
                    ->orWhere('sales.source', Sale::SOURCE_LIVE);
            })
            ->when($staffDispenserId > 0, fn ($query) => $query->where('sales.served_by', $staffDispenserId))
            ->whereBetween('sales.sale_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->selectRaw("
                sales.served_by as user_id,
                COALESCE(users.name, 'Unassigned') as staff_name,
                COUNT(DISTINCT sales.id) as invoice_count,
                COUNT(DISTINCT CASE WHEN sales.customer_id IS NOT NULL THEN sales.customer_id END) as named_customer_count,
                COUNT(DISTINCT CASE WHEN LOWER(COALESCE(NULLIF(sales.sale_type, ''), 'retail')) = 'retail' THEN sales.id END) as retail_invoice_count,
                COUNT(DISTINCT CASE WHEN LOWER(COALESCE(NULLIF(sales.sale_type, ''), 'retail')) = 'wholesale' THEN sales.id END) as wholesale_invoice_count,
                COALESCE(SUM(sale_items.quantity), 0) as units_sold,
                COALESCE(SUM(sale_items.total_amount), 0) as revenue,
                COALESCE(SUM(sale_items.discount_amount), 0) as discounts_given,
                COALESCE(SUM(sale_items.total_amount - (sale_items.quantity * sale_items.purchase_price)), 0) as gross_profit
            ")
            ->groupBy('sales.served_by', 'users.name')
            ->orderByDesc('gross_profit')
            ->orderByDesc('revenue')
            ->limit(8)
            ->get()
            ->map(function ($row) {
                $invoiceCount = (int) $row->invoice_count;
                $revenue = round((float) $row->revenue, 2);
                $grossProfit = round((float) $row->gross_profit, 2);

                return [
                    'user_id' => $row->user_id,
                    'staff_name' => $row->staff_name,
                    'invoice_count' => $invoiceCount,
                    'named_customer_count' => (int) $row->named_customer_count,
                    'retail_invoice_count' => (int) $row->retail_invoice_count,
                    'wholesale_invoice_count' => (int) $row->wholesale_invoice_count,
                    'units_sold' => round((float) $row->units_sold, 2),
                    'revenue' => $revenue,
                    'gross_profit' => $grossProfit,
                    'profit_per_invoice' => $invoiceCount > 0 ? round($grossProfit / $invoiceCount, 2) : 0,
                    'average_sale_value' => $invoiceCount > 0 ? round($revenue / $invoiceCount, 2) : 0,
                    'gross_margin' => $revenue > 0 ? round(($grossProfit / $revenue) * 100, 1) : 0,
                    'discounts_given' => round((float) $row->discounts_given, 2),
                ];
            })
            ->values();

        $topPerformer = $staffPerformance->first();

        $customerPerformanceBase = Sale::query()
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->where('sales.client_id', $clientId)
            ->where('sales.branch_id', $branchId)
            ->where('sales.is_active', true)
            ->where('sales.status', 'approved')
            ->where(function ($query) {
                $query->whereNull('sales.source')
                    ->orWhere('sales.source', Sale::SOURCE_LIVE);
            })
            ->when($customerDispenserId > 0, fn ($query) => $query->where('sales.served_by', $customerDispenserId))
            ->when($customerFilterId > 0, fn ($query) => $query->where('sales.customer_id', $customerFilterId))            ->whereBetween('sales.sale_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->selectRaw("
                " . $saleTypeExpression . " as sale_channel,
                sales.customer_id,
                COALESCE(customers.name, 'Walk-in Customer') as customer_name,
                COUNT(sales.id) as invoice_count,
                COALESCE(SUM(sales.total_amount), 0) as revenue,
                COALESCE(SUM(sales.amount_paid), 0) as amount_paid,
                COALESCE(SUM(sales.balance_due), 0) as balance_due
            ")
            ->groupBy(DB::raw($saleTypeExpression), 'sales.customer_id', 'customers.name')
            ->get()
            ->keyBy(function ($row) {
                return strtolower((string) $row->sale_channel) . '::' . ($row->customer_id ?? 'walk-in');
            });

        $customerProfitBase = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.client_id', $clientId)
            ->where('sales.branch_id', $branchId)
            ->where('sales.is_active', true)
            ->where('sales.status', 'approved')
            ->where(function ($query) {
                $query->whereNull('sales.source')
                    ->orWhere('sales.source', Sale::SOURCE_LIVE);
            })
            ->when($customerDispenserId > 0, fn ($query) => $query->where('sales.served_by', $customerDispenserId))
            ->when($customerFilterId > 0, fn ($query) => $query->where('sales.customer_id', $customerFilterId))            ->whereBetween('sales.sale_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->selectRaw("
                " . $saleTypeExpression . " as sale_channel,
                sales.customer_id,
                COALESCE(SUM(sale_items.total_amount - (sale_items.quantity * sale_items.purchase_price)), 0) as gross_profit
            ")
            ->groupBy(DB::raw($saleTypeExpression), 'sales.customer_id')
            ->get()
            ->keyBy(function ($row) {
                return strtolower((string) $row->sale_channel) . '::' . ($row->customer_id ?? 'walk-in');
            });

        $customerPerformance = $customerPerformanceBase
            ->map(function ($row, string $key) use ($customerProfitBase) {
                $revenue = (float) $row->revenue;
                $paid = (float) $row->amount_paid;
                $saleType = $this->normalizeSaleType($row->sale_channel);
                $profitRow = $customerProfitBase->get($key);

                return [
                    'sale_type' => $saleType,
                    'sale_type_label' => $this->saleTypeLabel($saleType),
                    'customer_id' => $row->customer_id,
                    'customer_name' => $row->customer_name,
                    'invoice_count' => (int) $row->invoice_count,
                    'revenue' => round($revenue, 2),
                    'gross_profit' => round((float) ($profitRow->gross_profit ?? 0), 2),
                    'amount_paid' => round($paid, 2),
                    'balance_due' => round((float) $row->balance_due, 2),
                    'collection_rate' => $revenue > 0 ? round(($paid / $revenue) * 100, 1) : 0.0,
                ];
            })
            ->sort(function (array $left, array $right) {
                return ($right['gross_profit'] <=> $left['gross_profit'])
                    ?: ($right['revenue'] <=> $left['revenue'])
                    ?: strcasecmp($left['customer_name'], $right['customer_name']);
            })
            ->values();

        $customerPerformanceGroups = collect($enabledSaleTypes)
            ->map(function (string $saleType) use ($customerPerformance) {
                $rows = $customerPerformance
                    ->where('sale_type', $saleType)
                    ->take(8)
                    ->values();

                return [
                    'key' => $saleType,
                    'label' => $this->saleTypeLabel($saleType) . ' Customers',
                    'rows' => $rows,
                    'scale' => max((float) ($rows->max('revenue') ?? 0), 0.0),
                    'top_customer' => $rows->first(),
                ];
            })
            ->values();

        $currentStockBatches = ProductBatch::query()
            ->with(['product.unit', 'supplier'])
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->get();

        $outOfStockProducts = $currentStockBatches
            ->groupBy(fn (ProductBatch $batch) => (int) $batch->product_id)
            ->map(function ($batches) {
                $firstBatch = $batches->first();
                $product = $firstBatch?->product;
                $availableStock = (float) $batches->sum(fn (ProductBatch $batch) => (float) $batch->quantity_available);
                $reservedStock = (float) $batches->sum(fn (ProductBatch $batch) => (float) $batch->reserved_quantity);
                $freeStock = (float) $batches->sum(fn (ProductBatch $batch) => max(0, (float) $batch->quantity_available - (float) $batch->reserved_quantity));

                return [
                    'product_name' => $product?->name ?? 'Unknown Product',
                    'strength' => $product?->strength,
                    'unit_name' => $product?->unit?->name,
                    'batch_count' => $batches->count(),
                    'available_stock' => round($availableStock, 2),
                    'reserved_stock' => round($reservedStock, 2),
                    'free_stock' => round($freeStock, 2),
                ];
            })
            ->filter(fn (array $row) => $row['free_stock'] <= 0.0001)
            ->sortBy('product_name')
            ->values();

        $today = Carbon::today(config('app.timezone'));

        $criticalMedicines = $currentStockBatches
            ->map(function (ProductBatch $batch) use ($today) {
                $freeStock = max(0, (float) $batch->quantity_available - (float) $batch->reserved_quantity);
                $expiryDate = $batch->expiry_date;
                $alertDays = max(1, (int) ($batch->product?->expiry_alert_days ?? 90));
                $daysToExpiry = $expiryDate ? $today->diffInDays($expiryDate, false) : null;
                $lossValue = $freeStock * (float) $batch->purchase_price;

                return [
                    'product_name' => $batch->product?->name ?? 'Unknown Product',
                    'strength' => $batch->product?->strength,
                    'unit_name' => $batch->product?->unit?->name,
                    'batch_number' => $batch->batch_number,
                    'supplier_name' => $batch->supplier?->name ?? 'Unknown Supplier',
                    'expiry_date' => $expiryDate,
                    'alert_days' => $alertDays,
                    'days_to_expiry' => $daysToExpiry,
                    'free_stock' => round($freeStock, 2),
                    'purchase_price' => round((float) $batch->purchase_price, 2),
                    'loss_value' => round($lossValue, 2),
                    'risk_label' => $daysToExpiry === null
                        ? 'No expiry'
                        : ($daysToExpiry < 0 ? 'Expired' : ($daysToExpiry === 0 ? 'Expires today' : $daysToExpiry . ' days left')),
                ];
            })
            ->filter(function (array $row) {
                return $row['days_to_expiry'] !== null
                    && $row['free_stock'] > 0
                    && $row['days_to_expiry'] <= $row['alert_days'];
            })
            ->sortBy('days_to_expiry')
            ->values();

        $expiredWriteOffsByBatch = StockAdjustment::query()
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->where('direction', 'decrease')
            ->where('reason', 'expired')
            ->get(['product_batch_id', 'quantity', 'adjustment_date'])
            ->groupBy('product_batch_id');

        $expiredStockRows = $currentStockBatches
            ->filter(function (ProductBatch $batch) use ($dateFrom, $dateTo, $today) {
                return $batch->expiry_date
                    && $batch->expiry_date->lt($today)
                    && $batch->expiry_date->betweenIncluded($dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay());
            })
            ->map(function (ProductBatch $batch) use ($expiredWriteOffsByBatch) {
                $remainingExpired = max(0, (float) $batch->quantity_available);
                $writtenOff = (float) collect($expiredWriteOffsByBatch->get($batch->id, []))
                    ->filter(fn (StockAdjustment $adjustment) => $adjustment->adjustment_date
                        && $adjustment->adjustment_date->gte($batch->expiry_date->copy()->startOfDay()))
                    ->sum('quantity');
                $stockExpired = $remainingExpired + $writtenOff;
                $purchasePrice = max(0, (float) $batch->purchase_price);

                return [
                    'product_name' => $batch->product?->name ?? 'Unknown Product',
                    'strength' => $batch->product?->strength,
                    'batch_number' => $batch->batch_number ?: 'N/A',
                    'expiry_date' => $batch->expiry_date,
                    'quantity_received' => round((float) $batch->quantity_received, 2),
                    'remaining_expired' => round($remainingExpired, 2),
                    'quantity_written_off' => round($writtenOff, 2),
                    'stock_expired' => round($stockExpired, 2),
                    'purchase_price' => round($purchasePrice, 2),
                    'loss_value' => round($stockExpired * $purchasePrice, 2),
                ];
            })
            ->filter(fn (array $row) => $row['stock_expired'] > 0)
            ->sortBy([
                ['expiry_date', 'asc'],
                ['product_name', 'asc'],
            ])
            ->values();

        $expiredStockTotals = [
            'batch_count' => $expiredStockRows->count(),
            'remaining_expired' => round((float) $expiredStockRows->sum('remaining_expired'), 2),
            'quantity_written_off' => round((float) $expiredStockRows->sum('quantity_written_off'), 2),
            'stock_expired' => round((float) $expiredStockRows->sum('stock_expired'), 2),
            'loss_value' => round((float) $expiredStockRows->sum('loss_value'), 2),
        ];

        $inventoryRiskCards = [
            [
                'label' => 'Top Performer Profit',
                'value' => (float) ($topPerformer['gross_profit'] ?? 0),
                'kind' => 'money',
                'subtitle' => $topPerformer['staff_name'] ?? 'No sales team data in this range',
                'tone' => 'teal',
            ],
            [
                'label' => 'Top Performer Revenue',
                'value' => (float) ($topPerformer['revenue'] ?? 0),
                'kind' => 'money',
                'subtitle' => $topPerformer ? ($topPerformer['invoice_count'] . ' invoices closed') : 'No sales recorded',
                'tone' => 'blue',
            ],
            [
                'label' => 'Out Of Stock Medicines',
                'value' => (float) $outOfStockProducts->count(),
                'kind' => 'count',
                'subtitle' => 'Products with no free stock across active batches',
                'tone' => 'rose',
            ],
            [
                'label' => 'Likely Loss Value',
                'value' => (float) $criticalMedicines->sum('loss_value'),
                'kind' => 'money',
                'subtitle' => $criticalMedicines->count() . ' expiry-risk batches still holding stock',
                'tone' => 'amber',
            ],
        ];

        $selectedAdjustmentReport = (clone $filteredAdjustments)
            ->with(['product:id,name,strength', 'batch:id,batch_number,purchase_price', 'adjustedByUser:id,name'])
            ->orderByDesc('adjustment_date')
            ->orderByDesc('id')
            ->when(!$includeAllAdjustments, fn ($query) => $query->limit(15))
            ->get()
            ->map(function (StockAdjustment $adjustment) {
                $unitCost = round((float) ($adjustment->donation_unit_cost ?? $adjustment->batch?->purchase_price ?? 0), 2);
                $stockValue = round((float) $adjustment->quantity * $unitCost, 2);
                $inventoryImpact = $adjustment->direction === 'increase'
                    ? $stockValue
                    : $stockValue * -1;
                $lossAmount = $this->adjustmentLossAmount($adjustment->direction, $adjustment->reason, $stockValue);

                $adjustment->setAttribute('direction_label', $this->adjustmentDirectionOptions()[$adjustment->direction] ?? ucfirst((string) $adjustment->direction));
                $adjustment->setAttribute('reason_label', $this->adjustmentReasonOptions()[$adjustment->reason] ?? ucwords(str_replace('_', ' ', (string) $adjustment->reason)));
                $adjustment->setAttribute('unit_cost', $unitCost);
                $adjustment->setAttribute('stock_value', $stockValue);
                $adjustment->setAttribute('inventory_impact', $inventoryImpact);
                $adjustment->setAttribute('loss_amount', $lossAmount);
                $adjustment->setAttribute('books_effect', $this->adjustmentBooksEffect($adjustment->direction, $adjustment->reason));

                return $adjustment;
            });

        $adjustmentIncreaseValue = (float) $adjustmentBreakdown
            ->where('direction_key', 'increase')
            ->sum('value');
        $adjustmentDecreaseValue = (float) $adjustmentBreakdown
            ->where('direction_key', 'decrease')
            ->sum('value');
        $adjustmentLossValue = (float) $adjustmentBreakdown
            ->sum('loss_value');
        $donationLoss = round((float) $adjustmentBreakdown->where('reason_key', 'donation')->sum('loss_value'), 2);
        $netInventoryMovement = $adjustmentIncreaseValue - $adjustmentDecreaseValue;
        $adjustmentCount = (int) (clone $filteredAdjustments)->count();

        $adjustmentSummaryCards = [
            ['label' => 'Inventory Increase Value', 'value' => round($adjustmentIncreaseValue, 2), 'kind' => 'money', 'tone' => 'emerald'],
            ['label' => 'Inventory Decrease Value', 'value' => round($adjustmentDecreaseValue, 2), 'kind' => 'money', 'tone' => 'rose'],
            ['label' => 'Loss Affecting Profit', 'value' => round($adjustmentLossValue, 2), 'kind' => 'money', 'tone' => 'amber'],
            [
                'label' => 'Net Inventory Movement',
                'value' => round($netInventoryMovement, 2),
                'kind' => 'money',
                'tone' => $netInventoryMovement >= 0 ? 'teal' : 'rose',
                'meta' => ['label' => 'Adjustments in filter', 'value' => $adjustmentCount, 'kind' => 'count'],
            ],
        ];

        $damagedGoods = StockAdjustment::query()
            ->with(['product:id,name', 'batch:id,batch_number,purchase_price', 'adjustedByUser:id,name'])
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->where('direction', 'decrease')
            ->where('reason', 'damaged')
            ->whereBetween('adjustment_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->orderByDesc('adjustment_date')
            ->limit(10)
            ->get();

        $stockAgingRows = ProductBatch::query()
            ->with(['product:id,name,strength'])
            ->where('client_id', $clientId)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->where('quantity_available', '>', 0)
            ->when($stockAgingSearch !== '', function ($query) use ($stockAgingSearch) {
                $query->where(function ($inner) use ($stockAgingSearch) {
                    $inner->where('batch_number', 'like', "%{$stockAgingSearch}%")
                        ->orWhereHas('product', function ($productQuery) use ($stockAgingSearch) {
                            $productQuery->where('name', 'like', "%{$stockAgingSearch}%");
                        });
                });
            })
            ->get()
            ->map(function ($batch) use ($agingAsOf) {
                $receivedDate = $batch->created_at ? $batch->created_at->copy()->startOfDay() : null;
                $days = max(0, (int) ($receivedDate ? $receivedDate->diffInDays($agingAsOf) : 0));
                $bucket = $this->agingBucketKey($days);
                $quantity = (float) ($batch->quantity_available ?? 0);
                $unitCost = (float) ($batch->purchase_price ?? $batch->unit_cost ?? $batch->cost_price ?? 0);

                return [
                    'product' => trim(($batch->product->name ?? 'Unknown Product').' '.($batch->product->strength ?? '')),
                    'batch_number' => $batch->batch_number ?: 'N/A',
                    'expiry_date' => $batch->expiry_date ? Carbon::parse($batch->expiry_date)->toDateString() : 'N/A',
                    'received_date' => $receivedDate ? $receivedDate->toDateString() : '',
                    'days' => $days,
                    'bucket' => $bucket,
                    'bucket_label' => $this->agingBucketLabel($bucket),
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'stock_value' => $quantity * $unitCost,
                ];
            })
            ->filter(fn ($row) => $agingBucket === 'all' || $row['bucket'] === $agingBucket)
            ->sortByDesc('days')
            ->values();

        $stockAgingSummary = $this->agingSummary($stockAgingRows, 'stock_value', 'quantity');

        $receivablesAgingRows = (clone $salesBase)
            ->with(['customer:id,name'])
            ->where('balance_due', '>', 0)
            ->when($receivablesAgingCustomerId > 0, fn ($query) => $query->where('customer_id', $receivablesAgingCustomerId))
            ->orderBy('sale_date')
            ->get()
            ->map(function ($sale) use ($agingAsOf) {
                $saleDate = $sale->sale_date
                    ? Carbon::parse($sale->sale_date)->startOfDay()
                    : ($sale->created_at ? $sale->created_at->copy()->startOfDay() : null);
                $days = max(0, (int) ($saleDate ? $saleDate->diffInDays($agingAsOf) : 0));
                $bucket = $this->agingBucketKey($days);

                return [
                    'invoice_number' => $sale->invoice_number ?? '',
                    'customer' => $sale->customer->name ?? ($sale->customer_name ?: 'Walk-in / N/A'),
                    'date' => $saleDate ? $saleDate->toDateString() : '',
                    'days' => $days,
                    'bucket' => $bucket,
                    'bucket_label' => $this->agingBucketLabel($bucket),
                    'total_amount' => (float) ($sale->total_amount ?? 0),
                    'amount_paid' => (float) ($sale->amount_paid ?? 0),
                    'balance_due' => (float) ($sale->balance_due ?? 0),
                ];
            })
            ->filter(fn ($row) => $agingBucket === 'all' || $row['bucket'] === $agingBucket)
            ->values();

        $receivablesAgingSummary = $this->agingSummary($receivablesAgingRows, 'balance_due');

        $payablesAgingRows = (clone $purchasesBase)
            ->with(['supplier:id,name'])
            ->where('balance_due', '>', 0)
            ->when($payablesAgingSupplierId > 0, fn ($query) => $query->where('supplier_id', $payablesAgingSupplierId))
            ->orderBy('purchase_date')
            ->get()
            ->map(function ($purchase) use ($agingAsOf) {
                $purchaseDate = $purchase->purchase_date
                    ? Carbon::parse($purchase->purchase_date)->startOfDay()
                    : ($purchase->created_at ? $purchase->created_at->copy()->startOfDay() : null);
                $days = max(0, (int) ($purchaseDate ? $purchaseDate->diffInDays($agingAsOf) : 0));
                $bucket = $this->agingBucketKey($days);

                return [
                    'invoice_number' => $purchase->invoice_number ?? '',
                    'supplier' => $purchase->supplier->name ?? 'N/A',
                    'date' => $purchaseDate ? $purchaseDate->toDateString() : '',
                    'days' => $days,
                    'bucket' => $bucket,
                    'bucket_label' => $this->agingBucketLabel($bucket),
                    'total_amount' => (float) ($purchase->total_amount ?? 0),
                    'amount_paid' => (float) ($purchase->amount_paid ?? 0),
                    'balance_due' => (float) ($purchase->balance_due ?? 0),
                ];
            })
            ->filter(fn ($row) => $agingBucket === 'all' || $row['bucket'] === $agingBucket)
            ->values();

        $payablesAgingSummary = $this->agingSummary($payablesAgingRows, 'balance_due');
        $reportSections = $this->reportSectionOptions();

        return [
            'user' => $user,
            'clientName' => $client?->name ?? 'No Client',
            'branchName' => $branch?->name ?? 'No Branch',
            'activeReport' => $activeReport,
            'stockReconciliation' => $stockReconciliation,
            'reportSections' => $reportSections,
            'activeReportMeta' => $this->reportSectionMeta($activeReport),
            'businessMode' => $businessMode,
            'businessModeLabel' => $businessModeLabel,
            'filters' => [
                'period' => $period,
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
                'adjustment_direction' => $adjustmentDirection,
                'adjustment_reason' => $adjustmentReason,
                'profit_dispenser_id' => $profitDispenserId,
                'profit_customer_id' => $profitCustomerId,
                'profit_document_search' => $profitDocumentSearch,
                'profit_sale_type' => $profitSaleType,
                'staff_dispenser_id' => $staffDispenserId,
                'customer_dispenser_id' => $customerDispenserId,
                'customer_filter_id' => $customerFilterId,
            'aging_as_of' => $agingAsOf->toDateString(),
            'aging_bucket' => $agingBucket,
            'receivables_aging_customer_id' => $receivablesAgingCustomerId,
            'payables_aging_supplier_id' => $payablesAgingSupplierId,
            'stock_aging_search' => $stockAgingSearch,
            'stock_movement_class' => $stockMovementClass,
            'stock_movement_search' => $stockMovementSearch,
            ],
            'adjustmentDirectionOptions' => $adjustmentDirectionOptions,
            'adjustmentReasonOptions' => $adjustmentReasonOptions,
            'rangeLabel' => $this->rangeLabel($period, $dateFrom, $dateTo),
            'salesChannelCards' => $salesChannelCards,
            'overallNetProfitCard' => $overallNetProfitCard,
            'headlineCards' => $headlineCards,
            'profitLossRows' => $profitLossRows,
            'salesSummary' => $salesSummary,
            'purchaseSummary' => $purchaseSummary,
            'moneyByMethod' => $moneyByMethod,
            'profitDispenserOptions' => $profitDispenserOptions,
            'profitCustomerOptions' => $profitCustomerOptions,
            'supplierOptions' => $supplierOptions,
            'agingBucketOptions' => $agingBucketOptions,
            'profitSaleTypeOptions' => $profitSaleTypeOptions,
            'stockMovementClassOptions' => $stockMovementClassOptions,
            'profitDetailRows' => $profitDetailRows,
            'profitDetailTotals' => $profitDetailTotals,
            'adjustmentBreakdown' => $adjustmentBreakdown,
            'donationLoss' => $donationLoss,
            'adjustmentSummaryCards' => $adjustmentSummaryCards,
            'inventoryRiskCards' => $inventoryRiskCards,
            'topPerformer' => $topPerformer,
            'staffPerformance' => $staffPerformance,
            'customerPerformance' => $customerPerformance,
            'customerPerformanceGroups' => $customerPerformanceGroups,
            'selectedSalesReport' => $selectedSalesReport,
            'selectedPurchaseReport' => $selectedPurchaseReport,
            'purchaseReportTotals' => $purchaseReportTotals,
            'migratedPurchaseReport' => $migratedPurchaseReport,
            'migratedPurchaseSearch' => $migratedPurchaseSearch,
            'selectedAdjustmentReport' => $selectedAdjustmentReport,
            'outOfStockProducts' => $outOfStockProducts->take(10)->values(),
            'outOfStockProductCount' => $outOfStockProducts->count(),
            'criticalMedicines' => $criticalMedicines->take(10)->values(),
            'criticalMedicineCount' => $criticalMedicines->count(),
            'expiredStockRows' => $expiredStockRows,
            'expiredStockTotals' => $expiredStockTotals,
            'topSellingProducts' => $topSellingProducts,
            'stockMovementRows' => $stockMovementReport['rows'],
            'stockMovementSummary' => $stockMovementReport['summary'],
            'stockMovementAnalysisDays' => $stockMovementReport['analysis_days'],
            'stockAgingRows' => $stockAgingRows,
            'stockAgingSummary' => $stockAgingSummary,
            'receivablesAgingRows' => $receivablesAgingRows,
            'receivablesAgingSummary' => $receivablesAgingSummary,
            'payablesAgingRows' => $payablesAgingRows,
            'payablesAgingSummary' => $payablesAgingSummary,
            'receivables' => $receivables,
            'payables' => $payables,
            'damagedGoods' => $damagedGoods,
        ];
    }

    private function resolveDateRange(Request $request): array
    {
        $period = (string) $request->query('period', 'today');
        $today = Carbon::today();

        return match ($period) {
            'this_week' => ['this_week', $today->copy()->startOfWeek(), $today->copy()->endOfWeek()],
            'this_month' => ['this_month', $today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            'custom' => $this->resolveCustomDateRange($request, $today),
            default => ['today', $today->copy()->startOfDay(), $today->copy()->endOfDay()],
        };
    }

    private function resolveCustomDateRange(Request $request, Carbon $today): array
    {
        $dateFrom = $request->filled('date_from')
            ? Carbon::parse((string) $request->query('date_from'))->startOfDay()
            : $today->copy()->startOfDay();
        $dateTo = $request->filled('date_to')
            ? Carbon::parse((string) $request->query('date_to'))->endOfDay()
            : $dateFrom->copy()->endOfDay();

        if ($dateFrom->gt($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo->copy()->startOfDay(), $dateFrom->copy()->endOfDay()];
        }

        return ['custom', $dateFrom, $dateTo];
    }

    private function rangeLabel(string $period, Carbon $dateFrom, Carbon $dateTo): string
    {
        return match ($period) {
            'today' => 'Today, ' . $dateTo->format('d M Y'),
            'this_week' => 'This Week, ' . $dateFrom->format('d M') . ' - ' . $dateTo->format('d M Y'),
            'this_month' => 'This Month, ' . $dateFrom->format('d M') . ' - ' . $dateTo->format('d M Y'),
            default => 'Custom Range, ' . $dateFrom->format('d M Y') . ' - ' . $dateTo->format('d M Y'),
        };
    }

    private function stockLossBreakdown(int $clientId, int $branchId, Carbon $dateFrom, Carbon $dateTo): array
    {
        return StockAdjustment::query()
            ->leftJoin('product_batches', 'product_batches.id', '=', 'stock_adjustments.product_batch_id')
            ->where('stock_adjustments.client_id', $clientId)
            ->where('stock_adjustments.branch_id', $branchId)
            ->where('stock_adjustments.direction', 'decrease')
            ->whereIn('stock_adjustments.reason', self::LOSS_REASONS)
            ->whereBetween('stock_adjustments.adjustment_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->select(
                'stock_adjustments.reason',
                DB::raw(self::ADJUSTMENT_VALUE_SQL)
            )
            ->groupBy('stock_adjustments.reason')
            ->pluck('total_value', 'stock_adjustments.reason')
            ->map(fn ($value) => round((float) $value, 2))
            ->all();
    }

    private function adjustmentBreakdown(int $clientId, int $branchId, Carbon $dateFrom, Carbon $dateTo, string $direction = '', string $reason = '')
    {
        return $this->applyAdjustmentFilters(
            StockAdjustment::query()
            ->leftJoin('product_batches', 'product_batches.id', '=', 'stock_adjustments.product_batch_id')
            ->where('stock_adjustments.client_id', $clientId)
            ->where('stock_adjustments.branch_id', $branchId)
            ->whereBetween('stock_adjustments.adjustment_date', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()]),
            $direction,
            $reason
        )
            ->select(
                'stock_adjustments.direction',
                'stock_adjustments.reason',
                DB::raw('SUM(stock_adjustments.quantity) as total_quantity'),
                DB::raw(self::ADJUSTMENT_VALUE_SQL)
            )
            ->groupBy('stock_adjustments.direction', 'stock_adjustments.reason')
            ->orderBy('stock_adjustments.direction')
            ->orderBy('stock_adjustments.reason')
            ->get()
            ->map(function ($row) {
                $value = round((float) $row->total_value, 2);

                return [
                    'direction' => $this->adjustmentDirectionOptions()[$row->direction] ?? ucfirst((string) $row->direction),
                    'direction_key' => (string) $row->direction,
                    'reason' => $this->adjustmentReasonOptions()[$row->reason] ?? ucwords(str_replace('_', ' ', (string) $row->reason)),
                    'reason_key' => (string) $row->reason,
                    'quantity' => round((float) $row->total_quantity, 2),
                    'value' => $value,
                    'loss_value' => $this->adjustmentLossAmount((string) $row->direction, (string) $row->reason, $value),
                ];
            });
    }

    private function applyAdjustmentFilters($query, string $direction = '', string $reason = '')
    {
        if ($direction !== '') {
            $query->where('stock_adjustments.direction', $direction);
        }

        if ($reason !== '') {
            $query->where('stock_adjustments.reason', $reason);
        }

        return $query;
    }

    private function enabledSaleTypesForBusinessMode(string $businessMode): array
    {
        return match ($businessMode) {
            'retail_only' => ['retail'],
            'wholesale_only' => ['wholesale'],
            default => ['retail', 'wholesale'],
        };
    }

    private function saleTypeSqlExpression(): string
    {
        return "CASE WHEN LOWER(COALESCE(sales.sale_type, '')) = 'wholesale' THEN 'wholesale' ELSE 'retail' END";
    }

    private function normalizeSaleType(?string $saleType): string
    {
        return strtolower(trim((string) $saleType)) === 'wholesale'
            ? 'wholesale'
            : 'retail';
    }

    private function saleTypeLabel(string $saleType): string
    {
        return $saleType === 'wholesale'
            ? 'Wholesale'
            : 'Retail';
    }

    private function adjustmentDirectionOptions(): array
    {
        return [
            'increase' => 'Increase Stock',
            'decrease' => 'Decrease Stock',
        ];
    }

    private function adjustmentReasonOptions(): array
    {
        return [
            'count_gain' => 'Count Gain',
            'found_stock' => 'Found Stock',
            'supplier_return' => 'Supplier Return',
            'customer_return' => 'Customer Return',
            'count_loss' => 'Count Loss',
            'damaged' => 'Damaged',
            'expired' => 'Expired',
            'theft_loss' => 'Theft / Loss',
            'sample_use' => 'Sample / Internal Use',
            'donation' => 'Donations',
            'other' => 'Other',
        ];
    }

    private function adjustmentLossAmount(string $direction, string $reason, float $value): float
    {
        return $direction === 'decrease' && in_array($reason, self::LOSS_REASONS, true)
            ? round($value, 2)
            : 0.0;
    }

    private function adjustmentBooksEffect(string $direction, string $reason): string
    {
        if ($direction === 'increase') {
            return match ($reason) {
                'customer_return' => 'Inventory value increases on the books after returned stock comes back.',
                'found_stock', 'count_gain' => 'Inventory asset increases on the books after a positive stock correction.',
                default => 'Inventory asset increases on the books for this stock addition.',
            };
        }

        return match ($reason) {
            'donation' => 'Donated stock reduces inventory and profit at cost. No cash payment.',
            'damaged', 'expired', 'count_loss', 'theft_loss', 'sample_use', 'other'
                => 'Inventory asset decreases on the books and the same value reduces profit as stock loss.',
            'supplier_return'
                => 'Inventory asset decreases on the books as stock is sent back to the supplier.',
            default
                => 'Inventory asset decreases on the books for this stock reduction.',
        };
    }
}
