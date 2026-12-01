<?php

namespace Tests\Feature\Contracts;

use App\Core\Capture\Schemas\EventSchemaRegistry;
use Tests\TestCase;

class EventSchemaTest extends TestCase
{
    public function test_every_example_payload_satisfies_its_schema(): void
    {
        $registry = app(EventSchemaRegistry::class);

        foreach ($registry->events() as $entry) {
            $example = json_decode(file_get_contents(base_path("schemas/events/examples/{$entry['type']}.json")), true);

            $this->assertSame([], $registry->validatePayload($entry['type'], $entry['version'], $example), $entry['type']);
        }
    }

    public function test_an_invalid_payload_reports_its_errors(): void
    {
        $errors = app(EventSchemaRegistry::class)->validatePayload('harvest.collected', 1, [
            'batch_code' => 'not a code',
            'quantity' => ['quantity' => -1, 'unit' => 'crate'],
        ]);

        $this->assertArrayHasKey('/batch_code', $errors);
        $this->assertArrayHasKey('/quantity/quantity', $errors);
    }

    public function test_the_envelope_schema_accepts_a_synced_event(): void
    {
        $errors = app(EventSchemaRegistry::class)->validateEnvelope([
            'id' => (string) str()->uuid7(),
            'type' => 'harvest.collected',
            'stage' => 'harvest',
            'schema_version' => 1,
            'occurred_at' => '2026-12-01T07:45:00+01:00',
            'actor_id' => 12,
            'site_id' => 'ORG-0001',
            'batch_refs' => ['H-20261201-0001'],
            'supersedes' => null,
            'payload' => [],
        ]);

        $this->assertSame([], $errors);
    }

    public function test_the_schema_index_lists_every_event_type(): void
    {
        $this->getJson('/api/v1/schemas/events')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(count(app(EventSchemaRegistry::class)->types()), 'data')
            ->assertJsonFragment(['type' => 'lot.graded', 'stage' => 'processing', 'version' => 1]);
    }

    public function test_a_schema_is_served_by_pinned_and_latest_name(): void
    {
        $this->get('/api/v1/schemas/events/lot.graded.v1.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/schema+json');

        $this->get('/api/v1/schemas/events/lot.graded.json')->assertOk();
        $this->get('/api/v1/schemas/events/envelope.v1.json')->assertOk();
        $this->get('/api/v1/schemas/events/examples/lot.graded')->assertOk();
    }

    public function test_unknown_schema_files_are_not_served(): void
    {
        $this->get('/api/v1/schemas/events/missing.v1.json')->assertNotFound();
        $this->get('/api/v1/schemas/events/..%2F..%2F.env.json')->assertNotFound();
    }

    public function test_the_openapi_document_is_public(): void
    {
        $this->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonStructure(['openapi', 'info', 'paths' => ['/auth/login', '/auth/me', '/schemas/events']]);
    }
}
