<?php

namespace App\Profiles\EuDeforestation;

use App\Profiles\EuDeforestation\Rules\CommodityInScope;
use App\Profiles\EuDeforestation\Rules\CountryOfProduction;
use App\Profiles\EuDeforestation\Rules\PlotGeolocation;
use App\Profiles\EuDeforestation\Rules\ProductionDate;
use App\Profiles\EuDeforestation\Traces\TracesAdapter;
use App\Profiles\Rules\ActorVerified;
use App\Profiles\Rules\FactWithEvidence;
use App\Profiles\Rules\LinksBalanced;
use App\Profiles\Rules\OriginExists;
use App\Profiles\Rules\ReadsOrigins;
use App\Trace\Assurance\Contracts\DeclaresDictionaryKeys;
use App\Trace\Assurance\Contracts\IssuesPackage;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\Contracts\SubmitsDocuments;
use App\Trace\Assurance\LineageSnapshot;
use Carbon\CarbonImmutable;

/**
 * Export to the EU under the deforestation regulation, Regulation (EU) 2023/1115 (EUDR). Issues
 * a due-diligence data package: the plots as GeoJSON plus the statement data, generated for the
 * operator to submit to the EU Information System by hand.
 */
class EuDeforestationV1 implements DeclaresDictionaryKeys, IssuesPackage, ProfileDefinition, SubmitsDocuments
{
    use ReadsOrigins;

    public const DEFORESTATION_FREE = 'eudr.deforestation_free';

    public const LEGAL_LAND_USE = 'eudr.legal_land_use';

    public const LEGALITY_DECLARATION = 'eudr.legality_declaration';

    /**
     * Where each rule comes from in Regulation (EU) 2023/1115.
     */
    public const SOURCES = [
        'commodity.in_scope' => 'Art. 1(1), Art. 2(1) and Annex I: cattle, cocoa, coffee, oil palm, rubber, soya and wood, and the products listed in Annex I.',
        'origin.exists' => 'Art. 9(1)(d): geolocation of all plots of land where the commodity was produced.',
        'plot.geolocation' => 'Art. 2(28): a point with at least six decimal digits, or a polygon for plots of more than four hectares (other than cattle).',
        'plot.country' => 'Art. 9(1)(b): country of production.',
        'harvest.production_date' => 'Art. 9(1)(c): date or time range of production. Art. 2(13): deforestation cut-off of 31 December 2020.',
        'plot.deforestation_free' => 'Art. 3(a) and Art. 2(13): produced on land not subject to deforestation after 31 December 2020; Art. 9(1)(g) and Art. 10: information supporting a negligible risk.',
        'plot.legal_land_use' => 'Art. 3(b) and Art. 2(40)(a): land use rights under the relevant legislation of the country of production.',
        'actor.legality_declaration' => 'Art. 3(b), Art. 2(40) and Art. 9(1)(h): produced in accordance with the relevant legislation of the country of production.',
        'actor.verified' => 'Art. 9(1)(e): name and contact details of the suppliers.',
        'links.balanced' => 'Art. 9(1)(a): quantity of the product. Quantities must reconcile from plot to lot.',
    ];

    /**
     * Interpretations a compliance advisor must confirm before a client relies on this profile.
     */
    public const ADVISOR_REVIEW = [
        'Plot size threshold: Art. 2(28) asks for a polygon for plots of more than four hectares. A plot of exactly 4 ha passes with a point.',
        'Production date: the cut-off in Art. 2(13) concerns the land, not the harvest. This profile also requires the production date to fall after 31 Dec 2020 and treats deforestation-free status as plot evidence.',
        'Evidence: the deforestation-free, land-rights and legality facts require an attached file. Whether that file is sufficient (satellite analysis, title, permit, declaration) is a judgement this profile does not make.',
        'HS headings: only the raw form of each relevant commodity is mapped. Derived products in Annex I need their own heading.',
        'GeoJSON properties follow the EU Information System guidance (ProducerCountry, ProductionPlace, Area). Confirm them against the current specification before submission.',
        'Application dates and simplifications have been amended since 2023. Confirm the obligations in force for the operator, including any simplified declaration for micro and small operators.',
        'Risk assessment and mitigation (Art. 10 and 11) and country benchmarking (Art. 29) are not performed. The package supports them; it does not replace them.',
    ];

    public function submissionPathway(): string
    {
        return TracesAdapter::PATHWAY;
    }

    public function slug(): string
    {
        return 'eu-deforestation';
    }

    public function name(): string
    {
        return 'EU Deforestation';
    }

    public function version(): string
    {
        return '1.0';
    }

    public function description(): string
    {
        return __('Plot geolocation, production date and legality evidence. Output is a GeoJSON due-diligence package.');
    }

    public function contract(): array
    {
        return [
            'identity' => 'Placing on, or export from, the EU market under Regulation (EU) 2023/1115 on deforestation-free products.',
            'minimum_data' => 'Relevant commodity; every plot geolocated (point up to 4 ha, polygon above), its country of production, deforestation-free and land-rights evidence; a legality declaration from every producer; production dates after 31 Dec 2020.',
            'rules' => array_keys(self::SOURCES),
            'output' => 'GeoJSON FeatureCollection of the plots with the due-diligence statement data, plus a PDF summary and a JSON package with a content hash.',
            'submission' => 'Generate-only. The operator submits the due-diligence statement with this GeoJSON in the EU Information System.',
            'sources' => self::SOURCES,
            'advisor_review' => self::ADVISOR_REVIEW,
        ];
    }

    public function requirements(): array
    {
        return [
            new CommodityInScope,
            new OriginExists,
            new PlotGeolocation,
            new CountryOfProduction,
            new ProductionDate,
            new FactWithEvidence('plot.deforestation_free', 'origin', self::DEFORESTATION_FREE, __('Plot not deforested after the cut-off'), 'No deforestation evidence', ':name (:code) has no deforestation-free evidence. Record :key as true with the land-use analysis attached.'),
            new FactWithEvidence('plot.legal_land_use', 'origin', self::LEGAL_LAND_USE, __('Right to use the land'), 'No land-rights evidence', ':name (:code) has no land-use rights evidence. Record :key as true with the title, lease or permit attached.'),
            new FactWithEvidence('actor.legality_declaration', 'actor', self::LEGALITY_DECLARATION, __('Producer legality declaration'), 'No legality declaration', ':name (:code) has not declared compliance with the laws of the country of production. Record :key as true with the signed declaration attached.'),
            new ActorVerified,
            new LinksBalanced,
        ];
    }

    public function dictionaryKeys(): array
    {
        $group = 'eu_deforestation';

        return [
            ['key' => CountryOfProduction::FACT, 'label' => 'Country of production', 'group' => $group, 'value_type' => 'string', 'subjects' => ['origin'], 'help' => 'Two-letter ISO 3166-1 code, e.g. NG.'],
            ['key' => PlotGeolocation::AREA_FACT, 'label' => 'Plot area', 'group' => $group, 'value_type' => 'number', 'unit' => 'ha', 'subjects' => ['origin'], 'help' => 'Needed when the plot is captured as a point. Above 4 ha, walk the boundary instead.'],
            ['key' => self::DEFORESTATION_FREE, 'label' => 'Not deforested after 31 Dec 2020', 'group' => $group, 'value_type' => 'boolean', 'subjects' => ['origin'], 'help' => 'Attach the land-use analysis or satellite check as evidence.'],
            ['key' => self::LEGAL_LAND_USE, 'label' => 'Right to use the land', 'group' => $group, 'value_type' => 'boolean', 'subjects' => ['origin'], 'help' => 'Attach the title, lease, customary-rights or permit document as evidence.'],
            ['key' => self::LEGALITY_DECLARATION, 'label' => 'Legality declaration signed', 'group' => $group, 'value_type' => 'boolean', 'subjects' => ['actor'], 'help' => 'Producer declares compliance with land, environmental, labour, human-rights, tax and trade laws of the country of production. Attach it as evidence.'],
        ];
    }

    public function documentType(): string
    {
        return 'due_diligence_package';
    }

    public function documentLabel(): string
    {
        return __('Due-diligence package');
    }

    public function numberPrefix(): string
    {
        return 'EDD';
    }

    public function documentFields(LineageSnapshot $snapshot): array
    {
        $statement = $this->statement($snapshot);
        $root = $snapshot->rootBatch();

        return collect([
            [__('Commodity'), $statement['commodity'] ? "{$statement['commodity']} · HS {$statement['hs_heading']}" : null],
            [$root['kind'] === 'crate' ? __('Crate code') : __('Batch code'), $root['code'], true],
            [__('Quantity'), $root['amount']],
            [__('Country of production'), implode(', ', $statement['countries_of_production'])],
            [__('Plots'), $this->plotSummary($statement['plots'])],
            [__('Production period'), $this->period($statement['production_from'], $statement['production_to'])],
            [__('Deforestation-free'), __('No deforestation after 31 Dec 2020, evidence on file for every plot')],
            [__('Submission'), __('Submit with the due-diligence statement in the EU Information System')],
        ])
            ->filter(fn (array $field) => filled($field[1]))
            ->map(fn (array $field) => array_filter(['label' => $field[0], 'value' => $field[1], 'mono' => $field[2] ?? null], fn ($value) => $value !== null))
            ->values()
            ->all();
    }

    /**
     * The plots as a GeoJSON FeatureCollection, with the statement data as a foreign member.
     * Plots are named by origin code, not by producer, so the package does not disclose who farms them.
     */
    public function package(LineageSnapshot $snapshot): array
    {
        $features = collect($this->origins($snapshot))
            ->map(fn (array $origin) => [
                'type' => 'Feature',
                'geometry' => $origin['geometry'],
                'properties' => array_filter([
                    'ProducerCountry' => CountryOfProduction::countryOf($snapshot, $origin),
                    'ProductionPlace' => $origin['code'],
                    'Area' => PlotGeolocation::areaOf($snapshot, $origin),
                ], fn ($value) => $value !== null),
            ])
            ->values()
            ->all();

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'due_diligence' => $this->statement($snapshot),
        ];
    }

    public function packageFormats(): array
    {
        return ['geojson' => 'application/geo+json'];
    }

    public function renderPackage(array $content, string $format): string
    {
        return json_encode($content['package'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * The statement data the operator enters with the GeoJSON (Art. 9(1)).
     */
    protected function statement(LineageSnapshot $snapshot): array
    {
        $root = $snapshot->rootBatch();
        $origins = $this->origins($snapshot);
        $dates = collect($this->harvests($snapshot))->pluck('collected_on')->filter()->sort()->values();

        return [
            'reference' => $root['code'],
            'commodity' => $root['commodity'],
            'hs_heading' => $root['commodity'] ? RelevantCommodities::hsHeading($root['commodity']) : null,
            'quantity' => $root['quantity'],
            'unit' => $root['unit'],
            'countries_of_production' => collect($origins)->map(fn (array $origin) => CountryOfProduction::countryOf($snapshot, $origin))->filter()->unique()->sort()->values()->all(),
            'production_from' => $dates->first(),
            'production_to' => $dates->last(),
            'plots' => collect($origins)->map(fn (array $origin) => [
                'code' => $origin['code'],
                'geometry_type' => $origin['geometry']['type'] ?? null,
                'area_ha' => PlotGeolocation::areaOf($snapshot, $origin),
            ])->all(),
            'deforestation_cut_off' => '2020-12-31',
        ];
    }

    protected function plotSummary(array $plots): ?string
    {
        if (! $plots) {
            return null;
        }

        $polygons = collect($plots)->whereIn('geometry_type', ['Polygon', 'MultiPolygon'])->count();

        return trans_choice(':count plot|:count plots', count($plots)).' · '.__(':points point, :polygons polygon', [
            'points' => count($plots) - $polygons,
            'polygons' => $polygons,
        ]);
    }

    protected function period(?string $from, ?string $to): ?string
    {
        if (! $from) {
            return null;
        }

        $format = fn (string $date) => CarbonImmutable::parse($date)->isoFormat('D MMM YYYY');

        return $from === $to ? $format($from) : __(':from to :to', ['from' => $format($from), 'to' => $format($to)]);
    }
}
