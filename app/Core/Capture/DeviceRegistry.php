<?php

namespace App\Core\Capture;

use App\Core\Capture\Models\FieldDevice;
use App\Core\Metering\UsageMeter;

/**
 * Records each field device's last contact and the size of the queue it reports, and counts it
 * towards the month's billable usage.
 */
class DeviceRegistry
{
    public function __construct(protected UsageMeter $usage) {}

    /**
     * @param  int|null  $queued  events still on the phone after this contact; null keeps the last report
     */
    public function seen(string $deviceId, ?int $userId, ?int $queued = null): FieldDevice
    {
        $device = FieldDevice::firstOrNew(['device_id' => $deviceId]);

        $device->fill([
            'user_id' => $userId ?? $device->user_id,
            'queued' => $queued ?? $device->queued ?? 0,
            'last_seen_at' => now(),
        ])->save();

        $this->usage->deviceSeen($deviceId);

        return $device;
    }
}
