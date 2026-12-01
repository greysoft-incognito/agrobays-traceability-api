<?php

namespace App\Http\Controllers\Registry;

use App\Core\Dictionary\Models\DictionaryKey;
use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registry\StoreDictionaryKeyRequest;
use App\Http\Resources\Registry\DictionaryKeyCollection;
use App\Http\Resources\Registry\DictionaryKeyResource;
use Illuminate\Http\Request;

class DictionaryController extends Controller
{
    /**
     * The tenant's data dictionary, optionally for one group (such as `hygiene`) or subject.
     */
    public function index(Request $request)
    {
        $keys = DictionaryKey::query()
            ->when($request->string('group')->value(), fn ($q, $group) => $q->where('group', $group))
            ->when($request->string('subject')->value(), fn ($q, $subject) => $q->whereJsonContains('subjects', $subject))
            ->orderBy('group')
            ->orderBy('key')
            ->paginate($this->perPage($request, self::MAX_PER_PAGE));

        return new DictionaryKeyCollection($keys);
    }

    /**
     * Add a tenant-owned dictionary key.
     */
    public function store(StoreDictionaryKeyRequest $request)
    {
        $key = DictionaryKey::create($request->validated());

        return (new DictionaryKeyResource($key))->respond(HttpStatus::CREATED, __('Dictionary key added.'));
    }
}
