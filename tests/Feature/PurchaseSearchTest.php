<?php

namespace Tests\Feature;

use App\Models\{Purchase, User};
use App\Support\AccessControlBootstrapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseSearchTest extends TestCase
{
    use RefreshDatabase;

    private function context(string $name = 'ELOHIM DRUGSHOP'): array
    {
        $client = DB::table('clients')->insertGetId(['name' => $name, 'is_active' => true, 'business_mode' => 'both']);
        $branch = DB::table('branches')->insertGetId(['client_id' => $client, 'name' => 'Main Branch', 'code' => 'MAIN', 'is_active' => true]);
        $supplier = DB::table('suppliers')->insertGetId(['client_id' => $client, 'name' => 'Royal Pharmacy']);
        $user = User::factory()->create(['client_id' => $client, 'branch_id' => $branch, 'is_active' => true]);
        app(AccessControlBootstrapper::class)->ensureForUser($user);
        return [$user, $supplier];
    }

    private function purchase(User $user, int $supplier, string $number, array $extra = []): Purchase
    {
        return Purchase::create(array_merge(['client_id' => $user->client_id, 'branch_id' => $user->branch_id,
            'supplier_id' => $supplier, 'invoice_number' => $number, 'purchase_date' => '2026-12-01',
            'total_amount' => 100, 'payment_type' => 'cash', 'payment_status' => 'paid', 'invoice_status' => 'fully_received', 'is_active' => true], $extra));
    }

    public function test_backslash_invoice_is_searched_literally_with_explicit_escape_clause(): void
    {
        [$user, $supplier] = $this->context();
        $invoice = $this->purchase($user, $supplier, 'CS\\4906');
        $this->purchase($user, $supplier, 'CS4906');
        for ($i = 0; $i < 12; $i++) {
            $this->purchase($user, $supplier, 'OTHER-' . $i);
        }
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'invoice_number LIKE')) {
                $queries[] = $query;
            }
        });
        $this->actingAs($user)->get(route('purchases.index', ['purchase_search' => 'CS\\4906']))->assertOk()
            ->assertViewHas('purchases', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $invoice->id);
        $this->assertNotEmpty($queries);
        $this->assertStringContainsString("invoice_number LIKE ? ESCAPE '!'", $queries[0]->sql);
        $this->assertContains('%CS\\4906%', $queries[0]->bindings);
        $this->assertDatabaseHas('purchases', ['id' => $invoice->id, 'invoice_number' => 'CS\\4906']);
    }

    public function test_percent_underscore_and_escape_symbol_are_literal(): void
    {
        [$user, $supplier] = $this->context();
        $target = $this->purchase($user, $supplier, 'INV!_50%');
        $this->purchase($user, $supplier, 'INV!A500');
        $this->actingAs($user)->get(route('purchases.index', ['purchase_search' => 'INV!_50%']))->assertOk()
            ->assertViewHas('purchases', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $target->id);
    }

    public function test_branch_tenant_dates_payment_type_and_archived_scope_are_preserved(): void
    {
        [$user, $supplier] = $this->context();
        $target = $this->purchase($user, $supplier, 'CS\\4906');
        [$foreign, $foreignSupplier] = $this->context('VIP PHARMACY');
        $this->purchase($foreign, $foreignSupplier, 'CS\\4906-FOREIGN');
        $branch = DB::table('branches')->insertGetId(['client_id' => $user->client_id, 'name' => 'Other Branch', 'code' => 'OTHER']);
        $this->purchase($user, $supplier, 'CS\\4906-BRANCH', ['branch_id' => $branch]);
        $this->purchase($user, $supplier, 'CS\\4906-CANCELLED', ['invoice_status' => 'returned_refunded', 'is_active' => false]);
        $this->purchase($user, $supplier, 'CS\\4906-MIGRATED', ['source' => Purchase::SOURCE_MIGRATED_HISTORY]);
        $this->actingAs($user)->get(route('purchases.index', ['purchase_search' => 'CS\\4906', 'date_from' => '2026-12-01', 'date_to' => '2026-12-01', 'payment_type' => 'cash']))
            ->assertOk()->assertViewHas('purchases', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $target->id);
        foreach ([['date_from' => '2026-12-02'], ['date_to' => '2026-11-30'], ['payment_type' => 'credit']] as $filter) {
            $this->get(route('purchases.index', ['purchase_search' => 'CS\\4906'] + $filter))->assertOk()
                ->assertViewHas('purchases', fn ($rows) => $rows->total() === 0);
        }
    }

    public function test_supplier_and_partial_invoice_searches_still_work(): void
    {
        [$user, $supplier] = $this->context();
        $target = $this->purchase($user, $supplier, 'CS\\4906');
        foreach (['4906', 'Royal', 'cash', 'paid'] as $term) {
            $this->actingAs($user)->get(route('purchases.index', ['purchase_search' => $term]))->assertOk()
                ->assertViewHas('purchases', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $target->id);
        }
    }
}
