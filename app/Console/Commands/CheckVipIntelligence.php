<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Intelligence\IntelligenceEngine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

class CheckVipIntelligence extends Command
{
    protected $signature = 'intelligence:check {--pilot : Enable the VIP check for this run only}
        {--sales : Include Stage 3A sales intelligence}
        {--inventory : Stage 3B current inventory and 30/60/90 completed days}
        {--from= : First sale date (YYYY-MM-DD)} {--to= : Last sale date (defaults to first)}';

    protected $description = 'Read-only VIP Main Branch sales or inventory pilot';

    public function handle(IntelligenceEngine $engine): int
    {
        if (!$this->option('pilot')) {
            $this->info('KIM Intelligence is off. Use --pilot for one read-only check.');
            return self::SUCCESS;
        }

        if ($this->option('inventory') && ($this->option('sales') || $this->option('from') !== null || $this->option('to') !== null)) {
            $this->error('Use --pilot --inventory alone for current stock.');
            return self::INVALID;
        }

        try {
            // Trusted VPS operators only. The email selects a permission context, not a web login.
            $email = trim((string) $this->ask('VIP administrator email'));
            if ($email === '') {
                throw new AuthorizationException();
            }
            $users = User::where('email', $email)->limit(2)->get(['id', 'client_id', 'branch_id', 'is_super_admin']);
            if ($users->count() !== 1) {
                throw new AuthorizationException();
            }
            if ($this->option('inventory')) {
                $this->printInventory($engine->inventory($users->first()));
                return self::SUCCESS;
            }
            $result = $engine->verifySales($users->first(), $this->option('from'), $this->option('to'), $this->option('sales'));
        } catch (AuthorizationException) {
            $this->error('Pilot unavailable: check VIP Main Branch admin access and module settings.');
            return self::FAILURE;
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::INVALID;
        } catch (Throwable $e) {
            $this->error('Pilot check stopped: '.class_basename($e));
            return self::FAILURE;
        }

        $stage = $this->option('sales') ? '3A' : '3.0';
        $this->info("KIM Intelligence $stage | VIP Main Branch | {$result['from']} to {$result['through']}");
        if (!$result['matches']) {
            $this->error('Daily sales do not match the dashboard calculation. Review required.');
            return self::FAILURE;
        }

        $this->line('Approved sales: '.$result['invoices']);
        $this->line('Sales Value (UGX): '.number_format($result['amount_minor'] / 100, 2));
        if (isset($result['analysis'])) {
            $this->printAnalysis($result['analysis'], $result['amount_minor']);
        }
        $this->info('READ-ONLY CHECK PASSED: daily totals match the dashboard calculation.');
        return self::SUCCESS;
    }

    private function printInventory(array $data): void
    {
        $money = static fn (int $minor) => number_format($minor / 100, 2);
        $this->info("KIM Intelligence 3B | VIP Main Branch | current stock {$data['today']}");
        $this->line("Approved sales: {$data['start']} to {$data['end']} | units in last 30/60/90 days");
        $this->line("Active products: {$data['products']} | free stock at known cost UGX ".$money($data['known_minor'])
            ." | free batches missing cost: {$data['unknown_batches']}");
        $this->line('Free excludes reserved, expired and flagged batches. Values exclude unknown costs.');
        $this->line('Estimated cover: last three 30-day blocks weighted 3:2:1, newest first.');
        $this->line('30-day top-up in whole units only with recent sales and 3+ selling days in 90.');
        $this->line('Review pack sizes, expiry, supplier lead times and open orders separately. Up to five examples per group.');
        $print = function (array $row) use ($money) {
            $name = preg_replace('/[\p{C}<>]/u', '', (string) $row['name']);
            $cover = $row['days'] === null ? 'n/a' : number_format($row['days'], 1).' days';
            $this->line("#{$row['id']} $name | free {$row['free']} | sold ".implode('/', $row['sold'])
                ." | cover $cover | top-up ".($row['suggest'] ?? '-')." | requests {$row['requests']}"
                .' | UGX '.$money($row['value_minor']).($row['unknown'] ? ' + unknown cost' : ''));
        };
        foreach (['review' => 'Check reservations, quantities or missing expiry; estimates withheld',
            'out' => 'No free stock with sales', 'urgent' => 'At risk: up to 7 days',
            'low' => 'Over 7 but under 30 days', 'covered' => '30 to 90 days',
            'excess' => 'Possible overstock: above 90 days', 'idle' => 'Free stock without sales in 90 days',
            'empty' => 'No free stock and no sales'] as $key => $label) {
            $group = $data['groups'][$key];
            $this->info("$label: {$group['count']} | known free value UGX ".$money($group['value_minor']));
            foreach ($group['top'] as $row) {
                $print($row);
            }
        }
        $this->info("Requested products without free stock: {$data['requested_count']} | unlisted requests: {$data['unlisted_requests']}");
        $this->line('Pending or ordered requests in the same 90 days; signals only, not sales or confirmed losses.');
        foreach ($data['requested'] as $row) {
            $print($row);
        }
        $this->info('READ-ONLY INVENTORY COMPLETE | No orders or stock changes.');
    }

    private function printAnalysis(array $data, int $total): void
    {
        $money = static fn (int $minor) => number_format($minor / 100, 2);
        $name = static fn ($value) => preg_replace('/[\p{C}<>]/u', '', (string) $value);
        $previous = $data['previous_minor'];
        $this->info('01 Sales by invoice date | UGX');
        foreach ($data['channels'] as $channel => $row) {
            $this->line(ucfirst($channel).": {$row['invoices']} invoices | ".$money($row['amount_minor']));
        }
        $change = $previous > 0 ? sprintf('%+.1f%%', 100 * ($total - $previous) / $previous) : 'no positive baseline';
        $this->line("Previous: {$data['previous_from']} to {$data['previous_to']} | ".$money($previous)." | Change: $change");
        $this->info('02 Trends | selected days only, including partial weeks/months');
        foreach (['daily', 'weekly', 'monthly'] as $period) {
            foreach (array_chunk($data[$period], 3, true) as $chunk) {
                $parts = [];
                foreach ($chunk as $label => $amount) {
                    $parts[] = $label.': '.$money($amount);
                }
                $this->line(ucfirst($period).' | '.implode(' | ', $parts));
            }
        }
        $this->info('03 Product line checks | gross profit uses recorded sale-line costs');
        $this->line("Missing/zero cost lines: {$data['missing_lines']} | affected sales value: ".$money($data['affected_minor']));
        if ($data['line_minus_header'] || $data['unlinked_groups']) {
            $this->warn('Review: line revenue minus invoice totals: '.$money($data['line_minus_header'])
                ." | unmatched product groups across periods: {$data['unlinked_groups']}");
        }
        $this->info('04 Product rankings | up to five each | GP = gross profit, not net profit');
        foreach (['fast' => 'Highest units sold', 'slow' => 'Lowest positive units sold',
            'profitable' => 'Highest gross profit', 'low_margin' => 'Highest revenue with margin below 10%',
            'missing' => 'Missing costs: excluded from profit rankings'] as $key => $title) {
            $this->line($title.($data[$key] ? ':' : ': none'));
            foreach ($data[$key] as $row) {
                $gp = $row['profit'] === null ? 'unknown' : $money($row['profit']);
                $margin = $row['margin'] === null ? 'n/a' : number_format($row['margin'], 2).'%';
                $this->line("#{$row['id']} ".$name($row['name'])." | {$row['units']} units | {$row['invoices']} invoices | "
                    .$money($row['revenue'])." | GP $gp | $margin");
            }
        }
        $this->line("Active products without sales: {$data['unsold_count']} (first five)");
        foreach ($data['unsold'] as $item) {
            $this->line("#{$item->id} ".$name($item->name));
        }
        $this->info('05 Revenue changes to review | at least 30% and five previous invoices | top five by UGX each way');
        foreach (['rising', 'falling'] as $key) {
            $this->line(ucfirst($key).($data[$key] ? ':' : ': none'));
            foreach ($data[$key] as $row) {
                $this->line("#{$row['id']} ".$name($row['name']).' | '.$money($row['prior']).' -> '
                    .$money($row['current']).sprintf(' (%+.1f%%)', $row['percent']));
            }
        }
    }
}
