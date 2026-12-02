<?php

namespace Tests\Concerns;

use App\Core\Assurance\Models\ProfileVersion;
use App\Core\Capture\Models\Attachment;
use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\FactRecorder;
use App\Core\Registry\Enums\OriginKind;
use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\CommodityType;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/**
 * An egg workspace with EU Deforestation enabled and helpers for mapped cocoa plots and lots.
 */
trait BuildsEudrLots
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected ProfileVersion $profile;

    /**
     * A plot of about 6.7 hectares near Ikom, Cross River, as a closed ring.
     */
    protected const POLYGON = ['type' => 'Polygon', 'coordinates' => [[
        [8.7140001, 5.9600001], [8.7162501, 5.9600001], [8.7162501, 5.9624201], [8.7140001, 5.9624201], [8.7140001, 5.9600001],
    ]]];

    protected function setUpEudrWorkspace(): void
    {
        $this->tenant = $this->eggTenant();
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));

        $this->artisan('profiles:publish')->assertSuccessful();
        $this->artisan('profiles:enable', ['workspace' => 'eggs-agrobays', 'profile' => 'eu-deforestation'])
            ->expectsOutputToContain('eudr.country_of_production')
            ->assertSuccessful();

        $this->profile = ProfileVersion::where('slug', 'eu-deforestation')->sole();
        $this->tenantContext()->runAs($this->tenant, fn () => CommodityType::create([
            'key' => 'cocoa', 'name' => 'Cocoa', 'unit' => 'kg', 'grades' => [], 'stages' => ['origin', 'harvest', 'aggregation'],
        ]));
    }

    protected function plot(string $code, array $geometry, ?float $area = null, bool $evidence = true): Origin
    {
        return $this->tenantContext()->runAs($this->tenant, function () use ($code, $geometry, $area, $evidence) {
            $origin = Origin::factory()
                ->for(Actor::factory()->verified()->withIdentity("Farmer {$code}"))
                ->create(['code' => $code, 'name' => "Plot {$code}", 'kind' => $geometry['type'] === 'Point' ? OriginKind::POINT : OriginKind::POLYGON, 'geometry' => $geometry]);
            $file = $evidence ? Attachment::create(['path' => "{$code}.pdf", 'mime' => 'application/pdf', 'size' => 1, 'sha256' => hash('sha256', $code)])->id : null;
            $recorder = app(FactRecorder::class);

            $recorder->record(FactSubject::ORIGIN, $origin->id, ['key' => 'eudr.country_of_production', 'value' => 'NG']);
            $recorder->record(FactSubject::ORIGIN, $origin->id, ['key' => 'eudr.deforestation_free', 'value' => true, 'evidence_id' => $file]);
            $recorder->record(FactSubject::ORIGIN, $origin->id, ['key' => 'eudr.legal_land_use', 'value' => true, 'evidence_id' => $file]);
            $recorder->record(FactSubject::ACTOR, $origin->actor_id, ['key' => 'eudr.legality_declaration', 'value' => true, 'evidence_id' => $file]);

            if ($area !== null) {
                $recorder->record(FactSubject::ORIGIN, $origin->id, ['key' => 'eudr.plot_area_ha', 'value' => $area]);
            }

            return $origin;
        });
    }

    /**
     * @param  array<int, Origin>  $plots
     */
    protected function cocoaLot(string $lot, array $plots): void
    {
        foreach ($plots as $plot) {
            $this->capture('harvest.collected', [
                'batch_code' => "H-{$plot->code}",
                'origin_code' => $plot->code,
                'commodity' => 'cocoa',
                'quantity' => ['quantity' => 400, 'unit' => 'kg'],
                'collected_on' => now()->toDateString(),
            ])->assertCreated();
        }

        $this->capture('lot.received', [
            'lot_code' => $lot,
            'inputs' => collect($plots)->map(fn (Origin $plot) => ['batch_code' => "H-{$plot->code}", 'quantity' => ['quantity' => 400, 'unit' => 'kg']])->all(),
            'custody_model' => 'segregated',
        ])->assertCreated();
    }

    protected function validate(string $code): TestResponse
    {
        return $this->postJson('/api/v1/validation-runs', ['batch_code' => $code, 'profile_version_id' => $this->profile->id]);
    }
}
