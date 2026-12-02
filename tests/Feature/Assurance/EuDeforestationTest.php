<?php

namespace Tests\Feature\Assurance;

use App\Core\Support\CanonicalJson;
use App\Profiles\EuDeforestation\EuDeforestationV1;
use Tests\Concerns\BuildsEudrLots;
use Tests\TestCase;

class EuDeforestationTest extends TestCase
{
    use BuildsEudrLots;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpEudrWorkspace();
    }

    public function test_a_cocoa_lot_with_mapped_and_evidenced_plots_meets_every_requirement(): void
    {
        $large = $this->plot('ORG-0101', self::POLYGON);
        $small = $this->plot('ORG-0102', ['type' => 'Point', 'coordinates' => [8.7201234, 5.9654321]], area: 2.5);

        $this->cocoaLot('AG-0101', [$large, $small]);

        $run = $this->validate('AG-0101')
            ->assertCreated()
            ->assertJsonPath('data.status', 'met')
            ->assertJsonPath('data.total', 10)
            ->assertJsonPath('data.requirements.0.scope', 'Cocoa · HS 1801')
            ->assertJsonPath('data.requirements.3.scope', 'NG')
            ->json('data.id');

        $document = $this->postJson('/api/v1/documents', ['validation_run_id' => $run])
            ->assertCreated()
            ->assertJsonPath('data.type', 'due_diligence_package')
            ->assertJsonPath('data.number', 'EDD-'.now()->year.'-000001')
            ->assertJsonStructure(['data' => ['downloads' => ['pdf', 'json', 'geojson']]]);

        $geojson = $this->get("/api/v1/documents/{$document->json('data.id')}/download?format=geojson")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/geo+json')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$document->json('data.number').'.geojson"');

        $package = json_decode($geojson->getContent(), true);
        $this->assertSame('FeatureCollection', $package['type']);
        $this->assertSame(['Polygon', 'Point'], array_column(array_column($package['features'], 'geometry'), 'type'));
        $this->assertSame(['ProducerCountry' => 'NG', 'ProductionPlace' => 'ORG-0102', 'Area' => 2.5], $package['features'][1]['properties']);
        $this->assertGreaterThan(4, $package['features'][0]['properties']['Area']);
        $this->assertSame('1801', $package['due_diligence']['hs_heading']);
        $this->assertStringNotContainsString('Farmer', $geojson->getContent());

        $this->get("/api/v1/documents/{$document->json('data.id')}/download?format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $json = $this->get("/api/v1/documents/{$document->json('data.id')}/download?format=json")->assertOk();
        $this->assertSame($document->json('data.content_hash'), hash('sha256', $json->getContent()));
        $this->assertSame($package, json_decode(CanonicalJson::encode(json_decode($json->getContent(), true)['package']), true));
    }

    public function test_plot_precision_and_evidence_gaps_name_the_plot_to_fix(): void
    {
        $unsized = $this->plot('ORG-0201', ['type' => 'Point', 'coordinates' => [8.71, 5.96]]);
        $this->cocoaLot('AG-0201', [$unsized]);

        $this->validate('AG-0201')
            ->assertJsonPath('data.status', 'gaps')
            ->assertJsonPath('data.requirements.2.gap_label', 'Plot size unknown')
            ->assertJsonPath('data.blocking_subject.ref', 'ORG-0201');

        $large = $this->plot('ORG-0202', ['type' => 'Point', 'coordinates' => [8.72, 5.97]], area: 5.0, evidence: false);
        $this->cocoaLot('AG-0202', [$large]);

        $response = $this->validate('AG-0202')
            ->assertJsonPath('data.requirements.2.gap_label', 'Boundary needed')
            ->assertJsonPath('data.requirements.5.gap_label', 'No deforestation evidence')
            ->assertJsonPath('data.requirements.6.gap_label', 'No land-rights evidence')
            ->assertJsonPath('data.requirements.7.gap_label', 'No legality declaration');

        $this->assertStringContainsString('more than 4 ha', $response->json('data.requirements.2.fix'));
    }

    public function test_commodities_outside_the_regulation_are_reported_out_of_scope(): void
    {
        $farm = $this->origin($this->tenant, ['code' => 'ORG-0301']);
        $this->harvest('H-0301', $farm, 1)->assertCreated();

        $this->validate('H-0301')
            ->assertJsonPath('data.requirements.0.result', 'gap')
            ->assertJsonPath('data.requirements.0.gap_label', 'Commodity not covered')
            ->assertJsonPath('data.requirements.2.gap_label', 'Not a plot of land');
    }

    public function test_the_contract_cites_a_source_for_every_rule(): void
    {
        $contract = $this->getJson("/api/v1/profile-versions/{$this->profile->id}")->assertOk()->json('data.contract');

        $this->assertEqualsCanonicalizing($contract['rules'], array_keys($contract['sources']));
        $this->assertSame(array_map(fn ($rule) => $rule->key(), (new EuDeforestationV1)->requirements()), $contract['rules']);
        $this->assertNotEmpty($contract['advisor_review']);
    }
}
