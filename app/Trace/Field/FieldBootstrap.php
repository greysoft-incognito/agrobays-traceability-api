<?php

namespace App\Trace\Field;

use App\Core\Capture\DeviceCodeAllocator;
use App\Core\Capture\Models\DeviceCodeRange;
use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\Models\DictionaryKey;
use App\Core\Dictionary\Models\Fact;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Registry\Enums\ActorType;
use App\Core\Registry\Enums\VerificationStatus;
use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\CommodityType;
use App\Core\Registry\Models\Origin;
use App\Core\Support\Quantity;
use App\Core\Tenancy\Models\Tenant;
use App\Support\RuntimeLimits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a field device caches: reference data, open batches, suggested tasks and its code
 * blocks. With `since`, origins and batches are limited to what changed after that cursor.
 * Origins and batches are each capped at the configured field download limit.
 */
class FieldBootstrap
{
    public const MAX_TASKS = 20;

    public const MAX_BUYERS = 200;

    public const MAX_DICTIONARY = 300;

    public function __construct(protected DeviceCodeAllocator $codes) {}

    public function build(Tenant $tenant, ?int $userId, string $deviceId, ?CarbonImmutable $since, bool $showsIdentities): array
    {
        $cursor = now()->toImmutable();
        $batches = $this->batches($since);

        return [
            'actor' => $userId ? Actor::with(['site', 'user'])->where('user_id', $userId)->first() : null,
            'commodity' => $this->commodity($tenant),
            'dictionary' => DictionaryKey::query()->orderBy('key')->limit(self::MAX_DICTIONARY)->get()
                ->map(fn (DictionaryKey $key) => $this->dictionaryKey($key))
                ->all(),
            'origins' => $this->origins($since, $showsIdentities),
            'batches' => $batches->map(fn (Batch $batch) => $this->batch($batch))->values()->all(),
            'tasks' => $since ? [] : $this->tasks($batches),
            'buyers' => $this->buyers($showsIdentities),
            'vehicles' => [],
            'label_ranges' => collect($this->codes->stock($deviceId, $userId))
                ->map(fn (DeviceCodeRange $range) => ['prefix' => $range->prefix, 'from' => $range->first, 'to' => $range->last, 'width' => $range->width])
                ->all(),
            'cursor' => $cursor->toIso8601String(),
        ];
    }

    /**
     * A dictionary key with what the field app needs to draw its input.
     */
    protected function dictionaryKey(DictionaryKey $key): array
    {
        return [
            'key' => $key->key,
            'label' => $key->label,
            'group' => $key->group,
            'value_type' => $key->value_type->value,
            'unit' => $key->unit,
            'options' => $key->options->values()->all(),
            'subjects' => $key->subjects->values()->all(),
            'help' => $key->help,
        ];
    }

    protected function commodity(Tenant $tenant): ?array
    {
        $commodity = CommodityType::query()
            ->orderByRaw('key = ? desc', [(string) $tenant->settings->get('commodity')])
            ->orderBy('key')
            ->first();

        return $commodity ? [
            'key' => $commodity->key,
            'name' => $commodity->name,
            'unit' => $commodity->unit,
            'pieces_per_unit' => $commodity->pieces_per_unit,
            'piece_name' => $commodity->piece_name,
            'grades' => $commodity->grades->values()->all(),
        ] : null;
    }

    /**
     * Origins with their current facts. The field app uses the origin code as its id.
     */
    protected function origins(?CarbonImmutable $since, bool $showsIdentities): array
    {
        $origins = Origin::query()
            ->with('actor.identity')
            ->when($since, fn ($query) => $query->where('updated_at', '>', $since))
            ->orderBy('code')
            ->limit(RuntimeLimits::fieldDownload())
            ->get();

        $facts = Fact::query()
            ->where('subject_type', FactSubject::ORIGIN->value)
            ->whereIn('subject_id', $origins->pluck('id'))
            ->current()
            ->get()
            ->groupBy('subject_id');

        return $origins->map(fn (Origin $origin) => [
            'id' => $origin->code,
            'code' => $origin->code,
            'name' => $origin->name,
            'actor_name' => $showsIdentities ? ($origin->actor?->identity?->legal_name ?? $origin->actor?->pseudonym) : $origin->actor?->pseudonym,
            'kind' => $origin->kind->value,
            'geometry' => $this->points($origin->geometry, $origin->accuracy_m),
            'accuracy_m' => $origin->accuracy_m,
            'area_ha' => $origin->area_ha !== null ? (float) $origin->area_ha : null,
            'facts' => ($facts[$origin->id] ?? collect())
                ->mapWithKeys(fn (Fact $fact) => [str($fact->key)->after('origin.')->toString() => $fact->value])
                ->all(),
        ])->all();
    }

    /**
     * Open batches with what is left of them; with `since`, every batch an event touched after it.
     *
     * @return Collection<int, Batch>
     */
    protected function batches(?CarbonImmutable $since): Collection
    {
        return Batch::query()
            ->with(['commodity', 'origin', 'inputs.parent'])
            ->withSum('outputs', 'quantity')
            ->when(
                $since,
                fn (Builder $query) => $query->whereIn('id', DB::table('batch_events as be')
                    ->join('events as e', 'e.id', '=', 'be.event_id')
                    ->where('e.recorded_at', '>', $since)
                    ->select('be.batch_id')),
                fn (Builder $query) => $query
                    ->whereNull('dispatched_at')
                    ->whereRaw('batches.quantity - coalesce((select sum(l.quantity) from batch_links l where l.parent_id = batches.id), 0) > 0.0005'),
            )
            ->orderByDesc('produced_at')
            ->orderBy('code')
            ->limit(RuntimeLimits::fieldDownload())
            ->get();
    }

    protected function batch(Batch $batch): array
    {
        $remaining = max(0, round($batch->quantity - (float) $batch->outputs_sum_quantity, 3));

        return [
            'code' => $batch->code,
            'kind' => $batch->kind->value,
            'commodity' => $batch->commodity?->key,
            'quantity' => $remaining,
            'unit' => $batch->unit,
            'stage' => $batch->stage,
            'status' => match (true) {
                $batch->dispatched_at !== null => 'dispatched',
                $remaining <= 0 => 'consumed',
                default => 'open',
            },
            'origin_id' => $batch->origin?->code,
            'custody' => $batch->custody_model?->value,
            'grade' => $batch->grade,
            'parents' => $batch->inputs->map(fn ($link) => $link->parent?->code)->filter()->unique()->values()->all(),
            'meta' => (object) [],
            'created_at' => $batch->created_at->toIso8601String(),
            'updated_at' => $batch->updated_at->toIso8601String(),
        ];
    }

    /**
     * Work waiting at each stage: harvests to receive, lots to grade and graded lots to pack.
     */
    protected function tasks(Collection $batches): array
    {
        return $batches
            ->filter(fn (Batch $batch) => in_array($batch->kind, [BatchKind::HARVEST, BatchKind::LOT, BatchKind::GRADED], true))
            ->sortBy(fn (Batch $batch) => $batch->produced_at->toIso8601String())
            ->take(self::MAX_TASKS)
            ->values()
            ->map(function (Batch $batch, int $index) {
                $amount = Quantity::format(max(0, $batch->quantity - (float) $batch->outputs_sum_quantity), $batch->unit);

                [$kind, $title, $subtitle] = match ($batch->kind) {
                    BatchKind::HARVEST => ['receive', __('Receive :code', ['code' => $batch->code]), __(':amount from :origin', ['amount' => $amount, 'origin' => $batch->origin?->name ?? __('an unknown origin')])],
                    BatchKind::LOT => ['grade', __('Check and grade :code', ['code' => $batch->code]), $amount],
                    default => ['pack', __('Pack :code', ['code' => $batch->code]), collect([$amount, $batch->grade ? __('Grade :grade', ['grade' => $batch->grade]) : null])->filter()->implode(' · ')],
                };

                return [
                    'id' => "tsk_{$kind}_{$batch->code}",
                    'kind' => $kind,
                    'title' => $title,
                    'subtitle' => $subtitle,
                    'batch_code' => $batch->code,
                    'due_label' => null,
                    'position' => $index + 1,
                    'done' => 0,
                ];
            })
            ->all();
    }

    protected function buyers(bool $showsIdentities): array
    {
        return Actor::query()
            ->with('identity')
            ->whereJsonContains('roles', ActorType::BUYER->value)
            ->orderBy('code')
            ->limit(self::MAX_BUYERS)
            ->get()
            ->map(fn (Actor $actor) => [
                'id' => $actor->code,
                'name' => $showsIdentities ? ($actor->identity?->legal_name ?? $actor->pseudonym) : $actor->pseudonym,
                'kind' => __('Buyer'),
                'verified' => $actor->verification_status === VerificationStatus::VERIFIED,
            ])
            ->all();
    }

    /**
     * GeoJSON coordinates as the field app's points.
     *
     * @return array<int, array{latitude: float, longitude: float, accuracy: float|null}>
     */
    protected function points(?array $geometry, ?float $accuracy): array
    {
        $coordinates = match ($geometry['type'] ?? null) {
            'Point' => [$geometry['coordinates']],
            'Polygon' => $geometry['coordinates'][0] ?? [],
            default => [],
        };

        return array_map(fn (array $point) => ['latitude' => (float) $point[1], 'longitude' => (float) $point[0], 'accuracy' => $accuracy], $coordinates);
    }
}
