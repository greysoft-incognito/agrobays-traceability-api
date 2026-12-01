<?php

namespace App\Http\Resources\Workspace;

use App\Http\Resources\ApiResource;
use App\Http\Resources\Genealogy\TraceEventResource;
use Illuminate\Http\Request;

/**
 * The command center summary for one week.
 */
class DashboardResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var array{start: string, end: string} */
            'week' => $this->resource['week'],
            /** @var array{collected: array{crates: int, farms: int, daily: list<int>}, packed: array{crates: int, rejected: int, flagged: int}, ready: array{crates: int, of: int, with_gaps: int}, unsynced: array{events: int, devices: int}} */
            'stats' => $this->resource['stats'],
            /** @var array{status_label: string, steps: list<array{key: string, label: string, detail: string, state: 'done'|'current'|'upcoming'}>} */
            'cycle' => $this->resource['cycle'],
            /** @var list<array{id: string, kind: 'unverified_actor'|'quantity_breach'|'device_offline'|'precision_gap', title: string, detail: string, link: array{screen: 'actor'|'validation'|'access'|'origin', ref: string}}> */
            'attention' => $this->resource['attention'],
            'activity' => TraceEventResource::collection($this->resource['activity']),
        ];
    }
}
