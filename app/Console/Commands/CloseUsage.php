<?php

namespace App\Console\Commands;

use App\Core\Metering\UsageMeter;
use App\Core\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class CloseUsage extends Command
{
    protected $signature = 'usage:close {month? : The month to close, as YYYY-MM. Defaults to last month.}';

    protected $description = 'Close a month of billable usage for every client workspace';

    public function handle(UsageMeter $meter): int
    {
        $month = $this->argument('month')
            ? CarbonImmutable::createFromFormat('Y-m', $this->argument('month'))->startOfMonth()
            : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();

        if ($month->greaterThanOrEqualTo(CarbonImmutable::now()->startOfMonth())) {
            $this->error(__('Only past months can be closed.'));

            return self::FAILURE;
        }

        Tenant::query()->where('slug', '!=', Tenant::PLATFORM_SLUG)->orderBy('slug')->each(function (Tenant $tenant) use ($meter, $month) {
            $statement = $meter->close($tenant, $month);

            $this->line(__(':tenant: :count active devices in :month.', ['tenant' => $tenant->name, 'count' => $statement->active_devices, 'month' => $month->format('Y-m')]));
        });

        return self::SUCCESS;
    }
}
