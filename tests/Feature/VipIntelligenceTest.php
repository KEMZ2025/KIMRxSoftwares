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

    private function sale(User $user, array $changes = []): void
    {
        $id = 'TEST'.(Sale::count() + 1);
        Sale::create($changes + ['client_id' => $user->client_id, 'branch_id' => $user->branch_id, 'served_by' => $user->id,
            'invoice_number' => $id, 'receipt_number' => $id, 'sale_type' => 'retail', 'status' => 'approved',
            'payment_type' => 'cash', 'payment_method' => 'cash', 'subtotal' => 105.04, 'total_amount' => 105.04,
            'sale_date' => '2025-11-01', 'is_active' => true]);
    }

    public function test_off_by_default(): void
    {
        DB::enableQueryLog();
        $this->artisan('intelligence:check')->expectsOutputToContain('is off')->assertSuccessful();
        $this->assertEmpty(DB::getQueryLog());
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
