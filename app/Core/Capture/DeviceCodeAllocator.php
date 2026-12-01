<?php

namespace App\Core\Capture;

use App\Core\Capture\Models\DeviceCodeRange;
use App\Core\Capture\Models\Event;
use App\Core\Support\CodeSequence;
use Illuminate\Support\Facades\DB;

/**
 * Keeps each field device stocked with code blocks from the workspace's code sequences. A new
 * block is reserved once enough events were recorded to use most of the current one.
 */
class DeviceCodeAllocator
{
    public const BLOCK_SIZE = 200;

    public const REFILL_AT = 0.75;

    /**
     * Code prefix => the event type that uses one code of it per event, or per crate for AB.
     */
    public const PREFIXES = [
        'ORG' => 'origin.registered',
        'H' => 'harvest.collected',
        'AG' => 'lot.received',
        'G' => 'lot.graded',
        'AB' => 'crates.packed',
        'DS' => 'dispatch.sent',
    ];

    public function __construct(protected CodeSequence $sequence) {}

    /**
     * The current block per prefix for a device, reserving fresh ones where needed.
     *
     * @return array<int, DeviceCodeRange>
     */
    public function stock(string $deviceId, ?int $userId): array
    {
        return collect(self::PREFIXES)
            ->map(function (string $type, string $prefix) use ($deviceId, $userId) {
                $current = DeviceCodeRange::where('device_id', $deviceId)->where('prefix', $prefix)->latest('created_at')->first();

                return $current && $this->used($current, $type) < $current->size() * self::REFILL_AT
                    ? $current
                    : $this->reserve($deviceId, $userId, $prefix, self::BLOCK_SIZE);
            })
            ->values()
            ->all();
    }

    public function reserve(string $deviceId, ?int $userId, string $prefix, int $count): DeviceCodeRange
    {
        $range = $this->sequence->reserve($prefix, $count);

        return DeviceCodeRange::create([
            'user_id' => $userId,
            'device_id' => $deviceId,
            'prefix' => $prefix,
            'first' => $range['from'],
            'last' => $range['to'],
            'width' => CodeSequence::DEFAULT_WIDTH,
        ]);
    }

    /**
     * Codes of this prefix spent since the block was reserved, counted from the events its user
     * synced (or the device, for blocks without a user). Counting by user may refill early when
     * someone uses two phones, which only skips some codes.
     */
    protected function used(DeviceCodeRange $range, string $type): int
    {
        $events = Event::query()
            ->when(
                $range->user_id,
                fn ($query, $userId) => $query->where('actor_id', $userId),
                fn ($query) => $query->where('device_id', $range->device_id),
            )
            ->where('type', $type)
            ->where('recorded_at', '>=', $range->created_at);

        return (int) ($type === 'crates.packed'
            ? $events->sum(DB::raw("jsonb_array_length(payload->'crates')"))
            : $events->count());
    }
}
