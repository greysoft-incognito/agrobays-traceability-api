<?php

namespace Tests\Feature\Access;

use App\Core\Access\Models\AccessLog;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class AccessLogTest extends TestCase
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->eggTenant();
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));

        $this->harvest('H-0001', $this->origin($this->tenant, ['code' => 'ORG-0001']), 2)->assertCreated();
    }

    public function test_a_buyer_asking_for_identities_is_logged_as_denied(): void
    {
        $buyer = $this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR);
        Sanctum::actingAs($buyer);

        $this->getJson('/api/v1/batches/H-0001/genealogy?view=full')->assertOk()->assertJsonPath('data.view', 'buyer');

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN));

        $this->getJson('/api/v1/access-logs?decision=denied')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.summary', "{$buyer->fullname} asked for identities behind H-0001")
            ->assertJsonPath('data.0.channel', 'buyer')
            ->assertJsonPath('data.0.context_label', 'denied');

        $this->getJson('/api/v1/access-logs?channel=buyer&decision=allowed')
            ->assertJsonPath('data.0.summary', "{$buyer->fullname} read genealogy of H-0001")
            ->assertJsonPath('data.0.context_label', 'buyer view');
    }

    public function test_buyers_cannot_read_the_access_log(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));

        $this->getJson('/api/v1/access-logs')->assertForbidden();
    }

    public function test_access_log_rows_cannot_be_changed(): void
    {
        $this->getJson('/api/v1/batches/H-0001/trace')->assertOk();

        $this->expectException(QueryException::class);

        $this->tenantContext()->runAs($this->tenant, fn () => DB::transaction(fn () => AccessLog::query()->update(['decision' => 'denied'])));
    }
}
