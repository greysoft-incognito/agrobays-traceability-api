<?php

namespace App\Console\Pilot;

use App\Core\Capture\EventIngestor;
use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Models\Batch;
use App\Core\Registry\ActorRegistry;
use App\Core\Registry\Enums\VerificationStatus;
use App\Core\Registry\Models\Origin;
use App\Core\Registry\OriginRegistry;
use App\Core\Support\CodeSequence;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\ProfileValidator;
use Carbon\CarbonImmutable;

/**
 * Plays one week of the egg cycle through the real ingestor: daily collections from a few
 * farms, receiving, grading with hygiene checks, packing, and a Saturday dispatch. Then checks
 * every crate the way the pilot's success test does: it must trace to a farm and a collection
 * date, and meet the workspace profile. Run it inside a transaction that is rolled back.
 */
class PilotRehearsal
{
    public const FARMS = 5;

    public const DAYS = 6;

    public const DEVICE = 'pilot-rehearsal';

    /**
     * @var array<int, string>
     */
    protected array $crates = [];

    protected int $events = 0;

    public function __construct(
        protected EventIngestor $ingestor,
        protected ActorRegistry $actors,
        protected OriginRegistry $origins,
        protected CodeSequence $codes,
        protected ProfileValidator $validator,
    ) {}

    /**
     * @return array{events: int, flagged: int, crates: int, traced: int, met: int, problems: array<int, string>}
     */
    public function run(ProfileDefinition $profile, string $commodity): array
    {
        $farms = $this->farms();
        $monday = now()->toImmutable()->startOfWeek()->subWeek()->setTime(7, 0);

        for ($day = 0; $day < self::DAYS; $day++) {
            $this->day($monday->addDays($day), $farms, $commodity, $day);
        }

        $this->dispatch($monday->addDays(self::DAYS - 1)->setTime(14, 0));

        return $this->check($profile);
    }

    /**
     * @return array<int, Origin>
     */
    protected function farms(): array
    {
        return array_map(function (int $index) {
            $actor = $this->actors->register(['type' => 'producer', 'legal_name' => "Rehearsal farm {$index}"]);
            $actor->update(['verification_status' => VerificationStatus::VERIFIED]);

            return $this->origins->register([
                'actor_id' => $actor->id,
                'name' => "Rehearsal farm {$index}",
                'kind' => 'facility',
                'geometry' => ['type' => 'Point', 'coordinates' => [7.40 + $index / 100, 10.50 + $index / 100]],
                'accuracy_m' => 8,
                'capture_method' => 'gps',
            ]);
        }, range(1, self::FARMS));
    }

    /**
     * @param  array<int, Origin>  $farms
     */
    protected function day(CarbonImmutable $morning, array $farms, string $commodity, int $day): void
    {
        $inputs = [];

        foreach ($farms as $index => $farm) {
            $code = $this->codes->next('H');
            $crates = 6 + ($index + $day) % 5;
            $inputs[] = ['batch_code' => $code, 'quantity' => $this->crates($crates)];

            $this->record('harvest.collected', 'harvest', $morning->addMinutes($index * 20), [
                'batch_code' => $code,
                'origin_code' => $farm->code,
                'commodity' => $commodity,
                'quantity' => $this->crates($crates),
                'collected_on' => $morning->toDateString(),
            ]);
        }

        $total = array_sum(array_map(fn ($input) => $input['quantity']['quantity'], $inputs));
        $lot = $this->codes->next('AG');
        $graded = $this->codes->next('G').'-A';

        $this->record('lot.received', 'aggregation', $morning->setTime(11, 0), [
            'lot_code' => $lot,
            'inputs' => $inputs,
            'custody_model' => 'segregated',
        ]);

        $this->record('lot.graded', 'processing', $morning->setTime(13, 0), [
            'input' => ['batch_code' => $lot, 'quantity' => $this->crates($total)],
            'outputs' => [['batch_code' => $graded, 'grade' => 'A', 'quantity' => $this->crates($total - 1)]],
            'loss' => ['quantity' => $this->crates(1), 'reason' => 'breakage'],
            'facts' => [
                ['key' => 'hygiene.shell_clean', 'value' => true],
                ['key' => 'hygiene.cracks_checked', 'value' => true],
            ],
        ]);

        $crates = array_map(fn () => $this->codes->next('AB'), range(1, $total - 1));
        $this->crates = [...$this->crates, ...$crates];

        $this->record('crates.packed', 'distribution', $morning->setTime(15, 0), [
            'input' => ['batch_code' => $graded, 'quantity' => $this->crates(count($crates))],
            'crates' => array_map(fn ($code) => ['code' => $code, 'quantity' => $this->crates(1)], $crates),
        ]);
    }

    protected function dispatch(CarbonImmutable $at): void
    {
        $this->record('dispatch.sent', 'distribution', $at, [
            'dispatch_code' => $this->codes->next('DS'),
            'crate_codes' => $this->crates,
            'destination' => ['buyer_ref' => 'rehearsal-buyer', 'address' => null],
        ]);
    }

    protected function check(ProfileDefinition $profile): array
    {
        $traced = 0;
        $met = 0;
        $problems = [];

        foreach (Batch::whereIn('code', $this->crates)->orderBy('code')->lazy() as $crate) {
            $evaluation = $this->validator->evaluate($crate, $profile);
            $harvest = $evaluation->snapshot->mainHarvest();

            if ($harvest && $harvest['origin'] && $harvest['collected_on']) {
                $traced++;
            } else {
                $problems[] = __(':code does not trace to a farm and collection date.', ['code' => $crate->code]);
            }

            if ($evaluation->status()->value === 'met') {
                $met++;
            } else {
                $problems[] = "{$crate->code}: {$evaluation->summary()}";
            }
        }

        return [
            'events' => $this->events,
            'flagged' => Event::where('device_id', self::DEVICE)->where('status', 'flagged')->count(),
            'crates' => count($this->crates),
            'traced' => $traced,
            'met' => $met,
            'problems' => $problems,
        ];
    }

    protected function record(string $type, string $stage, CarbonImmutable $at, array $payload): void
    {
        $this->ingestor->ingest([
            'id' => (string) str()->uuid7(),
            'type' => $type,
            'stage' => $stage,
            'schema_version' => 1,
            'occurred_at' => $at->toIso8601String(),
            'payload' => $payload,
        ], null, self::DEVICE);

        $this->events++;
    }

    protected function crates(float $quantity): array
    {
        return ['quantity' => $quantity, 'unit' => 'crate'];
    }
}
