<?php

namespace App\Http\Controllers\Capture;

use App\Core\Access\AccessAudit;
use App\Core\Access\Enums\AccessAction;
use App\Core\Capture\AttachmentStore;
use App\Core\Capture\Models\Attachment;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Capture\StoreAttachmentRequest;
use App\Http\Resources\Capture\AttachmentCollection;
use App\Http\Resources\Capture\AttachmentResource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Evidence photos and documents. Uploads come from capturers; only members who see identities
 * can open them, since a farm photo or land title can name the producer.
 */
class AttachmentController extends Controller
{
    /**
     * Upload a photo or document. Send the field app's own `id` so a retried upload is stored once,
     * and `event_id` to tie a photo to the event it was taken for.
     */
    public function store(StoreAttachmentRequest $request, AttachmentStore $store)
    {
        [$attachment, $created] = $store->store(
            $request->file('file'),
            $request->validated('id'),
            $request->validated('event_id'),
            $request->user()->id,
        );

        return (new AttachmentResource($attachment))->respond(
            $created ? HttpStatus::CREATED : HttpStatus::OK,
            $created ? __('Attachment stored.') : __('Attachment already stored.'),
        );
    }

    /**
     * Attachments, newest first. Filter by `event_id`.
     */
    public function index(Request $request, TenantContext $context, AccessAudit $audit)
    {
        $request->validate(['event_id' => ['nullable', 'uuid']]);
        $this->authorizeViewer($request, $context, $audit, $request->input('event_id'));

        $attachments = Attachment::query()
            ->when($request->input('event_id'), fn ($query, $eventId) => $query->forEvent($eventId))
            ->orderByDesc('created_at')
            ->paginate($this->perPage($request));

        return new AttachmentCollection($attachments);
    }

    public function show(Request $request, Attachment $attachment, TenantContext $context, AccessAudit $audit)
    {
        $this->authorizeViewer($request, $context, $audit, $attachment->id);

        return new AttachmentResource($attachment);
    }

    /**
     * The stored file.
     */
    public function download(Request $request, Attachment $attachment, TenantContext $context, AccessAudit $audit, AttachmentStore $store): StreamedResponse
    {
        $this->authorizeViewer($request, $context, $audit, $attachment->id);
        $audit->allowed(AccessAction::ATTACHMENT_READ, $attachment->id);

        return $store->download($attachment);
    }

    protected function authorizeViewer(Request $request, TenantContext $context, AccessAudit $audit, ?string $subject): void
    {
        if ($request->user()->seesIdentitiesIn($context->tenant())) {
            return;
        }

        $audit->denied(AccessAction::ATTACHMENT_READ, $subject);

        throw new AccessDeniedHttpException(__('Attachments are visible to workspace managers only.'));
    }
}
