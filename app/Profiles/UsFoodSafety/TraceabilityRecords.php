<?php

namespace App\Profiles\UsFoodSafety;

use App\Trace\Assurance\LineageSnapshot;
use Carbon\CarbonImmutable;

/**
 * The FSMA 204 records for the traceability lot behind a batch: one row of key data elements per
 * critical tracking event, each with the elements it is missing.
 *
 * The traceability lot code (TLC) is assigned at initial packing, which is grading in this chain.
 * Packing graded goods into crates keeps that TLC.
 */
final class TraceabilityRecords
{
    public const HARVESTING = 'harvesting';

    public const RECEIVING = 'receiving';

    public const INITIAL_PACKING = 'initial_packing';

    public const SHIPPING = 'shipping';

    public const COLUMNS = [
        'traceability_lot_code',
        'cte',
        'event_date',
        'product_description',
        'quantity',
        'unit',
        'location',
        'tlc_source',
        'immediate_previous_source',
        'immediate_subsequent_recipient',
        'harvest_date',
        'reference_document_type',
        'reference_document_number',
        'batch_code',
        'missing',
    ];

    protected ?array $packing;

    protected LocationDescription $source;

    public function __construct(protected LineageSnapshot $snapshot)
    {
        $tlc = $this->lotCodes()[0] ?? null;

        $this->packing = $tlc ? collect($snapshot->eventsOfType('lot.graded'))
            ->first(fn (array $event) => in_array($tlc, array_column($event['payload']['outputs'] ?? [], 'batch_code'), true)) : null;
        $this->source = LocationDescription::ofSite($snapshot, $this->packing['site'] ?? null);
    }

    /**
     * Graded lots behind the root, or the root itself when it is graded. FSMA 204 expects one.
     *
     * @return array<int, string>
     */
    public function lotCodes(): array
    {
        $root = $this->snapshot->rootBatch();

        return $root['kind'] === 'graded' ? [$root['code']] : array_column($this->snapshot->ofKind('graded'), 'code');
    }

    public function lotCode(): ?string
    {
        return count($this->lotCodes()) === 1 ? $this->lotCodes()[0] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function packingEvent(): ?array
    {
        return $this->packing;
    }

    public function source(): LocationDescription
    {
        return $this->source;
    }

    /**
     * Every row, sorted by date and then by the order the events happen in.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(): array
    {
        $order = array_flip([self::HARVESTING, self::RECEIVING, self::INITIAL_PACKING, self::SHIPPING]);

        return collect([...$this->harvesting(), ...$this->receiving(), ...$this->initialPacking(), ...$this->shipping()])
            ->sortBy(fn (array $row) => [$row['event_date'], $order[$row['cte']], $row['batch_code']])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rowsOf(string $cte): array
    {
        return array_values(array_filter($this->rows(), fn (array $row) => $row['cte'] === $cte));
    }

    protected function harvesting(): array
    {
        $root = $this->snapshot->rootBatch();
        $harvests = $root['kind'] === 'harvest' ? [$root] : $this->snapshot->ofKind('harvest');

        return array_map(function (array $harvest) {
            $farm = LocationDescription::ofOrigin($this->snapshot, $harvest['origin']);
            $receipt = $this->receiptOf($harvest['code']);
            $recipient = $receipt ? LocationDescription::ofSite($this->snapshot, $receipt['site']) : null;

            return $this->row(self::HARVESTING, $harvest['collected_on'], $harvest, $farm, [
                'immediate_subsequent_recipient' => $recipient?->line(),
                'harvest_date' => $harvest['collected_on'],
                'reference_document_type' => __('Harvest record'),
                'reference_document_number' => $harvest['code'],
            ], [
                ...array_map(fn (string $part) => __('farm :part', ['part' => $part]), $farm->missing),
                ...($recipient?->line() ? [] : [__('immediate subsequent recipient')]),
            ]);
        }, $harvests);
    }

    protected function receiving(): array
    {
        return collect($this->snapshot->eventsOfType('lot.received'))
            ->filter(fn (array $event) => isset($this->snapshot->batches[$event['payload']['lot_code'] ?? '']))
            ->map(function (array $event) {
                $lot = $this->snapshot->batches[$event['payload']['lot_code']];
                $location = LocationDescription::ofSite($this->snapshot, $event['site']);
                $farms = collect($event['payload']['inputs'] ?? [])
                    ->map(fn (array $input) => $this->snapshot->batches[$input['batch_code']]['origin'] ?? null)
                    ->filter()
                    ->unique()
                    ->map(fn (string $origin) => LocationDescription::ofOrigin($this->snapshot, $origin)->line())
                    ->filter()
                    ->implode('; ');

                return $this->row(self::RECEIVING, $event['occurred_at'], $lot, $location, [
                    'immediate_previous_source' => $farms ?: null,
                    'reference_document_type' => __('Receiving record'),
                    'reference_document_number' => $lot['code'],
                ], [
                    ...array_map(fn (string $part) => __('receiving :part', ['part' => $part]), $location->missing),
                    ...($farms ? [] : [__('immediate previous source')]),
                ]);
            })
            ->values()
            ->all();
    }

    protected function initialPacking(): array
    {
        if (! $this->packing || ! $this->lotCode()) {
            return [];
        }

        $lot = $this->snapshot->batches[$this->lotCode()];
        $input = $this->snapshot->batches[$this->packing['payload']['input']['batch_code'] ?? ''] ?? null;
        $harvested = collect($this->snapshot->ofKind('harvest'))->pluck('collected_on')->filter()->sort()->first();

        return [$this->row(self::INITIAL_PACKING, $this->packing['occurred_at'], $lot, $this->source, [
            'immediate_previous_source' => $input ? $input['code'] : null,
            'harvest_date' => $harvested,
            'reference_document_type' => __('Grading record'),
            'reference_document_number' => $lot['code'],
        ], array_map(fn (string $part) => __('packing :part', ['part' => $part]), $this->source->missing))];
    }

    protected function shipping(): array
    {
        $tlc = $this->lotCode();

        return collect($this->snapshot->eventsOfType('dispatch.sent'))
            ->filter(fn (array $event) => array_intersect($event['batches'], array_keys($this->snapshot->batches)))
            ->map(function (array $event) use ($tlc) {
                $crates = array_values(array_intersect($event['batches'], array_keys($this->snapshot->batches)));
                $first = $this->snapshot->batches[$crates[0]];
                $from = LocationDescription::ofSite($this->snapshot, $event['site']);
                $destination = collect([$event['payload']['destination']['buyer_ref'] ?? null, $event['payload']['destination']['address'] ?? null])->filter()->implode(' · ');

                return $this->row(self::SHIPPING, $event['occurred_at'], [
                    ...$first,
                    'quantity' => collect($crates)->sum(fn (string $code) => $this->snapshot->batches[$code]['quantity']),
                    'code' => implode(' ', $crates),
                ], $from, [
                    'immediate_subsequent_recipient' => $destination ?: null,
                    'reference_document_type' => __('Dispatch note'),
                    'reference_document_number' => $event['payload']['dispatch_code'] ?? null,
                ], [
                    ...array_map(fn (string $part) => __('ship-from :part', ['part' => $part]), $from->missing),
                    ...($destination ? [] : [__('immediate subsequent recipient')]),
                    ...($tlc ? [] : [__('traceability lot code')]),
                ]);
            })
            ->values()
            ->all();
    }

    /**
     * The receiving event that took in a harvest.
     */
    protected function receiptOf(string $harvest): ?array
    {
        return collect($this->snapshot->eventsOfType('lot.received'))
            ->first(fn (array $event) => in_array($harvest, array_column($event['payload']['inputs'] ?? [], 'batch_code'), true));
    }

    protected function row(string $cte, ?string $date, array $batch, LocationDescription $location, array $values, array $missing): array
    {
        $product = collect([$batch['commodity'], $batch['grade'] ? __('Grade :grade', ['grade' => $batch['grade']]) : null])->filter()->implode(', ');

        return [
            'traceability_lot_code' => $this->lotCode(),
            'cte' => $cte,
            'event_date' => $date ? CarbonImmutable::parse($date)->toDateString() : null,
            'product_description' => $product ?: null,
            'quantity' => $batch['quantity'],
            'unit' => $batch['unit'],
            'location' => $location->line(),
            'tlc_source' => $this->source->line(),
            'immediate_previous_source' => null,
            'immediate_subsequent_recipient' => null,
            'harvest_date' => null,
            'reference_document_type' => null,
            'reference_document_number' => null,
            ...$values,
            'batch_code' => $batch['code'],
            'missing' => array_values(array_unique([...($date ? [] : [__('date')]), ...$missing])),
        ];
    }
}
