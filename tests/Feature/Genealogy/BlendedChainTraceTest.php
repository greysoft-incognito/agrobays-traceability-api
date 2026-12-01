<?php

namespace Tests\Feature\Genealogy;

use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Models\BatchLink;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class BlendedChainTraceTest extends TestCase
{
    use CapturesChainEvents;

    protected const LEVELS = 24;

    protected const WIDTH = 6;

    protected Tenant $tenant;

    /**
     * Lots re-blended level after level: each lot draws equally from three lots of the level
     * below, so the number of paths from top to bottom grows as 3^LEVELS.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->eggTenant();
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));

        $event = $this->recordEvent($this->tenant);

        $this->tenantContext()->runAs($this->tenant, function () use ($event) {
            $previous = [];

            foreach (range(0, self::LEVELS) as $level) {
                $current = [];

                foreach (range(0, self::WIDTH - 1) as $index) {
                    $batch = Batch::create([
                        'code' => sprintf('BL-%02d-%d', $level, $index),
                        'kind' => 'lot',
                        'stage' => 'aggregation',
                        'quantity' => 300,
                        'unit' => 'crate',
                        'produced_at' => now(),
                        'created_by_event_id' => $event->id,
                    ]);

                    foreach ($previous ? [0, 1, 2] : [] as $offset) {
                        BatchLink::create([
                            'parent_id' => $previous[($index + $offset) % self::WIDTH]->id,
                            'child_id' => $batch->id,
                            'kind' => 'merge',
                            'quantity' => 100,
                            'unit' => 'crate',
                            'event_id' => $event->id,
                        ]);
                    }

                    $current[] = $batch;
                }

                $previous = $current;
            }
        });
    }

    public function test_tracing_back_through_blended_lots_adds_shares_per_level(): void
    {
        $top = sprintf('BL-%02d-0', self::LEVELS);

        $response = $this->getJson("/api/v1/batches/{$top}/trace?per_page=100&page=2")->assertOk();

        $bottom = collect($response->json('data'))->where('depth', self::LEVELS);

        $this->assertCount(self::WIDTH, $bottom);
        $this->assertEqualsWithDelta(1.0, $bottom->sum('share'), 1e-6);
    }

    public function test_tracing_forward_through_blended_lots_adds_shares_per_level(): void
    {
        $response = $this->getJson('/api/v1/batches/BL-00-0/trace?direction=forward&per_page=100&page=2')->assertOk();

        $top = collect($response->json('data'))->where('depth', self::LEVELS);

        $this->assertEqualsWithDelta(1.0, $top->sum('share'), 1e-6);
    }
}
