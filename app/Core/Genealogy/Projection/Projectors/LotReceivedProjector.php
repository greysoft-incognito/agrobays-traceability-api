<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Enums\EventFlag;
use App\Core\Genealogy\Enums\LinkKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;

/**
 * Batches received at a collection point merge into one lot.
 */
class LotReceivedProjector extends Projector
{
    /**
     * @var array<int, Batch>
     */
    protected array $inputs = [];

    public function inspect(ProjectionContext $context): void
    {
        $payload = $context->payload;

        $this->ensureNewCode($context, $payload['lot_code'], 'lot_code');

        foreach ($payload['inputs'] as $index => $input) {
            $batch = $this->batch($input['batch_code'], "inputs.{$index}.batch_code");

            $this->checkAvailable($context, $batch, $this->quantityOf($input['quantity']), $input['quantity']['unit']);
            $this->inputs[$index] = $batch;
        }

        $units = collect($payload['inputs'])->pluck('quantity.unit')->unique();

        if ($units->count() > 1) {
            $context->flag(EventFlag::UNIT_MISMATCH, __('Inputs use different units: :units.', ['units' => $units->implode(', ')]));
        }

        $this->checkFacts($context, FactSubject::BATCH);
    }

    public function apply(ProjectionContext $context): void
    {
        $payload = $context->payload;
        $first = $this->inputs[0];

        $lot = $this->putBatch($context, BatchKind::LOT, [
            'code' => $payload['lot_code'],
            'commodity_type_id' => $first->commodity_type_id,
            'custody_model' => $payload['custody_model'],
            'quantity' => collect($payload['inputs'])->sum(fn ($input) => $this->quantityOf($input['quantity'])),
            'unit' => $payload['inputs'][0]['quantity']['unit'],
        ]);

        foreach ($payload['inputs'] as $index => $input) {
            $this->link($context, $this->inputs[$index], $lot, LinkKind::MERGE, $this->quantityOf($input['quantity']), $input['quantity']['unit']);
        }

        $this->touch($context, $lot, ...$this->inputs);
        $this->recordFacts($context, FactSubject::BATCH, $lot->id);
    }

    public function createdCodes(array $payload): array
    {
        return [$payload['lot_code']];
    }

    public function summary(array $payload): string
    {
        $inputs = collect($payload['inputs']);

        return __('Received :amount from :count into lot :code', [
            'amount' => $this->amount($inputs->sum(fn ($input) => $this->quantityOf($input['quantity'])), $inputs[0]['quantity']['unit']),
            'count' => trans_choice(':count batch|:count batches', $inputs->count()),
            'code' => $payload['lot_code'],
        ]);
    }
}
