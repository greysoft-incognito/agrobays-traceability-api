<?php

namespace Tests\Feature\Assurance;

use App\Core\Assurance\Models\Submission;
use App\Core\Assurance\Models\SubmissionCredential;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Profiles\EuDeforestation\Traces\TracesClient;
use App\Trace\Assurance\DocumentSubmitter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsEudrLots;
use Tests\TestCase;

class TracesSubmissionTest extends TestCase
{
    use BuildsEudrLots;

    protected const DDS_UUID = '0b5e4b0c-6f1a-4f0e-9b5b-2c1d3e4f5a6b';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpEudrWorkspace();
    }

    public function test_a_due_diligence_package_is_filed_and_its_reference_number_collected(): void
    {
        $this->fakeTraces(status: 'AVAILABLE');
        $document = $this->issuePackage();
        $this->saveCredentials();

        $submission = $this->postJson("/api/v1/documents/{$document}/submissions", [
            'activity_type' => 'EXPORT',
            'border_cross_country' => 'nl',
        ])
            ->assertAccepted()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.external_id', self::DDS_UUID)
            ->assertJsonPath('data.environment', 'acceptance')
            ->assertJsonPath('data.attempts', 1)
            ->json('data.id');

        Http::assertSent(function (Request $request) {
            $body = $request->body();

            return $request->url() === TracesClient::ENDPOINTS['acceptance']
                && $request->header('SOAPAction') === ['submitDds']
                && str_contains($body, '<wsse:Username>trader-ng</wsse:Username>')
                && str_contains($body, '<base:WebServiceClientId>eudr-test</base:WebServiceClientId>')
                && str_contains($body, '<dds:activityType>EXPORT</dds:activityType>')
                && str_contains($body, '<dds:borderCrossCountry>NL</dds:borderCrossCountry>')
                && str_contains($body, '<dds:hsHeading>1801</dds:hsHeading>')
                && str_contains($body, '<eudrCommon:netWeight>400</eudrCommon:netWeight>')
                && str_contains($body, '<dds:country>NG</dds:country>')
                && ! str_contains($body, 'secret-key')
                && ! str_contains($body, 'Farmer');
        });

        $this->artisan('submissions:check')->expectsOutput('0 filings checked.')->assertSuccessful();

        $this->travel(DocumentSubmitter::CHECK_INTERVAL_MINUTES + 1)->minutes();
        $this->artisan('submissions:check')->expectsOutput('1 filing checked.')->assertSuccessful();

        $this->getJson("/api/v1/submissions/{$submission}")
            ->assertOk()
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.reference_number', '25NGXXXXXXXXXX')
            ->assertJsonPath('data.verification_number', 'ABCD1234');

        $this->postJson("/api/v1/documents/{$document}/submissions", ['activity_type' => 'EXPORT'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');
    }

    public function test_a_refused_filing_fails_with_the_reason_and_can_be_sent_again(): void
    {
        Http::fakeSequence()
            ->push($this->fault('Invalid security token', 'UNAUTHORIZED'), 500)
            ->push($this->soap('<dds:SubmitDdsResponse><dds:uuid>'.self::DDS_UUID.'</dds:uuid></dds:SubmitDdsResponse>'));

        $document = $this->issuePackage();
        $this->saveCredentials();

        $submission = $this->postJson("/api/v1/documents/{$document}/submissions", ['activity_type' => 'IMPORT', 'country_of_activity' => 'DE'])
            ->assertAccepted()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.detail', 'Invalid security token: UNAUTHORIZED')
            ->json('data.id');

        $this->postJson("/api/v1/submissions/{$submission}/retry")
            ->assertAccepted()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.attempts', 2)
            ->assertJsonPath('data.detail', null);

        $this->postJson("/api/v1/submissions/{$submission}/retry")->assertUnprocessable();

        $this->getJson('/api/v1/submissions?status=submitted')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_filing_needs_credentials_and_the_operator_inputs(): void
    {
        Http::fake();
        $document = $this->issuePackage();

        $this->postJson("/api/v1/documents/{$document}/submissions", ['activity_type' => 'EXPORT'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pathway');

        $this->saveCredentials();

        $this->postJson("/api/v1/documents/{$document}/submissions", ['activity_type' => 'BARTER'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('activity_type');

        Http::assertNothingSent();
    }

    public function test_only_client_admins_manage_credentials_and_secrets_are_never_returned(): void
    {
        $this->putJson('/api/v1/submission-credentials/eu-traces', $this->credentials())->assertForbidden();

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN));

        $this->putJson('/api/v1/submission-credentials/unknown', $this->credentials())->assertNotFound();
        $this->putJson('/api/v1/submission-credentials/eu-traces', ['environment' => 'staging'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['environment', 'username', 'authentication_key']);

        $saved = $this->putJson('/api/v1/submission-credentials/eu-traces', $this->credentials())
            ->assertAccepted()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.environment', 'acceptance');

        $this->assertStringNotContainsString('secret-key', $saved->getContent());

        $this->getJson('/api/v1/submission-credentials')
            ->assertOk()
            ->assertJsonPath('data.0.pathway', 'eu-traces')
            ->assertJsonPath('data.0.configured', true);

        $stored = $this->tenantContext()->runAs($this->tenant, fn () => SubmissionCredential::sole());
        $this->assertSame('secret-key', $stored->secrets['authentication_key']);
        $this->assertStringNotContainsString('secret-key', (string) $stored->getRawOriginal('secrets'));
    }

    public function test_other_workspaces_cannot_see_a_filing(): void
    {
        $this->fakeTraces(status: 'AVAILABLE');
        $document = $this->issuePackage();
        $this->saveCredentials();
        $submission = $this->postJson("/api/v1/documents/{$document}/submissions", ['activity_type' => 'EXPORT'])->json('data.id');

        $other = Tenant::factory()->create();
        Sanctum::actingAs($this->memberOf($other, AccessLevel::OPERATOR));

        $this->getJson("/api/v1/submissions/{$submission}", ['X-Tenant' => $other->id])->assertNotFound();
        $this->assertSame(1, $this->tenantContext()->runAs($this->tenant, fn () => Submission::count()));
    }

    protected function issuePackage(): string
    {
        $this->cocoaLot('AG-0901', [$this->plot('ORG-0901', self::POLYGON)]);
        $run = $this->validate('AG-0901')->assertJsonPath('data.status', 'met')->json('data.id');

        return $this->postJson('/api/v1/documents', ['validation_run_id' => $run])->assertCreated()->json('data.id');
    }

    protected function saveCredentials(): void
    {
        $this->tenantContext()->runAs($this->tenant, fn () => SubmissionCredential::create([
            'pathway' => 'eu-traces',
            'environment' => 'acceptance',
            'secrets' => collect($this->credentials())->except('environment')->all(),
        ]));
    }

    /**
     * @return array<string, string>
     */
    protected function credentials(): array
    {
        return ['environment' => 'acceptance', 'username' => 'trader-ng', 'authentication_key' => 'secret-key'];
    }

    protected function fakeTraces(string $status): void
    {
        Http::fake(fn (Request $request) => Http::response(match ($request->header('SOAPAction')[0] ?? null) {
            'submitDds' => $this->soap('<dds:SubmitDdsResponse><dds:uuid>'.self::DDS_UUID.'</dds:uuid></dds:SubmitDdsResponse>'),
            default => $this->soap(<<<XML
                <dds:GetDdsInfoResponse><dds:statementInfo>
                    <dds:identifier>{$this->ddsUuid()}</dds:identifier>
                    <dds:referenceNumber>25NGXXXXXXXXXX</dds:referenceNumber>
                    <dds:verificationNumber>ABCD1234</dds:verificationNumber>
                    <dds:status>{$status}</dds:status>
                </dds:statementInfo></dds:GetDdsInfoResponse>
                XML),
        }));
    }

    protected function ddsUuid(): string
    {
        return self::DDS_UUID;
    }

    protected function soap(string $body): string
    {
        return '<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/" xmlns:dds="'.TracesClient::NS_DDS.'"><S:Body>'.$body.'</S:Body></S:Envelope>';
    }

    protected function fault(string $reason, string $code): string
    {
        return $this->soap("<S:Fault><faultcode>S:Client</faultcode><faultstring>{$reason}</faultstring><detail><ns2:BusinessRulesValidationException xmlns:ns2=\"".TracesClient::NS_DDS."\"><ns2:error>{$code}</ns2:error></ns2:BusinessRulesValidationException></detail></S:Fault>");
    }
}
