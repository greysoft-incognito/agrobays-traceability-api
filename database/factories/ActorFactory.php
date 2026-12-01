<?php

namespace Database\Factories;

use App\Core\Registry\Enums\ActorType;
use App\Core\Registry\Enums\VerificationStatus;
use App\Core\Registry\Models\Actor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Actor>
 */
class ActorFactory extends Factory
{
    protected $model = Actor::class;

    public function definition(): array
    {
        return [
            'code' => 'ACT-'.fake()->unique()->numerify('9####'),
            'type' => ActorType::PRODUCER,
            'roles' => [ActorType::PRODUCER->value],
            'pseudonym' => 'Producer '.fake()->unique()->bothify('?????'),
        ];
    }

    public function verified(): static
    {
        return $this->state(['verification_status' => VerificationStatus::VERIFIED]);
    }

    public function withIdentity(string $legalName = 'Amina Bello', ?string $phone = '+2348030000001'): static
    {
        return $this->afterCreating(fn (Actor $actor) => $actor->identity()->create([
            'legal_name' => $legalName,
            'phone' => $phone,
        ]));
    }
}
