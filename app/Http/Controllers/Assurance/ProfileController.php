<?php

namespace App\Http\Controllers\Assurance;

use App\Core\Assurance\Models\ProfileVersion;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Assurance\ProfileCollection;
use App\Http\Resources\Assurance\ProfileVersionResource;
use App\Profiles\ProfileCatalog;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ProfileController extends Controller
{
    /**
     * Destination profiles: enabled in this workspace, available to enable, or planned.
     */
    public function index(Request $request, ProfileCatalog $catalog)
    {
        $entries = collect($catalog->entries());
        $perPage = $this->perPage($request);
        $page = max(1, $request->integer('page', 1));

        $profiles = new LengthAwarePaginator($entries->forPage($page, $perPage)->values(), $entries->count(), $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);

        return Provider::response()->success(new ProfileCollection($profiles), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    public function version(ProfileVersion $profileVersion)
    {
        return Provider::response()->success(new ProfileVersionResource($profileVersion), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }
}
