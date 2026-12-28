<?php

namespace App\Console\Commands;

use App\Models\{ProductBatch, Purchase, StockMovement, SupplierPayment, User};
use App\Support\PurchaseReversalService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CorrectVipDuplicatePurchases extends Command
{
    protected $signature = 'purchase:vip-stage-2g {--execute} {--backup-confirmed} {--confirm=}';
    protected $description = 'Preview or correct only VIP Main Branch duplicate purchases 1984 and 2057';

    // Stage 2F: original and duplicate IDs, payment IDs, duplicate item and batch, then receipt details.
    private const PAIRS = [
        [1983, 1984, 502, 503, 8698, 5688, 191, '6439', '2026-11-21 16:22:09', 4067, '08', '2027-11-30', 3, 28500, 35000, 30000],
        [2056, 2057, 605, 606, 9178, 6170, 228, 'CS\\5286', '2026-12-08 16:56:27', 4806, '1696153', '2028-07-30', 5, 15600, 30000, 18000],
    ];

    public function handle(PurchaseReversalService $service): int
    {
        $execute = $this->option('execute');
        $email = null;
        try {
            if ($execute) {
                $this->check($this->option('backup-confirmed') && $this->option('confirm') === 'VIP 1984 2057',
                    'Fresh backup and exact confirmation required.');
                $email = trim((string) $this->ask('Your authorized VIP Main Branch account email'));
                $this->check($email !== '', 'Account email required.');
            }
            DB::transaction(function () use ($execute, $email, $service) {
                $scope = DB::table('branches as b')->join('clients as c', 'c.id', '=', 'b.client_id')
                    ->whereRaw("LOWER(TRIM(c.name)) = 'vip pharmacy' AND LOWER(TRIM(b.name)) = 'main branch'")
                    ->where('b.is_active', true)->where('c.is_active', true)
                    ->select('b.client_id', 'b.id as branch_id')->lockForUpdate()->sole();
                $jobs = [];
                foreach (self::PAIRS as $pair) {
                    $jobs[] = $this->inspect((array) $scope, $pair);
                }
                if (!$execute) {
                    return;
                }
                $user = User::where((array) $scope)->where('email', $email)->where('is_active', true)->lockForUpdate()->sole();
                foreach ($jobs as [$p, $keep, $batch, $payment, $qty]) {
                    $service->cancel($user, $p->id, [
                        'mode' => 'mistake', 'effective_date' => $p->purchase_date->toDateString(),
                        'reason' => "Stage 2G CLI: duplicate of purchase $keep. Received and paid once only; no cash refund.",
                        'confirm_invoice' => $p->invoice_number, 'money_confirmed' => true,
                        'goods_returned' => true, 'reverse_payments' => true,
                    ]);
                    $p->refresh();
                    $batch->refresh();
                    $this->check(!$p->is_active && $p->cancellation()->count() === 1 && !$p->items()->exists()
                        && (float) $p->balance_due === 0.0 && (float) $p->amount_paid === 0.0
                        && (float) $p->supplierPayments()->sum('amount') === 0.0
                        && $p->supplierPayments()->where('reversal_of_payment_id', $payment)->where('amount', -(float) $p->total_amount)->count() === 1
                        && !$batch->is_active && (float) $batch->quantity_available === 0.0
                        && StockMovement::where('product_batch_id', $batch->id)->where('movement_type', 'purchase_item_removal')
                            ->where('quantity_out', $qty)->count() === 1, "Post-check failed for $p->id");
                }
            });
        } catch (Throwable $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first()
                : (get_class($e) === RuntimeException::class ? $e->getMessage() : get_class($e));
            $this->error("Stopped: $message");
            return self::FAILURE;
        }
        $this->info($execute ? 'Committed and verified 1984 and 2057. UGX 163,500 reversed.'
            : 'Preview only: UGX 163,500. No records changed.');
        return self::SUCCESS;
    }

    private function inspect(array $scope, array $pair): array
    {
        [$keep, $target, $firstPay, $secondPay, $itemId, $batchId, $supplier, $invoice, $time,
            $product, $lot, $expiry, $qty, $cost, $retail, $wholesale] = $pair;
        $date = substr($time, 0, 10);
        $amount = $qty * $cost;
        $records = Purchase::where($scope)->where('supplier_id', $supplier)->whereRaw('LOWER(TRIM(invoice_number)) = LOWER(?)', [$invoice])
            ->orderBy('id')->lockForUpdate()->get();
        $this->check($records->modelKeys() === [$keep, $target], "Unexpected purchases for $invoice");
        foreach ($records as $p) {
            $id = $p->id;
            $this->check($p->invoice_number === $invoice && $p->is_active && $p->source === 'live'
                && $p->created_at?->toDateTimeString() === $time && $p->purchase_date?->toDateString() === $date
                && $p->invoice_status === 'fully_received' && $p->payment_status === 'paid'
                && (float) $p->total_amount == $amount && (float) $p->amount_paid == $amount && (float) $p->balance_due === 0.0
                && !$p->cancellation()->exists() && !DB::table('purchase_item_corrections')->where('purchase_id', $id)->exists(),
                "Purchase $id changed or already corrected.");
            $pay = $p->supplierPayments()->lockForUpdate()->sole();
            $this->check($pay->id === ($id === $keep ? $firstPay : $secondPay) && $pay->client_id == $p->client_id
                && $pay->branch_id == $p->branch_id && $pay->supplier_id == $supplier && $pay->status === 'paid'
                && $pay->source === 'invoice_entry' && $pay->payment_method === 'petty_cash' && (float) $pay->amount == $amount
                && $pay->payment_date?->toDateTimeString() === "$date 00:00:00" && !$pay->reversal_of_payment_id
                && !SupplierPayment::where('reversal_of_payment_id', $pay->id)->exists(), "Payment changed for $id");
            $item = $p->items()->withTrashed()->lockForUpdate()->sole();
            $this->check(!$item->trashed() && $item->product_id == $product && $item->batch_number === $lot
                && $item->expiry_date?->toDateString() === $expiry && (float) $item->ordered_quantity == $qty
                && (float) $item->received_quantity == $qty && (float) $item->unit_cost == $cost && (float) $item->total_cost == $amount
                && (float) $item->retail_price == $retail && (float) $item->wholesale_price == $wholesale, "Item changed for $id");
            if ($id === $keep) {
                continue;
            }
            $batch = ProductBatch::where('purchase_item_id', $item->id)->lockForUpdate()->sole();
            $this->check($item->id === $itemId && $batch->id === $batchId && $batch->client_id == $p->client_id
                && $batch->branch_id == $p->branch_id && $batch->product_id == $product && $batch->is_active
                && $batch->batch_number === $lot && $batch->expiry_date?->toDateString() === $expiry
                && (float) $batch->quantity_received == $qty && (float) $batch->quantity_available == $qty
                && (float) $batch->reserved_quantity === 0.0, "Batch $batchId changed");
            foreach (['sale_items', 'stock_adjustments'] as $table) {
                $this->check(!DB::table($table)->where('product_batch_id', $batchId)->lockForUpdate()->first(), "Batch $batchId linked to $table");
            }
            $m = StockMovement::where('product_batch_id', $batchId)
                ->orWhere(fn ($q) => $q->where('reference_type', 'purchase')->where('reference_id', $id))
                ->lockForUpdate()->sole();
            $this->check($m->client_id == $p->client_id && $m->branch_id == $p->branch_id && $m->product_id == $product
                && $m->product_batch_id == $batchId && $m->reference_type === 'purchase' && $m->reference_id == $id
                && $m->movement_type === 'purchase_in' && $m->created_at?->toDateString() === $date
                && (float) $m->quantity_in == $qty && (float) $m->quantity_out === 0.0, "Receipt changed for $id");
            $this->line("$date | $invoice | Keep $keep; cancel $id; remove $qty from batch ID $batchId; reverse payment $secondPay UGX $amount");
            return [$p, $keep, $batch, $secondPay, $qty];
        }
        throw new RuntimeException('Duplicate not found');
    }

    private function check(bool $ok, string $message): void
    {
        if (!$ok) {
            throw new RuntimeException($message);
        }
    }
}
