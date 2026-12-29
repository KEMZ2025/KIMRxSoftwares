<?php

namespace App\Support\Intelligence;

use App\Models\{Client, ClientSetting, User};
use App\Support\ClientFeatureAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class PilotScope
{
    private function __construct(
        public int $clientId,
        public int $branchId,
        public CarbonImmutable $from,
        public CarbonImmutable $through,
    ) {}

    public static function resolve(User $actor, ?string $from, ?string $through, bool $inventory = false): self
    {
        $zone = config('app.timezone');
        $today = CarbonImmutable::today($zone);
        $start = self::date($from ?? $today->toDateString(), $zone);
        $end = self::date($through ?? $start->toDateString(), $zone);
        if ($end < $start || $end > $today || $end > $start->addDays(30)) {
            throw new InvalidArgumentException('Use 1-31 consecutive days ending no later than today.');
        }

        $matches = DB::table('clients as c')->join('branches as b', 'b.client_id', '=', 'c.id')
            ->whereRaw("LOWER(TRIM(c.name)) = 'vip pharmacy' AND LOWER(TRIM(b.name)) = 'main branch'")
            ->where('c.is_active', true)->where('b.is_active', true)
            ->where('c.subscription_status', Client::STATUS_ACTIVE)
            ->limit(2)->get(['c.id as client_id', 'b.id as branch_id']);
        if ($matches->count() !== 1) {
            throw new AuthorizationException();
        }
        $client = (int) $matches[0]->client_id;
        $branch = (int) $matches[0]->branch_id;
        if (!$actor->exists || $actor->isSuperAdmin() || $actor->hasSelectedActingContext()
            || $actor->homeClientId() !== $client || $actor->homeBranchId() !== $branch
            || (int) $actor->client_id !== $client || (int) $actor->branch_id !== $branch) {
            throw new AuthorizationException();
        }

        // Normal sign-in helpers can seed permissions/settings. A pilot must never provision access.
        $allowed = User::whereKey($actor->getKey())->where('client_id', $client)->where('branch_id', $branch)
            ->where('is_active', true)->where('is_super_admin', false)
            ->whereHas('roles', fn ($roles) => $roles->where('roles.client_id', $client)
                ->where('roles.name', 'Admin')->where('roles.is_system_role', true)
                ->whereHas('permissions', fn ($p) => $p->where('permission_key', 'reports.view'))
                ->when($inventory, fn ($r) => $r->whereHas('permissions', fn ($p) => $p->where('permission_key', 'stock.view'))))
            ->exists();
        $settings = ClientSetting::where('client_id', $client)->first();
        if (!$allowed || !$settings || !ClientFeatureAccess::permissionEnabled($settings, 'reports.view')
            || ($inventory && !ClientFeatureAccess::permissionEnabled($settings, 'stock.view'))) {
            throw new AuthorizationException();
        }

        return new self($client, $branch, $start, $end);
    }

    private static function date(string $value, string $zone): CarbonImmutable
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException('Enter a valid date in YYYY-MM-DD format.');
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value, $zone);
    }
}
