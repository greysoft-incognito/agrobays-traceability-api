<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Access\Models\PublicCode;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Enums\EventFlag;
use App\Core\Genealogy\Enums\LinkKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;

/**
 * Packing splits a graded batch into labelled crates.
 */
class CratesPackedProjector extends Projector
{
    protected ?Batch $input = null;

    public function inspect(ProjectionContext $context): void
    {
        $payload = $context->payload;
        $taken = $this->quantityOf($payload['input']['quantity']);
        $unit = $payload['input']['quantity']['unit'];

        $this->input = $this->batch($payload['input']['batch_code'], 'input.batch_code');
        $this->checkAvailable($context, $this->input, $taken, $unit);

        foreach ($payload['crates'] as $index => $crate) {
            $this->ensureNewCode($context, $crate['code'], "crates.{$index}.code");
        }

        $packed = collect($payload['crates'])->sum(fn ($crate) => $this->quantityOf($crate['quantity']));

        if (! $this->same($packed, $taken)) {
            $context->flag(EventFlag::QUANTITY_MISMATCH, __('Crates hold :packed, but :taken was taken from :code.', [
                'packed' => $this->amount($packed, $unit),
                'taken' => $this->amount($taken, $unit),
                'code' => $this->input->code,
            ]));
        }
    }

    public function apply(ProjectionContext $context): void
    {
        $crates = [];

        foreach ($context->payload['crates'] as $crate) {
            $batch = $this->putBatch($context, BatchKind::CRATE, [
                'code' => $crate['code'],
                'commodity_type_id' => $this->input->commodity_type_id,
                'custody_model' => $this->input->custody_model,
                'grade' => $this->input->grade,
                'quantity' => $this->quantityOf($crate['quantity']),
                'unit' => $crate['quantity']['unit'],
            ]);

            PublicCode::firstOrCreate(['code' => $batch->code, 'tenant_id' => $batch->tenant_id], ['batch_id' => $batch->id]);
            $this->link($context, $this->input, $batch, LinkKind::SPLIT, $this->quantityOf($crate['quantity']), $crate['quantity']['unit']);
            $crates[] = $batch;
        }

        $this->touch($context, $this->input, ...$crates);
    }

    public function createdCodes(array $payload): array
    {
        return array_column($payload['crates'], 'code');
    }

    public function summary(array $payload): string
    {
        $codes = array_column($payload['crates'], 'code');

        return __('Packed :count from :code (:range)', [
            'count' => trans_choice(':count crate|:count crates', count($codes)),
            'code' => $payload['input']['batch_code'],
            'range' => count($codes) > 1 ? reset($codes).' to '.end($codes) : $codes[0],
        ]);
    }
}
