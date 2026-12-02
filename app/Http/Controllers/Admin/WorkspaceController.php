<?php

namespace App\Http\Controllers\Admin;

use App\Core\Registry\CommodityInstaller;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\WorkspaceSettings;
use App\Enums\HttpStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreWorkspaceRequest;
use App\Http\Requests\Workspace\UpdateWorkspaceRequest;
use App\Http\Resources\Admin\CommodityTemplateCollection;
use App\Http\Resources\Workspace\WorkspaceCollection;
use App\Http\Resources\Workspace\WorkspaceResource;
use App\Profiles\ProfileCatalog;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\ProfileEnabler;
use App\Trace\Workspace\WorkspaceOnboarding;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/**
 * Client workspaces, managed by the Agrobays platform team.
 */
class WorkspaceController extends Controller
{
    public function __construct(protected ProfileCatalog $catalog) {}

    /**
     * Client workspaces, newest first. Search by name or slug with `search`; filter by `status`.
     */
    public function index(Request $request)
    {
        Permission::MANAGE_WORKSPACES->authorize();

        $workspaces = Tenant::query()
            ->where('slug', '!=', Tenant::PLATFORM_SLUG)
            ->when($request->string('search')->value(), fn ($q, $search) => $q->where(fn ($q) => $q
                ->whereRaw('name ilike ?', ["%{$search}%"])
                ->orWhereRaw('slug ilike ?', ["%{$search}%"])))
            ->when($request->string('status')->value(), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate($this->perPage($request));

        return new WorkspaceCollection($workspaces);
    }

    /**
     * Set up a client workspace: its starter commodity, profiles and first admin.
     */
    public function store(StoreWorkspaceRequest $request, WorkspaceOnboarding $onboarding)
    {
        Permission::MANAGE_WORKSPACES->authorize();

        $tenant = $onboarding->onboard(
            $request->validated('name'),
            $request->validated('slug'),
            $request->validated('commodity'),
            collect($request->validated('profiles'))->map(fn (string $slug) => $this->profile($slug, 'profiles'))->all(),
            $request->validated('admin'),
            $request->boolean('public_lookup'),
        );

        return (new WorkspaceResource($tenant))->respond(HttpStatus::CREATED, __('Workspace created.'));
    }

    public function show(Tenant $workspace)
    {
        Permission::MANAGE_WORKSPACES->authorize();

        return new WorkspaceResource($workspace);
    }

    public function update(UpdateWorkspaceRequest $request, Tenant $workspace, WorkspaceSettings $settings)
    {
        Permission::MANAGE_WORKSPACES->authorize();

        $settings->update($workspace, $request->validated());

        return (new WorkspaceResource($workspace))->respond(HttpStatus::ACCEPTED, __('Workspace updated.'));
    }

    /**
     * Enable a destination profile in a workspace and add the dictionary keys it reads.
     */
    public function enableProfile(Request $request, Tenant $workspace, ProfileEnabler $enabler)
    {
        Permission::MANAGE_WORKSPACES->authorize();

        $request->validate(['profile' => ['required', 'string'], 'active' => ['boolean']]);

        $enabler->enable($workspace, $this->profile($request->string('profile')->value(), 'profile'), $request->boolean('active'));

        return (new WorkspaceResource($workspace->refresh()))->respond(HttpStatus::ACCEPTED, __('Profile enabled.'));
    }

    /**
     * Starter commodities a new workspace can be set up with.
     */
    public function commodityTemplates(Request $request, CommodityInstaller $installer)
    {
        Permission::MANAGE_WORKSPACES->authorize();

        $templates = collect($installer->templates())->map(fn (array $template, string $key) => ['key' => $key, ...$template])->values();

        return new CommodityTemplateCollection(new LengthAwarePaginator($templates, $templates->count(), max($templates->count(), 1), 1));
    }

    protected function profile(string $slug, string $field): ProfileDefinition
    {
        return collect($this->catalog->entries())->firstWhere('slug', $slug)?->latest
            ?? throw ValidationException::withMessages([$field => __('Unknown profile :slug.', ['slug' => $slug])]);
    }
}
