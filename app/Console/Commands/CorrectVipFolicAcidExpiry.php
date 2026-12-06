<?php

namespace App\Console\Commands;

use App\Models\{Branch, Client, Product, ProductBatch, Purchase, PurchaseItem};
use App\Support\AuditTrail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class CorrectVipFolicAcidExpiry extends Command
{
    protected $signature = 'stock:correct-vip-folic-acid-expiry
        {--execute : Apply the confirmed packaging-date correction}
        {--confirm= : Exact client name required to execute}';

    protected $description = 'Correct VIP Main Branch Folic Acid 5mg tabs 10X10 batch T41032 expiry from 1 to 30 December 2026';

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
                    ->whereRaw('LOWER(TRIM(name)) = ?', ['folic acid 5mg tabs 10x10'])->lockForUpdate()->get(), 'Folic Acid 5mg tabs 10X10 product');
                $batch = $this->exactlyOne(ProductBatch::where('client_id', $client->id)->where('branch_id', $branch->id)
                    ->where('product_id', $product->id)->whereRaw('LOWER(TRIM(batch_number)) = ?', ['t41032'])->lockForUpdate()->get(), 'Folic Acid batch T41032');
                $oldDate = $batch->expiry_date?->toDateString();
                $allowedDates = ['2026-12-01', '2026-12-30'];
                if (!in_array($oldDate, $allowedDates, true)) {
                    throw new RuntimeException('Current batch expiry is not 2026-12-01 or the already-corrected 2026-12-30. Review required.');
                }
                $item = null;
                if ($batch->purchase_item_id) {
                    $item = PurchaseItem::whereKey($batch->purchase_item_id)->lockForUpdate()->first();
                    $purchase = $item ? Purchase::whereKey($item->purchase_id)->where('client_id', $client->id)->where('branch_id', $branch->id)->first() : null;
                    if (!$item || !$purchase || (int) $item->product_id !== (int) $product->id || strtolower(trim($item->batch_number)) !== 't41032') {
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
                    'VIP PHARMACY / Main Branch', $product->name, $batch->id . ' / ' . $batch->batch_number, $oldDate, '2026-12-30',
                ]]);
                $this->line('Basis: owner confirmed the packaging explicitly shows 30 December 2026.');
                $this->line('Only batch and linked purchase-item expiry dates change. Stock, prices, payments and expiry safeguards remain unchanged.');
                if (!$this->option('execute')) {
                    $this->info('Preview only. No records were changed.');
                    return self::SUCCESS;
                }
                if ($oldDate === '2026-12-30' && (!$item || $item->expiry_date?->toDateString() === '2026-12-30')) {
                    $this->info('Already corrected. No records were changed.');
                    return self::SUCCESS;
                }

                $oldItemDate = $item?->expiry_date?->toDateString();
                $batch->update(['expiry_date' => '2026-12-30']);
                $item?->update(['expiry_date' => '2026-12-30']);
                // Logging is mandatory and rolls back the dates if it fails.
                $audit->record(null, 'stock.expiry_corrected', 'Stock', 'Correct Expiry Date',
                    'Corrected VIP Folic Acid 5mg tabs 10X10 batch T41032 expiry to 30 December 2026.', [
                        'subject' => $batch, 'subject_label' => $product->name . ' / ' . $batch->batch_number,
                        'reason' => 'Data-entry correction: owner explicitly confirmed packaging expiry as 30 December 2026.',
                        'old_values' => ['expiry_date' => $oldDate, 'purchase_item_expiry_date' => $oldItemDate],
                        'new_values' => ['expiry_date' => '2026-12-30', 'purchase_item_expiry_date' => $item ? '2026-12-30' : null],
                        'context' => ['command' => $this->getName(), 'purchase_item_id' => $item?->id, 'execution_source' => 'VPS console'],
                    ]);
                $this->info('Corrected and audited: VIP Folic Acid batch T41032 expires on 2026-12-30.');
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
