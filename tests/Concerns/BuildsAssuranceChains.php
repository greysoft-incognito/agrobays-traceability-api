<?php

namespace Tests\Concerns;

use App\Core\Assurance\Models\ProfileVersion;
use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Testing\TestResponse;

/**
 * Two egg chains in the pilot workspace: one that meets Domestic Movement (H-0001 to AB-0001/2)
 * and one with an unverified farm and an over-packed lot (H-0002 to AB-0003/4).
 */
trait BuildsAssuranceChains
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected Origin $verifiedFarm;

    protected Origin $pendingFarm;

    protected ProfileVersion $domestic;

    protected function buildChains(): void
    {
        $this->tenant = $this->eggTenant();
        $this->artisan('profiles:publish')->assertSuccessful();
        $this->domestic = ProfileVersion::where('slug', 'domestic-movement')->sole();

        [$this->verifiedFarm, $this->pendingFarm] = $this->tenantContext()->runAs($this->tenant, fn () => [
            Origin::factory()->for(Actor::factory()->verified()->withIdentity('Danjuma Layers'))->create(['code' => 'ORG-0001', 'name' => 'Danjuma Layers Farm']),
            Origin::factory()->for(Actor::factory()->withIdentity('Rigasa Poultry'))->create(['code' => 'ORG-0002', 'name' => 'Rigasa Poultry']),
        ]);

        $this->harvest('H-0001', $this->verifiedFarm, 2)->assertCreated();
        $this->receive('AG-0001', ['H-0001' => 2])->assertCreated();
        $this->grade('AG-0001', 2, ['G-0001-A' => ['A', 2]])->assertCreated();
        $this->pack('G-0001-A', ['AB-0001', 'AB-0002'])->assertCreated();

        $this->harvest('H-0002', $this->pendingFarm, 1)->assertCreated();
        $this->receive('AG-0002', ['H-0002' => 1])->assertCreated();
        $this->grade('AG-0002', 1, ['G-0002-A' => ['A', 1]])->assertCreated();
        $this->pack('G-0002-A', ['AB-0003', 'AB-0004'])->assertCreated();
    }

    protected function validate(string $code): TestResponse
    {
        return $this->postJson('/api/v1/validation-runs', ['batch_code' => $code, 'profile_version_id' => $this->domestic->id]);
    }
}
