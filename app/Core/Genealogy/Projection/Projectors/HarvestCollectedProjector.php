<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;
use App\Core\Registry\Models\CommodityType;
use App\Core\Registry\Models\Origin;

/**
 * A harvest at one origin starts a root batch.
 */
class HarvestCollectedProjector extends Projector
{
    protected ?Origin $origin = null;

    protected ?CommodityType $commodity = null;

    public function inspect(ProjectionContext $context): void
    {
        $payload = $context->payload;

        $this->ensureNewCode($context, $payload['batch_code'], 'batch_code');

        $this->origin = Origin::withoutGlobalScope('geojson')->where('code', $payload['origin_code'])->first()
            ?? $this->reject('origin_code', __('No origin with code :code exists in this workspace.', ['code' => $payload['origin_code']]));

        $this->commodity = CommodityType::where('key', $payload['commodity'])->first()
            ?? $this->reject('commodity', __('Unknown commodity :key.', ['key' => $payload['commodity']]));

        $this->checkFacts($context, FactSubject::BATCH);
    }

    public function apply(ProjectionContext $context): void
    {
        $payload = $context->payload;

        $batch = $this->putBatch($context, BatchKind::HARVEST, [
            'code' => $payload['batch_code'],
            'origin_id' => $this->origin->id,
            'commodity_type_id' => $this->commodity->id,
            'quantity' => $this->quantityOf($payload['quantity']),
            'unit' => $payload['quantity']['unit'],
        ]);

        $this->touch($context, $batch);
        $this->recordFacts($context, FactSubject::BATCH, $batch->id);
    }

    public function createdCodes(array $payload): array
    {
        return [$payload['batch_code']];
    }

    public function summary(array $payload): string
    {
        return __('Collected :amount at :origin as :code', [
            'amount' => $this->amount($this->quantityOf($payload['quantity']), $payload['quantity']['unit']),
            'origin' => $payload['origin_code'],
            'code' => $payload['batch_code'],
        ]);
    }
}
