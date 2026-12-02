<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HttpStatus;
use App\Enums\InviteKind;
use App\Enums\InviteStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEmailInvitesRequest;
use App\Http\Requests\Admin\StoreInviteCodesRequest;
use App\Http\Resources\Admin\SignupInviteCollection;
use App\Http\Resources\Admin\SignupInviteResource;
use App\Models\SignupInvite;
use App\Services\Auth\SignupInvites;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Invites that let people sign up while open sign-up is off.
 */
class SignupInviteController extends Controller
{
    public function __construct(protected SignupInvites $invites) {}

    /**
     * Invites, newest first. Filter by `kind`, `status` or `batch`; `search` matches email or code.
     */
    public function index(Request $request)
    {
        Permission::USERS_LIST->authorize();

        $request->validate([
            'kind' => ['nullable', Rule::enum(InviteKind::class)],
            'status' => ['nullable', Rule::enum(InviteStatus::class)],
            'batch' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $invites = SignupInvite::with(['workspace', 'inviter'])
            ->when($request->enum('kind', InviteKind::class), fn ($q, InviteKind $kind) => $q->where('kind', $kind))
            ->when($request->enum('status', InviteStatus::class), fn ($q, InviteStatus $status) => $q->withStatus($status))
            ->when($request->string('batch')->value(), fn ($q, $batch) => $q->where('batch', $batch))
            ->when($request->string('search')->trim()->value(), fn ($q, $search) => $q->where(fn ($q) => $q
                ->whereRaw('email ilike ?', ["%{$search}%"])
                ->orWhere('code', 'like', '%'.SignupInvite::normalize($search).'%')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return new SignupInviteCollection($invites);
    }

    /**
     * Email an invite to each address. Addresses that already have an account are skipped and
     * listed under `registered`.
     */
    public function storeEmails(StoreEmailInvitesRequest $request)
    {
        Permission::USERS_CREATE->authorize();

        $result = $this->invites->inviteEmails($request->validated('emails'), $request->options(), $request->user());
        $sent = $result['invites']->load(['workspace', 'inviter']);

        return (new SignupInviteCollection($sent))
            ->additional(['registered' => $result['registered']])
            ->respond(HttpStatus::CREATED, trans_choice(':count invite sent.|:count invites sent.', $sent->count()));
    }

    /**
     * Generate invite codes, each usable by up to `max_uses` people.
     */
    public function storeCodes(StoreInviteCodesRequest $request)
    {
        Permission::USERS_CREATE->authorize();

        $codes = $this->invites->generateCodes(
            $request->integer('count'),
            $request->integer('max_uses'),
            $request->options(),
            $request->user(),
        );

        return (new SignupInviteCollection($codes->load('inviter')))
            ->additional(['batch' => $codes->first()?->batch])
            ->respond(HttpStatus::CREATED, trans_choice(':count code generated.|:count codes generated.', $codes->count()));
    }

    /**
     * Email an invite again.
     */
    public function resend(SignupInvite $invite)
    {
        Permission::USERS_CREATE->authorize();

        if ($invite->kind !== InviteKind::EMAIL || ! $invite->isUsable()) {
            throw ValidationException::withMessages(['invite' => __('Only unused email invites can be sent again.')]);
        }

        $this->invites->send($invite);

        return (new SignupInviteResource($invite->load(['workspace', 'inviter'])))->respond(HttpStatus::ACCEPTED, __('Invite sent again.'));
    }

    /**
     * Withdraw invites so their links and codes stop working.
     */
    public function revoke(Request $request)
    {
        Permission::USERS_CREATE->authorize();

        $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.SignupInvites::MAX_PER_REQUEST],
            'ids.*' => ['integer'],
        ]);

        $revoked = $this->invites->revoke($request->input('ids'));

        return (new SignupInviteCollection(SignupInvite::with(['workspace', 'inviter'])->whereIn('id', $request->input('ids'))->get()))
            ->respond(HttpStatus::ACCEPTED, trans_choice(':count invite withdrawn.|:count invites withdrawn.', $revoked));
    }
}
