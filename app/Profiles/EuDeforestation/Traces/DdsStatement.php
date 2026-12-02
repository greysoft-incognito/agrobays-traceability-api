<?php

namespace App\Profiles\EuDeforestation\Traces;

/**
 * The due-diligence statement TRACES expects, read from an issued due-diligence package and the
 * operator's filing inputs.
 */
class DdsStatement
{
    /**
     * @param  array<string, mixed>  $content  Document content holding the GeoJSON package.
     * @param  array<string, mixed>  $inputs
     */
    public function __construct(protected array $content, protected array $inputs) {}

    public function internalReference(): string
    {
        return (string) $this->content['number'];
    }

    public function activityType(): string
    {
        return $this->inputs['activity_type'];
    }

    public function countryOfActivity(): ?string
    {
        return isset($this->inputs['country_of_activity']) ? strtoupper($this->inputs['country_of_activity']) : null;
    }

    public function borderCrossCountry(): ?string
    {
        return isset($this->inputs['border_cross_country']) ? strtoupper($this->inputs['border_cross_country']) : null;
    }

    public function comment(): ?string
    {
        return $this->inputs['comment'] ?? null;
    }

    public function geolocationConfidential(): bool
    {
        return (bool) ($this->inputs['geolocation_confidential'] ?? false);
    }

    public function descriptionOfGoods(): string
    {
        return str($this->inputs['description_of_goods'] ?? $this->statement()['commodity'] ?? 'Goods')->limit(150, '')->value();
    }

    public function hsHeading(): string
    {
        return preg_replace('/\D/', '', (string) $this->statement()['hs_heading']);
    }

    /**
     * Net mass in kilograms: from the batch quantity when it is weighed, otherwise from the inputs.
     */
    public function netWeight(): ?float
    {
        $statement = $this->statement();

        return match (strtolower((string) $statement['unit'])) {
            'kg' => (float) $statement['quantity'],
            't', 'tonne', 'tonnes' => (float) $statement['quantity'] * 1000,
            default => isset($this->inputs['net_weight_kg']) ? (float) $this->inputs['net_weight_kg'] : null,
        };
    }

    /**
     * One producer entry per country of production, each with its plots as base64 GeoJSON.
     * Producer names are left out, as in the package.
     *
     * @return list<array{country: string, geometry: string}>
     */
    public function producers(): array
    {
        return collect($this->content['package']['features'] ?? [])
            ->groupBy(fn (array $feature) => $feature['properties']['ProducerCountry'] ?? '')
            ->filter(fn ($features, string $country) => $country !== '')
            ->map(fn ($features, string $country) => [
                'country' => $country,
                'geometry' => base64_encode(json_encode(
                    ['type' => 'FeatureCollection', 'features' => $features->values()->all()],
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
                )),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function statement(): array
    {
        return $this->content['package']['due_diligence'];
    }
}
