<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the tenant for an authenticated request from the X-Tenant header, falling back
 * to the user's current tenant, and applies it to the tenant context.
 */
class ResolveTenant
{
    public const HEADER = 'X-Tenant';

    public function __construct(protected TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_unless($user, Response::HTTP_UNAUTHORIZED);

        $tenantId = $request->header(self::HEADER) ?: $user->current_tenant_id;
        $tenant = $tenantId && str($tenantId)->isUuid() ? Tenant::find($tenantId) : null;

        abort_unless(
            $tenant && $tenant->isActive() && $user->isMemberOf($tenant),
            Response::HTTP_FORBIDDEN,
            __('You do not have access to this workspace.')
        );

        $this->context->set($tenant);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->clear();
    }
}
