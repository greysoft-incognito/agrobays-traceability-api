<?php

namespace App\Core\Access;

use App\Core\Access\Enums\AccessAction;
use App\Core\Access\Enums\AccessChannel;
use App\Core\Access\Models\AccessLog;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Writes the access log for the active tenant.
 */
class AccessAudit
{
    public function __construct(protected TenantContext $context, protected Request $request) {}

    public function allowed(AccessAction $action, ?string $subject = null, array $context = []): AccessLog
    {
        return $this->record($action, $subject, 'allowed', $context);
    }

    public function denied(AccessAction $action, ?string $subject = null, array $context = []): AccessLog
    {
        return $this->record($action, $subject, 'denied', $context);
    }

    protected function record(AccessAction $action, ?string $subject, string $decision, array $context): AccessLog
    {
        /** @var User|null $user */
        $user = $this->request->user();
        $tenant = $this->context->tenant();

        return AccessLog::create([
            'user_id' => $user?->id,
            'channel' => $user ? AccessChannel::fromLevel($tenant ? $user->accessLevelIn($tenant) : null) : AccessChannel::PUBLIC,
            'action' => $action,
            'subject_ref' => $subject,
            'decision' => $decision,
            'context' => $context,
            'ip_hash' => $this->request->ip() ? hash_hmac('sha256', $this->request->ip(), config('app.key')) : null,
        ]);
    }
}
