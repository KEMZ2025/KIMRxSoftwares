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
            $result = $engine->verifySales($users->first(), $this->option('from'), $this->option('to'));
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

        $this->info("KIM Intelligence 3.0 | VIP Main Branch | {$result['from']} to {$result['through']}");
        if (!$result['matches']) {
            $this->error('Daily sales do not match the dashboard calculation. Review required.');
            return self::FAILURE;
        }

        $this->line('Approved sales: '.$result['invoices']);
        $this->line('Sales Value (UGX): '.number_format($result['amount_minor'] / 100, 2));
        $this->info('READ-ONLY CHECK PASSED: daily totals match the dashboard calculation.');
        return self::SUCCESS;
    }
}
