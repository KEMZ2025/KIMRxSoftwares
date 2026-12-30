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
        {--finance : Stage 3E financial and profit review}
        {--inventory : Stage 3B current inventory and 30/60/90 completed days}
        {--expiry : Stage 3C current expiry exposure and inventory risks}
        {--purchasing : Stage 3D.1 supplier prices and purchasing review}
        {--lists : Print every budgeted and held top-up for purchasing}
        {--product= : Filter purchasing by product ID or part of a medicine name}
        {--from= : First sale date (YYYY-MM-DD)} {--to= : Last sale date (defaults to first)}';

    protected $description = 'Read-only VIP Main Branch intelligence pilot';

    public function handle(IntelligenceEngine $engine): int
    {
        if (!$this->option('pilot')) {
            $this->info('KIM Intelligence is off. Use --pilot for one read-only check.');
            return self::SUCCESS;
        }

        $modes = array_filter([$this->option('inventory'), $this->option('expiry'), $this->option('purchasing')]);
        $product = $this->option('product');
        if ($this->option('finance') && ($modes || $this->option('sales') || $this->option('to') && !$this->option('from'))) {
            $this->error('Use --pilot --finance alone or with --from and optional --to.');
            return self::INVALID;
        }
        if (count($modes) > 1 || ($modes && ($this->option('sales') || $this->option('from') !== null || $this->option('to') !== null))
            || ($this->option('lists') && !$this->option('purchasing'))
            || ($product !== null && (!$this->option('purchasing') || trim($product) === ''))) {
            $this->error('Use one pilot mode. Dates are for sales only; --product and --lists require --purchasing.');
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
            if ($this->option('finance')) {
                return $this->printFinance($engine->finance($users->first(), $this->option('from'), $this->option('to')));
            }
            if ($this->option('purchasing')) {
                $this->printPurchasing($engine->purchasing($users->first(), $product === null ? null : trim($product)));
                return self::SUCCESS;
            }
            if ($this->option('expiry')) {
                $this->printExpiry($engine->expiry($users->first()));
                return self::SUCCESS;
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

    private function printFinance(array $report): int
    {
        $current = $report['current'];
        $prior = $report['previous'];
        $money = static fn ($minor) => number_format($minor / 100, 2);
        $clean = static fn ($name) => preg_replace('/[\p{C}<>]/u', '', (string) $name);
        $this->info("KIM Intelligence 3E | VIP Main Branch | UGX | {$current['from']} to {$current['to']}");
        $this->line("Previous: {$prior['from']} to {$prior['to']} | current, previous, change in UGX");
        $compare = function (array $labels) use ($current, $prior, $money) {
            foreach ($labels as $key => $label) {
                $this->line(sprintf('%-29s %16s %16s %16s', $label, $money($current[$key]), $money($prior[$key]),
                    $money($current[$key] - $prior[$key])));
            }
        };
        $this->info('01 Accounting and Reports | shared profit and loss statement');
        $compare(['salesRevenue' => 'Sales revenue', 'costOfSales' => 'Cost of sales', 'grossProfit' => 'Gross profit',
            'otherIncome' => 'Other income', 'inventoryGains' => '  of which inventory gains',
            'operatingExpenses' => 'Operating expenses', 'depreciationExpense' => 'Depreciation',
            'stockLosses' => 'Stock losses', 'donationLoss' => '  of which donations', 'expiredLoss' => '  of which expired',
            'damagedLoss' => '  of which damaged', 'netProfit' => 'Net profit', 'beforeInventoryGains' => 'Net before inventory gains']);
        foreach (['grossProfit' => 'Gross margin', 'netProfit' => 'Net margin'] as $key => $label) {
            $margin = static fn ($p) => $p['salesRevenue'] > 0 ? number_format(100 * $p[$key] / $p['salesRevenue'], 2).'%' : 'n/a';
            $this->line("$label: ".$margin($current).' | previous '.$margin($prior));
        }
        foreach (['current' => $current, 'previous' => $prior] as $period => $data) {
            $this->line("$period: approved sales minus ledger ".$money($data['sales_gap'])
                .' | invoice cost minus ledger '.$money($data['cost_gap']).' | profit formula gap '.$money($data['profit_gap']));
        }
        $this->info('02 Expense increases vs previous period | up to five');
        foreach ($report['increases'] as $row) {
            $this->line($clean($row['name']).' | '.$money($row['before']).' -> '.$money($row['amount']).' | +'.$money($row['increase']));
        }
        if (!$report['increases']) {
            $this->line('No increases.');
        }
        $this->info('03 Sales checks | do not deduct discounts twice');
        $compare(['discounts' => 'Invoice discounts']);
        $this->line("Below-cost lines: {$report['below_cost']} | line sales minus ledger: ".$money($report['line_gap']));
        if ($report['missing']) {
            $this->warn("Missing/zero cost lines: {$report['missing']} | affected revenue ".$money($report['affected']).' (not lost profit). Review margins.');
        }
        foreach (['products', 'categories'] as $key) {
            $this->line("Top $key by positive line gross profit | complete costs only");
            foreach ($report[$key] as $row) {
                $this->line('  '.$clean($row['name']).' | '.$money($row['amount']));
            }
        }
        $this->info('04 Selected payment flows across methods | not drawer balance or full cash flow');
        $compare(['checkout' => 'Checkout receipts', 'collections' => 'Net customer collections',
            'insurers' => 'Net insurer receipts', 'supplier' => 'Net supplier payments',
            'posted' => 'Active expense entries', 'flow' => 'Receipts less payments above']);
        $this->info("05 Current open balances on {$report['today']} | not historical closing balances");
        $this->line('Customer receivables (excl. insurance) '.$money($report['receivables']).' | invoices over 30 days old '.$money($report['aged']));
        $this->line('Supplier payables '.$money($report['payables']).' | past recorded due date '.$money($report['overdue']));
        if ($current['sales_gap'] || $prior['sales_gap'] || $current['cost_gap'] || $prior['cost_gap']
            || $current['profit_gap'] || $prior['profit_gap']) {
            $this->error('Review reconciliation differences. No records changed.');
            return self::FAILURE;
        }
        $this->info('READ-ONLY FINANCE COMPLETE | Sales and profit arithmetic reconcile. No records changed.');
        return self::SUCCESS;
    }

    private function printPurchasing(array $data): void
    {
        $money = static fn ($minor) => number_format($minor / 100, 2);
        $clean = static fn ($text) => preg_replace('/[\p{C}<>]/u', '', (string) $text);
        $this->info("KIM Intelligence 3D.1 | VIP Main Branch | UGX | budget prices {$data['start']} to {$data['today']}");
        $this->line("Negotiation history from {$data['history_start']}. Earlier than the budget window: reference only.");
        $this->line('Latest received invoice per active supplier, same product ID. Historical unit prices, not current quotes.');
        $this->line('Check pack size, quantity discounts, delivery, expiry and terms. Issued LPOs may already be fulfilled.');
        $this->line("Matched products: {$data['matched']} | comparable across suppliers: {$data['compared']}");
        $this->line("30-day top-ups from weighted 30/60/90-day sales: {$data['needed']} | budgeted: {$data['priced']}"
            .' | held for review: '.($data['needed'] - $data['priced']));
        $this->info('Estimated budget UGX '.$money($data['budget']).' | potential saving vs latest eligible purchases UGX '.$money($data['saving']));
        $this->info('Supplier lists by lowest eligible cost (latest wins a tie). Verify quotes before ordering.');
        foreach ($data['lists'] as $id => $list) {
            $this->line("#$id ".$clean($list['supplier']).' | products '.$list['items']->count()
                .' | budget '.$money($list['budget']).' | potential saving '.$money($list['saving']));
            if ($this->option('lists')) {
                foreach ($list['items'] as $row) {
                    $offer = $row['offers'][0];
                    $this->line("  #{$row['id']} ".$clean($row['name'])." | {$row['suggest']} ".$clean($row['unit'])
                        .' x '.$money($offer['price']).' = '.$money($row['budget'])." | {$offer['date']} | invoice ".$clean($offer['invoice']));
                }
            }
        }
        $this->info('Held top-ups by reason (reasons may overlap)');
        foreach ($data['reasons'] as $reason => $count) {
            $this->line("  $reason: $count");
        }
        if ($this->option('lists')) {
            foreach ($data['excluded'] as $row) {
                $this->line("  #{$row['id']} ".$clean($row['name'])." | need {$row['suggest']} | ".implode(', ', $row['checks']));
            }
        }
        $labels = $data['results'] !== null ? ['results' => 'Medicine lookup (first 10; use ID to narrow)'] : [
            'savings' => 'Largest estimated top-up savings',
            'urgent' => 'Lowest cover with a price',
            'alternatives' => 'Lower historical alternatives per unit, even if no order needed',
            'rises' => 'Latest supplier price increases of 10% or more vs previous invoice',
            'held' => 'Top-ups excluded from budget',
            'anomalies' => 'Verify units or exceptional prices',
            'excess' => 'Review before buying: over 90 days cover or stocked without sales',
        ];
        foreach ($labels as $key => $label) {
            $this->info($label.($key === 'results' ? '' : ' (up to five)'));
            foreach ($data[$key] as $row) {
                $line = "#{$row['id']} ".$clean($row['name']).' | '.$clean($row['unit'])." | free {$row['free']}"
                    .' | sold '.implode('/', $row['sold']).' | cover '.($row['days'] === null ? 'n/a' : round($row['days'], 1).' days');
                if ($row['budget'] !== null) {
                    $line .= " | top-up {$row['suggest']} | UGX ".$money($row['budget']).' | potential saving '.$money($row['saving']);
                }
                $this->line($line);
                if ($row['checks']) {
                    $this->warn('  Review: '.implode(', ', $row['checks']));
                }
                foreach ($row['offers'] as $index => $offer) {
                    $latest = $row['latest'] === $offer;
                    if ($key !== 'results' && $index >= 2 && !$latest && !($row['spread'] && $index === count($row['offers']) - 1)) {
                        continue;
                    }
                    $tag = count($row['offers']) === 1 ? 'Only reference' : ($offer['price'] === $row['offers'][0]['price'] ? 'Lowest recorded' : 'Compare');
                    $this->line("  $tag | ".$clean($offer['name'])." #{$offer['supplier']} | ".$money($offer['price'])
                        ." per unit | {$offer['date']} | invoice ".$clean($offer['invoice'])." | received {$offer['received']}"
                        .($latest ? ' | latest purchase' : ''));
                }
                if ($row['difference']) {
                    $this->line('  Below latest purchase by UGX '.$money($row['difference']).' per unit.');
                }
                if ($row['rise'] !== null && ($row['rise'] >= 10 || $row['rise'] <= -50)) {
                    $this->line('  '.$clean($row['latest']['name']).' | '.$clean($row['previous_date']).' invoice '
                        .$clean($row['previous_invoice']).' | '.$money($row['prior']).' -> '.$money($row['latest']['price'])
                        .sprintf(' (%+.1f%%)', $row['rise']));
                }
                if ($row['references'] && ($key === 'results' || $key === 'held' || $key === 'anomalies')) {
                    $this->line('  365-day references by latest valid cost; mean per invoice; spread above minimum. Not quotes.');
                    foreach ($row['references'] as $rank => $ref) {
                        $this->line('    '.($rank + 1).'. '.$clean($ref['name'])." #{$ref['supplier']} | {$ref['age']} | {$ref['date']}"
                            .' invoice '.$clean($ref['invoice']).' | last '.$money($ref['price'])." | {$ref['count']} invoice(s)"
                            .' | min/mean/max '.$money($ref['min']).'/'.$money($ref['average']).'/'.$money($ref['max'])
                            .' | '.($ref['spread'] === null ? 'single observation' : sprintf('spread %.1f%%', $ref['spread']))
                            ." | low on {$ref['low_date']} invoice ".$clean($ref['low_invoice']));
                    }
                }
                foreach ($data['sources'][$row['id']] ?? [] as $batch) {
                    $conflict = $batch->batch_supplier && $batch->invoice_supplier && $batch->batch_supplier != $batch->invoice_supplier;
                    $this->line('  On hand: batch '.$clean($batch->batch_number).' | expiry '.($batch->expiry_date ?? 'unknown')
                        .' | '.($conflict ? 'conflicting suppliers' : $clean($batch->name ?? 'unknown supplier'))
                        .' | invoice '.$clean($batch->invoice_number ?? 'unknown'));
                }
            }
        }
        $this->info('READ-ONLY PURCHASING COMPLETE | No orders, stock or payments changed.');
    }

    private function printExpiry(array $data): void
    {
        $money = static fn ($minor) => $minor === null ? 'unknown' : number_format($minor / 100, 2);
        $clean = static fn ($text) => preg_replace('/[\p{C}<>]/u', '', (string) $text);
        $this->info("KIM Intelligence 3C | VIP Main Branch | {$data['today']} | UGX at purchase cost");
        $this->line("Approved sales {$data['start']} to {$data['end']} | newest 30-day blocks weighted 3:2:1.");
        $this->line("Non-expired free stock after exclusions: known UGX ".$money($data['known_free'])
            ." | batches missing cost: {$data['unknown_free']}");
        $this->line('Free stock only. Earliest expiry first, full days after today through expiry. No sales assumes no demand.');
        $this->line('Non-overlapping windows. Known values exclude missing costs. Estimates are not confirmed losses.');
        $this->info("Through 180 days: {$data['at_risk']} batches at risk | known UGX ".$money($data['risk'])
            ." | at-risk batches missing cost: {$data['unknown_risk']}");
        $this->line('Up to five batches per window by known exposure. Check supplier return or exchange terms for unexpired stock.');
        foreach ($data['groups'] as $key => $group) {
            $label = match ($key) {
                'expired' => 'Already expired (separate)',
                'later' => 'Beyond 180 days (not forecast)',
                'undated' => 'Expiry not tracked (not forecast)',
                default => "$key days",
            };
            $line = "$label | batches {$group['batches']} | known UGX ".$money($group['known'])
                ." | missing cost {$group['unknown']}";
            if (!in_array($key, ['expired', 'later', 'undated'], true)) {
                $line .= " | at risk {$group['at_risk']} | known risk UGX ".$money($group['risk'])
                    ." | unknown risk cost {$group['unknown_risk']}";
            }
            $this->info($line);
            foreach ($group['top'] as $row) {
                $lot = $row['lot'];
                $this->line("#{$row['id']} ".$clean($row['name'])." | batch #{$lot['id']} ".$clean($lot['number'])
                    ." | expiry {$lot['expiry']} | supplier ID ".($lot['supplier'] ?? 'unknown')
                    .' | free '.($lot['free'] / 100).($row['left'] === null
                        ? ' | expired UGX '.$money($lot['cost'] === null ? null : $row['rank'])
                        : ' | projected unsold '.($row['left'] / 100).' | risk UGX '.$money($row['value'])
                            ." | selling days {$row['days_sold']}/90"));
            }
        }
        foreach (['holds' => 'Review before reordering: expiry risk with over 90 days cover or no sales',
            'long' => 'Verify quantities and pack units: over 365 days cover',
            'review' => 'Excluded products: check reservations, quantities or missing expiry'] as $key => $label) {
            $this->info($label.': '.count($data[$key]).' (up to five shown)');
            foreach (array_slice($data[$key], 0, 5) as $row) {
                $line = "#{$row['id']} ".$clean($row['name']);
                if ($key !== 'review') {
                    $line .= ' | free '.($row['free'] / 100).' | cover '
                        .($row['cover'] === null ? 'no sales' : number_format($row['cover'], 1).' days');
                    if (isset($row['exposed'])) {
                        $line .= ' | projected unsold by expiry within 180 days '.($row['exposed'] / 100)
                            .' | known risk UGX '.$money($row['known_risk']);
                    }
                }
                $this->line($line);
            }
        }
        $this->info('READ-ONLY EXPIRY COMPLETE | No stock, purchase or accounting changes.');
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
