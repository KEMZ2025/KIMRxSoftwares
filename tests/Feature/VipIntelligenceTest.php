<?php

namespace Tests\Feature;

use App\Models\{ClientSetting, Sale, User};
use App\Support\AccessControlBootstrapper;
use App\Support\Intelligence\IntelligenceEngine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VipIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $name = 'VIP PHARMACY'): User
    {
        $client = DB::table('clients')->insertGetId(['name' => $name, 'is_active' => true]);
        $branch = DB::table('branches')->insertGetId(['name' => 'Main Branch', 'client_id' => $client,
            'code' => 'M'.$client, 'is_active' => true]);
        $user = User::factory()->create(['client_id' => $client, 'branch_id' => $branch, 'is_active' => true, 'is_super_admin' => false]);
        app(AccessControlBootstrapper::class)->ensureForUser($user);
        ClientSetting::updateOrCreate(['client_id' => $client], ['reports_enabled' => true]);

        return $user;
    }

    private function sale(User $user, array $changes = []): Sale
    {
        $id = 'TEST'.(Sale::count() + 1);
        return Sale::create($changes + ['client_id' => $user->client_id, 'branch_id' => $user->branch_id, 'served_by' => $user->id,
            'invoice_number' => $id, 'receipt_number' => $id, 'sale_type' => 'retail', 'status' => 'approved',
            'payment_type' => 'cash', 'payment_method' => 'cash', 'subtotal' => 105.04, 'total_amount' => 105.04,
            'sale_date' => '2025-11-01', 'is_active' => true]);
    }

    public function test_off_by_default(): void
    {
        DB::enableQueryLog();
        $this->artisan('intelligence:check')->expectsOutputToContain('is off')->assertSuccessful();
        $this->artisan('intelligence:check --sales')->expectsOutputToContain('is off')->assertSuccessful();
        $this->assertEmpty(DB::getQueryLog());
    }

    public function test_sales_analysis_distinguishes_header_totals_product_costs_and_trends(): void
    {
        $user = $this->admin();
        $other = $this->admin('ELOHIM DRUGSHOP');
        $product = fn ($owner, $name) => DB::table('products')->insertGetId(['name' => $name, 'is_active' => true,
            'client_id' => $owner->client_id, 'branch_id' => $owner->branch_id]);
        $a = $product($user, 'A');
        $b = $product($user, 'B');
        $c = $product($user, 'C');
        $d = $product($user, 'D');
        $foreign = $product($other, 'Other client only');
        $line = fn ($sale, $pid, $qty, $cost, $amount) => DB::table('sale_items')->insert([
            'sale_id' => $sale->id, 'product_id' => $pid, 'quantity' => $qty,
            'purchase_price' => $cost, 'unit_price' => $amount / $qty, 'total_amount' => $amount,
        ]);
        for ($i = 0; $i < 5; $i++) {
            $prior = $this->sale($user, ['sale_date' => '2025-10-01', 'total_amount' => 30]);
            $line($prior, $a, 1, 5, 10);
            $line($prior, $d, 1, 5, 20);
        }
        $sale = $this->sale($user, ['total_amount' => 210.04]);
        $line($sale, $a, 10, 5, 100.04);
        $line($sale, $b, 2, 48, 100);
        $line($sale, $c, 1, 1, 10);
        $line($this->sale($user, ['sale_type' => 'wholesale', 'total_amount' => 500,
            'sale_date' => '2025-11-30']), $c, 4, 0, 500);
        $line($this->sale($user, ['status' => 'pending']), $d, 1, 5, 100);
        $line($this->sale($other), $foreign, 100, 0, 500);
        DB::enableQueryLog();
        $report = app(IntelligenceEngine::class)->verifySales($user, '2025-11-01', '2025-11-30', true);
        $this->assertLessThanOrEqual(12, count(DB::getQueryLog()));
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        $data = $report['analysis'];
        $this->assertSame(71004, $report['amount_minor']);
        $this->assertSame(21004, $data['channels']['retail']['amount_minor']);
        $this->assertSame(50000, $data['channels']['wholesale']['amount_minor']);
        $this->assertSame(0, $data['line_minus_header']);
        $this->assertSame(0, $data['daily']['2025-11-02']);
        $this->assertSame(71004, array_sum($data['weekly']));
        $this->assertSame(71004, $data['monthly']['2025-11']);
        $this->assertSame(15000, $data['previous_minor']);
        $this->assertSame($a, $data['fast'][0]['id']);
        $this->assertSame($b, $data['slow'][0]['id']);
        $this->assertSame(5004, $data['profitable'][0]['profit']);
        $this->assertSame([$a, $b], array_column($data['profitable'], 'id'));
        $this->assertSame($b, $data['low_margin'][0]['id']);
        $this->assertSame($c, $data['missing'][0]['id']);
        $this->assertNull($data['missing'][0]['profit']);
        $this->assertSame(50000, $data['affected_minor']);
        $this->assertSame(1, $data['unsold_count']);
        $this->assertSame($d, $data['unsold'][0]->id);
        $this->assertSame($a, $data['rising'][0]['id']);
        $this->assertSame($d, $data['falling'][0]['id']);
        $this->assertStringNotContainsString('Other client only', json_encode($report));
        $this->artisan('intelligence:check --pilot --sales --from=2025-11-01 --to=2025-11-30')
            ->expectsQuestion('VIP administrator email', $user->email)
            ->expectsOutputToContain('Missing/zero cost lines: 1')->assertSuccessful();
        $this->artisan('intelligence:check --pilot --sales')
            ->expectsQuestion('VIP administrator email', $other->email)->assertFailed();
    }

    public function test_sales_window_empty_days_and_unmatched_lines_are_visible(): void
    {
        $admin = $this->admin();
        $engine = app(IntelligenceEngine::class);
        $empty = $engine->verifySales($admin, '2025-01-31', '2025-02-01', true)['analysis'];
        $this->assertSame('2025-01-29', $empty['previous_from']);
        $this->assertSame(['2025-01' => 0, '2025-02' => 0], $empty['monthly']);
        $this->assertSame([], $empty['profitable']);
        $this->sale($admin);
        $this->assertSame(-10504, $engine->verifySales($admin, '2025-11-01', null, true)['analysis']['line_minus_header']);
    }

    public function test_only_authorized_approved_sales_are_aggregated_without_writes(): void
    {
        $admin = $this->admin();
        $this->sale($admin);
        $this->sale($admin, ['sale_date' => '2025-11-30']);
        $this->sale($admin, ['sale_date' => '2025-12-01']);
        $this->sale($admin, ['is_active' => false]);
        $this->sale($admin, ['status' => 'pending']);
        $this->sale($admin, ['source' => Sale::SOURCE_OPENING_BALANCE_IMPORT]);
        $this->sale($this->admin('ELOHIM DRUGSHOP'));
        $other = DB::table('branches')->insertGetId(['client_id' => $admin->client_id, 'name' => 'Other', 'code' => 'X', 'is_active' => true]);
        $this->sale($admin, ['branch_id' => $other]);

        DB::enableQueryLog();
        $result = app(IntelligenceEngine::class)->verifySales($admin, '2025-11-01', '2025-11-30');
        $this->assertTrue($result['matches']);
        $this->assertSame(21008, $result['amount_minor']);
        $this->assertSame(2, $result['invoices']);
        $this->assertSame(['2025-11-01', '2025-11-30'], array_keys($result['daily']));
        $this->assertLessThanOrEqual(6, count(DB::getQueryLog()));
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        $this->artisan('intelligence:check --pilot --from=2025-11-01 --to=2025-11-30')
            ->expectsQuestion('VIP administrator email', $admin->email)
            ->expectsOutput('Sales Value (UGX): 210.08')->assertSuccessful();
    }

    public function test_access_is_rechecked_without_seeding_missing_roles_or_settings(): void
    {
        $admin = $this->admin();
        $engine = app(IntelligenceEngine::class);
        $this->assertSame(0, $engine->verifySales($admin)['invoices']);
        $reject = function ($actor) use ($engine) {
            try {
                $engine->verifySales($actor);
                $this->fail('Unexpected pilot access');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        };
        $other = $this->admin('ELOHIM DRUGSHOP');
        $reject($other);
        $reject($other->setActingContext($admin->client_id, $admin->branch_id));
        $reject($admin->setActingContext($other->homeClientId(), $other->homeBranchId()));
        $admin->clearActingContext();
        User::whereKey($admin->id)->update(['is_active' => false]);
        $reject($admin);
        User::whereKey($admin->id)->update(['is_active' => true]);
        $admin->roles()->detach();
        $reject($admin);
        $this->assertFalse($admin->roles()->exists());
        $admin->roles()->attach($other->roles()->first()->id);
        $reject($admin);
        $admin->roles()->sync(DB::table('roles')->where('client_id', $admin->client_id)->where('name', 'Admin')->pluck('id'));
        ClientSetting::where('client_id', $admin->client_id)->update(['reports_enabled' => false]);
        $reject($admin);
        ClientSetting::where('client_id', $admin->client_id)->delete();
        $reject($admin);
        $this->assertFalse(ClientSetting::where('client_id', $admin->client_id)->exists());
    }

    public function test_invalid_ranges_are_rejected_before_reading_sales(): void
    {
        $admin = $this->admin();
        foreach ([['2025-02-29', null], ['2025-01-01', '2025-02-01'], ['2025-01-02', '2025-01-01'], ['2999-01-01', null]] as [$from, $to]) {
            try {
                app(IntelligenceEngine::class)->verifySales($admin, $from, $to);
                $this->fail('Invalid date accepted');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
