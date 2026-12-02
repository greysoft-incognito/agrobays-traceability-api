<?php

namespace App\Http\Controllers\Workspace;

use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\WorkspaceSettings;
use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\UpdateWorkspaceRequest;
use App\Http\Resources\Workspace\WorkspaceResource;

/**
 * The current workspace, as its own admins see and change it.
 */
class WorkspaceController extends Controller
{
    public function show(TenantContext $context)
    {
        return new WorkspaceResource($context->tenant());
    }

    /**
     * Rename the workspace, pick the profile lots are checked against, or turn the storefront
     * crate lookup on or off. Only platform admins change a workspace's status.
     */
    public function update(UpdateWorkspaceRequest $request, TenantContext $context, WorkspaceSettings $settings)
    {
        $tenant = $settings->update($context->tenant(), $request->safe()->except('status'));

        return (new WorkspaceResource($tenant))->respond(HttpStatus::ACCEPTED, __('Workspace updated.'));
    }
}
