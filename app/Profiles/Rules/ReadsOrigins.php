<?php

namespace App\Profiles\Rules;

use App\Trace\Assurance\LineageSnapshot;

/**
 * Origin lookups shared by rules that judge the plots behind a batch.
 */
trait ReadsOrigins
{
    use ReadsHarvests;

    /**
     * The registered origins of every harvest behind the root, once each.
     *
     * @return array<int, array>
     */
    protected function origins(LineageSnapshot $snapshot): array
    {
        return collect($this->harvests($snapshot))
            ->map(fn (array $harvest) => $snapshot->origin($harvest['origin']))
            ->filter()
            ->unique('code')
            ->values()
            ->all();
    }

    protected function originRef(array $origin): array
    {
        return ['kind' => 'origin', 'ref' => $origin['code'], 'label' => $origin['name']];
    }
}
