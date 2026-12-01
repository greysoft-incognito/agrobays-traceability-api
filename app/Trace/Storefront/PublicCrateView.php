<?php

namespace App\Trace\Storefront;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\Models\Fact;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Registry\Models\Origin;
use App\Core\Registry\Models\Site;
use App\Trace\Genealogy\GenealogyQuery;
use App\Trace\Genealogy\TraceDirection;
use App\Trace\Genealogy\TraceStep;
use Illuminate\Support\Collection;

/**
 * What an anonymous storefront visitor may see about a crate: its main farm (by name only when
 * the farm agreed), grade, dates and the stages it passed through. No people are named.
 */
class PublicCrateView
{
    public const MAX_ANCESTORS = 200;

    protected const DATE = 'ddd D MMM';

    public function __construct(protected GenealogyQuery $query) {}

    public function build(Batch $crate): array
    {
        $ancestors = $this->query->reach($crate, TraceDirection::BACKWARD, self::MAX_ANCESTORS);
        $byKind = $ancestors->groupBy(fn (TraceStep $step) => $step->batch->kind->value);

        $harvests = $byKind->get(BatchKind::HARVEST->value, collect());
        $main = $harvests->sortByDesc('share')->first()?->batch;
        $origin = $main ? Origin::withoutGlobalScope('geojson')->with('actor')->find($main->origin_id) : null;
        $named = (bool) $origin?->actor?->discloses_name_publicly;

        return [
            'code' => $crate->code,
            'traced' => $origin !== null,
            'facts' => $this->facts($crate, $main, $origin, $named, $harvests->pluck('batch.origin_id')->unique()->count()),
            'journey' => $this->journey($crate, $byKind),
            'privacy_note' => $named
                ? __("The farm's name is shown because the farm agreed to it. Personal details of farmers and buyers are never shown here.")
                : __('Farms are shown by pseudonym. Personal details of farmers and buyers are never shown here.'),
        ];
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    protected function facts(Batch $crate, ?Batch $harvest, ?Origin $origin, bool $named, int $farms): array
    {
        $commodity = $crate->commodity;
        $count = $commodity?->pieces_per_unit && $crate->unit === $commodity->unit && $commodity->piece_name
            ? (int) round($crate->quantity * $commodity->pieces_per_unit)
            : null;
        $pieces = $count ? $count.' '.str($commodity->piece_name)->plural($count) : null;

        return collect([
            [__('Farm'), $origin ? ($named ? $origin->name : ($origin->actor?->pseudonym ?? $origin->code)) : null],
            [__('Farms in this crate'), $farms > 1 ? (string) $farms : null],
            [__('Product'), $commodity?->name],
            [__('Grade'), $crate->grade ? collect([$crate->grade, $pieces])->filter()->implode(' · ') : $pieces],
            [__('Collected'), $harvest?->produced_at->isoFormat(self::DATE)],
            [__('Packed'), $crate->produced_at->isoFormat(self::DATE)],
        ])
            ->filter(fn ($fact) => filled($fact[1]))
            ->map(fn ($fact) => ['label' => $fact[0], 'value' => $fact[1]])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<string, Collection<int, TraceStep>>  $byKind
     * @return array<int, array{stage: string, title: string, detail: string, current: bool}>
     */
    protected function journey(Batch $crate, Collection $byKind): array
    {
        $first = fn (BatchKind $kind) => $byKind->get($kind->value)?->sortBy(fn (TraceStep $step) => $step->batch->produced_at)->first()?->batch;
        $harvest = $first(BatchKind::HARVEST);
        $lot = $first(BatchKind::LOT);
        $graded = $byKind->get(BatchKind::GRADED->value)?->first()?->batch;

        $steps = collect([
            $harvest ? ['harvest', __('Collected at the farm'), $harvest->produced_at->isoFormat(self::DATE)] : null,
            $lot ? ['aggregation', __('Received at collection point'), $this->place($lot)] : null,
            $graded ? ['processing', $this->gradingTitle($graded, $lot), $graded->produced_at->isoFormat(self::DATE)] : null,
            ['distribution', __('Packed and labelled'), $crate->produced_at->isoFormat(self::DATE)],
            $crate->dispatched_at ? ['distribution', __('On its way to the buyer'), $crate->dispatched_at->isoFormat(self::DATE)] : null,
            $crate->delivered_at ? ['buyer', __('Delivered'), $crate->delivered_at->isoFormat(self::DATE)] : null,
        ])->filter()->values();

        return $steps->map(fn ($step, $index) => [
            'stage' => $step[0],
            'title' => $step[1],
            'detail' => $step[2],
            'current' => $index === $steps->count() - 1,
        ])->all();
    }

    protected function place(Batch $lot): string
    {
        $siteRef = $lot->createdBy?->site_id;
        $site = $siteRef
            ? Site::where('code', $siteRef)->when(str()->isUuid($siteRef), fn ($query) => $query->orWhere('id', $siteRef))->first()
            : null;

        return collect([$site?->name, $lot->produced_at->isoFormat(self::DATE)])->filter()->implode(' · ');
    }

    /**
     * "Hygiene check passed, graded A" when every hygiene check recorded at grading passed.
     */
    protected function gradingTitle(Batch $graded, ?Batch $lot): string
    {
        $checks = $lot
            ? Fact::about(FactSubject::BATCH, $lot->id)->current()->where('key', 'like', 'hygiene.%')->get()
                ->filter(fn (Fact $fact) => is_bool($fact->value))
            : collect();

        return $checks->isNotEmpty() && $checks->every(fn (Fact $fact) => $fact->value === true)
            ? __('Hygiene check passed, graded :grade', ['grade' => $graded->grade])
            : __('Graded :grade', ['grade' => $graded->grade]);
    }
}
