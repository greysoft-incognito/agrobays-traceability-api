<?php

namespace App\Trace\Assurance;

use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Models\BatchLink;
use App\Core\Registry\Models\Origin;
use App\Core\Registry\Models\Site;
use App\Core\Support\Quantity;
use App\Trace\Genealogy\GenealogyQuery;
use App\Trace\Genealogy\TraceDirection;
use App\Trace\Genealogy\TraceStep;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads a batch's upstream lineage from the genealogy into a LineageSnapshot.
 */
class LineageSnapshotBuilder
{
    public const MAX_ANCESTORS = 200;

    public const MAX_FLAGGED_EVENTS = 50;

    public function __construct(protected GenealogyQuery $query) {}

    public function build(Batch $root): LineageSnapshot
    {
        $ancestors = $this->query->reach($root, TraceDirection::BACKWARD, self::MAX_ANCESTORS);
        $shares = $ancestors->mapWithKeys(fn (TraceStep $step) => [$step->batch->id => $step->share])->put($root->id, 1.0);
        $path = $ancestors->map->batch->push($root)->keyBy('id');

        (new EloquentCollection($path->values()))->load(['commodity', 'createdBy']);

        $origins = $this->origins($path);
        $sites = $this->sites($path->map(fn (Batch $batch) => $batch->createdBy?->site_id)->filter()->unique()->values()->all());

        return new LineageSnapshot(
            root: $root->code,
            batches: $path->sortBy(fn (Batch $batch) => $batch->produced_at->toIso8601String().$batch->code)
                ->mapWithKeys(fn (Batch $batch) => [$batch->code => $this->batch($batch, $shares[$batch->id], $origins, $sites)])
                ->all(),
            links: $this->links($path),
            origins: $origins->mapWithKeys(fn (Origin $origin) => [$origin->code => $this->origin($origin)])->sortKeys()->all(),
            actors: $origins->map->actor->filter()->unique('id')
                ->mapWithKeys(fn ($actor) => [$actor->code => [
                    'code' => $actor->code,
                    'name' => $actor->identity?->legal_name ?? $actor->pseudonym,
                    'pseudonym' => $actor->pseudonym,
                    'status' => $actor->verification_status->value,
                    'verified_at' => $actor->verified_at?->toIso8601String(),
                    'registered_at' => $actor->created_at->toIso8601String(),
                ]])
                ->sortKeys()
                ->all(),
            flags: $this->flags($path),
        );
    }

    protected function batch(Batch $batch, float $share, Collection $origins, Collection $sites): array
    {
        $event = $batch->createdBy;
        $payload = $event?->effectivePayload() ?? [];

        return [
            'code' => $batch->code,
            'kind' => $batch->kind->value,
            'commodity' => $batch->commodity?->name,
            'grade' => $batch->grade,
            'quantity' => (float) $batch->quantity,
            'unit' => $batch->unit,
            'amount' => Quantity::format($batch->quantity, $batch->unit),
            'pieces' => $batch->commodity?->pieces($batch->quantity, $batch->unit),
            'produced_at' => $batch->produced_at->toIso8601String(),
            'share' => round($share, 6),
            'origin' => $batch->origin_id ? $origins->get($batch->origin_id)?->code : null,
            'collected_on' => $batch->kind === BatchKind::HARVEST ? $payload['collected_on'] ?? null : null,
            'site' => $event?->site_id ? $sites->first(fn (Site $site) => in_array($event->site_id, [$site->code, $site->id], true))?->name : null,
        ];
    }

    /**
     * @return Collection<string, Origin>
     */
    protected function origins(Collection $path): Collection
    {
        return Origin::withoutGlobalScope('geojson')
            ->select('origins.*')
            ->selectRaw('ST_Y(ST_Centroid(geometry)) as latitude, ST_X(ST_Centroid(geometry)) as longitude')
            ->whereIn('id', $path->pluck('origin_id')->filter()->unique()->values())
            ->with(['actor.identity', 'site'])
            ->get()
            ->keyBy('id');
    }

    protected function origin(Origin $origin): array
    {
        return [
            'code' => $origin->code,
            'name' => $origin->name,
            'kind' => $origin->kind->value,
            'site' => $origin->site?->name,
            'latitude' => $origin->latitude !== null ? round((float) $origin->latitude, 6) : null,
            'longitude' => $origin->longitude !== null ? round((float) $origin->longitude, 6) : null,
            'accuracy_m' => $origin->accuracy_m !== null ? (float) $origin->accuracy_m : null,
            'actor' => $origin->actor?->code,
        ];
    }

    /**
     * @return Collection<int, Site>
     */
    protected function sites(array $refs): Collection
    {
        return $refs ? Site::referencedBy($refs)->get() : collect();
    }

    protected function links(Collection $path): array
    {
        return BatchLink::whereIn('child_id', $path->keys())
            ->whereIn('parent_id', $path->keys())
            ->get()
            ->map(fn (BatchLink $link) => [
                'from' => $path[$link->parent_id]->code,
                'to' => $path[$link->child_id]->code,
                'kind' => $link->kind->value,
                'quantity' => (float) $link->quantity,
                'unit' => $link->unit,
            ])
            ->sortBy(fn (array $link) => [$link['to'], $link['from']])
            ->values()
            ->all();
    }

    /**
     * Flags on current events that made, or drew from, a batch on the path. Each is attributed
     * to the earliest path batch the event touched, preferring one it drew from over one it made.
     */
    protected function flags(Collection $path): array
    {
        $rows = DB::table('batch_events as be')
            ->join('events as e', 'e.id', '=', 'be.event_id')
            ->join('batches as b', 'b.id', '=', 'be.batch_id')
            ->whereIn('be.batch_id', $path->keys())
            ->whereRaw('jsonb_array_length(e.flags) > 0')
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('events as newer')->whereColumn('newer.supersedes', 'e.id'))
            ->selectRaw('distinct on (e.id) e.id, e.type, e.flags, b.code')
            ->orderBy('e.id')
            ->orderBy('b.produced_at')
            ->orderByRaw('b.created_by_event_id = e.id')
            ->orderBy('b.code')
            ->limit(self::MAX_FLAGGED_EVENTS)
            ->get();

        return $rows
            ->flatMap(fn ($row) => collect(json_decode($row->flags, true))->map(fn (array $flag) => [
                'event_id' => $row->id,
                'type' => $row->type,
                'flag' => $flag['flag'],
                'detail' => $flag['detail'],
                'subject' => $row->code,
            ]))
            ->values()
            ->all();
    }
}
