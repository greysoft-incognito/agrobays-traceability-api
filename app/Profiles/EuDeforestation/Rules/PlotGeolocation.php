<?php

namespace App\Profiles\EuDeforestation\Rules;

use App\Profiles\Rules\ReadsOrigins;
use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * Every plot is geolocated at the precision the regulation asks for: a point is enough for a
 * plot of up to four hectares, a larger plot needs its boundary polygon (Art. 2(28)). A point
 * plot's size comes from its `eudr.plot_area_ha` fact; a polygon's from its geometry.
 */
class PlotGeolocation implements Requirement
{
    use ReadsOrigins;

    public const POINT_LIMIT_HA = 4.0;

    public const AREA_FACT = 'eudr.plot_area_ha';

    public function key(): string
    {
        return 'plot.geolocation';
    }

    public function title(): string
    {
        return __('Plot geolocation at the required precision');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $scope = __('Every contributing plot');
        $origins = $this->origins($snapshot);

        if (! $origins) {
            return $this->noHarvest($snapshot, $scope);
        }

        foreach ($origins as $origin) {
            if ($gap = $this->gap($snapshot, $origin, $scope)) {
                return $gap;
            }
        }

        return RequirementResult::met($this, trans_choice(':count plot geolocated|:count plots geolocated', count($origins)));
    }

    public static function areaOf(LineageSnapshot $snapshot, array $origin): ?float
    {
        return $origin['area_ha'] ?? $snapshot->fact('origin', $origin['code'], self::AREA_FACT)['value'] ?? null;
    }

    protected function gap(LineageSnapshot $snapshot, array $origin, string $scope): ?RequirementResult
    {
        $geometry = $origin['geometry']['type'] ?? null;
        $area = self::areaOf($snapshot, $origin);
        $replace = ['name' => $origin['name'], 'code' => $origin['code'], 'area' => $area, 'limit' => self::POINT_LIMIT_HA];

        return match (true) {
            $origin['kind'] === 'facility' || ! $geometry => RequirementResult::gap($this, $scope, $origin['code'], __(':name (:code) is registered as a facility, not a plot of land. Register the plot it was produced on with a GPS point or boundary.', $replace), __('Not a plot of land'), $this->originRef($origin)),
            $geometry === 'Point' && $area === null => RequirementResult::gap($this, $scope, $origin['code'], __(':name (:code) has a GPS point but no plot size. Record its area in hectares, or walk its boundary.', $replace), __('Plot size unknown'), $this->originRef($origin)),
            $geometry === 'Point' && $area > self::POINT_LIMIT_HA => RequirementResult::gap($this, $scope, $origin['code'], __(':name (:code) covers :area ha, more than :limit ha, so a single point is not enough. Walk its boundary to capture the polygon.', $replace), __('Boundary needed'), $this->originRef($origin)),
            default => null,
        };
    }
}
