<?php

namespace App\Http\Resources\Metering;

use App\Http\Resources\ApiResource;
use App\Http\Resources\Workspace\WorkspaceResource;
use Illuminate\Http\Request;

/**
 * One workspace's billable usage for a month: live while the month is open, from its statement once closed.
 */
class UsageResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $statement = $this->resource['statement'] ?? null;

        return [
            'workspace' => $this->when(isset($this->resource['workspace']), fn () => new WorkspaceResource($this->resource['workspace'])),
            /** First day of the month. */
            'month' => $this->resource['month'],
            'active_devices' => $statement?->active_devices ?? $this->resource['active_devices'],
            'closed' => $statement !== null,
            'rate' => $statement?->rate,
            'currency' => $statement?->currency,
            'amount' => $statement?->amount,
            'closed_at' => $statement?->closed_at,
        ];
    }
}
