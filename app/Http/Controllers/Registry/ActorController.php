<?php

namespace App\Http\Controllers\Registry;

use App\Core\Access\AccessAudit;
use App\Core\Access\Enums\AccessAction;
use App\Core\Registry\ActorRegistry;
use App\Core\Registry\Models\Actor;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registry\StoreActorRequest;
use App\Http\Requests\Registry\UpdateActorRequest;
use App\Http\Resources\Registry\ActorCollection;
use App\Http\Resources\Registry\ActorResource;
use App\Http\Resources\Registry\ActorSummaryResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActorController extends Controller
{
    /**
     * List actors, filtered by type, verification status or a code/pseudonym search.
     */
    public function index(Request $request)
    {
        $actors = Actor::query()
            ->with(['identity', 'site'])
            ->when($request->string('type')->value(), fn ($q, $type) => $q->where('type', $type))
            ->when($request->string('verification_status')->value(), fn ($q, $status) => $q->where('verification_status', $status))
            ->when($request->string('search')->value(), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('code', 'ilike', "%{$term}%")
                ->orWhere('pseudonym', 'ilike', "%{$term}%")))
            ->orderBy('code')
            ->paginate($this->perPage($request));

        return Provider::response()->success(new ActorCollection($actors), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Counts of actors by type and by verification status.
     */
    public function summary()
    {
        $byType = Actor::query()->select('type', DB::raw('count(*) as total'))->groupBy('type')->pluck('total', 'type');
        $byStatus = Actor::query()->select('verification_status', DB::raw('count(*) as total'))->groupBy('verification_status')->pluck('total', 'verification_status');

        return Provider::response()->success(new ActorSummaryResource(['by_type' => $byType, 'by_verification_status' => $byStatus]), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Register an actor with their identity.
     */
    public function store(StoreActorRequest $request, ActorRegistry $registry)
    {
        $actor = $registry->register($request->validated());

        return Provider::response()->success(new ActorResource($actor), HttpStatus::CREATED, [
            'message' => __('Actor registered.'),
        ]);
    }

    public function show(Request $request, Actor $actor, AccessAudit $audit)
    {
        if ($request->user()->seesIdentitiesIn(app(TenantContext::class)->tenant())) {
            $audit->allowed(AccessAction::IDENTITY_READ, $actor->code);
        }

        return Provider::response()->success(new ActorResource($actor->load(['identity', 'site'])), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Change an actor's roles, site or verification status.
     */
    public function update(UpdateActorRequest $request, Actor $actor)
    {
        $actor->update($request->validated());

        return Provider::response()->success(new ActorResource($actor->load(['identity', 'site'])), HttpStatus::ACCEPTED, [
            'message' => __('Actor updated.'),
        ]);
    }
}
