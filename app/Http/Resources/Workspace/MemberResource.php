<?php

namespace App\Http\Resources\Workspace;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Models\User;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * A workspace member with their access level and device activity. Expects `access_level`,
 * `tokens_count` and `tokens_max_last_used_at` selected on the user.
 *
 * @mixin User
 */
class MemberResource extends JsonResource
{
    public const ACTIVE_WITHIN_MINUTES = 15;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $level = AccessLevel::from($this->access_level);
        $devices = (int) $this->tokens_count;
        $lastSeen = $this->tokens_max_last_used_at ? now()->parse($this->tokens_max_last_used_at) : null;

        return [
            'id' => (string) $this->id,
            'name' => $this->fullname,
            'initials' => collect([$this->firstname, $this->lastname])->filter()->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode(''),
            'email' => $this->email,
            'phone' => $this->phone,
            /** @var AccessLevel */
            'access_level' => $level,
            'role_label' => str($level->value)->headline()->toString(),
            'devices_label' => $devices ? trans_choice(':count device|:count devices', $devices) : __('No devices'),
            /** @var 'active'|'offline'|'invited' */
            'status' => match (true) {
                $devices === 0 => 'invited',
                $lastSeen?->gt(now()->subMinutes(self::ACTIVE_WITHIN_MINUTES)) => 'active',
                default => 'offline',
            },
            'last_seen_at' => $lastSeen,
        ];
    }
}
