<?php

namespace App\Core\Metering;

use App\Core\Metering\Events\UsageStatementClosed;
use App\Core\Metering\Models\DeviceMonth;
use App\Core\Metering\Models\UsageStatement;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Helpers\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Billable usage: field devices that contacted the server at least once in a calendar month.
 */
class UsageMeter
{
    public function __construct(protected TenantContext $context) {}

    /**
     * Counts a device as active in the current month for the current workspace.
     */
    public function deviceSeen(string $deviceId): void
    {
        $now = CarbonImmutable::now();

        DeviceMonth::query()->upsert([[
            'tenant_id' => $this->context->id(),
            'device_id' => $deviceId,
            'month' => $now->startOfMonth()->toDateString(),
            'first_seen_at' => $now,
            'last_seen_at' => $now,
        ]], ['tenant_id', 'month', 'device_id'], ['last_seen_at']);
    }

    /**
     * Active devices in the current workspace for the month containing `$month`.
     */
    public function activeDevices(CarbonImmutable $month): int
    {
        return DeviceMonth::where('month', $month->startOfMonth()->toDateString())->count();
    }

    /**
     * Closes a past month for the current workspace, once. Later calls return the stored statement.
     */
    public function close(Tenant $tenant, CarbonImmutable $month): UsageStatement
    {
        $start = $month->startOfMonth();

        return $this->context->runAs($tenant, function () use ($tenant, $start) {
            if ($stored = UsageStatement::where('month', $start->toDateString())->first()) {
                return $stored;
            }

            $rate = Provider::config('billing_device_rate');
            $devices = $this->activeDevices($start);

            $statement = DB::transaction(fn () => UsageStatement::create([
                'month' => $start->toDateString(),
                'active_devices' => $devices,
                'rate' => $rate === null || $rate === '' ? null : $rate,
                'currency' => $rate === null || $rate === '' ? null : Provider::config('billing_currency', 'NGN'),
                'amount' => $rate === null || $rate === '' ? null : round($devices * (float) $rate, 2),
                'closed_at' => now(),
            ]));

            UsageStatementClosed::dispatch($tenant, $statement);

            return $statement;
        });
    }
}
