<?php

namespace App\Http\Controllers\Contracts;

use App\Core\Capture\Schemas\EventSchemaRegistry;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventSchemaCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the JSON Schemas that event envelopes and payloads must satisfy.
 */
class EventSchemaController extends Controller
{
    public function __construct(protected EventSchemaRegistry $registry) {}

    /**
     * List published event payload schemas.
     */
    public function index()
    {
        return Provider::response()->success(new EventSchemaCollection($this->registry->events()), HttpStatus::OK, [
            'message' => __('Event schemas'),
            'envelope_url' => route('schemas.events.show', ['file' => $this->registry->envelopeFile()]),
            'common_url' => route('schemas.events.show', ['file' => 'common.v1.json']),
        ]);
    }

    /**
     * Download a raw JSON Schema file: `harvest.collected.json` for the newest version,
     * `harvest.collected.v1.json` for a pinned one, or `envelope.v1.json` / `common.v1.json`.
     */
    public function show(string $file): BinaryFileResponse
    {
        $latest = $this->registry->find(str($file)->beforeLast('.json')->toString());
        $path = $this->registry->path($latest['file'] ?? $file);

        abort_unless($path && str_ends_with($path, '.json'), HttpStatus::NOT_FOUND->value);

        return response()->file($path, ['Content-Type' => 'application/schema+json']);
    }

    /**
     * Download an example payload for an event type.
     */
    public function example(string $type): BinaryFileResponse
    {
        abort_unless($this->registry->has($type), HttpStatus::NOT_FOUND->value);

        return response()->file(base_path("schemas/events/examples/{$type}.json"), ['Content-Type' => 'application/json']);
    }
}
