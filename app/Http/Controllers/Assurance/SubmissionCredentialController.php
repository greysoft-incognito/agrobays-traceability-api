<?php

namespace App\Http\Controllers\Assurance;

use App\Core\Assurance\Models\SubmissionCredential;
use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Assurance\SubmissionPathwayCollection;
use App\Http\Resources\Assurance\SubmissionPathwayResource;
use App\Trace\Assurance\Contracts\SubmissionAdapter;
use App\Trace\Assurance\SubmissionAdapters;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The workspace's own accounts with filing authorities.
 */
class SubmissionCredentialController extends Controller
{
    public function __construct(protected SubmissionAdapters $adapters) {}

    /**
     * Every filing pathway, with whether this workspace has set its credentials.
     */
    public function index()
    {
        $credentials = SubmissionCredential::query()->get()->keyBy('pathway');
        $pathways = collect($this->adapters->all())->map(fn (SubmissionAdapter $adapter) => [
            'adapter' => $adapter,
            'credential' => $credentials->get($adapter->pathway()),
        ]);

        return new SubmissionPathwayCollection(new LengthAwarePaginator($pathways, $pathways->count(), max($pathways->count(), 1), 1));
    }

    /**
     * Set or replace the workspace's credentials for a pathway. They are stored encrypted and never returned.
     */
    public function update(Request $request, string $pathway)
    {
        if (! $this->adapters->has($pathway)) {
            throw new NotFoundHttpException(__('Unknown filing pathway.'));
        }

        $adapter = $this->adapters->get($pathway);
        $data = $request->validate($adapter->credentialRules());

        $credential = SubmissionCredential::updateOrCreate(['pathway' => $pathway], [
            'environment' => $data['environment'],
            'secrets' => collect($data)->except('environment')->filter()->all(),
            'updated_by' => $request->user()->id,
        ]);

        return (new SubmissionPathwayResource(['adapter' => $adapter, 'credential' => $credential]))
            ->respond(HttpStatus::ACCEPTED, __('Credentials saved.'));
    }
}
