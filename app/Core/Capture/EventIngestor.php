<?php

namespace App\Core\Capture;

use App\Core\Capture\Models\Event;
use App\Core\Capture\Schemas\EventSchemaRegistry;
use App\Core\Genealogy\Enums\EventFlag;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;
use App\Core\Genealogy\Projection\ProjectorRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Validates an event against its published schema, stores it once, and projects it into the
 * genealogy in the same transaction. Replays of a stored id return the stored event.
 */
class EventIngestor
{
    public function __construct(
        protected EventSchemaRegistry $schemas,
        protected ProjectorRegistry $projectors,
    ) {}

    /**
     * @return array{0: Event, 1: bool} The event and whether it was created by this call.
     */
    public function ingest(array $envelope, ?int $actorId = null, ?string $deviceId = null): array
    {
        $this->validate($envelope);

        if ($stored = $this->replay($envelope)) {
            return [$stored, false];
        }

        try {
            return [DB::transaction(fn () => $this->store($envelope, $actorId, $deviceId)), true];
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException(__('An event with this id already exists.'));
        }
    }

    protected function store(array $envelope, ?int $actorId, ?string $deviceId): Event
    {
        $replaces = $this->replaced($envelope);
        $context = new ProjectionContext(
            $envelope['type'] === Event::CORRECTION ? $envelope['payload']['corrected_type'] : $envelope['type'],
            $envelope['type'] === Event::CORRECTION ? $envelope['payload']['corrected_payload'] : $envelope['payload'],
            $replaces,
            $actorId,
        );
        $projector = $this->projectors->for($context->type);

        $projector->inspect($context);
        $orphans = $this->orphans($context, $projector);

        $context->event = Event::create([
            'id' => $envelope['id'],
            'type' => $envelope['type'],
            'stage' => $envelope['stage'],
            'schema_version' => $envelope['schema_version'],
            'actor_id' => $actorId,
            'device_id' => $deviceId,
            'site_id' => $envelope['site_id'] ?? null,
            'occurred_at' => $envelope['occurred_at'],
            'payload' => $envelope['payload'],
            'supersedes' => $replaces?->id,
            'status' => $context->flags() ? 'flagged' : 'accepted',
            'flags' => $context->flags(),
        ]);

        if ($replaces) {
            $projector->revert($context);
        }

        $projector->apply($context);

        Batch::whereIn('id', $orphans['removable'])->delete();

        return $context->event;
    }

    protected function validate(array $envelope): void
    {
        $errors = $this->schemas->validateEnvelope($envelope);

        if (! $errors) {
            $errors = $this->schemas->validatePayload($envelope['type'], $envelope['schema_version'], $envelope['payload']);
            $errors = $this->prefix($errors, '/payload');
        }

        if (! $errors && $envelope['type'] === Event::CORRECTION) {
            $corrected = $envelope['payload']['corrected_type'];
            $version = $this->schemas->find($corrected)['version'];

            $errors = $this->prefix(
                $this->schemas->validatePayload($corrected, $version, $envelope['payload']['corrected_payload']),
                '/payload/corrected_payload'
            );
        }

        $stage = $this->schemas->find($envelope['type'] ?? '', $envelope['schema_version'] ?? null)['stage'] ?? null;

        if (! $errors && $stage && $stage !== $envelope['stage']) {
            $errors['/stage'] = [__(':type events belong to the :stage stage.', ['type' => $envelope['type'], 'stage' => $stage])];
        }

        if ($errors) {
            throw ValidationException::withMessages(collect($errors)
                ->mapWithKeys(fn ($messages, $pointer) => [$this->field($pointer) => $messages])
                ->all());
        }
    }

    /**
     * The already stored event for a resent id, or a conflict when the id was used for other data.
     */
    protected function replay(array $envelope): ?Event
    {
        $stored = Event::find($envelope['id']);

        if (! $stored) {
            return null;
        }

        if ($stored->type !== $envelope['type'] || $stored->payload_hash !== hash('sha256', json_encode($envelope['payload']))) {
            throw new ConflictHttpException(__('Event :id was already recorded with different data.', ['id' => $envelope['id']]));
        }

        return $stored;
    }

    /**
     * The event a correction replaces, checked to be current and of the same kind.
     */
    protected function replaced(array $envelope): ?Event
    {
        $id = $envelope['supersedes'] ?? null;

        if (! $id) {
            if ($envelope['type'] === Event::CORRECTION) {
                $this->reject('supersedes', __('A correction must name the event it replaces.'));
            }

            return null;
        }

        $target = Event::whereKey($id)->lockForUpdate()->first()
            ?? $this->reject('supersedes', __('The event being replaced does not exist.'));

        if ($target->supersededBy()->exists()) {
            $this->reject('supersedes', __('That event was already corrected. Correct the latest version instead.'));
        }

        $type = $envelope['type'] === Event::CORRECTION ? $envelope['payload']['corrected_type'] : $envelope['type'];

        if ($target->effectiveType() !== $type) {
            $this->reject('supersedes', __('A :type event cannot replace a :target event.', ['type' => $type, 'target' => $target->effectiveType()]));
        }

        return $target;
    }

    /**
     * Batches the replaced event created that the correction drops. Unused ones are removed;
     * ones that already feed other batches are kept and flagged.
     *
     * @return array{removable: array<int, string>}
     */
    protected function orphans(ProjectionContext $context, Projector $projector): array
    {
        if (! $context->replaces) {
            return ['removable' => []];
        }

        $dropped = Batch::where('created_by_event_id', $context->replacedId())
            ->whereNotIn('code', $projector->createdCodes($context->payload))
            ->withExists('outputs')
            ->get();

        $kept = $dropped->filter(fn (Batch $batch) => $batch->outputs_exists);

        foreach ($kept as $batch) {
            $context->flag(EventFlag::ORPHANED_BATCH, __(':code is no longer produced by this event but already moved on.', ['code' => $batch->code]));
        }

        return ['removable' => $dropped->diff($kept)->pluck('id')->all()];
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @return array<string, array<int, string>>
     */
    protected function prefix(array $errors, string $prefix): array
    {
        return collect($errors)->mapWithKeys(fn ($messages, $pointer) => [$prefix.($pointer === '/' ? '' : $pointer) => $messages])->all();
    }

    /**
     * "/payload/inputs/0/batch_code" becomes "payload.inputs.0.batch_code".
     */
    protected function field(string $pointer): string
    {
        return trim(str_replace('/', '.', $pointer), '.') ?: 'event';
    }

    protected function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
