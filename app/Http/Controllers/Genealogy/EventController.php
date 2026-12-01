<?php

namespace App\Http\Controllers\Genealogy;

use App\Core\Capture\EventIngestor;
use App\Core\Capture\Models\Event;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Capture\StoreEventRequest;
use App\Http\Resources\Genealogy\EventCollection;
use App\Http\Resources\Genealogy\EventResource;
use Illuminate\Http\Request;

class EventController extends Controller
{
    /**
     * List events, newest first. Filter by `type`, `status` (accepted, flagged) or `current=1`
     * to leave out events a correction replaced.
     */
    public function index(Request $request)
    {
        $events = Event::query()
            ->when($request->string('type')->value(), fn ($q, $type) => $q->where('type', $type))
            ->when($request->string('status')->value(), fn ($q, $status) => $q->where('status', $status))
            ->when($request->boolean('current'), fn ($q) => $q->current())
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return Provider::response()->success(new EventCollection($events), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Record one event. The body is validated against the published event schemas, then projected
     * into the genealogy. Sending the same id again returns the stored event with 200; the same id
     * with different data is a 409. Quantity problems do not reject the event: it is stored with
     * status `flagged` and a list of flags.
     */
    public function store(StoreEventRequest $request, EventIngestor $ingestor)
    {
        [$event, $created] = $ingestor->ingest(
            $request->validated(),
            $request->user()->id,
            $request->header('X-Device-Id'),
        );

        return Provider::response()->success(new EventResource($event), $created ? HttpStatus::CREATED : HttpStatus::OK, [
            'message' => $created ? __('Event recorded.') : __('Event already recorded.'),
        ]);
    }

    public function show(Event $event)
    {
        return Provider::response()->success(new EventResource($event->load('supersededBy')), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }
}
