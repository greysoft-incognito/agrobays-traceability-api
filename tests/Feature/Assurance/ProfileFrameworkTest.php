<?php

namespace Tests\Feature\Assurance;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\FactRecorder;
use App\Core\Dictionary\Models\DictionaryKey;
use App\Core\Genealogy\Models\Batch;
use App\Core\Registry\Enums\SiteKind;
use App\Core\Registry\Models\Site;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Profiles\DomesticMovement\DomesticMovementV1;
use App\Trace\Assurance\Contracts\DeclaresDictionaryKeys;
use App\Trace\Assurance\Contracts\IssuesPackage;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\DocumentFormats;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\LineageSnapshotBuilder;
use App\Trace\Assurance\ProfileEnabler;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAssuranceChains;
use Tests\TestCase;

class ProfileFrameworkTest extends TestCase
{
    use BuildsAssuranceChains;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs($this->memberOf($this->eggTenant(), AccessLevel::OPERATOR));
        $this->buildChains();
    }

    public function test_the_snapshot_carries_events_sites_facts_and_plot_geometry(): void
    {
        $this->tenantContext()->runAs($this->tenant, function () {
            $site = Site::create(['code' => 'ST-0101', 'name' => 'Kaduna Cold Room', 'kind' => SiteKind::cases()[0]]);
            DictionaryKey::create(['key' => 'origin.country', 'label' => 'Country', 'value_type' => 'string', 'subjects' => ['origin', 'site']]);

            $recorder = app(FactRecorder::class);
            $recorder->record(FactSubject::ORIGIN, $this->verifiedFarm->id, ['key' => 'origin.country', 'value' => 'NG']);
            $recorder->record(FactSubject::SITE, $site->id, ['key' => 'origin.country', 'value' => 'NG']);
        });

        $this->capture('dispatch.sent', ['dispatch_code' => 'DS-0001', 'crate_codes' => ['AB-0001']], ['site_id' => 'ST-0101'])->assertCreated();

        $snapshot = $this->tenantContext()->runAs($this->tenant, fn () => app(LineageSnapshotBuilder::class)->build(Batch::where('code', 'AB-0001')->sole()));

        $this->assertSame(['harvest.collected', 'lot.received', 'lot.graded', 'crates.packed', 'dispatch.sent'], array_column($snapshot->events, 'type'));
        $this->assertSame(['AB-0001'], $snapshot->eventsOfType('dispatch.sent')[0]['batches']);
        $this->assertSame('DS-0001', $snapshot->eventsOfType('dispatch.sent')[0]['payload']['dispatch_code']);
        $this->assertSame('Kaduna Cold Room', $snapshot->site('ST-0101')['name']);
        $this->assertSame('NG', $snapshot->fact('origin', 'ORG-0001', 'origin.country')['value']);
        $this->assertSame('NG', $snapshot->fact('site', 'ST-0101', 'origin.country')['value']);
        $this->assertNull($snapshot->fact('origin', 'ORG-0002', 'origin.country'));
        $this->assertSame('Point', $snapshot->origin('ORG-0001')['geometry']['type']);
        $this->assertNull($snapshot->origin('ORG-0001')['area_ha']);
    }

    public function test_snapshots_stored_before_events_were_captured_still_read(): void
    {
        $stored = $this->tenantContext()->runAs($this->tenant, fn () => app(LineageSnapshotBuilder::class)->build(Batch::where('code', 'AB-0001')->sole())->toArray());

        unset($stored['events'], $stored['sites'], $stored['facts']);
        $snapshot = LineageSnapshot::fromArray($stored);

        $this->assertSame([], $snapshot->events);
        $this->assertNull($snapshot->fact('origin', 'ORG-0001', 'origin.country'));
    }

    public function test_enabling_a_profile_adds_its_dictionary_keys_once(): void
    {
        $profile = new class extends DomesticMovementV1 implements DeclaresDictionaryKeys
        {
            public function slug(): string
            {
                return 'example-profile';
            }

            public function dictionaryKeys(): array
            {
                return [['key' => 'example.plot_area', 'label' => 'Plot area', 'group' => 'example', 'value_type' => 'number', 'unit' => 'ha', 'subjects' => ['origin']]];
            }
        };

        $this->assertSame(['example.plot_area'], app(ProfileEnabler::class)->enable($this->tenant, $profile));
        $this->assertSame([], app(ProfileEnabler::class)->enable($this->tenant->fresh(), $profile));

        $tenant = $this->tenant->fresh();
        $this->assertTrue($tenant->enablesProfile('example-profile'));
        $this->assertTrue($tenant->enablesProfile('domestic-movement'));
        $this->assertSame('domestic-movement', $tenant->settings->get('active_profile'));
        $this->assertSame('example-profile', $this->tenantContext()->runAs($tenant, fn () => DictionaryKey::where('key', 'example.plot_area')->sole()->owner));
    }

    public function test_the_enable_command_lists_the_profile_in_the_workspace(): void
    {
        $this->artisan('profiles:enable', ['workspace' => 'eggs-agrobays', 'profile' => 'domestic-movement'])
            ->expectsOutput('Domestic Movement is enabled in '.$this->tenant->name.'.')
            ->assertSuccessful();

        $this->artisan('profiles:enable', ['workspace' => 'eggs-agrobays', 'profile' => 'unknown'])->assertFailed();

        $this->assertSame(['domestic-movement'], $this->tenant->fresh()->settings->get('enabled_profiles'));
    }

    public function test_document_formats_add_the_profile_package_formats(): void
    {
        $this->assertSame(['pdf', 'json'], array_keys((new DocumentFormats(new DomesticMovementV1))->all()));

        $formats = new DocumentFormats($this->packagingProfile());

        $this->assertSame('text/csv', $formats->contentType('csv'));
        $this->assertSame('rows:2', $formats->render(['package' => ['rows' => [1, 2]]], 'csv'));

        $this->expectException(InvalidArgumentException::class);
        (new DocumentFormats(new DomesticMovementV1))->render([], 'csv');
    }

    protected function packagingProfile(): ProfileDefinition
    {
        return new class extends DomesticMovementV1 implements IssuesPackage
        {
            public function package(LineageSnapshot $snapshot): array
            {
                return ['rows' => []];
            }

            public function packageFormats(): array
            {
                return ['csv' => 'text/csv'];
            }

            public function renderPackage(array $content, string $format): string
            {
                return 'rows:'.count($content['package']['rows']);
            }
        };
    }
}
