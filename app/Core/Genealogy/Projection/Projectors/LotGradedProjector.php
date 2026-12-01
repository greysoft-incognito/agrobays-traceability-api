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
 * Grading transforms one input into graded outputs, with any loss stated separately.
 */
class LotGradedProjector extends Projector
{
    protected ?Batch $input = null;

    public function inspect(ProjectionContext $context): void
    {
        $payload = $context->payload;
        $taken = $this->quantityOf($payload['input']['quantity']);
        $unit = $payload['input']['quantity']['unit'];

        $this->input = $this->batch($payload['input']['batch_code'], 'input.batch_code');
        $this->checkAvailable($context, $this->input, $taken, $unit);

        foreach ($payload['outputs'] as $index => $output) {
            $this->ensureNewCode($context, $output['batch_code'], "outputs.{$index}.batch_code");
        }

        $this->checkBalance($context, $taken, $unit);
        $this->checkGrades($context);
        $this->checkFacts($context, FactSubject::BATCH);
    }

    public function apply(ProjectionContext $context): void
    {
        $outputs = [];

        foreach ($context->payload['outputs'] as $output) {
            $batch = $this->putBatch($context, BatchKind::GRADED, [
                'code' => $output['batch_code'],
                'commodity_type_id' => $this->input->commodity_type_id,
                'custody_model' => $this->input->custody_model,
                'grade' => $output['grade'],
                'quantity' => $this->quantityOf($output['quantity']),
                'unit' => $output['quantity']['unit'],
            ]);

            $this->link($context, $this->input, $batch, LinkKind::TRANSFORM, $this->quantityOf($output['quantity']), $output['quantity']['unit']);
            $outputs[] = $batch;
        }

        $this->touch($context, $this->input, ...$outputs);
        $this->recordFacts($context, FactSubject::BATCH, $this->input->id);
    }

    public function createdCodes(array $payload): array
    {
        return array_column($payload['outputs'], 'batch_code');
    }

    public function summary(array $payload): string
    {
        $outputs = collect($payload['outputs'])
            ->map(fn ($output) => $this->amount($this->quantityOf($output['quantity']), $output['quantity']['unit']).' '.$output['grade'])
            ->implode(', ');

        return __('Graded :code into :outputs', ['code' => $payload['input']['batch_code'], 'outputs' => $outputs]);
    }

    /**
     * Outputs plus loss should add up to what was taken from the input.
     */
    protected function checkBalance(ProjectionContext $context, float $taken, string $unit): void
    {
        $parts = collect($context->payload['outputs'])->pluck('quantity');

        if ($loss = $context->payload['loss'] ?? null) {
            $parts->push($loss['quantity']);
        }

        if ($parts->contains(fn ($part) => $part['unit'] !== $unit)) {
            $context->flag(EventFlag::UNIT_MISMATCH, __('Outputs and loss must use the input unit, :unit.', ['unit' => $unit]));

            return;
        }

        $accounted = $parts->sum(fn ($part) => $this->quantityOf($part));

        if (! $this->same($accounted, $taken)) {
            $context->flag(EventFlag::MASS_BALANCE_MISMATCH, __('Outputs and loss add up to :accounted, but :taken went in.', [
                'accounted' => $this->amount($accounted, $unit),
                'taken' => $this->amount($taken, $unit),
            ]));
        }
    }

    protected function checkGrades(ProjectionContext $context): void
    {
        $grades = $this->input->commodity?->grades;

        if (! $grades || $grades->isEmpty()) {
            return;
        }

        foreach ($context->payload['outputs'] as $output) {
            if (! $grades->contains($output['grade'])) {
                $context->flag(EventFlag::UNKNOWN_GRADE, __(':grade is not a grade of :commodity.', [
                    'grade' => $output['grade'],
                    'commodity' => $this->input->commodity->name,
                ]));
            }
        }
    }
}
