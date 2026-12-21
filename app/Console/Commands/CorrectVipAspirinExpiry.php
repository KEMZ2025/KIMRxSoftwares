<?php

namespace App\Console\Commands;

use App\Models\{Branch, Client, Product, ProductBatch, Purchase, PurchaseItem};
use App\Support\AuditTrail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class CorrectVipAspirinExpiry extends Command
{
    protected $signature = 'stock:correct-vip-aspirin-expiry
        {--current-expiry= : Current expiry shown in preview, YYYY-MM-DD}
        {--execute : Apply the confirmed packaging-date correction}
        {--confirm= : Exact client name required to execute}';

    protected $description = 'Correct VIP Main Branch Aspirin 300mg tabs 10x10 batch 1 expiry to 31 July 2027';

    public function handle(AuditTrail $audit): int
    {
        if ($this->option('execute') && $this->option('confirm') !== 'VIP PHARMACY') {
            $this->error('Pass --confirm="VIP PHARMACY" to execute. Nothing was changed.');
            return self::FAILURE;
        }

        try {
            return DB::transaction(function () use ($audit): int {
                $client = $this->exactlyOne(Client::whereRaw('LOWER(TRIM(name)) = ?', ['vip pharmacy'])->lockForUpdate()->get(), 'VIP PHARMACY client');
                $branch = $this->exactlyOne(Branch::where('client_id', $client->id)->whereRaw('LOWER(TRIM(name)) = ?', ['main branch'])->lockForUpdate()->get(), 'VIP Main Branch');
                $product = $this->exactlyOne(Product::where('client_id', $client->id)->where('branch_id', $branch->id)
                    ->whereRaw('LOWER(TRIM(name)) = ?', ['aspirin 300mg tabs 10x10'])->lockForUpdate()->get(), 'Aspirin 300mg tabs 10x10 product');
                $batch = $this->exactlyOne(ProductBatch::where('client_id', $client->id)->where('branch_id', $branch->id)
                    ->where('product_id', $product->id)->whereRaw('LOWER(TRIM(batch_number)) = ?', ['1'])->lockForUpdate()->get(), 'Aspirin batch 1');
                $oldDate = $batch->expiry_date?->toDateString();
                if (!$oldDate || !$batch->is_active || trim((string) $batch->batch_number) !== '1') {
                    throw new RuntimeException('Check the active batch number and current date before proceeding.');
                }
                if ($this->option('execute') && $oldDate !== '2027-07-31' && $this->option('current-expiry') !== $oldDate) {
                    throw new RuntimeException('Preview again and pass --current-expiry=YYYY-MM-DD matching the current batch expiry.');
                }
                $allowedDates = ['2026-12-01', '2027-07-31'];
                if (!in_array($oldDate, $allowedDates, true)) {
                    throw new RuntimeException('Expected 2026-12-01 or an already corrected 2027-07-31. Review required.');
                }
                $item = null;
                if ($batch->purchase_item_id) {
                    $item = PurchaseItem::whereKey($batch->purchase_item_id)->lockForUpdate()->first();
                    $purchase = $item ? Purchase::whereKey($item->purchase_id)->where('client_id', $client->id)->where('branch_id', $branch->id)->lockForUpdate()->first() : null;
                    if (!$item || !$purchase || (int) $item->product_id !== (int) $product->id || trim((string) $item->batch_number) !== '1') {
                        throw new RuntimeException('Linked purchase item does not match this VIP product and batch.');
                    }
                    if (ProductBatch::where('purchase_item_id', $item->id)->where('id', '!=', $batch->id)->exists()) {
                        throw new RuntimeException('Another batch shares this purchase item. Review required.');
                    }
                    if (!in_array($item->expiry_date?->toDateString(), $allowedDates, true)) {
                        throw new RuntimeException('Linked purchase expiry is unexpected. Review required.');
                    }
                }

                $this->table(['Client / Branch', 'Product', 'Batch ID / Number', 'Current expiry', 'Correct expiry'], [[
                    'VIP PHARMACY / Main Branch', $product->name, $batch->id . ' / ' . $batch->batch_number, $oldDate, '2027-07-31',
                ]]);
                $this->line('Basis: owner confirmed the packaging explicitly shows 31 July 2027.');
                $this->line('Only batch and linked purchase-item expiry dates change. Stock, prices, payments and expiry safeguards remain unchanged.');
                if (!$this->option('execute')) {
                    $this->info('Preview only. No records were changed.');
                    $this->line('Current expiry: ' . $oldDate);
                    return self::SUCCESS;
                }
                if ($oldDate === '2027-07-31' && (!$item || $item->expiry_date?->toDateString() === '2027-07-31')) {
                    $this->info('Already corrected. No records were changed.');
                    return self::SUCCESS;
                }

                $oldItemDate = $item?->expiry_date?->toDateString();
                $batch->update(['expiry_date' => '2027-07-31']);
                $item?->update(['expiry_date' => '2027-07-31']);
                // Logging is mandatory and rolls back the dates if it fails.
                $audit->record(null, 'stock.expiry_corrected', 'Stock', 'Correct Expiry Date',
                    'Corrected VIP Aspirin 300mg tabs 10x10 batch 1 expiry to 31 July 2027.', [
                        'subject' => $batch, 'subject_label' => $product->name . ' / ' . $batch->batch_number,
                        'reason' => 'Data-entry correction: owner explicitly confirmed packaging expiry as 31 July 2027.',
                        'old_values' => ['expiry_date' => $oldDate, 'purchase_item_expiry_date' => $oldItemDate],
                        'new_values' => ['expiry_date' => '2027-07-31', 'purchase_item_expiry_date' => $item ? '2027-07-31' : null],
                        'context' => ['command' => $this->getName(), 'purchase_item_id' => $item?->id, 'execution_source' => 'VPS console'],
                    ]);
                $this->info('Corrected and audited: VIP Aspirin batch 1 expires on 2027-07-31.');
                return self::SUCCESS;
            });
        } catch (Throwable $e) {
            $this->error('Correction stopped; no changes saved. ' . $e->getMessage());
            return self::FAILURE;
        }
    }

    private function exactlyOne($records, string $label)
    {
        if ($records->count() !== 1) {
            throw new RuntimeException('Expected exactly one ' . $label . '; found ' . $records->count() . '.');
        }
        return $records->first();
    }
}
