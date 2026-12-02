<?php

namespace App\Profiles\EuDeforestation\Traces;

use App\Trace\Assurance\Contracts\SubmissionAdapter;
use App\Trace\Assurance\SubmissionReply;
use Illuminate\Validation\Rule;

/**
 * Files EU Deforestation due-diligence packages as due-diligence statements in the EU
 * Information System (TRACES), through its DDS web service. See docs/submissions/eu-traces.md.
 */
class TracesAdapter implements SubmissionAdapter
{
    public const PATHWAY = 'eu-traces';

    public const ACTIVITY_TYPES = ['IMPORT', 'EXPORT', 'DOMESTIC'];

    public function __construct(protected TracesClient $client) {}

    public function pathway(): string
    {
        return self::PATHWAY;
    }

    public function label(): string
    {
        return __('EU Information System (TRACES)');
    }

    public function environments(): array
    {
        return array_keys(TracesClient::ENDPOINTS);
    }

    public function credentialRules(): array
    {
        return [
            'environment' => ['required', Rule::in($this->environments())],
            /** EU Login username shown in the TRACES profile. */
            'username' => ['required', 'string', 'max:255'],
            /** Authentication key from the profile's Web Services Access section. */
            'authentication_key' => ['required', 'string', 'max:255'],
            /** Web service client id from the same section. Defaults to eudr-test in acceptance and eudr-repository in production. */
            'client_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function inputRules(): array
    {
        return [
            'activity_type' => ['required', Rule::in(self::ACTIVITY_TYPES)],
            /** ISO 3166-1 alpha-2 code of the EU member state of the activity. */
            'country_of_activity' => ['nullable', 'string', 'size:2', 'alpha'],
            /** Entry country for an import, exit country for an export. */
            'border_cross_country' => ['nullable', 'string', 'size:2', 'alpha'],
            /** Defaults to the commodity name. */
            'description_of_goods' => ['nullable', 'string', 'max:150'],
            /** Needed when the batch is not counted in kilograms or tonnes. */
            'net_weight_kg' => ['nullable', 'numeric', 'gt:0'],
            'geolocation_confidential' => ['boolean'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function inputProblems(array $content, array $inputs): array
    {
        $statement = $content['package']['due_diligence'] ?? null;

        return array_filter([
            'document' => $statement ? null : __('Only EU Deforestation due-diligence packages can be filed with TRACES.'),
            'net_weight_kg' => $statement && (new DdsStatement($content, $inputs))->netWeight() === null
                ? __('Give the net weight in kilograms: the batch is counted in :unit.', ['unit' => $statement['unit']])
                : null,
        ]);
    }

    public function submit(array $content, array $inputs, string $environment, array $secrets): SubmissionReply
    {
        return $this->client->submitDds(new DdsStatement($content, $inputs), $environment, $secrets);
    }

    public function check(string $externalId, string $environment, array $secrets): SubmissionReply
    {
        return $this->client->getDds($externalId, $environment, $secrets);
    }
}
