<?php

namespace App\Http\Controllers\Registry;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\FactRecorder;
use App\Core\Dictionary\Models\Fact;
use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registry\StoreFactRequest;
use App\Http\Resources\Registry\FactCollection;
use App\Http\Resources\Registry\FactResource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FactController extends Controller
{
    /**
     * Facts about one subject. Pass `current=1` for only the newest value per key.
     */
    public function index(Request $request)
    {
        $request->validate([
            'subject_type' => ['required', Rule::enum(FactSubject::class)],
            'subject_id' => ['required', 'uuid'],
        ]);

        $facts = Fact::query()
            ->about(FactSubject::from($request->string('subject_type')), $request->string('subject_id'))
            ->when($request->boolean('current'), fn ($q) => $q->current())
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return new FactCollection($facts);
    }

    /**
     * Record a fact checked against the data dictionary.
     */
    public function store(StoreFactRequest $request, FactRecorder $recorder)
    {
        $fact = $recorder->record(
            FactSubject::from($request->validated('subject_type')),
            $request->validated('subject_id'),
            $request->safe()->only(['key', 'value', 'unit', 'evidence_file_id']),
            $request->user()->id,
        );

        return (new FactResource($fact))->respond(HttpStatus::CREATED, __('Fact recorded.'));
    }
}
