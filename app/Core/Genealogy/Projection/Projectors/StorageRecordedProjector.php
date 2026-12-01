<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;

class StorageRecordedProjector extends Projector
{
    protected ?Batch $batch = null;

    public function inspect(ProjectionContext $context): void
    {
        $this->batch = $this->batch($context->payload['batch_code'], 'batch_code');
        $this->checkFacts($context, FactSubject::BATCH);
    }

    public function apply(ProjectionContext $context): void
    {
        $this->touch($context, $this->batch);
        $this->recordFacts($context, FactSubject::BATCH, $this->batch->id);
    }

    public function summary(array $payload): string
    {
        $temperature = isset($payload['temperature_c']) ? " ({$payload['temperature_c']} °C)" : '';

        return __('Stored :code at :location', ['code' => $payload['batch_code'], 'location' => $payload['location']]).$temperature;
    }
}
