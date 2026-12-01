<?php

namespace App\Core\Support\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Stores a GeoJSON geometry in a PostGIS geometry(…, 4326) column and reads it back as an
 * array. Reading relies on the model selecting `ST_AsGeoJSON(column) as {column}_geojson`,
 * so a freshly written model must be fetched again (not refresh(), which skips global scopes).
 */
class GeoJsonGeometry implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        $geojson = $attributes["{$key}_geojson"] ?? null;

        return $geojson ? json_decode($geojson, true) : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        $json = DB::connection()->getPdo()->quote(json_encode($value));

        return DB::raw("ST_SetSRID(ST_GeomFromGeoJSON({$json}), 4326)");
    }
}
