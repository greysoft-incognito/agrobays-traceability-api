<?php

namespace App\Profiles\UsFoodSafety;

use App\Profiles\Rules\LinksBalanced;
use App\Profiles\Rules\OriginExists;
use App\Profiles\UsFoodSafety\Rules\KeyDataElementsRecorded;
use App\Profiles\UsFoodSafety\Rules\LotCodeAssigned;
use App\Profiles\UsFoodSafety\Rules\OnFoodTraceabilityList;
use App\Trace\Assurance\Contracts\DeclaresDictionaryKeys;
use App\Trace\Assurance\Contracts\IssuesPackage;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\LineageSnapshot;
use Carbon\CarbonImmutable;

/**
 * Export to the US under the FDA Food Traceability Rule, 21 CFR Part 1 Subpart S (FSMA section
 * 204). Issues the traceability records for one lot as an electronic sortable spreadsheet, kept
 * by the client and produced to FDA on request.
 */
class UsFoodSafetyV1 implements DeclaresDictionaryKeys, IssuesPackage, ProfileDefinition
{
    /**
     * Where each rule comes from in 21 CFR Part 1 Subpart S.
     */
    public const SOURCES = [
        'food.on_traceability_list' => '21 CFR 1.1300: the rule applies to foods on the Food Traceability List.',
        'origin.exists' => '21 CFR 1.1325(a): location description of the farm where the food was harvested.',
        'tlc.assigned' => '21 CFR 1.1320: a traceability lot code is assigned at initial packing, first land-based receiving or transformation, with its TLC source. 21 CFR 1.1310: location description.',
        'kde.harvesting' => '21 CFR 1.1325(a): commodity, quantity and unit, farm location, harvest date, immediate subsequent recipient, reference document.',
        'kde.receiving' => '21 CFR 1.1330(a) and 1.1345: quantity and unit, location received, immediate previous source, date received, reference document.',
        'kde.initial_packing' => '21 CFR 1.1330: TLC assigned, product description, quantity and unit, packing location (TLC source), date of packing, harvest date, reference document.',
        'kde.shipping' => '21 CFR 1.1340: TLC, quantity and unit, product description, ship-from location, immediate subsequent recipient, TLC source, date shipped, reference document.',
        'links.balanced' => '21 CFR 1.1340 and 1.1345: quantities shipped and received must be recorded; they must reconcile through the lot.',
    ];

    /**
     * Interpretations a compliance advisor must confirm before a client relies on this profile.
     */
    public const ADVISOR_REVIEW = [
        'Compliance date: FDA extended the compliance date to 20 July 2028. Confirm the date and any later changes.',
        'Grading is treated as initial packing, where the TLC is assigned. Packing graded eggs into crates keeps that TLC rather than being a transformation with a new one.',
        'A farm with no street address is located by its plot coordinates. Confirm this is an acceptable location description.',
        'The traceability record itself (harvest, receiving, grading record, dispatch note) is cited as the reference document. Confirm this satisfies the reference document KDE.',
        'Producer business names appear in the records because the rule requires the farm location description. Documents are readable by buyers in the workspace, so limit downloads to those who produce records to FDA.',
        'Exemptions (for example small shell egg producers, 21 CFR 1.1305) are not assessed. Cooling before initial packing and the traceability plan (21 CFR 1.1315) are out of scope.',
    ];

    public function slug(): string
    {
        return 'us-food-safety';
    }

    public function name(): string
    {
        return 'US Food Safety';
    }

    public function version(): string
    {
        return '1.0';
    }

    public function description(): string
    {
        return __('Lot codes and key data captured at each tracking event. Output is a sortable records spreadsheet.');
    }

    public function contract(): array
    {
        return [
            'identity' => 'Foods on the FDA Food Traceability List sold into the US, under 21 CFR Part 1 Subpart S (FSMA section 204).',
            'minimum_data' => 'One traceability lot code with its source location; key data elements at harvesting, receiving, initial packing and shipping, including a location description (name, address, phone) for every place.',
            'rules' => array_keys(self::SOURCES),
            'output' => 'Electronic sortable spreadsheet (CSV) of the traceability records for the lot, plus a PDF summary and a JSON package with a content hash.',
            'submission' => 'None proactively. Records are kept and produced to FDA within 24 hours of a request.',
            'sources' => self::SOURCES,
            'advisor_review' => self::ADVISOR_REVIEW,
        ];
    }

    public function requirements(): array
    {
        return [
            new OnFoodTraceabilityList,
            new OriginExists,
            new LotCodeAssigned,
            new KeyDataElementsRecorded(TraceabilityRecords::HARVESTING, __('Harvesting records complete')),
            new KeyDataElementsRecorded(TraceabilityRecords::RECEIVING, __('Receiving records complete')),
            new KeyDataElementsRecorded(TraceabilityRecords::INITIAL_PACKING, __('Initial packing record complete')),
            new KeyDataElementsRecorded(TraceabilityRecords::SHIPPING, __('Shipping records complete'), required: false),
            new LinksBalanced,
        ];
    }

    public function dictionaryKeys(): array
    {
        $group = 'us_food_safety';

        return [
            ['key' => LocationDescription::ADDRESS, 'label' => 'Physical address', 'group' => $group, 'value_type' => 'string', 'subjects' => ['site', 'origin'], 'help' => 'Street address of the location. A farm without one is located by its coordinates.'],
            ['key' => LocationDescription::PHONE, 'label' => 'Phone number', 'group' => $group, 'value_type' => 'string', 'subjects' => ['site', 'origin'], 'help' => 'Contact phone for the location, with country code.'],
            ['key' => LocationDescription::BUSINESS, 'label' => 'Business name', 'group' => $group, 'value_type' => 'string', 'subjects' => ['site'], 'help' => 'Business operating the site, when different from the site name.'],
        ];
    }

    public function documentType(): string
    {
        return 'traceability_records';
    }

    public function documentLabel(): string
    {
        return __('Traceability records');
    }

    public function numberPrefix(): string
    {
        return 'FTR';
    }

    public function documentFields(LineageSnapshot $snapshot): array
    {
        $records = new TraceabilityRecords($snapshot);
        $rows = collect($records->rows());
        $root = $snapshot->rootBatch();
        $dates = $rows->pluck('event_date')->filter()->sort()->values();

        return collect([
            [__('Traceability lot code'), $records->lotCode(), true],
            [__('Product'), $rows->firstWhere('cte', TraceabilityRecords::INITIAL_PACKING)['product_description'] ?? $root['commodity']],
            [$root['kind'] === 'crate' ? __('Crate code') : __('Batch code'), $root['code'], true],
            [__('Lot code source'), $records->source()->line()],
            [__('Tracking events'), $rows->countBy('cte')->map(fn (int $count, string $cte) => str_replace('_', ' ', $cte)." ({$count})")->implode(', ')],
            [__('Period'), $dates->isEmpty() ? null : collect([$dates->first(), $dates->last()])->unique()->map(fn (string $date) => CarbonImmutable::parse($date)->isoFormat('D MMM YYYY'))->implode(__(' to '))],
            [__('Submission'), __('Kept on record. Produce the CSV to FDA within 24 hours of a request.')],
        ])
            ->filter(fn (array $field) => filled($field[1]))
            ->map(fn (array $field) => array_filter(['label' => $field[0], 'value' => $field[1], 'mono' => $field[2] ?? null], fn ($value) => $value !== null))
            ->values()
            ->all();
    }

    public function package(LineageSnapshot $snapshot): array
    {
        return [
            'traceability_lot_code' => (new TraceabilityRecords($snapshot))->lotCode(),
            'columns' => array_values(array_diff(TraceabilityRecords::COLUMNS, ['missing'])),
            'records' => array_map(
                fn (array $row) => array_diff_key($row, ['missing' => true]),
                (new TraceabilityRecords($snapshot))->rows(),
            ),
        ];
    }

    public function packageFormats(): array
    {
        return ['csv' => 'text/csv'];
    }

    /**
     * The records as CSV, one row per tracking event, sorted by date.
     */
    public function renderPackage(array $content, string $format): string
    {
        $columns = $content['package']['columns'];
        $stream = fopen('php://temp', 'r+');

        fputcsv($stream, $columns, escape: '');

        foreach ($content['package']['records'] as $record) {
            fputcsv($stream, array_map(fn (string $column) => $record[$column] ?? '', $columns), escape: '');
        }

        rewind($stream);

        return stream_get_contents($stream);
    }
}
