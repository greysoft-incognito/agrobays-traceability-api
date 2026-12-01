<?php

namespace App\Core\Capture;

use App\Core\Capture\Models\Attachment;
use App\Core\Tenancy\TenantContext;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Keeps evidence files on a private disk, one folder per tenant. Files are never replaced:
 * resending an id with the same file returns the stored attachment.
 */
class AttachmentStore
{
    public function __construct(protected TenantContext $context) {}

    /**
     * @return array{0: Attachment, 1: bool} The attachment and whether this call stored it.
     */
    public function store(UploadedFile $file, ?string $id, ?string $eventId, ?int $uploadedBy): array
    {
        $sha256 = hash_file('sha256', $file->getRealPath());

        if ($id && $stored = Attachment::find($id)) {
            if ($stored->sha256 !== $sha256) {
                throw new ConflictHttpException(__('Attachment :id was already uploaded with a different file.', ['id' => $id]));
            }

            return [$stored, false];
        }

        $attachment = new Attachment([
            'event_id' => $eventId,
            'original_name' => $file->getClientOriginalName() ?: null,
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
            'sha256' => $sha256,
            'uploaded_by' => $uploadedBy,
        ]);
        $attachment->id = $id ?? $attachment->newUniqueId();
        $attachment->path = $this->disk()->putFileAs(
            "tenants/{$this->context->id()}/attachments",
            $file,
            $attachment->id.'.'.($file->guessExtension() ?? 'bin'),
        );
        $attachment->save();

        return [$attachment, true];
    }

    public function download(Attachment $attachment): StreamedResponse
    {
        $extension = pathinfo($attachment->path, PATHINFO_EXTENSION);

        return $this->disk()->download($attachment->path, $attachment->original_name ?? "{$attachment->id}.{$extension}", [
            'Content-Type' => $attachment->mime,
        ]);
    }

    protected function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.attachments'));
    }
}
