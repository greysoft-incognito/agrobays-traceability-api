<?php

namespace App\Http\Controllers\Workspace;

use App\Core\Metering\Models\UsageStatement;
use App\Core\Metering\UsageMeter;
use App\Http\Controllers\Controller;
use App\Http\Resources\Metering\UsageCollection;
use App\Http\Resources\Metering\UsageResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The current workspace's billable usage.
 */
class UsageController extends Controller
{
    /**
     * Closed months, newest first, with the open month's live count under `current`.
     */
    public function index(Request $request, UsageMeter $meter)
    {
        $month = CarbonImmutable::now()->startOfMonth();

        $statements = UsageStatement::query()->orderByDesc('month')->paginate($this->perPage($request));
        $statements->setCollection($statements->getCollection()->map(fn (UsageStatement $statement) => [
            'month' => $statement->month->toDateString(),
            'statement' => $statement,
        ]));

        return (new UsageCollection($statements))->additional([
            'current' => new UsageResource(['month' => $month->toDateString(), 'active_devices' => $meter->activeDevices($month)]),
        ]);
    }
}
