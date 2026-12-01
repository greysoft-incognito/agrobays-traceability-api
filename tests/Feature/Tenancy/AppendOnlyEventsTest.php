<?php

namespace Tests\Feature\Tenancy;

use App\Core\Capture\Models\Event;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class AppendOnlyEventsTest extends TestCase
{
    use InteractsWithTenants;

    public function test_events_cannot_be_updated(): void
    {
        $tenant = Tenant::factory()->create();
        $event = $this->recordEvent($tenant);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('events is append-only');

        $this->tenantContext()->runAs($tenant, fn () => DB::transaction(fn () => DB::table('events')->where('id', $event->id)->update(['stage' => 'buyer'])));
    }

    public function test_events_cannot_be_deleted(): void
    {
        $tenant = Tenant::factory()->create();
        $event = $this->recordEvent($tenant);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('events is append-only');

        $this->tenantContext()->runAs($tenant, fn () => DB::transaction(fn () => DB::table('events')->where('id', $event->id)->delete()));
    }

    public function test_a_correction_points_at_the_event_it_supersedes(): void
    {
        $tenant = Tenant::factory()->create();
        $original = $this->recordEvent($tenant);
        $correction = $this->recordEvent($tenant, [
            'type' => 'entry.corrected',
            'supersedes' => $original->id,
            'payload' => ['reason' => 'Wrong room', 'corrected_type' => 'storage.recorded', 'corrected_payload' => []],
        ]);

        $this->tenantContext()->runAs($tenant, function () use ($correction, $original) {
            $this->assertTrue(Event::find($correction->id)->superseded->is($original));
        });
    }

    public function test_client_generated_ids_are_kept_and_payloads_are_hashed(): void
    {
        $id = (string) str()->uuid7();
        $event = $this->recordEvent(Tenant::factory()->create(), ['id' => $id]);

        $this->assertSame($id, $event->id);
        $this->assertSame(64, strlen($event->payload_hash));
    }
}
