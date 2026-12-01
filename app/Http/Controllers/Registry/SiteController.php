<?php

namespace App\Http\Controllers\Registry;

use App\Core\Registry\Models\Site;
use App\Core\Support\CodeSequence;
use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registry\StoreSiteRequest;
use App\Http\Resources\Registry\SiteCollection;
use App\Http\Resources\Registry\SiteResource;
use Illuminate\Http\Request;

class SiteController extends Controller
{
    public function index(Request $request)
    {
        $sites = Site::query()
            ->when($request->string('kind')->value(), fn ($q, $kind) => $q->where('kind', $kind))
            ->orderBy('code')
            ->paginate($this->perPage($request));

        return new SiteCollection($sites);
    }

    public function store(StoreSiteRequest $request, CodeSequence $codes)
    {
        $site = Site::create([...$request->validated(), 'code' => $codes->next(Site::CODE_PREFIX)]);

        return (new SiteResource($site))->respond(HttpStatus::CREATED, __('Site created.'));
    }
}
