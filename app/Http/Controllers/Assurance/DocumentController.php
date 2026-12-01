<?php

namespace App\Http\Controllers\Assurance;

use App\Core\Access\AccessAudit;
use App\Core\Access\Enums\AccessAction;
use App\Core\Assurance\Models\Document;
use App\Core\Assurance\Models\ValidationRun;
use App\Core\Support\CanonicalJson;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Assurance\DocumentCollection;
use App\Http\Resources\Assurance\DocumentResource;
use App\Trace\Assurance\DocumentIssuer;
use App\Trace\Assurance\DocumentPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class DocumentController extends Controller
{
    use ResolvesProfiles;

    /**
     * Issued documents, newest first. Filter by `batch_code`.
     */
    public function index(Request $request)
    {
        $documents = Document::query()
            ->when($request->string('batch_code')->value(), fn ($q, $code) => $q->whereHas('batch', fn ($batch) => $batch->where('code', $code)))
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return Provider::response()->success(new DocumentCollection($documents), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    public function show(Document $document)
    {
        return Provider::response()->success(new DocumentResource($document), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Issue the profile's document from a validation run that met every requirement.
     */
    public function store(Request $request, DocumentIssuer $issuer, AccessAudit $audit)
    {
        $valid = $request->validate([
            'validation_run_id' => ['required', 'uuid', Rule::exists(ValidationRun::class, 'id')],
        ]);

        $run = ValidationRun::with(['batch', 'profileVersion'])->findOrFail($valid['validation_run_id']);
        $definition = $this->definitionFor($run->profileVersion, 'validation_run_id');

        $document = DB::transaction(fn () => $issuer->issue($run, $definition, $request->user()?->id));
        $audit->allowed(AccessAction::DOCUMENT_ISSUED, $document->number, ['batch' => $run->batch->code]);

        return Provider::response()->success(new DocumentResource($document), HttpStatus::CREATED, [
            'message' => __('Certificate generated.'),
        ]);
    }

    /**
     * The document as a PDF, or as the JSON package whose SHA-256 is the content hash.
     */
    public function download(Request $request, Document $document, DocumentPdf $pdf, AccessAudit $audit): Response
    {
        $request->validate(['format' => ['nullable', Rule::in(['pdf', 'json'])]]);

        $format = $request->input('format', 'pdf');
        $audit->allowed(AccessAction::DOCUMENT_DOWNLOADED, $document->number, ['format' => $format]);

        $body = $format === 'json'
            ? CanonicalJson::encode($document->content)
            : $pdf->render($document, app(TenantContext::class)->tenant()?->name ?? config('app.name'));

        return response($body, HttpStatus::OK->value, [
            'Content-Type' => $format === 'json' ? 'application/json' : 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$document->number}.{$format}\"",
            'X-Content-Hash' => $document->content_hash,
        ]);
    }
}
