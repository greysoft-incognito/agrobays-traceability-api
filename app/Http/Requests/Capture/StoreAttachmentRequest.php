<?php

namespace App\Http\Requests\Capture;

use Illuminate\Foundation\Http\FormRequest;

class StoreAttachmentRequest extends FormRequest
{
    /**
     * Largest accepted upload, in kilobytes.
     */
    public const MAX_KB = 10240;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif,pdf', 'max:'.self::MAX_KB],
            /** Client-generated UUID, so a retried upload is stored once. */
            'id' => ['nullable', 'uuid'],
            /** The event this photo or document belongs to. It may not have synced yet. */
            'event_id' => ['nullable', 'uuid'],
        ];
    }
}
