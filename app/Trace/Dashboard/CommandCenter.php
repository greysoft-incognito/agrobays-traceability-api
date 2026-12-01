<?php

namespace App\Trace\Dashboard;

use App\Core\Capture\Models\Event;
use App\Core\Capture\Models\FieldDevice;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Registry\Models\CommodityType;
use App\Core\Tenancy\Models\Tenant;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\ProfileValidator;
use App\Trace\Assurance\RequirementResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The workspace's week at a glance: what was collected, packed and certifiable, what still
 * waits on phones, how far the egg cycle got, what needs attention and the latest activity.
 * Run it inside the workspace's tenant context.
 */
class CommandCenter
{
    /**
     * Pack runs checked against the profile per request; crates from later runs stay unchecked.
     */
    public const MAX_PACK_RUNS = 100;

    public const MAX_ATTENTION = 8;

    public const ACTIVITY = 8;

    /**
     * Hours without contact after which a phone that still holds events counts as offline.
     */
    public const OFFLINE_AFTER_HOURS = 1;

    /**
     * Cycle steps in order, keyed by the event type that completes each one.
     */
    protected const STEPS = [
        'collected' => 'harvest.collected',
        'aggregated' => 'lot.received',
        'graded' => 'lot.graded',
        'packed' => 'crates.packed',
        'buyers' => 'dispatch.sent',
    ];

    protected const BALANCE_FLAGS = ['over_allocated', 'quantity_mismatch', 'mass_balance_mismatch'];

    protected CarbonImmutable $from;

    protected CarbonImmutable $to;

    public function __construct(protected ProfileValidator $validator) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Tenant $tenant, CarbonImmutable $day, ?ProfileDefinition $profile, bool $showsIdentities): array
    {
        $this->from = $day->startOfWeek();
        $this->to = $this->from->addWeek();

        $unit = $this->unit($tenant);
        $packRuns = $profile ? $this->packRuns($profile) : collect();
        $unsynced = $this->unsynced();

        return [
            'week' => ['start' => $this->from->toDateString(), 'end' => $this->from->addDays(5)->toDateString()],
            'stats' => [
                'collected' => $this->collected($unit),
                'packed' => $this->packed($unit),
                'ready' => $this->ready($packRuns),
                'unsynced' => $unsynced,
            ],
            'cycle' => $this->cycle($unsynced['events']),
            'attention' => $this->attention($packRuns, $showsIdentities),
            'activity' => $this->activity(),
        ];
    }

    protected function unit(Tenant $tenant): string
    {
        return CommodityType::query()
            ->orderByRaw('key = ? desc', [(string) $tenant->settings->get('commodity')])
            ->orderBy('key')
            ->value('unit') ?? 'crate';
    }

    /**
     * @return array{crates: int, farms: int, daily: array<int, int>}
     */
    protected function collected(string $unit): array
    {
        $harvests = $this->producedThisWeek(BatchKind::HARVEST)->where('unit', $unit);

        $daily = (clone $harvests)
            ->selectRaw('extract(isodow from produced_at at time zone ?)::int as day, sum(quantity) as total', [config('app.timezone')])
            ->groupBy('day')
            ->pluck('total', 'day');

        return [
            'crates' => (int) round((float) (clone $harvests)->sum('quantity')),
            'farms' => (clone $harvests)->distinct()->count('origin_id'),
            'daily' => array_map(fn (int $day) => (int) round((float) ($daily[$day] ?? 0)), range(1, 6)),
        ];
    }

    /**
     * @return array{crates: int, rejected: int, flagged: int}
     */
    protected function packed(string $unit): array
    {
        $rejects = (float) $this->producedThisWeek(BatchKind::GRADED)->where('unit', $unit)->where('grade', 'reject')->sum('quantity');

        $loss = (float) $this->eventsThisWeek()
            ->whereRaw($this->effectiveType().' = ?', ['lot.graded'])
            ->sum(DB::raw("coalesce((({$this->effectivePayload()})->'loss'->'quantity'->>'quantity')::numeric, 0)"));

        $flagged = $this->eventsThisWeek()
            ->where('status', 'flagged')
            ->whereRaw('exists (select 1 from jsonb_array_elements(events.flags) f where f->>\'flag\' in (?, ?, ?))', self::BALANCE_FLAGS)
            ->count();

        return [
            'crates' => $this->producedThisWeek(BatchKind::CRATE)->count(),
            'rejected' => (int) round($rejects + $loss),
            'flagged' => $flagged,
        ];
    }

    /**
     * Crates packed this week, one row per pack run, each checked through its first crate:
     * crates from one run share their lineage up to the run.
     *
     * @return Collection<int, array{crates: int, first: string, last: string, gaps: array<int, RequirementResult>}>
     */
    protected function packRuns(ProfileDefinition $profile): Collection
    {
        $runs = $this->producedThisWeek(BatchKind::CRATE)
            ->selectRaw('created_by_event_id, count(*) as crates, min(code) as first, max(code) as last')
            ->groupBy('created_by_event_id')
            ->orderBy('first')
            ->limit(self::MAX_PACK_RUNS)
            ->toBase()
            ->get();

        $crates = Batch::query()->whereIn('code', $runs->pluck('first'))->get()->keyBy('code');

        return $runs->map(fn (object $run) => [
            'crates' => (int) $run->crates,
            'first' => $run->first,
            'last' => $run->last,
            'gaps' => $this->validator->evaluate($crates[$run->first], $profile)->gaps(),
        ]);
    }

    /**
     * @return array{crates: int, of: int, with_gaps: int}
     */
    protected function ready(Collection $packRuns): array
    {
        return [
            'crates' => $packRuns->filter(fn (array $run) => ! $run['gaps'])->sum('crates'),
            'of' => $this->producedThisWeek(BatchKind::CRATE)->count(),
            'with_gaps' => $packRuns->filter(fn (array $run) => (bool) $run['gaps'])->sum('crates'),
        ];
    }

    /**
     * @return array{events: int, devices: int}
     */
    protected function unsynced(): array
    {
        return [
            'events' => (int) FieldDevice::query()->holdingEvents()->sum('queued'),
            'devices' => FieldDevice::query()->holdingEvents()->count(),
        ];
    }

    /**
     * @return array{status_label: string, steps: array<int, array{key: string, label: string, detail: string, state: string}>}
     */
    protected function cycle(int $unsynced): array
    {
        $done = $this->eventsThisWeek()
            ->selectRaw($this->effectiveType().' as step_type, count(*) as total, max(occurred_at) as latest')
            ->whereRaw($this->effectiveType().' in (?, ?, ?, ?, ?)', array_values(self::STEPS))
            ->groupBy('step_type')
            ->toBase()
            ->get()
            ->keyBy('step_type');

        $reached = collect(array_keys(self::STEPS))->filter(fn (string $key) => $done->has(self::STEPS[$key]))->keys()->last();
        $last = count(self::STEPS) - 1;

        $steps = collect(self::STEPS)->keys()->values()->map(function (string $key, int $index) use ($done, $reached, $last, $unsynced) {
            $row = $done->get(self::STEPS[$key]);
            $state = match (true) {
                $reached === null || $index > $reached => 'upcoming',
                $index < $reached || $index === $last => 'done',
                default => 'current',
            };

            return [
                'key' => $key,
                'label' => $this->stepLabel($key),
                'detail' => $row ? $this->stepDetail($key, CarbonImmutable::parse($row->latest), $unsynced) : $this->pendingDetail($key),
                'state' => $state,
            ];
        });

        return [
            'status_label' => $reached === null ? __('No activity yet this week') : $this->statusLabel(array_keys(self::STEPS)[$reached]),
            'steps' => $steps->all(),
        ];
    }

    protected function stepLabel(string $key): string
    {
        return match ($key) {
            'collected' => __('Collected'),
            'aggregated' => __('Aggregated'),
            'graded' => __('Checked and graded'),
            'packed' => __('Packed'),
            default => __('To buyers'),
        };
    }

    protected function statusLabel(string $key): string
    {
        return match ($key) {
            'collected' => __('Collection in progress'),
            'aggregated' => __('Aggregation in progress'),
            'graded' => __('Grading in progress'),
            'packed' => __('Packing in progress'),
            default => __('Dispatched to buyers'),
        };
    }

    protected function stepDetail(string $key, CarbonImmutable $latest, int $unsynced): string
    {
        $day = $latest->timezone(config('app.timezone'))->isoFormat('ddd');

        $what = match ($key) {
            'collected' => trans_choice(':count farm batch|:count farm batches', $this->producedThisWeek(BatchKind::HARVEST)->count()),
            'aggregated' => $this->lots(),
            'graded' => trans_choice(':count lot graded|:count lots graded', $this->producedThisWeek(BatchKind::GRADED)->distinct()->count('created_by_event_id')),
            'packed' => trans_choice(':count crate|:count crates', $this->producedThisWeek(BatchKind::CRATE)->count())
                .($unsynced ? ', '.__(':count unsynced', ['count' => $unsynced]) : ''),
            default => trans_choice(':count crate dispatched|:count crates dispatched', Batch::query()
                ->where('kind', BatchKind::CRATE)
                ->where('dispatched_at', '>=', $this->from)
                ->where('dispatched_at', '<', $this->to)
                ->count()),
        };

        return "{$day} · {$what}";
    }

    protected function lots(): string
    {
        $lots = $this->producedThisWeek(BatchKind::LOT);
        $count = (clone $lots)->count();

        return $count === 1
            ? __('lot :code', ['code' => $lots->value('code')])
            : trans_choice(':count lot|:count lots', $count);
    }

    protected function pendingDetail(string $key): string
    {
        return $key === 'buyers' ? __('Not dispatched yet') : __('Nothing recorded yet');
    }

    /**
     * Gaps that block certificates, balance breaches and offline phones, the most crates first.
     *
     * @return array<int, array{id: string, kind: string, title: string, detail: string, link: array{screen: string, ref: string}}>
     */
    protected function attention(Collection $packRuns, bool $showsIdentities): array
    {
        $gaps = $packRuns
            ->flatMap(fn (array $run) => collect($run['gaps'])->map(fn (RequirementResult $gap) => ['gap' => $gap, 'run' => $run]))
            ->groupBy(fn (array $item) => $this->gapKey($item['gap']))
            ->map(fn (Collection $items) => $this->gapItem($items, $showsIdentities))
            ->sortByDesc('crates')
            ->values();

        return $gaps
            ->map(fn (array $item) => collect($item)->except('crates')->all())
            ->concat($this->offlineDevices($showsIdentities))
            ->sortBy(fn (array $item) => array_search($item['kind'], ['unverified_actor', 'quantity_breach', 'device_offline', 'precision_gap'], true))
            ->take(self::MAX_ATTENTION)
            ->values()
            ->all();
    }

    protected function gapKey(RequirementResult $gap): string
    {
        return $gap->blocking ? "{$gap->blocking['kind']}:{$gap->blocking['ref']}" : "{$gap->key}:{$gap->subject}";
    }

    /**
     * @param  Collection<int, array{gap: RequirementResult, run: array}>  $items
     */
    protected function gapItem(Collection $items, bool $showsIdentities): array
    {
        /** @var RequirementResult $gap */
        $gap = $items->first()['gap'];
        $runs = $items->pluck('run');
        $crates = $runs->sum('crates');
        $range = $runs->count() === 1 ? ", {$runs->first()['first']} to {$runs->first()['last']}" : '';
        $blocks = trans_choice('Blocks certificates for :count crate|Blocks certificates for :count crates', $crates).$range;
        $label = $gap->blocking ? ($showsIdentities ? $gap->blocking['label'] : $gap->blocking['ref']) : $gap->subject;

        [$kind, $title, $detail, $link] = match (true) {
            $gap->blocking && $gap->blocking['kind'] === 'actor' => [
                'unverified_actor', __(':name is not verified', ['name' => $label]), $blocks, ['screen' => 'actor', 'ref' => $gap->blocking['ref']],
            ],
            $gap->key === 'links.balanced' => [
                'quantity_breach', __(':gap on :subject', ['gap' => $gap->gapLabel, 'subject' => $gap->subject]), $gap->fix, ['screen' => 'validation', 'ref' => $runs->first()['first']],
            ],
            $gap->blocking !== null => [
                'precision_gap', "{$gap->gapLabel}: {$label}", $blocks, ['screen' => 'origin', 'ref' => $gap->blocking['ref']],
            ],
            default => [
                'precision_gap', "{$gap->gapLabel}: {$label}", $blocks, ['screen' => 'validation', 'ref' => $runs->first()['first']],
            ],
        };

        return [
            'id' => 'gap:'.$this->gapKey($gap),
            'kind' => $kind,
            'title' => $title,
            'detail' => (string) $detail,
            'link' => $link,
            'crates' => $crates,
        ];
    }

    /**
     * @return Collection<int, array{id: string, kind: string, title: string, detail: string, link: array{screen: string, ref: string}}>
     */
    protected function offlineDevices(bool $showsIdentities): Collection
    {
        return FieldDevice::query()
            ->holdingEvents()
            ->where('last_seen_at', '<', now()->subHours(self::OFFLINE_AFTER_HOURS))
            ->with('user:id,firstname,lastname')
            ->orderBy('last_seen_at')
            ->limit(self::MAX_ATTENTION)
            ->get()
            ->map(fn (FieldDevice $device) => [
                'id' => 'device:'.$device->id,
                'kind' => 'device_offline',
                'title' => $showsIdentities && $device->user
                    ? __(':name\'s phone is offline', ['name' => $device->user->fullname])
                    : __('A field phone is offline'),
                'detail' => __('Since :time · :events queued', [
                    'time' => $device->last_seen_at->timezone(config('app.timezone'))->isoFormat('ddd HH:mm'),
                    'events' => trans_choice(':count event|:count events', $device->queued),
                ]),
                'link' => ['screen' => 'access', 'ref' => (string) $device->user_id],
            ]);
    }

    /**
     * @return EloquentCollection<int, Event>
     */
    protected function activity(): EloquentCollection
    {
        return $this->eventsThisWeek()
            ->select('events.*')
            ->addSelect(['batch_code' => Batch::query()
                ->select('code')
                ->whereColumn('created_by_event_id', 'events.id')
                ->orderBy('code')
                ->limit(1)])
            ->latest('occurred_at')
            ->latest('recorded_at')
            ->limit(self::ACTIVITY)
            ->get();
    }

    protected function producedThisWeek(BatchKind $kind): Builder
    {
        return Batch::query()
            ->where('kind', $kind)
            ->where('produced_at', '>=', $this->from)
            ->where('produced_at', '<', $this->to);
    }

    protected function eventsThisWeek(): Builder
    {
        return Event::query()
            ->current()
            ->where('occurred_at', '>=', $this->from)
            ->where('occurred_at', '<', $this->to);
    }

    /**
     * SQL for the type an event's data has: a correction carries its corrected type.
     */
    protected function effectiveType(): string
    {
        return "case when events.type = '".Event::CORRECTION."' then events.payload->>'corrected_type' else events.type end";
    }

    protected function effectivePayload(): string
    {
        return "case when events.type = '".Event::CORRECTION."' then events.payload->'corrected_payload' else events.payload end";
    }
}
