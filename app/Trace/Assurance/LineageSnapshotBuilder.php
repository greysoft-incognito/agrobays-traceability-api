<?php

namespace App\Trace\Assurance;

use App\Core\Capture\Models\Event;
use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\Models\Fact;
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
 * Reads a batch's upstream lineage from the genealogy into a LineageSnapshot. Each part is read
 * up to a limit; a part with more rows is cut there and named in the snapshot's `truncated`.
 */
class LineageSnapshotBuilder
{
    public const MAX_ANCESTORS = 200;

    public const MAX_FLAGGED_EVENTS = 50;

    public const MAX_EVENTS = 500;

    public const MAX_FACTS = 1000;

    public function __construct(protected GenealogyQuery $query) {}

    public function build(Batch $root): LineageSnapshot
    {
        $truncated = [];
        $ancestors = $this->within($this->query->reach($root, TraceDirection::BACKWARD, self::MAX_ANCESTORS + 1), self::MAX_ANCESTORS, 'batches', $truncated);
        $shares = $ancestors->mapWithKeys(fn (TraceStep $step) => [$step->batch->id => $step->share])->put($root->id, 1.0);
        $path = $ancestors->map->batch->push($root)->keyBy('id');

        (new EloquentCollection($path->values()))->load(['commodity', 'createdBy']);

        $origins = $this->origins($path);
        $events = $this->currentEvents($path, $truncated);
        $sites = $this->sites($path->map(fn (Batch $batch) => $batch->createdBy?->site_id)
            ->merge($events->pluck('site_id'))
            ->filter()
            ->unique()
            ->values()
            ->all());
        $actors = $origins->map->actor->filter()->unique('id');

        return new LineageSnapshot(
            root: $root->code,
            batches: $path->sortBy(fn (Batch $batch) => $batch->produced_at->toIso8601String().$batch->code)
                ->mapWithKeys(fn (Batch $batch) => [$batch->code => $this->batch($batch, $shares[$batch->id], $origins, $sites)])
                ->all(),
            links: $this->links($path),
            origins: $origins->mapWithKeys(fn (Origin $origin) => [$origin->code => $this->origin($origin)])->sortKeys()->all(),
            actors: $actors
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
            flags: $this->flags($path, $truncated),
            events: $this->events($events, $sites),
            sites: $sites->mapWithKeys(fn (Site $site) => [$site->code => [
                'code' => $site->code,
                'name' => $site->name,
                'kind' => $site->kind->value,
            ]])->sortKeys()->all(),
            facts: $this->facts([
                FactSubject::ACTOR->value => $actors->pluck('code', 'id'),
                FactSubject::ORIGIN->value => $origins->pluck('code', 'id'),
                FactSubject::BATCH->value => $path->map->code,
                FactSubject::SITE->value => $sites->pluck('code', 'id'),
            ], $truncated),
            truncated: $truncated,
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
            'site' => $this->siteOf($event?->site_id, $sites)?->name,
        ];
    }

    protected function siteOf(?string $ref, Collection $sites): ?Site
    {
        return $ref ? $sites->first(fn (Site $site) => in_array($ref, [$site->code, $site->id], true)) : null;
    }

    /**
     * @return Collection<string, Origin>
     */
    protected function origins(Collection $path): Collection
    {
        return Origin::withoutGlobalScope('geojson')
            ->select('origins.*')
            ->selectRaw('ST_Y(ST_Centroid(geometry)) as latitude, ST_X(ST_Centroid(geometry)) as longitude')
            ->selectRaw('ST_AsGeoJSON(geometry, 7) as geometry_geojson')
            ->selectRaw("case when geometrytype(geometry) in ('POLYGON', 'MULTIPOLYGON') then round((ST_Area(geometry::geography) / 10000)::numeric, 4) end as area_ha")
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
            'geometry' => $origin->geometry,
            'area_ha' => $origin->area_ha,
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
    protected function flags(Collection $path, array &$truncated): array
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
            ->limit(self::MAX_FLAGGED_EVENTS + 1)
            ->get();

        return $this->within($rows, self::MAX_FLAGGED_EVENTS, 'flags', $truncated)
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

    /**
     * Current events that made, or drew from, a batch on the path, oldest first.
     *
     * @return EloquentCollection<int, Event>
     */
    protected function currentEvents(Collection $path, array &$truncated): EloquentCollection
    {
        $ids = DB::table('batch_events as be')
            ->join('events as e', 'e.id', '=', 'be.event_id')
            ->whereIn('be.batch_id', $path->keys())
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('events as newer')->whereColumn('newer.supersedes', 'e.id'))
            ->groupBy('e.id', 'e.occurred_at')
            ->orderBy('e.occurred_at')
            ->orderBy('e.id')
            ->limit(self::MAX_EVENTS + 1)
            ->pluck('e.id');

        return Event::whereIn('id', $this->within($ids, self::MAX_EVENTS, 'events', $truncated))->orderBy('occurred_at')->orderBy('id')->get();
    }

    /**
     * Each event with its effective type and payload, and the codes of every batch it touched.
     */
    protected function events(EloquentCollection $events, Collection $sites): array
    {
        $touched = DB::table('batch_events as be')
            ->join('batches as b', 'b.id', '=', 'be.batch_id')
            ->whereIn('be.event_id', $events->modelKeys())
            ->orderBy('b.code')
            ->get(['be.event_id', 'b.code'])
            ->groupBy('event_id');

        return $events
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'type' => $event->effectiveType(),
                'stage' => $event->stage,
                'occurred_at' => $event->occurred_at->toIso8601String(),
                'site' => $this->siteOf($event->site_id, $sites)?->code,
                'batches' => $touched->get($event->id, collect())->pluck('code')->values()->all(),
                'payload' => $event->effectivePayload(),
            ])
            ->values()
            ->all();
    }

    /**
     * Current facts about the subjects on the path, given as subject type => [id => code].
     *
     * @param  array<string, Collection<string, string>>  $subjects
     */
    protected function facts(array $subjects, array &$truncated): array
    {
        $subjects = array_filter($subjects, fn (Collection $codes) => $codes->isNotEmpty());

        if (! $subjects) {
            return [];
        }

        $facts = Fact::query()
            ->current()
            ->where(function ($query) use ($subjects) {
                foreach ($subjects as $type => $codes) {
                    $query->orWhere(fn ($about) => $about->where('subject_type', $type)->whereIn('subject_id', $codes->keys()));
                }
            })
            ->orderBy('subject_type')
            ->orderBy('key')
            ->limit(self::MAX_FACTS + 1)
            ->get();

        return $this->within($facts, self::MAX_FACTS, 'facts', $truncated)
            ->map(fn (Fact $fact) => [
                'subject' => $fact->subject_type->value,
                'ref' => $subjects[$fact->subject_type->value][$fact->subject_id],
                'key' => $fact->key,
                'value' => $fact->value,
                'unit' => $fact->unit,
                'evidence' => $fact->evidence_file_id !== null,
                'recorded_at' => $fact->recorded_at->toIso8601String(),
            ])
            ->sortBy(fn (array $fact) => [$fact['subject'], $fact['ref'], $fact['key']])
            ->values()
            ->all();
    }

    /**
     * The first `$limit` rows of a read that asked for one more, noting `$part` when it got it.
     *
     * @template T of Collection
     *
     * @param  T  $rows
     * @return T
     */
    protected function within(Collection $rows, int $limit, string $part, array &$truncated): Collection
    {
        if ($rows->count() > $limit) {
            $truncated[] = $part;
        }

        return $rows->take($limit);
    }
}
