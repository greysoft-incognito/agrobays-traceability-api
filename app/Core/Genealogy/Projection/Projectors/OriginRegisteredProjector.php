<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\FactRecorder;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;
use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Origin;
use App\Core\Registry\OriginRegistry;

/**
 * A farm or plot registered in the field becomes an origin under the code the device chose.
 * It belongs to the named producer, or else to the actor of the person who captured it.
 */
class OriginRegisteredProjector extends Projector
{
    protected ?Actor $owner = null;

    public function __construct(FactRecorder $facts, protected OriginRegistry $origins)
    {
        parent::__construct($facts);
    }

    public function inspect(ProjectionContext $context): void
    {
        $payload = $context->payload;
        $userId = $payload['producer_actor_id'] ?? $context->userId;

        $taken = Origin::withoutGlobalScope('geojson')
            ->where('code', $payload['origin_code'])
            ->when($context->replaces, fn ($query) => $query->where('code', '<>', $context->replaces->effectivePayload()['origin_code'] ?? null))
            ->exists();

        if ($taken) {
            $this->reject('origin_code', __('An origin with code :code already exists.', ['code' => $payload['origin_code']]));
        }

        $this->owner = $userId ? Actor::where('user_id', $userId)->first() : null;

        if (! $this->owner) {
            $this->reject('producer_actor_id', __('No actor in this workspace owns this origin. Register the producer first.'));
        }

        $this->checkFacts($context, FactSubject::ORIGIN);
    }

    public function apply(ProjectionContext $context): void
    {
        $payload = $context->payload;
        $previous = $context->replaces
            ? Origin::withoutGlobalScope('geojson')->where('code', $context->replaces->effectivePayload()['origin_code'] ?? null)->first()
            : null;

        $attributes = [
            'actor_id' => $this->owner->id,
            'code' => $payload['origin_code'],
            'name' => $payload['name'],
            'kind' => $payload['kind'],
            'geometry' => $payload['geometry'],
            'accuracy_m' => $payload['accuracy_m'] ?? null,
            'capture_method' => $payload['capture_method'],
        ];

        $origin = $previous
            ? tap($previous)->update($attributes)
            : $this->origins->register($attributes);

        $this->recordFacts($context, FactSubject::ORIGIN, $origin->id);
    }

    public function summary(array $payload): string
    {
        return __('Registered origin :code', ['code' => $payload['origin_code']]);
    }
}
