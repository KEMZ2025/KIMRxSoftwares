<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Support\AuditTrail;
use App\Support\VipCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VipCategoryMergeTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'categories:merge-vip-antibiotic';
    private const APPLY = ['--execute' => true, '--backup-confirmed' => true, '--confirm' => 'VIP 17 INTO 28'];
    private int $vip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vip = DB::table('clients')->insertGetId(['name' => 'VIP PHARMACY', 'is_active' => true]);
        DB::table('branches')->insert(['id' => 4, 'client_id' => $this->vip, 'code' => 'V4', 'name' => 'Main Branch', 'is_active' => true]);
        foreach ([17 => 'Anti-biotic', 28 => 'Antibiotic', 29 => 'Other'] as $id => $name) {
            DB::table('categories')->insert(compact('id', 'name') + ['client_id' => $this->vip, 'is_active' => true]);
        }
        foreach (range(1, 52) as $id) {
            DB::table('products')->insert(['client_id' => $this->vip, 'branch_id' => 4, 'name' => "Product $id",
                'category_id' => $id <= 20 ? 17 : 28, 'is_active' => $id !== 1]);
        }
    }

    public function test_preview_guards_merge_and_repeat(): void
    {
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->artisan(self::COMMAND, ['--execute' => true])->assertFailed();
        $this->assertSame(20, DB::table('products')->where('category_id', 17)->count());
        $this->artisan(self::COMMAND, self::APPLY)->assertSuccessful();
        $this->assertSame(52, DB::table('products')->where('category_id', 28)->count());
        $this->assertFalse(Category::findOrFail(17)->is_active);
        $this->artisan(self::COMMAND, self::APPLY)->assertSuccessful();
        $this->assertSame(1, DB::table('audit_logs')->where('event_key', 'categories.vip_antibiotic_merged')->count());
    }

    public function test_changed_population_blocks_merge(): void
    {
        DB::table('products')->where('name', 'Product 1')->update(['category_id' => 29]);
        $this->artisan(self::COMMAND, self::APPLY)->assertFailed();
        $this->assertTrue(Category::findOrFail(17)->is_active);
    }

    public function test_audit_failure_rolls_back_merge(): void
    {
        $this->mock(AuditTrail::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Audit unavailable'));
        $this->artisan(self::COMMAND, self::APPLY)->assertFailed();
        $this->assertTrue(Category::findOrFail(17)->is_active);
        $this->assertSame(20, DB::table('products')->where('category_id', 17)->count());
    }

    public function test_vip_only_reuses_active_category_and_blocks_duplicate_writes(): void
    {
        $other = DB::table('clients')->insertGetId(['name' => 'VIP Pharmacy']);
        $this->assertFalse(VipCategories::applies($other));
        $this->assertTrue(VipCategories::applies($this->vip));
        Category::findOrFail(17)->update(['is_active' => false]);
        $values = ['name' => ' ANTI - BIOTIC ', 'is_active' => true];
        $this->assertSame(28, VipCategories::save($this->vip, $values, reuse: true)->id);
        VipCategories::save($this->vip, ['name' => 'Antibiotic', 'is_active' => true], Category::findOrFail(28));
        foreach ([null, Category::findOrFail(17), Category::findOrFail(29)] as $edit) {
            try {
                VipCategories::save($this->vip, $values, $edit);
                $this->fail('Duplicate accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('name', $e->errors());
            }
        }
    }
}
