<?php

namespace Tests\Feature\Assurance;

use App\Core\Assurance\Models\ProfileVersion;
use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\FactRecorder;
use App\Core\Registry\Enums\SiteKind;
use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Origin;
use App\Core\Registry\Models\Site;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Profiles\UsFoodSafety\UsFoodSafetyV1;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class UsFoodSafetyTest extends TestCase
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected ProfileVersion $profile;

    protected Origin $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->eggTenant();
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));

        $this->artisan('profiles:publish')->assertSuccessful();
        $this->artisan('profiles:enable', ['workspace' => 'eggs-agrobays', 'profile' => 'us-food-safety'])->assertSuccessful();
        $this->profile = ProfileVersion::where('slug', 'us-food-safety')->sole();

        $this->farm = $this->tenantContext()->runAs($this->tenant, function () {
            $farm = Origin::factory()->for(Actor::factory()->verified()->withIdentity('Danjuma Layers'))->create(['code' => 'ORG-0401', 'name' => 'Danjuma Layers Farm']);
            $recorder = app(FactRecorder::class);

            $recorder->record(FactSubject::ORIGIN, $farm->id, ['key' => 'fsma.location_phone', 'value' => '+2348030000001']);

            foreach (['ST-0401' => [SiteKind::COLLECTION_POINT, 'Kaduna collection point'], 'ST-0402' => [SiteKind::COLD_ROOM, 'Kaduna packhouse']] as $code => [$kind, $name]) {
                $site = Site::create(['code' => $code, 'name' => $name, 'kind' => $kind]);
                $recorder->record(FactSubject::SITE, $site->id, ['key' => 'fsma.location_address', 'value' => "{$name}, Kaduna"]);
                $recorder->record(FactSubject::SITE, $site->id, ['key' => 'fsma.location_phone', 'value' => '+2348030000099']);
            }

            return $farm;
        });
    }

    public function test_a_dispatched_crate_with_every_key_data_element_meets_the_profile(): void
    {
        $this->chain('ST-0402');
        $this->capture('dispatch.sent', [
            'dispatch_code' => 'DS-0401',
            'crate_codes' => ['AB-0401'],
            'destination' => ['buyer_ref' => 'Lagos Fresh Ltd', 'address' => '12 Wharf Road, Apapa'],
        ], ['site_id' => 'ST-0402'])->assertCreated();

        $run = $this->validate('AB-0401')
            ->assertCreated()
            ->assertJsonPath('data.status', 'met')
            ->assertJsonPath('data.total', 8)
            ->assertJsonPath('data.requirements.0.scope', 'Table eggs · Shell eggs')
            ->assertJsonPath('data.requirements.2.scope', 'G-0401-A · Kaduna packhouse')
            ->json('data.id');

        $document = $this->postJson('/api/v1/documents', ['validation_run_id' => $run])
            ->assertCreated()
            ->assertJsonPath('data.number', 'FTR-'.now()->year.'-000001')
            ->assertJsonPath('data.fields.0.value', 'G-0401-A')
            ->assertJsonStructure(['data' => ['downloads' => ['pdf', 'json', 'csv']]]);

        $this->get("/api/v1/documents/{$document->json('data.id')}/download?format=pdf")->assertOk();

        $csv = $this->get("/api/v1/documents/{$document->json('data.id')}/download?format=csv")
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $rows = array_map('str_getcsv', explode("\n", trim($csv->getContent())));
        $header = array_shift($rows);
        $records = array_map(fn (array $row) => array_combine($header, $row), $rows);

        $this->assertSame('traceability_lot_code', $header[0]);
        $this->assertSame(['harvesting', 'receiving', 'initial_packing', 'shipping'], array_column($records, 'cte'));
        $this->assertSame(['G-0401-A'], array_values(array_unique(array_column($records, 'traceability_lot_code'))));
        $this->assertSame('Lagos Fresh Ltd · 12 Wharf Road, Apapa', $records[3]['immediate_subsequent_recipient']);
        $this->assertSame('DS-0401', $records[3]['reference_document_number']);
        $this->assertStringStartsWith('Danjuma Layers · 10.510500, 7.438600', $records[0]['location']);
        $this->assertSame('Kaduna packhouse · Kaduna packhouse, Kaduna · +2348030000099', $records[2]['tlc_source']);
    }

    public function test_missing_key_data_elements_are_named(): void
    {
        $this->chain(null);

        $this->validate('AB-0401')
            ->assertJsonPath('data.status', 'gaps')
            ->assertJsonPath('data.requirements.2.gap_label', 'Lot code source incomplete')
            ->assertJsonPath('data.requirements.5.gap_label', 'Key data missing')
            ->assertJsonPath('data.requirements.6.result', 'met')
            ->assertJsonPath('data.requirements.6.scope', 'None yet');

        $this->assertStringContainsString('packing location', $this->validate('AB-0401')->json('data.requirements.5.fix'));
    }

    public function test_a_harvest_has_no_lot_code_until_it_is_packed(): void
    {
        $this->harvest('H-0499', $this->farm, 1)->assertCreated();

        $this->validate('H-0499')
            ->assertJsonPath('data.requirements.0.result', 'met')
            ->assertJsonPath('data.requirements.2.gap_label', 'Not packed yet')
            ->assertJsonPath('data.requirements.4.gap_label', 'Event not recorded');
    }

    public function test_the_contract_cites_a_source_for_every_rule(): void
    {
        $contract = $this->getJson("/api/v1/profile-versions/{$this->profile->id}")->assertOk()->json('data.contract');

        $this->assertSame(array_map(fn ($rule) => $rule->key(), (new UsFoodSafetyV1)->requirements()), $contract['rules']);
        $this->assertEqualsCanonicalizing($contract['rules'], array_keys($contract['sources']));
        $this->assertNotEmpty($contract['advisor_review']);
    }

    protected function chain(?string $packhouse): void
    {
        $this->harvest('H-0401', $this->farm, 2)->assertCreated();
        $this->capture('lot.received', [
            'lot_code' => 'AG-0401',
            'inputs' => [['batch_code' => 'H-0401', 'quantity' => $this->crates(2)]],
            'custody_model' => 'segregated',
        ], ['site_id' => 'ST-0401'])->assertCreated();
        $this->capture('lot.graded', [
            'input' => ['batch_code' => 'AG-0401', 'quantity' => $this->crates(2)],
            'outputs' => [['batch_code' => 'G-0401-A', 'grade' => 'A', 'quantity' => $this->crates(2)]],
        ], ['site_id' => $packhouse])->assertCreated();
        $this->capture('crates.packed', [
            'input' => ['batch_code' => 'G-0401-A', 'quantity' => $this->crates(2)],
            'crates' => [['code' => 'AB-0401', 'quantity' => $this->crates(1)], ['code' => 'AB-0402', 'quantity' => $this->crates(1)]],
        ], ['site_id' => $packhouse])->assertCreated();
    }

    protected function validate(string $code): TestResponse
    {
        return $this->postJson('/api/v1/validation-runs', ['batch_code' => $code, 'profile_version_id' => $this->profile->id]);
    }
}
