<?php

namespace App\Http\Resources;

use DeviceDetector\DeviceDetector;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A device the user is signed in on, named from its user agent.
 *
 * @mixin PersonalAccessToken
 */
class DeviceTokenResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $device = new DeviceDetector($this->name);
        $device->parse();

        $os = $device->getOs();
        $name = $os['name'] ?? 'Unknown Device';
        $version = $os['version'] ?? '0.00';
        $platform = match (true) {
            in_array($device->getBrandName(), ['Apple', 'Microsoft']) => $device->getBrandName(),
            in_array($device->getOs('name'), ['Android', 'Ubuntu', 'Windows']) => $device->getOs('name'),
            $device->getClient('type') === 'browser' => $device->getClient('family'),
            default => $device->getBrandName(),
        };

        return [
            'id' => $this->id,
            'name' => collect([$device->getBrandName(), $name, "(v{$version})"])->implode(' '),
            'platform' => $platform ?: 'Unknown Platform',
            'platform_id' => str($platform ?: 'question')->slug('-')->toString(),
            'current' => $this->id === $request->user()?->currentAccessToken()?->id,
            'last_used' => $this->last_used_at?->diffInHours() > 24
                ? $this->last_used_at?->format('d M Y')
                : $this->last_used_at?->diffForHumans(),
        ];
    }
}
