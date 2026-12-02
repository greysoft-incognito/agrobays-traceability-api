<?php

namespace Tests\Feature\Tenancy;

use App\Core\Capture\Models\Event;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class RowLevelSecurityTest extends TestCase
{
    use InteractsWithTenants;

    public function test_the_application_role_cannot_bypass_row_level_security(): void
    {
        $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

        $this->assertFalse($role->rolsuper, 'Tests must run as a non-superuser role or RLS is bypassed.');
        $this->assertFalse($role->rolbypassrls);
    }

    public function test_a_tenant_only_sees_its_own_events(): void
    {
        [$eggs, $cocoa] = Tenant::factory()->count(2)->create();

        $this->recordEvent($eggs);
        $this->recordEvent($eggs);
        $this->recordEvent($cocoa);

        $this->assertSame(2, $this->tenantContext()->runAs($eggs, fn () => Event::count()));
        $this->assertSame(1, $this->tenantContext()->runAs($cocoa, fn () => Event::count()));
    }

    public function test_no_rows_are_visible_without_a_tenant(): void
    {
        $this->recordEvent(Tenant::factory()->create());

        $this->assertSame(0, Event::count());
        $this->assertSame(0, DB::table('events')->count());
    }

    public function test_a_queued_job_does_not_inherit_the_previous_jobs_tenant(): void
    {
        $eggs = Tenant::factory()->create();
        $this->recordEvent($eggs);

        dispatch(fn () => app(TenantContext::class)->set($eggs));
        dispatch(fn () => cache()->put('events-seen', Event::count()));

        $this->assertSame(0, cache()->get('events-seen'));
        $this->assertFalse($this->tenantContext()->hasTenant());
        $this->assertSame('', DB::selectOne("select current_setting('app.tenant_id', true) as tenant")->tenant);
    }

    public function test_a_job_run_inside_a_request_hands_the_tenant_back(): void
    {
        [$eggs, $cocoa] = Tenant::factory()->count(2)->create();
        $this->recordEvent($eggs);
        $this->tenantContext()->set($eggs);

        dispatch(fn () => cache()->put('events-seen', Event::count()));
        dispatch(fn () => app(TenantContext::class)->set($cocoa));

        $this->assertSame(0, cache()->get('events-seen'));
        $this->assertSame($eggs->id, $this->tenantContext()->id());
        $this->assertSame(1, Event::count());
    }

    public function test_writing_a_row_for_another_tenant_is_rejected(): void
    {
        [$eggs, $cocoa] = Tenant::factory()->count(2)->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('row-level security');

        $this->tenantContext()->runAs($eggs, fn () => DB::transaction(fn () => DB::table('events')->insert([
            'id' => (string) str()->uuid7(),
            'tenant_id' => $cocoa->id,
            'type' => 'storage.recorded',
            'stage' => 'storage',
            'schema_version' => 1,
            'occurred_at' => now(),
            'payload' => '{}',
            'payload_hash' => str_repeat('0', 64),
        ])));
    }

    public function test_the_context_is_restored_after_running_as_a_tenant(): void
    {
        [$eggs, $cocoa] = Tenant::factory()->count(2)->create();

        $this->tenantContext()->set($eggs);
        $this->tenantContext()->runAs($cocoa, fn () => null);

        $this->assertSame($eggs->id, $this->tenantContext()->id());
        $this->assertSame($eggs->id, DB::selectOne("select current_setting('app.tenant_id') as id")->id);
    }
}
