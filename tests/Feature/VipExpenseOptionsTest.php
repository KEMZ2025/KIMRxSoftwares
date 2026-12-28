<?php

namespace Tests\Feature;

use App\Models\{AccountingExpense, Client, User};
use App\Support\AccessControlBootstrapper;
use App\Support\Accounting\{AccountingLedgerService, ChartOfAccounts};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VipExpenseOptionsTest extends TestCase
{
    use RefreshDatabase;

    private function userFor(string $name): User
    {
        $client = DB::table('clients')->insertGetId(['name' => $name, 'business_mode' => 'both', 'is_active' => true]);
        $branch = DB::table('branches')->insertGetId(['client_id' => $client, 'name' => 'Main Branch', 'code' => 'MAIN', 'is_active' => true, 'is_main' => true]);
        $user = User::factory()->create(['client_id' => $client, 'branch_id' => $branch, 'is_active' => true]);
        app(AccessControlBootstrapper::class)->ensureForUser($user);
        return $user;
    }

    private function payload(): array
    {
        return ['account_code' => ChartOfAccounts::VIP_GIFTS_ACCOUNT, 'expense_date' => now()->toDateString(),
            'amount' => 25000, 'payment_method' => 'Cash', 'description' => 'Community donation',
            'source_of_funds' => 'Other (Non Operating)'];
    }

    public function test_vip_can_create_edit_filter_and_report_gifts_and_donations(): void
    {
        $user = $this->userFor('VIP PHARMACY');
        $this->actingAs($user)->get(route('accounting.expenses.create'))->assertOk()
            ->assertSee('53042 - Gifts and Donations')->assertSee('Other (Non Operating)');
        $this->post(route('accounting.expenses.store'), ['submission_token' => (string) \Illuminate\Support\Str::uuid()] + $this->payload())
            ->assertSessionHasNoErrors()->assertRedirect(route('accounting.expenses.index'));
        $expense = AccountingExpense::sole();
        $this->assertEquals($user->client_id, $expense->client_id);
        $this->assertSame('Gifts and Donations', $expense->account_name);
        $this->get(route('accounting.expenses.edit', $expense))->assertOk()
            ->assertSee('53042 - Gifts and Donations')->assertSee('Other (Non Operating)');
        $this->put(route('accounting.expenses.update', $expense), $this->payload() + ['edit_reason' => 'Confirm donation expense details'])
            ->assertSessionHasNoErrors();
        $this->get(route('accounting.expenses.index', ['account' => '53042']))->assertOk()->assertSee('Gifts and Donations')->assertSee('Community donation');

        $ledger = app(AccountingLedgerService::class);
        $from = Carbon::today()->startOfMonth();
        $to = Carbon::today()->endOfDay();
        $pnl = $ledger->profitAndLoss($user, $from, $to);
        $this->assertEquals(25000, $pnl['totalExpenses']);
        $this->assertEquals(-25000, $pnl['netProfit']);
        $trial = $ledger->trialBalance($user, $to);
        $this->assertEquals(0, $trial['difference']);
        $this->assertEquals(25000, $trial['rows']->firstWhere('code', '53042')['debit']);
        $general = $ledger->generalLedger($user, $from, $to, '53042');
        $this->assertEquals(25000, $general['periodDebit']);
        $this->assertTrue(collect($general['accounts'])->contains('code', '53042'));
        $this->assertTrue(collect($ledger->chartData($user, $to)['groupedAccounts']['expenditure'])->contains('code', '53042'));
        $this->assertEquals(0, $ledger->balanceSheet($user, $to)['difference']);
    }

    public function test_other_clients_cannot_see_or_post_either_vip_option(): void
    {
        foreach (['ELOHIM DRUGSHOP', 'Another Pharmacy'] as $name) {
            $user = $this->userFor($name);
            $this->actingAs($user)->get(route('accounting.expenses.create'))->assertOk()
                ->assertDontSee('Gifts and Donations')->assertDontSee('Other (Non Operating)');
            $payload = $this->payload();
            $payload['source_of_funds'] = 'Operations';
            $this->post(route('accounting.expenses.store'), $payload)->assertSessionHasErrors('account_code');
            $payload = $this->payload();
            $payload['account_code'] = '53001';
            $this->post(route('accounting.expenses.store'), $payload)->assertSessionHasErrors('source_of_funds');
            $ledger = app(AccountingLedgerService::class);
            $this->assertFalse(collect($ledger->chartData($user, Carbon::today()->endOfDay())['groupedAccounts']['expenditure'])->contains('code', '53042'));
            $this->assertFalse(collect($ledger->generalLedger($user, Carbon::today()->startOfDay(), Carbon::today()->endOfDay())['accounts'])->contains('code', '53042'));
        }
        $this->assertDatabaseCount('accounting_expenses', 0);
    }

    public function test_editing_another_clients_expense_cannot_bypass_validation(): void
    {
        $user = $this->userFor('ELOHIM DRUGSHOP');
        $expense = AccountingExpense::create(array_merge($this->payload(), [
            'account_code' => '53001', 'source_of_funds' => 'Operations', 'client_id' => $user->client_id,
            'branch_id' => $user->branch_id, 'entered_by' => $user->id, 'is_active' => true,
        ]));
        $this->actingAs($user)->get(route('accounting.expenses.edit', $expense))->assertOk()
            ->assertDontSee('Gifts and Donations')->assertDontSee('Other (Non Operating)');
        $this->put(route('accounting.expenses.update', $expense), $this->payload() + ['edit_reason' => 'Attempt restricted expense category'])
            ->assertSessionHasErrors('account_code');
        $this->assertSame('53001', $expense->fresh()->account_code);
    }

    public function test_owner_context_uses_selected_client_not_home_client(): void
    {
        $vip = $this->userFor('VIP PHARMACY');
        $elohim = $this->userFor('ELOHIM DRUGSHOP');
        $vip->update(['is_super_admin' => true]);
        $this->actingAs($vip)->withSession(['super_admin.context' => ['client_id' => $elohim->client_id, 'branch_id' => $elohim->branch_id]])
            ->get(route('accounting.expenses.create'))->assertOk()->assertDontSee('Gifts and Donations')->assertDontSee('Other (Non Operating)');
        $this->post(route('accounting.expenses.store'), ['submission_token' => (string) \Illuminate\Support\Str::uuid()] + $this->payload())->assertSessionHasErrors('account_code');
        $this->assertDatabaseCount('accounting_expenses', 0);
    }

    public function test_existing_codes_and_default_options_are_unchanged(): void
    {
        $this->assertCount(39, ChartOfAccounts::manualExpenseAccounts());
        $this->assertSame('Staff Welfare', ChartOfAccounts::account('53040')['name']);
        $this->assertSame('Customer Welfare', ChartOfAccounts::account('53041')['name']);
        $this->assertSame('Meals and Entertainment', ChartOfAccounts::account('53005')['name']);
        $this->assertCount(40, ChartOfAccounts::manualExpenseAccounts(client: new Client(['name' => 'VIP PHARMACY'])));
        $this->assertContains('53042', ChartOfAccounts::operatingExpenseCodes());
        $this->assertSame('expenditure', ChartOfAccounts::account('53042')['category']);
    }
}
