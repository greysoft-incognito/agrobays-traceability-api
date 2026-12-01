<?php

namespace App\Core\Registry\Models;

use App\Core\Registry\Enums\CaptureMethod;
use App\Core\Registry\Enums\OriginKind;
use App\Core\Support\Casts\GeoJsonGeometry;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\OriginFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a commodity originates: a GPS point, a mapped plot polygon or a facility.
 * Geometry and GPS accuracy are stored exactly as captured.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property OriginKind $kind
 * @property array $geometry
 * @property float|null $accuracy_m
 * @property CaptureMethod $capture_method
 * @property float|null $area_ha
 */
#[UseFactory(OriginFactory::class)]
class Origin extends Model
{
    use BelongsToTenant;
    use HasFactory;
    use HasUuids;

    public const CODE_PREFIX = 'ORG';

    protected $fillable = [
        'actor_id',
        'site_id',
        'code',
        'name',
        'kind',
        'geometry',
        'accuracy_m',
        'capture_method',
    ];

    protected $hidden = ['geometry_geojson'];

    protected function casts(): array
    {
        return [
            'kind' => OriginKind::class,
            'capture_method' => CaptureMethod::class,
            'geometry' => GeoJsonGeometry::class,
            'accuracy_m' => 'float',
            'area_ha' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('geojson', function (Builder $query) {
            $query->select('origins.*')->selectRaw(
                'ST_AsGeoJSON(origins.geometry, 7) as geometry_geojson,
                 case when geometrytype(origins.geometry) in (\'POLYGON\', \'MULTIPOLYGON\')
                     then round((ST_Area(origins.geometry::geography) / 10000)::numeric, 4) end as area_ha'
            );
        });

        static::saving(function (Origin $origin) {
            unset($origin->geometry_geojson, $origin->area_ha);
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
