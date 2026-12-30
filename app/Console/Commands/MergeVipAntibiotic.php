<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Support\AuditTrail;
use App\Support\VipCategories;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class MergeVipAntibiotic extends Command
{
    protected $signature = 'categories:merge-vip-antibiotic {--execute} {--backup-confirmed} {--confirm=}';
    protected $description = 'Preview or apply the audited VIP Pharmacy category 17 to 28 merge';

    public function handle(AuditTrail $audit): int
    {
        $apply = $this->option('execute');
        if ($apply && (!$this->option('backup-confirmed') || $this->option('confirm') !== 'VIP 17 INTO 28')) {
            $this->error('Fresh backup and exact confirmation required.');
            return self::FAILURE;
        }

        try {
            $result = DB::transaction(function () use ($apply, $audit) {
                $client = DB::table('clients')->whereRaw("LOWER(TRIM(name)) = 'vip pharmacy'")
                    ->where('is_active', true)->when($apply, fn ($q) => $q->lockForUpdate())->sole();
                $branch = DB::table('branches')->where('client_id', $client->id)->where('id', 4)
                    ->whereRaw("LOWER(TRIM(name)) = 'main branch'")->where('is_active', true)->sole();
                $categories = Category::where('client_id', $client->id)->when($apply, fn ($q) => $q->lockForUpdate())
                    ->get()->filter(fn ($c) => VipCategories::key($c->name) === 'antibiotic')->keyBy('id');
                $old = $categories->get(17);
                $keep = $categories->get(28);
                if ($categories->count() !== 2 || $old?->name !== 'Anti-biotic' || $keep?->name !== 'Antibiotic' || !$keep->is_active) {
                    throw new RuntimeException('Category IDs, names or active target differ from the audit.');
                }

                $query = DB::table('products')->where('client_id', $client->id)->whereIn('category_id', [17, 28]);
                $products = (clone $query)->orderBy('id')->when($apply, fn ($q) => $q->lockForUpdate())
                    ->get(['id', 'name', 'category_id', 'branch_id']);
                $move = $products->where('category_id', 17);
                $this->info("VIP PHARMACY | Main Branch | Anti-biotic #17: {$move->count()} | Antibiotic #28: ".($products->count() - $move->count()));
                if (!$old->is_active && $move->isEmpty()) {
                    return 'Already consolidated. No changes.';
                }
                if (!$old->is_active || $products->count() !== 52 || $move->isEmpty() || $move->count() === 52
                    || $products->contains(fn ($p) => (int) $p->branch_id !== (int) $branch->id)) {
                    throw new RuntimeException('Expected 52 VIP Main Branch products across two active categories. Review first.');
                }
                foreach ($move as $product) {
                    $this->line("#{$product->id} ".preg_replace('/[\p{C}<>]/u', '', $product->name));
                }
                if (!$apply) {
                    return 'Preview only. Move the listed products, retire #17 and retain all 52 under #28.';
                }

                $ids = $move->pluck('id')->all();
                $changed = (clone $query)->where('category_id', 17)->whereIn('id', $ids)->update(['category_id' => 28]);
                $retired = DB::table('categories')->where('client_id', $client->id)->where('id', 17)
                    ->where('is_active', true)->update(['is_active' => false, 'updated_at' => now()]);
                if ($changed !== count($ids) || $retired !== 1 || (clone $query)->where('category_id', 17)->exists()
                    || (clone $query)->where('category_id', 28)->orderBy('id')->pluck('id')->all() !== $products->pluck('id')->all()) {
                    throw new RuntimeException('Merge verification failed.');
                }
                $audit->record(null, 'categories.vip_antibiotic_merged', 'Categories', 'Merge',
                    'VIP Pharmacy: consolidated Anti-biotic into Antibiotic.', [
                        'subject' => $keep, 'branch_id' => $branch->id,
                        'old_values' => ['category_id' => 17, 'is_active' => true],
                        'new_values' => ['category_id' => 28, 'retired_category_id' => 17],
                        'context' => ['moved_product_ids' => $ids, 'total_products' => 52],
                    ]);

                return "Verified: moved $changed products. All 52 under Antibiotic #28; #17 inactive. Audit recorded.";
            });
            $this->info($result);
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Stopped. '.($e::class === RuntimeException::class ? $e->getMessage() : class_basename($e)));
            return self::FAILURE;
        }
    }
}
