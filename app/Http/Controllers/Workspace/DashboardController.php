<?php

namespace App\Http\Controllers\Workspace;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Assurance\ResolvesProfiles;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workspace\DashboardResource;
use App\Trace\Dashboard\CommandCenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ResolvesProfiles;

    /**
     * The command center for a week (Monday to Saturday): collection, packing, crates ready
     * for a certificate under the active profile, events waiting on phones, cycle progress,
     * what needs attention and the latest activity. `week` is any day in it, default today.
     */
    public function show(Request $request, CommandCenter $center)
    {
        $request->validate(['week' => ['nullable', 'date']]);

        $tenant = app(TenantContext::class)->tenant();
        $day = $request->filled('week')
            ? CarbonImmutable::parse($request->input('week'), config('app.timezone'))
            : CarbonImmutable::now(config('app.timezone'));

        $summary = $center->build($tenant, $day, $this->activeDefinition(), $request->user()->seesIdentitiesIn($tenant));

        return new DashboardResource($summary);
    }
}
