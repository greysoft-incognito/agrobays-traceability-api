<?php

namespace App\Http\Controllers\Admin;

use App\Core\Metering\Models\UsageStatement;
use App\Core\Metering\UsageMeter;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Metering\UsageCollection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Billable usage across client workspaces.
 */
class UsageController extends Controller
{
    /**
     * Active field devices per workspace for a `month` (YYYY-MM, default this month), with the
     * closed statement where there is one.
     */
    public function index(Request $request, UsageMeter $meter, TenantContext $context)
    {
        Permission::MANAGE_WORKSPACES->authorize();

        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $month = $request->filled('month')
            ? CarbonImmutable::createFromFormat('Y-m', $request->input('month'))->startOfMonth()
            : CarbonImmutable::now()->startOfMonth();

        $workspaces = Tenant::query()
            ->where('slug', '!=', Tenant::PLATFORM_SLUG)
            ->orderBy('name')
            ->paginate($this->perPage($request));

        $workspaces->setCollection($workspaces->getCollection()->map(fn (Tenant $tenant) => $context->runAs($tenant, fn () => [
            'workspace' => $tenant,
            'month' => $month->toDateString(),
            'active_devices' => $meter->activeDevices($month),
            'statement' => UsageStatement::where('month', $month->toDateString())->first(),
        ])));

        return new UsageCollection($workspaces);
    }
}
