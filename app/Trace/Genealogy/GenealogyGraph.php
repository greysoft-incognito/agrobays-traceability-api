<?php

namespace App\Trace\Genealogy;

use App\Core\Access\Enums\Disclosure;
use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Models\BatchLink;
use App\Core\Registry\Models\Origin;
use App\Core\Support\Quantity;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The backward genealogy of one batch laid out in stage columns: every ancestor with its share
 * of the batch, plus a few of each ancestor's other outputs for context.
 */
class GenealogyGraph
{
    public const MAX_ANCESTORS = 200;

    public const SIBLINGS_PER_PARENT = 4;

    protected const STAGES = ['harvest', 'aggregation', 'processing', 'distribution'];

    protected Disclosure $disclosure = Disclosure::FULL;

    public function __construct(protected GenealogyQuery $query) {}

    public function build(Batch $root, Disclosure $disclosure): array
    {
        $this->disclosure = $disclosure;

        $ancestors = $this->query->reach($root, TraceDirection::BACKWARD, self::MAX_ANCESTORS);
        $shares = $ancestors->mapWithKeys(fn (TraceStep $step) => [$step->batch->id => $step->share])->put($root->id, 1.0);
        $path = $ancestors->map->batch->push($root)->keyBy('id');

        $siblings = $this->siblings($path->keys());
        $batches = $path->union($siblings['batches']);
        (new EloquentCollection($batches->values()))->load('commodity')->loadCount('inputs');
        $links = BatchLink::whereIn('child_id', $batches->keys())->whereIn('parent_id', $batches->keys())->get();

        $origins = $this->origins($batches);
        $harvests = $path->filter(fn (Batch $batch) => $batch->kind === BatchKind::HARVEST);
        $main = $harvests->sortByDesc(fn (Batch $batch) => $shares[$batch->id])->first();

        return [
            'root' => $root->code,
            'root_label' => str($root->kind->value)->headline()->toString(),
            'view' => $disclosure->showsIdentities() ? 'full' : 'buyer',
            'traced_origins' => $harvests->pluck('origin_id')->filter()->unique()->count(),
            'stages' => $this->stages($batches, $links, $root, $shares, $siblings['hidden'], $origins),
            'links' => $links->map(fn (BatchLink $link) => [
                'from' => $batches[$link->parent_id]->code,
                'to' => $batches[$link->child_id]->code,
                'kind' => $link->kind->value,
                'quantity' => $link->quantity,
            ])->values()->all(),
            'detail' => $this->detail($root, $main, $main ? $shares[$main->id] : null, $origins, $path),
            'privacy_note' => $disclosure->showsIdentities()
                ? __('Names are shown because you manage this workspace.')
                : __('Farms and people are shown by pseudonym.'),
        ];
    }

    /**
     * Up to SIBLINGS_PER_PARENT other outputs of each path batch, and how many more were left out.
     *
     * @return array{batches: Collection<string, Batch>, hidden: array<string, int>}
     */
    protected function siblings(Collection $pathIds): array
    {
        $ids = $pathIds->all();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $rows = DB::select(
            "select child_id, parent_id, rank, total from (
                select l.child_id, l.parent_id,
                    row_number() over (partition by l.parent_id order by l.child_id) as rank,
                    count(*) over (partition by l.parent_id) as total
                from batch_links l
                where l.parent_id in ({$placeholders}) and l.child_id not in ({$placeholders})
            ) ranked
            where rank <= ?",
            [...$ids, ...$ids, self::SIBLINGS_PER_PARENT]
        );

        $batches = Batch::whereIn('id', array_column($rows, 'child_id'))->get()->keyBy('id');
        $hidden = [];

        foreach ($rows as $row) {
            if ((int) $row->rank === self::SIBLINGS_PER_PARENT && $row->total > $row->rank) {
                $hidden[$row->child_id] = (int) $row->total - (int) $row->rank;
            }
        }

        return ['batches' => $batches, 'hidden' => $hidden];
    }

    /**
     * @return Collection<string, Origin>
     */
    protected function origins(Collection $batches): Collection
    {
        return Origin::withoutGlobalScope('geojson')
            ->select('origins.*')
            ->selectRaw('ST_Y(ST_Centroid(geometry)) as latitude, ST_X(ST_Centroid(geometry)) as longitude')
            ->whereIn('id', $batches->pluck('origin_id')->filter()->unique())
            ->with('actor.identity')
            ->get()
            ->keyBy('id');
    }

    protected function stages(Collection $batches, Collection $links, Batch $root, Collection $shares, array $hidden, Collection $origins): array
    {
        $linkKinds = $links->groupBy(fn (BatchLink $link) => $batches[$link->child_id]->stage)
            ->map(fn (Collection $group) => $group->first()->kind->value);

        return collect(self::STAGES)
            ->map(function (string $stage) use ($batches, $linkKinds, $root, $shares, $hidden, $origins) {
                $nodes = $batches->where('stage', $stage)
                    ->sortBy([fn ($a, $b) => $shares->has($b->id) <=> $shares->has($a->id), ['code', 'asc']])
                    ->map(fn (Batch $batch) => $this->node($batch, $root, $shares, $hidden, $origins))
                    ->values();

                if ($nodes->isEmpty()) {
                    return null;
                }

                $suffix = $stage === 'harvest'
                    ? $batches->where('stage', $stage)->min('produced_at')?->isoFormat('ddd D MMM')
                    : $linkKinds[$stage] ?? null;

                return [
                    'stage' => $stage,
                    'label' => collect([str($stage)->headline()->toString(), $suffix])->filter()->implode(' · '),
                    'nodes' => $nodes->all(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function node(Batch $batch, Batch $root, Collection $shares, array $hidden, Collection $origins): array
    {
        $amount = Quantity::format($batch->quantity, $batch->unit);
        $inputs = $batch->inputs_count ?? 0;

        [$title, $lines] = match ($batch->kind) {
            BatchKind::HARVEST => [$this->originName($origins[$batch->origin_id] ?? null), [$amount]],
            BatchKind::LOT => [
                __('Lot :code', ['code' => $batch->code]),
                array_values(array_filter([
                    $amount.' · '.trans_choice(':count input|:count inputs', $inputs),
                    $batch->custody_model ? str($batch->custody_model->value)->headline()->ucfirst()->toString() : null,
                ])),
            ],
            BatchKind::GRADED => [__('Grade :grade · :amount', ['grade' => $batch->grade, 'amount' => $amount]), []],
            BatchKind::CRATE => [
                collect([$amount, $this->pieces($batch)])->filter()->implode(' · '),
                [__('Packed :date', ['date' => $batch->produced_at->isoFormat('ddd D MMM')])],
            ],
        };

        return array_filter([
            'code' => $batch->code,
            'stage' => $batch->stage,
            'quantity' => $batch->quantity,
            'unit' => $batch->unit,
            'title' => $title,
            'lines' => $lines,
            'occurred_at' => $batch->produced_at->toIso8601String(),
            'custody_model' => $batch->custody_model?->value,
            'on_path' => $shares->has($batch->id),
            'selected' => $batch->id === $root->id,
            'share' => $shares[$batch->id] ?? null,
            'group_count' => $hidden[$batch->id] ?? null,
        ], fn ($value, $key) => $key !== 'group_count' || $value !== null, ARRAY_FILTER_USE_BOTH);
    }

    protected function detail(Batch $root, ?Batch $main, ?float $share, Collection $origins, Collection $path): array
    {
        $origin = $main ? $origins[$main->origin_id] ?? null : null;
        $actor = $origin?->actor;
        $commodity = $root->commodity?->name;

        return [
            'commodity_label' => collect([$commodity, $root->grade ? __('Grade :grade', ['grade' => $root->grade]) : null])->filter()->implode(' · '),
            'origin' => $origin ? $this->originName($origin).' · '.$origin->code : '',
            'location' => $origin && $origin->latitude !== null
                ? sprintf('%.4f, %.4f', $origin->latitude, $origin->longitude)
                : '',
            'producer' => $actor
                ? collect([
                    $this->disclosure->showsIdentities() ? ($actor->identity?->legal_name ?? $actor->pseudonym) : $actor->pseudonym,
                    $actor->verification_status->value,
                ])->implode(' · ')
                : '',
            'inspector' => $this->disclosure->showsIdentities() ? $this->inspector($path) : null,
            'share' => $share !== null && $main
                ? __(':percent% traces to :code', ['percent' => round($share * 100, 1), 'code' => $main->code])
                : '',
        ];
    }

    /**
     * Who recorded the grading on the path, if anyone did.
     */
    protected function inspector(Collection $path): ?string
    {
        $event = Event::query()
            ->where('type', 'lot.graded')
            ->whereIn('id', $path->where('kind', BatchKind::GRADED)->pluck('created_by_event_id'))
            ->whereNotNull('actor_id')
            ->with('actor')
            ->latest('occurred_at')
            ->first();

        return $event?->actor?->fullname;
    }

    protected function originName(?Origin $origin): string
    {
        if (! $origin) {
            return __('Unknown origin');
        }

        return $this->disclosure->showsIdentities() ? $origin->name : ($origin->actor?->pseudonym ?? $origin->code);
    }

    protected function pieces(Batch $batch): ?string
    {
        $commodity = $batch->commodity;

        if (! $commodity?->pieces_per_unit || $batch->unit !== $commodity->unit || ! $commodity->piece_name) {
            return null;
        }

        $count = (int) round($batch->quantity * $commodity->pieces_per_unit);

        return $count.' '.str($commodity->piece_name)->plural($count);
    }
}
