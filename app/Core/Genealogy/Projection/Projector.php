<?php

namespace App\Core\Genealogy\Projection;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\FactRecorder;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Enums\EventFlag;
use App\Core\Genealogy\Enums\LinkKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Models\BatchLink;
use App\Core\Support\Quantity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns one event type into batches, links and facts. `inspect` runs before the event is stored
 * and either rejects it or flags it; `apply` and `revert` change the projection afterwards.
 */
abstract class Projector
{
    public const TOLERANCE = 0.0005;

    public function __construct(protected FactRecorder $facts) {}

    abstract public function inspect(ProjectionContext $context): void;

    abstract public function apply(ProjectionContext $context): void;

    /**
     * A one-line description of the event built from its payload.
     */
    abstract public function summary(array $payload): string;

    /**
     * Codes of the batches this payload creates.
     *
     * @return array<int, string>
     */
    public function createdCodes(array $payload): array
    {
        return [];
    }

    /**
     * Undo what the replaced event added, ready for its correction to be applied.
     */
    public function revert(ProjectionContext $context): void
    {
        BatchLink::where('event_id', $context->replacedId())->delete();
        DB::table('batch_events')->where('event_id', $context->replacedId())->delete();
    }

    /**
     * Find a batch by code for update, or reject the event.
     */
    protected function batch(string $code, string $field, ?BatchKind $kind = null): Batch
    {
        $batch = Batch::where('code', $code)->lockForUpdate()->first();

        if (! $batch) {
            $this->reject($field, __('No batch with code :code exists in this workspace.', ['code' => $code]));
        }

        if ($kind && $batch->kind !== $kind) {
            $this->reject($field, __(':code is a :actual batch, not a :expected.', [
                'code' => $code,
                'actual' => $batch->kind->value,
                'expected' => $kind->value,
            ]));
        }

        return $batch;
    }

    /**
     * Reject a code that another event already uses. Codes created by the replaced event are reusable.
     */
    protected function ensureNewCode(ProjectionContext $context, string $code, string $field): void
    {
        $taken = Batch::where('code', $code)
            ->when($context->replacedId(), fn ($query, $id) => $query->where('created_by_event_id', '<>', $id))
            ->exists();

        if ($taken) {
            $this->reject($field, __('A batch with code :code already exists.', ['code' => $code]));
        }
    }

    /**
     * Flag a draw from a batch that exceeds what is left of it or uses another unit.
     */
    protected function checkAvailable(ProjectionContext $context, Batch $batch, float $quantity, string $unit): void
    {
        if ($unit !== $batch->unit) {
            $context->flag(EventFlag::UNIT_MISMATCH, __(':code is counted in :expected, not :actual.', [
                'code' => $batch->code,
                'expected' => $batch->unit,
                'actual' => $unit,
            ]));

            return;
        }

        $remaining = $batch->quantity - $batch->allocated($context->replacedId());

        if ($quantity - $remaining > self::TOLERANCE) {
            $context->flag(EventFlag::OVER_ALLOCATED, __('Takes :quantity from :code, which has :remaining left.', [
                'quantity' => $this->amount($quantity, $unit),
                'code' => $batch->code,
                'remaining' => $this->amount(max($remaining, 0), $unit),
            ]));
        }
    }

    /**
     * Flag facts the data dictionary refuses; they stay in the payload but are not recorded.
     */
    protected function checkFacts(ProjectionContext $context, FactSubject $subject): void
    {
        foreach ($context->payload['facts'] ?? [] as $index => $fact) {
            $problem = $this->facts->problem($subject, $fact);

            if ($problem) {
                $context->skipFact($index);
                $context->flag(EventFlag::FACT_REJECTED, "{$fact['key']}: {$problem['message']}");
            }
        }
    }

    protected function recordFacts(ProjectionContext $context, FactSubject $subject, string $subjectId): void
    {
        foreach ($context->payload['facts'] ?? [] as $index => $fact) {
            if (! $context->skipsFact($index)) {
                $this->facts->record($subject, $subjectId, $fact, $context->event->actor_id, $context->event->id);
            }
        }
    }

    /**
     * Create a batch, or rewrite the one the replaced event created under the same code.
     */
    protected function putBatch(ProjectionContext $context, BatchKind $kind, array $attributes): Batch
    {
        $attributes = [
            ...$attributes,
            'kind' => $kind,
            'stage' => $kind->stage(),
            'produced_at' => $context->event->occurred_at,
            'created_by_event_id' => $context->event->id,
        ];

        $existing = $context->replaces
            ? Batch::where('code', $attributes['code'])->where('created_by_event_id', $context->replacedId())->first()
            : null;

        if ($existing) {
            $existing->update($attributes);

            return $existing;
        }

        return Batch::create($attributes);
    }

    protected function link(ProjectionContext $context, Batch $parent, Batch $child, LinkKind $kind, float $quantity, string $unit): void
    {
        BatchLink::create([
            'parent_id' => $parent->id,
            'child_id' => $child->id,
            'kind' => $kind,
            'quantity' => $quantity,
            'unit' => $unit,
            'event_id' => $context->event->id,
        ]);
    }

    /**
     * Index the event under each batch it involves.
     */
    protected function touch(ProjectionContext $context, Batch ...$batches): void
    {
        DB::table('batch_events')->insertOrIgnore(collect($batches)->map(fn (Batch $batch) => [
            'tenant_id' => $batch->tenant_id,
            'batch_id' => $batch->id,
            'event_id' => $context->event->id,
            'occurred_at' => $context->event->occurred_at,
        ])->all());
    }

    protected function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages(["payload.{$field}" => $message]);
    }

    protected function amount(float $quantity, string $unit): string
    {
        return Quantity::format($quantity, $unit);
    }

    protected function same(float $a, float $b): bool
    {
        return abs($a - $b) <= self::TOLERANCE;
    }

    /**
     * @param  array{quantity: float|int, unit: string}  $quantity
     */
    protected function quantityOf(array $quantity): float
    {
        return (float) $quantity['quantity'];
    }
}
