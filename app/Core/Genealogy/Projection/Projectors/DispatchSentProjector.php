<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Enums\EventFlag;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;

/**
 * Crates leave on a dispatch. Custody changes; the genealogy does not.
 */
class DispatchSentProjector extends Projector
{
    /**
     * @var array<int, Batch>
     */
    protected array $crates = [];

    public function inspect(ProjectionContext $context): void
    {
        $replaced = $context->replaces?->effectivePayload()['dispatch_code'] ?? null;

        foreach ($context->payload['crate_codes'] as $index => $code) {
            $crate = $this->batch($code, "crate_codes.{$index}", BatchKind::CRATE);

            if ($crate->dispatch_code && $crate->dispatch_code !== $replaced) {
                $context->flag(EventFlag::ALREADY_DISPATCHED, __(':code already left on :dispatch.', [
                    'code' => $code,
                    'dispatch' => $crate->dispatch_code,
                ]));
            }

            $this->crates[] = $crate;
        }
    }

    public function apply(ProjectionContext $context): void
    {
        $payload = $context->payload;

        foreach ($this->crates as $crate) {
            $crate->update([
                'dispatch_code' => $payload['dispatch_code'],
                'dispatched_at' => $context->event->occurred_at,
                'holder_ref' => $payload['destination']['buyer_ref'] ?? $crate->holder_ref,
            ]);
        }

        $this->touch($context, ...$this->crates);
    }

    public function revert(ProjectionContext $context): void
    {
        parent::revert($context);

        Batch::where('dispatch_code', $context->replaces->effectivePayload()['dispatch_code'])
            ->update(['dispatch_code' => null, 'dispatched_at' => null, 'holder_ref' => null]);
    }

    public function summary(array $payload): string
    {
        return __('Dispatched :count on :code', [
            'count' => trans_choice(':count crate|:count crates', count($payload['crate_codes'])),
            'code' => $payload['dispatch_code'],
        ]);
    }
}
