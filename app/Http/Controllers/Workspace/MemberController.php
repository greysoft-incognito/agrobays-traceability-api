<?php

namespace App\Http\Controllers\Workspace;

use App\Core\Access\AccessAudit;
use App\Core\Access\Enums\AccessAction;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\StoreMemberRequest;
use App\Http\Resources\Workspace\MemberCollection;
use App\Http\Resources\Workspace\MemberResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class MemberController extends Controller
{
    public function __construct(protected TenantContext $context) {}

    /**
     * Members of the current workspace with their access level and device activity.
     */
    public function index(Request $request)
    {
        $members = $this->members()
            ->when($request->string('access_level')->value(), fn ($q, $level) => $q->where('roles.name', $level))
            ->orderBy('users.firstname')
            ->orderBy('users.id')
            ->paginate($this->perPage($request));

        return Provider::response()->success(new MemberCollection($members), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Add someone to the workspace by email or phone. A new person gets an account they sign in
     * to with a phone code or a password reset.
     */
    public function store(StoreMemberRequest $request, AccessAudit $audit)
    {
        $data = $request->validated();
        $tenant = $this->context->tenant();

        $user = User::query()
            ->when($data['email'] ?? null, fn ($q, $email) => $q->where('email', $email))
            ->when(! ($data['email'] ?? null), fn ($q) => $q->where('phone', $data['phone']))
            ->first();

        if ($user?->isMemberOf($tenant)) {
            throw ValidationException::withMessages(['email' => __('This person is already a member of this workspace.')]);
        }

        $user ??= User::create([
            'firstname' => $data['firstname'],
            'lastname' => $data['lastname'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => Str::random(40),
        ]);

        $user->joinTenant($tenant, AccessLevel::from($data['access_level']));
        $audit->allowed(AccessAction::MEMBER_ADDED, $user->fullname, ['access_level' => $data['access_level']]);

        return Provider::response()->success(new MemberResource($this->member($user)), HttpStatus::CREATED, [
            'message' => __('Member added.'),
        ]);
    }

    /**
     * Change a member's access level.
     */
    public function update(Request $request, User $user, AccessAudit $audit)
    {
        $request->validate(['access_level' => ['required', Rule::enum(AccessLevel::class)]]);

        $this->ensureOtherMember($request, $user);

        $user->joinTenant($this->context->tenant(), AccessLevel::from($request->input('access_level')));
        $audit->allowed(AccessAction::MEMBER_CHANGED, $user->fullname, ['access_level' => $request->input('access_level')]);

        return Provider::response()->success(new MemberResource($this->member($user)), HttpStatus::ACCEPTED, [
            'message' => __('Access updated.'),
        ]);
    }

    /**
     * Remove a member from the workspace. Their account stays.
     */
    public function destroy(Request $request, User $user, AccessAudit $audit)
    {
        $this->ensureOtherMember($request, $user);

        $user->leaveTenant($this->context->tenant());
        $audit->allowed(AccessAction::MEMBER_REMOVED, $user->fullname);

        return Provider::response()->success([], HttpStatus::ACCEPTED, [
            'message' => __('Member removed.'),
        ]);
    }

    /**
     * Users holding an access level in the current tenant, with that level and token activity.
     */
    protected function members(): Builder
    {
        $tenant = $this->context->tenant();

        return User::query()
            ->join('model_has_roles as memberships', function ($join) use ($tenant) {
                $join->on('memberships.'.config('permission.column_names.model_morph_key'), '=', 'users.id')
                    ->where('memberships.model_type', (new User)->getMorphClass())
                    ->where('memberships.'.config('permission.column_names.team_foreign_key'), $tenant->id);
            })
            ->join('roles', 'roles.id', '=', 'memberships.role_id')
            ->whereIn('roles.name', AccessLevel::values())
            ->select('users.*', 'roles.name as access_level')
            ->withCount('tokens')
            ->withMax('tokens', 'last_used_at');
    }

    protected function member(User $user): User
    {
        return $this->members()->where('users.id', $user->id)->firstOrFail();
    }

    protected function ensureOtherMember(Request $request, User $user): void
    {
        if (! $user->isMemberOf($this->context->tenant())) {
            throw new NotFoundHttpException(__('This person is not a member of this workspace.'));
        }

        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => __('You cannot change your own access.')]);
        }
    }
}
