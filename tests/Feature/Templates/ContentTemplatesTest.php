<?php

namespace Tests\Feature\Templates;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAssuranceChains;
use Tests\TestCase;

class ContentTemplatesTest extends TestCase
{
    use BuildsAssuranceChains;

    protected User $admin;

    protected User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('content-templates.disk'));
        $this->artisan('app:sync-roles');
        $this->member = $this->memberOf($this->eggTenant(), AccessLevel::CLIENT_ADMIN);
        Sanctum::actingAs($this->member);
        $this->buildChains();
        $this->admin = $this->grantPlatformRoles($this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN));
    }

    public function test_an_admin_rewords_the_certificate_and_resets_it(): void
    {
        $this->asAdmin()->getJson('/api/v1/admin/templates')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'certificate')
            ->assertJsonPath('data.1.key', 'crate_page');

        $this->asAdmin()->patchJson('/api/v1/admin/templates/certificate', ['fields' => [
            'issuer' => 'Issued by :workspace on :app_name',
            'footer' => 'Checked by the Agrobays assurance desk.',
            'logo' => 'not-a-text-field',
        ]])
            ->assertOk()
            ->assertJsonPath('data.fields.0.name', 'issuer')
            ->assertJsonPath('data.fields.0.value', 'Issued by :workspace on :app_name')
            ->assertJsonPath('data.fields.0.custom', true)
            ->assertJsonPath('data.fields.2.custom', false)
            ->assertJsonPath('data.fields.3.custom', false);

        $pdf = $this->certificatePdf();
        $this->assertStringContainsString('Checked by the Agrobays assurance desk.', $pdf);
        $this->assertStringContainsString('Issued by '.$this->tenant->name.' on '.config('app.name'), $pdf);
        $this->assertStringNotContainsString('DCTDecode', $pdf);

        $this->asAdmin()->patchJson('/api/v1/admin/templates/certificate', ['fields' => ['footer' => null]])
            ->assertOk()
            ->assertJsonPath('data.fields.1.custom', false)
            ->assertJsonPath('data.fields.0.custom', true);

        $this->asAdmin()->deleteJson('/api/v1/admin/templates/certificate')
            ->assertOk()
            ->assertJsonPath('data.fields.0.custom', false)
            ->assertJsonPath('data.fields.0.value', ':workspace');

        $this->assertStringContainsString('The content hash covers the JSON package', $this->certificatePdf());
    }

    public function test_an_uploaded_logo_is_printed_on_documents_until_removed(): void
    {
        $this->asAdmin()->post('/api/v1/admin/templates/certificate/images/logo', ['image' => UploadedFile::fake()->image('logo.png', 1200, 300)])
            ->assertOk()
            ->assertJsonPath('data.fields.3.custom', true)
            ->assertJsonPath('data.fields.3.image_url', route('admin.templates.images.show', ['template' => 'certificate', 'field' => 'logo']));

        $image = $this->asAdmin()->get('/api/v1/admin/templates/certificate/images/logo')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([600, 150], array_slice(getimagesizefromstring($image->getContent()), 0, 2));

        $pdf = $this->certificatePdf();
        $this->assertStringContainsString('/Subtype /Image /Width 600 /Height 150', $pdf);
        $this->assertStringContainsString('/XObject << /Im1', $pdf);

        $this->asAdmin()->post('/api/v1/admin/templates/certificate/images/issuer', ['image' => UploadedFile::fake()->image('x.png')])->assertNotFound();
        $this->asAdmin()->post('/api/v1/admin/templates/certificate/images/logo', ['image' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])
            ->assertUnprocessable();

        $this->asAdmin()->deleteJson('/api/v1/admin/templates/certificate/images/logo')->assertOk()->assertJsonPath('data.fields.3.custom', false);
        $this->asAdmin()->get('/api/v1/admin/templates/certificate/images/logo')->assertNotFound();
        $this->assertStringNotContainsString('DCTDecode', $this->certificatePdf());
        $this->assertSame([], Storage::disk(config('content-templates.disk'))->allFiles('templates'));
    }

    public function test_text_is_checked_against_each_fields_limit(): void
    {
        $this->asAdmin()->patchJson('/api/v1/admin/templates/crate_page', ['fields' => ['traced_badge' => str_repeat('x', 41)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.traced_badge');

        $this->asAdmin()->patchJson('/api/v1/admin/templates/unknown', ['fields' => ['a' => 'b']])->assertNotFound();
    }

    public function test_the_crate_page_copy_is_public_and_other_templates_are_not(): void
    {
        $this->asAdmin()->patchJson('/api/v1/admin/templates/crate_page', ['fields' => ['journey_heading' => 'From :app_name farms']])->assertOk();

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/public/templates/crate_page')
            ->assertOk()
            ->assertJsonPath('data.journey_heading', 'From '.config('app.name').' farms')
            ->assertJsonPath('data.traced_badge', 'Traced to source')
            ->assertJsonPath('data.missing_title', 'We could not find this crate');

        $this->getJson('/api/v1/public/templates/certificate')->assertNotFound();
        $this->getJson('/api/v1/admin/templates')->assertUnauthorized();
    }

    public function test_workspace_admins_cannot_edit_templates(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/v1/admin/templates')->assertForbidden();
        $this->patchJson('/api/v1/admin/templates/certificate', ['fields' => ['footer' => 'x']])->assertForbidden();
    }

    /**
     * Roles load once per user model, so each request acts as a freshly loaded admin, as in production.
     */
    protected function asAdmin(): static
    {
        Sanctum::actingAs($this->admin->fresh());

        return $this;
    }

    protected function certificatePdf(): string
    {
        Sanctum::actingAs($this->member);

        $run = $this->validate('AB-0001')->json('data.id');
        $id = $this->postJson('/api/v1/documents', ['validation_run_id' => $run])->json('data.id')
            ?? $this->getJson('/api/v1/documents')->json('data.0.id');

        return $this->get("/api/v1/documents/{$id}/download?format=pdf")->assertOk()->getContent();
    }
}
