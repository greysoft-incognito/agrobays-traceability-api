<?php

namespace App\Http\Controllers\Assurance;

use App\Core\Access\AccessAudit;
use App\Core\Access\Enums\AccessAction;
use App\Core\Assurance\Models\ProfileVersion;
use App\Core\Assurance\Models\ValidationRun;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Assurance\LotValidationCollection;
use App\Http\Resources\Assurance\ValidationRunResource;
use App\Profiles\ProfileCatalog;
use App\Trace\Assurance\ProfilePublisher;
use App\Trace\Assurance\ProfileValidator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ValidationRunController extends Controller
{
    use ResolvesProfiles;

    public const MAX_LOTS_PER_PAGE = 25;

    /**
     * Check a batch against a profile version and record the result: the gap report.
     */
    public function store(Request $request, ProfileValidator $validator, AccessAudit $audit)
    {
        $valid = $request->validate([
            'batch_code' => ['required', 'string', 'max:48'],
            'profile_version_id' => ['required', 'uuid', Rule::exists(ProfileVersion::class, 'id')],
        ]);

        $batch = $this->batch($valid['batch_code']);
        $version = ProfileVersion::findOrFail($valid['profile_version_id']);
        $definition = $this->definitionFor($version, 'profile_version_id');

        $run = $validator->run($batch, $definition, $version, $request->user()?->id);
        $audit->allowed(AccessAction::VALIDATION_RUN, $batch->code, ['profile' => $version->label(), 'status' => $run->status->value]);

        return Provider::response()->success(new ValidationRunResource($run), HttpStatus::CREATED, [
            'message' => __('Validation complete.'),
        ]);
    }

    /**
     * The most recent recorded run for a batch and profile version.
     */
    public function latest(Request $request)
    {
        $valid = $request->validate([
            'batch_code' => ['required', 'string', 'max:48'],
            'profile_version_id' => ['required', 'uuid', Rule::exists(ProfileVersion::class, 'id')],
        ]);

        $batch = $this->batch($valid['batch_code']);
        $version = ProfileVersion::findOrFail($valid['profile_version_id']);
        $run = ValidationRun::latestFor($batch, $version)->with(['batch', 'profileVersion'])->first();

        abort_unless($run, HttpStatus::NOT_FOUND->value, __('No validation run for this batch.'));

        return Provider::response()->success(new ValidationRunResource($run), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Graded lots, newest first, each checked as it stands now against `profile_version_id`
     * (default: the latest version of this workspace's profile). Nothing is recorded.
     */
    public function lots(Request $request, ProfileValidator $validator, ProfileCatalog $catalog, ProfilePublisher $publisher)
    {
        $request->validate(['profile_version_id' => ['nullable', 'uuid', Rule::exists(ProfileVersion::class, 'id')]]);

        $version = $request->filled('profile_version_id')
            ? ProfileVersion::findOrFail($request->input('profile_version_id'))
            : $this->activeVersion($catalog, $publisher);
        $definition = $this->definitionFor($version, 'profile_version_id');

        $lots = Batch::query()
            ->where('kind', BatchKind::GRADED)
            ->withCount('outputs')
            ->orderByDesc('produced_at')
            ->orderBy('code')
            ->paginate(min($this->perPage($request, 15), self::MAX_LOTS_PER_PAGE));

        $lots->getCollection()->each(fn (Batch $lot) => $lot->setRelation('evaluation', $validator->evaluate($lot, $definition)));

        return Provider::response()->success(new LotValidationCollection($lots), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    protected function batch(string $code): Batch
    {
        return Batch::where('code', $code)->first()
            ?? throw ValidationException::withMessages(['batch_code' => __('No batch with this code exists in this workspace.')]);
    }

    protected function activeVersion(ProfileCatalog $catalog, ProfilePublisher $publisher): ProfileVersion
    {
        $slug = app(TenantContext::class)->tenant()?->settings->get('active_profile');
        $latest = collect($catalog->entries())->firstWhere('slug', $slug)?->latest;

        return ($latest ? $publisher->find($latest) : null)
            ?? throw ValidationException::withMessages(['profile_version_id' => __('This workspace has no active profile. Pass a profile version.')]);
    }
}
