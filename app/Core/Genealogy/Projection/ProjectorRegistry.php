<?php

namespace App\Core\Genealogy\Projection;

use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Projection\Projectors\CrateAssignedProjector;
use App\Core\Genealogy\Projection\Projectors\CratesPackedProjector;
use App\Core\Genealogy\Projection\Projectors\DispatchSentProjector;
use App\Core\Genealogy\Projection\Projectors\HarvestCollectedProjector;
use App\Core\Genealogy\Projection\Projectors\LotGradedProjector;
use App\Core\Genealogy\Projection\Projectors\LotReceivedProjector;
use App\Core\Genealogy\Projection\Projectors\OriginRegisteredProjector;
use App\Core\Genealogy\Projection\Projectors\ProductionRecordedProjector;
use App\Core\Genealogy\Projection\Projectors\RecordOnlyProjector;
use App\Core\Genealogy\Projection\Projectors\StorageRecordedProjector;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Hands out a fresh projector for an event type.
 */
class ProjectorRegistry
{
    /**
     * @var array<string, class-string<Projector>>
     */
    public const PROJECTORS = [
        'origin.registered' => OriginRegisteredProjector::class,
        'production.recorded' => ProductionRecordedProjector::class,
        'harvest.collected' => HarvestCollectedProjector::class,
        'lot.received' => LotReceivedProjector::class,
        'storage.recorded' => StorageRecordedProjector::class,
        'lot.graded' => LotGradedProjector::class,
        'crates.packed' => CratesPackedProjector::class,
        'labels.printed' => RecordOnlyProjector::class,
        'dispatch.sent' => DispatchSentProjector::class,
        'crate.assigned' => CrateAssignedProjector::class,
    ];

    public function __construct(protected Container $container) {}

    public function for(string $type): Projector
    {
        $class = self::PROJECTORS[$type] ?? throw new InvalidArgumentException("No projector for {$type}.");

        return $this->container->make($class);
    }

    public function summary(Event $event): string
    {
        return $this->for($event->effectiveType())->summary($event->effectivePayload());
    }
}
