<?php

namespace App\Support\Intelligence;

use App\Models\{Sale, User};
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class IntelligenceEngine
{
    private function snapshot(callable $read): array
    {
        $db = DB::connection();
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            if ($db->transactionLevel() || $db->getPdo()->inTransaction()) {
                throw new RuntimeException('A separate read-only transaction is required.');
            }
            // Applies to the next transaction only, never to subsequent application requests.
            $db->getPdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        } elseif ($db->getDriverName() !== 'sqlite' || !app()->runningUnitTests()) {
            throw new RuntimeException('Unsupported pilot database.');
        }

        return $db->transaction(function () use ($read, $db) {
            $result = $read();
            if (!$db->getPdo()->inTransaction()) {
                throw new RuntimeException('Lost the database snapshot.');
            }

            return $result;
        });
    }

    public function finance(User $actor, ?string $from = null, ?string $through = null): array
    {
        return $this->snapshot(fn () => (new FinancialIntelligence())->summarize(
            PilotScope::resolve($actor, $from, $through, finance: true), $actor
        ));
    }

    public function purchasing(User $actor, ?string $product = null): array
    {
        return $this->snapshot(fn () => (new PurchasingIntelligence())->summarize(
            PilotScope::resolve($actor, null, null, purchasing: true), $product
        ));
    }

    public function expiry(User $actor): array
    {
        return $this->snapshot(fn () => (new ExpiryIntelligence())->summarize(
            PilotScope::resolve($actor, null, null, inventory: true)
        ));
    }

    public function inventory(User $actor): array
    {
        return $this->snapshot(fn () => (new InventoryIntelligence())->summarize(
            PilotScope::resolve($actor, null, null, inventory: true)
        ));
    }

    public function verifySales(User $actor, ?string $from = null, ?string $through = null, bool $analyse = false): array
    {
        return $this->snapshot(function () use ($actor, $from, $through, $analyse) {
            $scope = PilotScope::resolve($actor, $from, $through);
            $sales = Sale::query()->where('client_id', $scope->clientId)->where('branch_id', $scope->branchId)
                ->where('is_active', true)->where('status', 'approved')->operational();

            // The dashboard uses an inclusive end of day. Check the daily series against that total.
            $reference = (clone $sales)->whereBetween('sale_date', [$scope->from, $scope->through->endOfDay()])
                ->selectRaw('COUNT(*) AS invoices, COALESCE(SUM(total_amount),0) AS amount')->first();
            $days = (clone $sales)->where('sale_date', '>=', $scope->from)->where('sale_date', '<', $scope->through->addDay())
                ->selectRaw('DATE(sale_date) AS sale_day, COUNT(*) AS invoices, SUM(total_amount) AS amount')
                ->groupByRaw('DATE(sale_date)')->orderBy('sale_day')->get();

            $daily = [];
            $total = $count = 0;
            foreach ($days as $day) {
                $amount = self::minorUnits($day->amount);
                $total += $amount;
                $count += (int) $day->invoices;
                $daily[$day->sale_day] = ['invoices' => (int) $day->invoices, 'amount_minor' => $amount];
            }
            $result = [
                'from' => $scope->from->toDateString(), 'through' => $scope->through->toDateString(),
                'currency' => 'UGX', 'kind' => 'recorded', 'source' => 'Dashboard: Sales Value',
                'daily' => $daily, 'invoices' => $count, 'amount_minor' => $total,
                'matches' => $count === (int) $reference->invoices && $total === self::minorUnits($reference->amount),
            ];
            if ($analyse && $result['matches']) {
                $result['analysis'] = (new SalesIntelligence())->summarize($scope, $result);
            }

            return $result;
        });
    }

    public static function minorUnits(mixed $amount): int
    {
        // Production DECIMAL sums arrive as strings. SQLite test aggregates can be floats.
        $decimal = is_float($amount) ? number_format($amount, 2, '.', '') : (string) $amount;
        if (!preg_match('/^(-?)([0-9]{1,15})(?:\.([0-9]{1,2}))?$/D', $decimal, $parts)) {
            throw new RuntimeException('Unexpected sales amount.');
        }

        $value = (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0');

        return $parts[1] === '-' ? -$value : $value;
    }
}
