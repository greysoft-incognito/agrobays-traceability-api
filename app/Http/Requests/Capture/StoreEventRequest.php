<?php

namespace App\Http\Requests\Capture;

use App\Core\Capture\Schemas\EventSchemaRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An event envelope. The full shape is checked against the published JSON Schemas
 * (`/schemas/events/envelope.v1.json` and the payload schema of its type).
 */
class StoreEventRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id' => ['required', 'uuid'],
            'type' => ['required', 'string', Rule::in(app(EventSchemaRegistry::class)->types())],
            'stage' => ['required', 'string'],
            'schema_version' => ['required', 'integer', 'min:1'],
            'occurred_at' => ['required', 'date'],
            'site_id' => ['nullable', 'string', 'max:64'],
            'batch_refs' => ['sometimes', 'array'],
            'supersedes' => ['nullable', 'uuid'],
            'payload' => ['present', 'array'],
        ];
    }
}
