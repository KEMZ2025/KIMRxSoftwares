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
        {--from= : First sale date (YYYY-MM-DD)} {--to= : Last sale date (defaults to first)}';

    protected $description = 'KIM Intelligence 3.0: verify VIP Main Branch sales aggregates only';

    public function handle(IntelligenceEngine $engine): int
    {
        if (!$this->option('pilot')) {
            $this->info('KIM Intelligence is off. Use --pilot for one read-only check.');
            return self::SUCCESS;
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
            $result = $engine->verifySales($users->first(), $this->option('from'), $this->option('to'), $this->option('sales'));
        } catch (AuthorizationException) {
            $this->error('Pilot unavailable: check VIP Main Branch admin access and Reports settings.');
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
