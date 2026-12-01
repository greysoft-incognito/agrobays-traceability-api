<?php

namespace Database\Factories;

use App\Core\Registry\Enums\CaptureMethod;
use App\Core\Registry\Enums\OriginKind;
use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Origin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Origin>
 */
class OriginFactory extends Factory
{
    protected $model = Origin::class;

    public function definition(): array
    {
        return [
            'actor_id' => Actor::factory(),
            'code' => 'ORG-'.fake()->unique()->numerify('9####'),
            'name' => fake()->lastName().' Layer Farm',
            'kind' => OriginKind::FACILITY,
            'geometry' => ['type' => 'Point', 'coordinates' => [7.4386, 10.5105]],
            'accuracy_m' => 6.5,
            'capture_method' => CaptureMethod::GPS,
        ];
    }
}
