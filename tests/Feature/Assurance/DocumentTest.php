<?php

namespace Tests\Feature\Assurance;

use App\Core\Tenancy\Enums\AccessLevel;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAssuranceChains;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use BuildsAssuranceChains;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs($this->memberOf($this->eggTenant(), AccessLevel::CLIENT_ADMIN));
        $this->buildChains();
    }

    public function test_a_met_run_issues_a_movement_certificate(): void
    {
        $run = $this->validate('AB-0001')->json('data.id');

        $response = $this->postJson('/api/v1/documents', ['validation_run_id' => $run])
            ->assertCreated()
            ->assertJsonPath('data.number', 'DMC-'.now()->year.'-000001')
            ->assertJsonPath('data.type', 'movement_certificate')
            ->assertJsonPath('data.type_label', 'Movement certificate')
            ->assertJsonPath('data.batch_code', 'AB-0001')
            ->assertJsonPath('data.validation_run_id', $run)
            ->assertJsonPath('data.profile_version.met', 4)
            ->assertJsonPath('data.verify_path', '/c/AB-0001')
            ->assertJsonPath('data.lineage', ['H-0001', 'AG-0001', 'G-0001-A', 'AB-0001']);

        $fields = collect($response->json('data.fields'))->pluck('value', 'label');

        $this->assertSame('Table eggs, Grade A · 1 crate (30 eggs)', $fields['Item']);
        $this->assertSame('AB-0001', $fields['Crate code']);
        $this->assertSame('Danjuma Layers Farm', $fields['Origin']);
        $this->assertSame('Danjuma Layers · verified', $fields['Responsible actor']);
        $this->assertSame('Domestic Movement v1.0 · 4 of 4 met', $fields['Profile']);

        $id = $response->json('data.id');
        $json = $this->get("/api/v1/documents/{$id}/download?format=json")->assertOk();

        $this->assertSame($response->json('data.content_hash'), hash('sha256', $json->getContent()));
        $this->assertSame($response->json('data.content_hash'), $json->headers->get('X-Content-Hash'));

        $pdf = $this->get("/api/v1/documents/{$id}/download?format=pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF-1.4', $pdf->getContent());
        $this->assertStringContainsString($response->json('data.number'), $pdf->getContent());
        $this->assertStringContainsString($response->json('data.content_hash'), $pdf->getContent());
    }

    public function test_buyers_read_documents_but_cannot_issue_them(): void
    {
        $run = $this->validate('AB-0001')->json('data.id');
        $id = $this->postJson('/api/v1/documents', ['validation_run_id' => $run])->json('data.id');

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));

        $this->getJson('/api/v1/documents')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.batch_code', 'AB-0001');
        $this->getJson("/api/v1/documents/{$id}")->assertOk();
        $this->get("/api/v1/documents/{$id}/download")->assertOk();
        $this->postJson('/api/v1/documents', ['validation_run_id' => $run])->assertForbidden();
    }

    public function test_only_the_latest_met_run_can_issue(): void
    {
        $gaps = $this->validate('AB-0003')->json('data.id');

        $this->postJson('/api/v1/documents', ['validation_run_id' => $gaps])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('validation_run_id');

        $first = $this->validate('AB-0001')->json('data.id');
        $this->validate('AB-0001')->assertCreated();

        $this->postJson('/api/v1/documents', ['validation_run_id' => $first])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('validation_run_id');
    }
}
