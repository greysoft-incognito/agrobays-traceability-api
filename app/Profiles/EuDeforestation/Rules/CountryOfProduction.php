<?php

namespace App\Profiles\EuDeforestation\Rules;

use App\Profiles\Rules\ReadsOrigins;
use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * Every plot names its country of production as an ISO 3166-1 alpha-2 code (Art. 9(1)(b)).
 */
class CountryOfProduction implements Requirement
{
    use ReadsOrigins;

    public const FACT = 'eudr.country_of_production';

    public function key(): string
    {
        return 'plot.country';
    }

    public function title(): string
    {
        return __('Country of production recorded');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $scope = __('Every contributing plot');
        $origins = $this->origins($snapshot);

        if (! $origins) {
            return $this->noHarvest($snapshot, $scope);
        }

        foreach ($origins as $origin) {
            if (! self::countryOf($snapshot, $origin)) {
                return RequirementResult::gap($this, $scope, $origin['code'], __(':name (:code) has no country of production. Record it as a two-letter ISO code, e.g. NG.', [
                    'name' => $origin['name'],
                    'code' => $origin['code'],
                ]), __('Country missing'), $this->originRef($origin));
            }
        }

        return RequirementResult::met($this, collect($origins)->map(fn (array $origin) => self::countryOf($snapshot, $origin))->unique()->implode(', '));
    }

    public static function countryOf(LineageSnapshot $snapshot, array $origin): ?string
    {
        $value = $snapshot->fact('origin', $origin['code'], self::FACT)['value'] ?? null;

        return is_string($value) && preg_match('/^[A-Z]{2}$/', $value) ? $value : null;
    }
}
