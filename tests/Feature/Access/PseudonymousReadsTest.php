<?php

namespace Tests\Feature\Access;

use App\Core\Access\Models\AccessLog;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class PseudonymousReadsTest extends TestCase
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected Origin $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->eggTenant();
        $this->farm = $this->origin($this->tenant, ['code' => 'ORG-0001', 'name' => 'Danjuma Layers Farm']);

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));
        $this->harvest('H-0001', $this->farm, 2)->assertCreated();
    }

    public function test_managers_see_origin_names_and_event_payloads(): void
    {
        $this->getJson("/api/v1/origins/{$this->farm->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Danjuma Layers Farm');

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('data.0.payload.batch_code', 'H-0001');
    }

    public function test_buyers_get_no_origin_names_or_event_payloads(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));

        $this->getJson("/api/v1/origins/{$this->farm->id}")
            ->assertOk()
            ->assertJsonPath('data.code', 'ORG-0001')
            ->assertJsonPath('data.name', null);

        $this->getJson('/api/v1/origins')
            ->assertOk()
            ->assertJsonPath('data.0.name', null);

        $events = $this->getJson('/api/v1/events')->assertOk();

        $this->assertNull($events->json('data.0.payload'));
        $this->getJson('/api/v1/events/'.$events->json('data.0.id'))
            ->assertOk()
            ->assertJsonPath('data.payload', null);

        $this->assertStringNotContainsString('Danjuma', $events->getContent());
    }

    public function test_only_managers_read_facts_about_people(): void
    {
        $actor = $this->tenantContext()->runAs($this->tenant, fn () => $this->farm->actor);
        $query = "/api/v1/facts?subject_type=actor&subject_id={$actor->id}";

        $this->getJson($query)->assertOk();

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::PRODUCER));
        $this->getJson($query)->assertForbidden();
        $this->getJson("/api/v1/facts?subject_type=origin&subject_id={$this->farm->id}")->assertOk();

        $denied = $this->tenantContext()->runAs($this->tenant, fn () => AccessLog::where('decision', 'denied')->sole());
        $this->assertSame('identity.read', $denied->action->value);
        $this->assertSame($actor->id, $denied->subject_ref);
    }
}
