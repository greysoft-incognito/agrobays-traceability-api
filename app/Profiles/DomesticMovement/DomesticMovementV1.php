<?php

namespace App\Profiles\DomesticMovement;

use App\Profiles\Rules\ActorVerified;
use App\Profiles\Rules\HarvestCollectedAt;
use App\Profiles\Rules\LinksBalanced;
use App\Profiles\Rules\OriginExists;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\LineageSnapshot;
use Carbon\CarbonImmutable;

/**
 * Domestic sale within Nigeria: who produced the goods and where. Issues a movement certificate.
 */
class DomesticMovementV1 implements ProfileDefinition
{
    public function slug(): string
    {
        return 'domestic-movement';
    }

    public function name(): string
    {
        return 'Domestic Movement';
    }

    public function version(): string
    {
        return '1.0';
    }

    public function description(): string
    {
        return __('Who produced it and where. Output is a movement certificate.');
    }

    public function contract(): array
    {
        return [
            'identity' => 'Domestic sale within Nigeria. No regulator.',
            'minimum_data' => 'Origin and verified actor on every batch; collection date. No precision threshold.',
            'rules' => ['every(origin).exists', 'every(actor).verified', 'harvest.collected_at', 'links.balanced'],
            'output' => 'PDF certificate plus a JSON package with a content hash.',
            'submission' => 'None. The record itself is the output.',
        ];
    }

    public function requirements(): array
    {
        return [new OriginExists, new ActorVerified, new HarvestCollectedAt, new LinksBalanced];
    }

    public function documentType(): string
    {
        return 'movement_certificate';
    }

    public function documentLabel(): string
    {
        return __('Movement certificate');
    }

    public function numberPrefix(): string
    {
        return 'DMC';
    }

    public function documentFields(LineageSnapshot $snapshot): array
    {
        $root = $snapshot->rootBatch();
        $harvest = $root['kind'] === 'harvest' ? $root : $snapshot->mainHarvest();
        $origin = $snapshot->origin($harvest['origin'] ?? null);
        $actor = $snapshot->actorOf($origin);
        $farms = collect($snapshot->batches)->pluck('origin')->filter()->unique()->count();
        $lot = $snapshot->ofKind('lot')[0] ?? null;

        return collect([
            [__('Item'), $this->item($root)],
            [$root['kind'] === 'crate' ? __('Crate code') : __('Batch code'), $root['code'], true],
            [__('Origin'), $origin ? $this->origin($origin, $farms) : null],
            [__('Coordinates'), $origin && $origin['latitude'] !== null ? sprintf('%.4f, %.4f', $origin['latitude'], $origin['longitude']) : null, true],
            [__('Responsible actor'), $actor ? "{$actor['name']} · {$actor['status']}" : null],
            [__('Collected'), $harvest && $harvest['collected_on'] ? CarbonImmutable::parse($harvest['collected_on'])->isoFormat('ddd D MMM YYYY') : null],
            [__('Handled by'), $lot['site'] ?? null],
        ])
            ->filter(fn (array $field) => filled($field[1]))
            ->map(fn (array $field) => array_filter(['label' => $field[0], 'value' => $field[1], 'mono' => $field[2] ?? null], fn ($value) => $value !== null))
            ->values()
            ->all();
    }

    protected function item(array $root): string
    {
        $name = collect([$root['commodity'], $root['grade'] ? __('Grade :grade', ['grade' => $root['grade']]) : null])->filter()->implode(', ');
        $amount = $root['amount'].($root['pieces'] ? " ({$root['pieces']})" : '');

        return collect([$name, $amount])->filter()->implode(' · ');
    }

    protected function origin(array $origin, int $farms): string
    {
        $place = collect([$origin['name'], $origin['site']])->filter()->implode(', ');

        return $farms > 1 ? __(':place and :count more', ['place' => $place, 'count' => $farms - 1]) : $place;
    }
}
