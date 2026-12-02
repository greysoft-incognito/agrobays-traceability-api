<?php

namespace Tests\Feature\Capture;

use App\Core\Access\Models\AccessLog;
use App\Core\Capture\Models\Attachment;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class AttachmentTest extends TestCase
{
    use InteractsWithTenants;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.attachments'));
        $this->tenant = Tenant::where('slug', 'eggs-agrobays')->firstOrFail();
    }

    public function test_a_collection_photo_is_stored_once_against_its_event(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::PRODUCER), ['*']);
        $id = (string) Str::uuid7();
        $eventId = (string) Str::uuid7();
        $photo = UploadedFile::fake()->image('crates.jpg', 640, 480);

        $this->post('/api/v1/attachments', ['file' => $photo, 'id' => $id, 'event_id' => $eventId], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.event_id', $eventId)
            ->assertJsonPath('data.mime', 'image/jpeg');

        $this->post('/api/v1/attachments', ['file' => $photo, 'id' => $id, 'event_id' => $eventId], ['Accept' => 'application/json'])
            ->assertOk();

        $this->post('/api/v1/attachments', ['file' => UploadedFile::fake()->image('other.jpg', 10, 10), 'id' => $id], ['Accept' => 'application/json'])
            ->assertConflict();

        $stored = $this->tenantContext()->runAs($this->tenant, fn () => Attachment::sole());

        Storage::disk(config('filesystems.attachments'))->assertExists($stored->path);
        $this->assertStringStartsWith("tenants/{$this->tenant->id}/attachments/", $stored->path);
    }

    public function test_only_photos_and_documents_are_accepted(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR), ['*']);

        $this->post('/api/v1/attachments', ['file' => UploadedFile::fake()->create('run.sh', 1, 'text/x-shellscript')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_managers_open_attachments_and_buyers_cannot(): void
    {
        $manager = $this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN);
        Sanctum::actingAs($manager, ['*']);
        $eventId = (string) Str::uuid7();

        $id = $this->post('/api/v1/attachments', ['file' => UploadedFile::fake()->create('title.pdf', 20, 'application/pdf'), 'event_id' => $eventId], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        $this->getJson("/api/v1/attachments?event_id={$eventId}")->assertOk()->assertJsonPath('data.0.id', $id);
        $this->get("/api/v1/attachments/{$id}/download")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR), ['*']);

        $this->getJson("/api/v1/attachments/{$id}")->assertForbidden();
        $this->getJson("/api/v1/attachments/{$id}/download")->assertForbidden();

        $decisions = $this->tenantContext()->runAs($this->tenant, fn () => AccessLog::where('action', 'attachment.read')->pluck('decision')->sort()->values()->all());

        $this->assertSame(['allowed', 'denied', 'denied'], $decisions);
    }

    public function test_a_fact_carries_its_evidence(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR), ['*']);
        $farm = $this->tenantContext()->runAs($this->tenant, fn () => Origin::factory()->create());

        $evidence = $this->post('/api/v1/attachments', ['file' => UploadedFile::fake()->image('flock.jpg')], ['Accept' => 'application/json'])->json('data.id');

        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $farm->id,
            'key' => 'flock.size',
            'value' => 1200,
            'evidence_id' => $evidence,
        ])->assertCreated()->assertJsonPath('data.evidence_id', $evidence);

        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $farm->id,
            'key' => 'flock.size',
            'value' => 1200,
            'evidence_id' => (string) Str::uuid7(),
        ])->assertUnprocessable()->assertJsonValidationErrors('evidence_id');
    }

    public function test_attachments_stay_inside_their_workspace(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN), ['*']);
        $id = $this->post('/api/v1/attachments', ['file' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->json('data.id');

        Sanctum::actingAs($this->memberOf(Tenant::factory()->create(), AccessLevel::CLIENT_ADMIN), ['*']);

        $this->getJson("/api/v1/attachments/{$id}")->assertNotFound();
    }
}
