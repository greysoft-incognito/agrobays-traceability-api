<?php

namespace Tests\Concerns;

use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Models\Tenant;
use Database\Seeders\EggPilotSeeder;
use Illuminate\Testing\TestResponse;

/**
 * Posts egg-chain events through the API, building envelopes from payloads.
 */
trait CapturesChainEvents
{
    use InteractsWithTenants;

    protected const STAGES = [
        'harvest.collected' => 'harvest',
        'lot.received' => 'aggregation',
        'storage.recorded' => 'storage',
        'lot.graded' => 'processing',
        'crates.packed' => 'distribution',
        'dispatch.sent' => 'distribution',
        'crate.assigned' => 'buyer',
        'production.recorded' => 'production',
        'entry.corrected' => 'processing',
        'origin.registered' => 'origin',
    ];

    protected function eggTenant(): Tenant
    {
        $this->seed(EggPilotSeeder::class);

        return Tenant::where('slug', 'eggs-agrobays')->firstOrFail();
    }

    protected function origin(Tenant $tenant, array $attributes = []): Origin
    {
        return $this->tenantContext()->runAs($tenant, fn () => Origin::factory()->create($attributes));
    }

    protected function capture(string $type, array $payload, array $envelope = []): TestResponse
    {
        return $this->postJson('/api/v1/events', $this->envelope($type, $payload, $envelope));
    }

    protected function envelope(string $type, array $payload, array $envelope = []): array
    {
        return [
            'id' => (string) str()->uuid7(),
            'type' => $type,
            'stage' => self::STAGES[$type],
            'schema_version' => 1,
            'occurred_at' => now()->toIso8601String(),
            'payload' => $payload,
            ...$envelope,
        ];
    }

    protected function harvest(string $code, Origin $origin, float $crates, array $facts = []): TestResponse
    {
        return $this->capture('harvest.collected', [
            'batch_code' => $code,
            'origin_code' => $origin->code,
            'commodity' => 'eggs',
            'quantity' => $this->crates($crates),
            'collected_on' => now()->toDateString(),
            'facts' => $facts,
        ]);
    }

    /**
     * @param  array<string, float>  $inputs  batch code => crates
     */
    protected function receive(string $lot, array $inputs, string $custody = 'segregated'): TestResponse
    {
        return $this->capture('lot.received', [
            'lot_code' => $lot,
            'inputs' => collect($inputs)->map(fn ($crates, $code) => ['batch_code' => $code, 'quantity' => $this->crates($crates)])->values()->all(),
            'custody_model' => $custody,
        ]);
    }

    /**
     * @param  array<string, array{0: string, 1: float}>  $outputs  batch code => [grade, crates]
     */
    protected function grade(string $input, float $taken, array $outputs, ?float $loss = null, array $facts = []): TestResponse
    {
        return $this->capture('lot.graded', [
            'input' => ['batch_code' => $input, 'quantity' => $this->crates($taken)],
            'outputs' => collect($outputs)->map(fn ($output, $code) => [
                'batch_code' => $code,
                'grade' => $output[0],
                'quantity' => $this->crates($output[1]),
            ])->values()->all(),
            'loss' => $loss === null ? null : ['quantity' => $this->crates($loss), 'reason' => 'breakage'],
            'facts' => $facts,
        ]);
    }

    /**
     * @param  array<int, string>  $crates
     */
    protected function pack(string $input, array $crates): TestResponse
    {
        return $this->capture('crates.packed', [
            'input' => ['batch_code' => $input, 'quantity' => $this->crates(count($crates))],
            'crates' => array_map(fn ($code) => ['code' => $code, 'quantity' => $this->crates(1)], $crates),
        ]);
    }

    protected function crates(float $quantity): array
    {
        return ['quantity' => $quantity, 'unit' => 'crate'];
    }
}
