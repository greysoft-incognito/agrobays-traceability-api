<?php

namespace App\Profiles\EuDeforestation\Traces;

use App\Trace\Assurance\SubmissionRefused;
use App\Trace\Assurance\SubmissionReply;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use XMLWriter;

/**
 * SOAP client for the EUDR due-diligence statement service (V4), signed with a WS-Security
 * UsernameToken password digest.
 */
class TracesClient
{
    public const ENDPOINTS = [
        'acceptance' => 'https://acceptance.eudr.webcloud.ec.europa.eu/tracesnt/ws/EUDRDueDiligenceStatementServiceV4',
        'production' => 'https://eudr.webcloud.ec.europa.eu/tracesnt/ws/EUDRDueDiligenceStatementServiceV4',
    ];

    public const CLIENT_IDS = [
        'acceptance' => 'eudr-test',
        'production' => 'eudr-repository',
    ];

    public const NS_SOAP = 'http://schemas.xmlsoap.org/soap/envelope/';

    public const NS_DDS = 'http://ec.europa.eu/tracesnt/certificate/eudr/due-diligence-statement/v4';

    public const NS_COMMON = 'http://ec.europa.eu/tracesnt/certificate/eudr/common/v4';

    public const NS_BASE = 'http://ec.europa.eu/sanco/tracesnt/base/v4';

    public const NS_WSSE = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';

    public const NS_WSU = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd';

    public const PASSWORD_DIGEST = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordDigest';

    public const BASE64_BINARY = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-soap-message-security-1.0#Base64Binary';

    public const TIMEOUT_SECONDS = 60;

    /**
     * Files a statement and returns the DDS identifier TRACES assigned.
     *
     * @param  array<string, string>  $secrets
     */
    public function submitDds(DdsStatement $statement, string $environment, array $secrets): SubmissionReply
    {
        $response = $this->call('submitDds', $environment, $secrets, fn (XMLWriter $xml) => $this->writeSubmitRequest($xml, $statement));
        $uuid = $this->first($response, 'uuid') ?? throw new SubmissionRefused(__('TRACES did not return a statement identifier.'));

        return SubmissionReply::pending($uuid);
    }

    /**
     * The statement's status, and its reference and verification numbers once issued.
     *
     * @param  array<string, string>  $secrets
     */
    public function getDds(string $uuid, string $environment, array $secrets): SubmissionReply
    {
        $response = $this->call('getDds', $environment, $secrets, function (XMLWriter $xml) use ($uuid) {
            $xml->startElementNs('dds', 'GetDdsRequest', null);
            $xml->writeElementNs('dds', 'uuidList', null, $uuid);
            $xml->endElement();
        });

        $status = $this->first($response, 'status');
        $detail = $this->first($response, 'referenceNumberInfo') ?? $this->first($response, 'rejectionReason');

        return match ($status) {
            'AVAILABLE', 'ARCHIVED', 'GROUPED' => SubmissionReply::available(
                $uuid,
                $this->first($response, 'referenceNumber'),
                $this->first($response, 'verificationNumber'),
                $detail,
            ),
            'REJECTED' => SubmissionReply::rejected($uuid, $detail),
            'WITHDRAWN', 'CANCELLED', 'OBSOLETE' => SubmissionReply::withdrawn($uuid, $detail),
            default => SubmissionReply::pending($uuid, $detail),
        };
    }

    /**
     * Password digest per the WS-Security UsernameToken profile: Base64(SHA-1(nonce + created + key)).
     */
    public static function digest(string $nonce, string $created, string $key): string
    {
        return base64_encode(sha1($nonce.$created.$key, true));
    }

    /**
     * @param  array<string, string>  $secrets
     */
    protected function call(string $operation, string $environment, array $secrets, callable $body): DOMXPath
    {
        $envelope = $this->envelope($environment, $secrets, $body);

        $response = Http::timeout(self::TIMEOUT_SECONDS)
            ->withHeaders(['Content-Type' => 'text/xml; charset=utf-8', 'SOAPAction' => $operation])
            ->withBody($envelope, 'text/xml; charset=utf-8')
            ->post(config("services.traces.endpoints.{$environment}") ?? self::ENDPOINTS[$environment]);

        $xpath = $this->parse($response->body());

        if ($fault = $this->fault($xpath)) {
            throw new SubmissionRefused($fault);
        }

        if ($response->failed()) {
            throw new SubmissionRefused(__('TRACES answered HTTP :status.', ['status' => $response->status()]));
        }

        return $xpath;
    }

    /**
     * @param  array<string, string>  $secrets
     */
    protected function envelope(string $environment, array $secrets, callable $body): string
    {
        $now = now()->utc();
        $created = $now->format('Y-m-d\TH:i:s\Z');
        $nonce = random_bytes(16);

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs('soapenv', 'Envelope', self::NS_SOAP);
        $xml->writeAttribute('xmlns:dds', self::NS_DDS);
        $xml->writeAttribute('xmlns:eudrCommon', self::NS_COMMON);
        $xml->writeAttribute('xmlns:base', self::NS_BASE);

        $xml->startElementNs('soapenv', 'Header', null);
        $xml->startElementNs('wsse', 'Security', self::NS_WSSE);
        $xml->writeAttribute('xmlns:wsu', self::NS_WSU);
        $xml->writeAttributeNs('soapenv', 'mustUnderstand', null, '1');

        $xml->startElementNs('wsu', 'Timestamp', null);
        $xml->writeAttributeNs('wsu', 'Id', null, 'TS-'.bin2hex(random_bytes(8)));
        $xml->writeElementNs('wsu', 'Created', null, $created);
        $xml->writeElementNs('wsu', 'Expires', null, $now->copy()->addMinutes(5)->format('Y-m-d\TH:i:s\Z'));
        $xml->endElement();

        $xml->startElementNs('wsse', 'UsernameToken', null);
        $xml->writeAttributeNs('wsu', 'Id', null, 'UT-'.bin2hex(random_bytes(8)));
        $xml->writeElementNs('wsse', 'Username', null, $secrets['username'] ?? '');
        $xml->startElementNs('wsse', 'Password', null);
        $xml->writeAttribute('Type', self::PASSWORD_DIGEST);
        $xml->text(self::digest($nonce, $created, $secrets['authentication_key'] ?? ''));
        $xml->endElement();
        $xml->startElementNs('wsse', 'Nonce', null);
        $xml->writeAttribute('EncodingType', self::BASE64_BINARY);
        $xml->text(base64_encode($nonce));
        $xml->endElement();
        $xml->writeElementNs('wsu', 'Created', null, $created);
        $xml->endElement();

        $xml->endElement();
        $xml->writeElementNs('base', 'WebServiceClientId', null, ($secrets['client_id'] ?? '') ?: self::CLIENT_IDS[$environment]);
        $xml->endElement();

        $xml->startElementNs('soapenv', 'Body', null);
        $body($xml);
        $xml->endElement();

        $xml->endElement();

        return $xml->outputMemory();
    }

    protected function writeSubmitRequest(XMLWriter $xml, DdsStatement $statement): void
    {
        $xml->startElementNs('dds', 'SubmitDdsRequest', null);
        $xml->writeElementNs('dds', 'operatorRole', null, 'OPERATOR');

        $xml->startElementNs('dds', 'statement', null);
        $xml->writeElementNs('dds', 'internalReferenceNumber', null, $statement->internalReference());
        $xml->writeElementNs('dds', 'activityType', null, $statement->activityType());
        $this->optional($xml, 'countryOfActivity', $statement->countryOfActivity());
        $this->optional($xml, 'borderCrossCountry', $statement->borderCrossCountry());
        $this->optional($xml, 'comment', $statement->comment());

        $xml->startElementNs('dds', 'commodities', null);
        $xml->startElementNs('dds', 'descriptors', null);
        $xml->writeElementNs('eudrCommon', 'descriptionOfGoods', null, $statement->descriptionOfGoods());
        $xml->startElementNs('eudrCommon', 'goodsMeasure', null);
        $xml->writeElementNs('eudrCommon', 'netWeight', null, $this->number($statement->netWeight()));
        $xml->endElement();
        $xml->endElement();
        $xml->writeElementNs('dds', 'hsHeading', null, $statement->hsHeading());

        foreach ($statement->producers() as $producer) {
            $xml->startElementNs('dds', 'producers', null);
            $xml->writeElementNs('dds', 'country', null, $producer['country']);

            if (! $statement->geolocationConfidential()) {
                $xml->writeElementNs('dds', 'geometryGeojson', null, $producer['geometry']);
            }

            $xml->endElement();
        }

        $xml->endElement();
        $xml->writeElementNs('dds', 'geoLocationConfidential', null, $statement->geolocationConfidential() ? 'true' : 'false');
        $xml->endElement();
        $xml->endElement();
    }

    protected function optional(XMLWriter $xml, string $name, ?string $value): void
    {
        if ($value !== null && $value !== '') {
            $xml->writeElementNs('dds', $name, null, $value);
        }
    }

    protected function number(?float $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
    }

    protected function parse(string $body): DOMXPath
    {
        $document = new DOMDocument;

        if (trim($body) === '' || ! @$document->loadXML($body, LIBXML_NONET)) {
            throw new SubmissionRefused(__('TRACES sent a response that is not XML.'));
        }

        return new DOMXPath($document);
    }

    protected function fault(DOMXPath $xpath): ?string
    {
        $fault = $xpath->query('//*[local-name()="Fault"]')->item(0);

        if (! $fault instanceof DOMElement) {
            return null;
        }

        $reason = $this->first($xpath, 'faultstring', $fault) ?? __('TRACES refused the request.');
        $details = collect(iterator_to_array($xpath->query('.//*[local-name()="detail"]//*[not(*)]', $fault)))
            ->map(fn (DOMElement $node) => trim($node->textContent))
            ->filter()
            ->unique()
            ->implode('; ');

        return $details ? "{$reason}: {$details}" : $reason;
    }

    protected function first(DOMXPath $xpath, string $name, ?DOMElement $context = null): ?string
    {
        $node = $xpath->query(".//*[local-name()=\"{$name}\"]", $context ?? $xpath->document->documentElement)->item(0);
        $value = $node ? trim($node->textContent) : '';

        return $value === '' ? null : $value;
    }
}
