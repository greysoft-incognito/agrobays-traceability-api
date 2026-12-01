<?php

namespace App\Http\Controllers\Registry;

use App\Core\Registry\Models\Origin;
use App\Core\Registry\OriginRegistry;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registry\StoreOriginRequest;
use App\Http\Resources\Registry\OriginCollection;
use App\Http\Resources\Registry\OriginResource;
use Illuminate\Http\Request;

class OriginController extends Controller
{
    /**
     * List origins, optionally for one actor or of one kind.
     */
    public function index(Request $request)
    {
        $origins = Origin::query()
            ->when($request->string('actor_id')->value(), fn ($q, $actor) => $q->where('actor_id', $actor))
            ->when($request->string('kind')->value(), fn ($q, $kind) => $q->where('kind', $kind))
            ->orderBy('code')
            ->paginate($this->perPage($request));

        return Provider::response()->success(new OriginCollection($origins), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Register an origin from a GeoJSON Point (point, facility) or Polygon (plot).
     */
    public function store(StoreOriginRequest $request, OriginRegistry $registry)
    {
        $origin = $registry->register($request->validated());

        return Provider::response()->success(new OriginResource($origin), HttpStatus::CREATED, [
            'message' => __('Origin registered.'),
        ]);
    }

    public function show(Origin $origin)
    {
        return Provider::response()->success(new OriginResource($origin->load('actor')), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }
}
