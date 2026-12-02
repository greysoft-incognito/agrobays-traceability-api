<?php

namespace App\Http\Resources\Capture;

use App\Core\Capture\Models\Attachment;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * @mixin Attachment
 */
class AttachmentResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'sha256' => $this->sha256,
            'uploaded_by' => $this->uploaded_by,
            'created_at' => $this->created_at,
            'download_url' => route('attachments.download', $this->id),
        ];
    }
}
