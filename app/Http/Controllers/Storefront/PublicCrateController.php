<?php

namespace App\Http\Controllers\Storefront;

use App\Core\Access\AccessAudit;
use App\Core\Access\Enums\AccessAction;
use App\Core\Access\Models\PublicCode;
use App\Core\Genealogy\Models\Batch;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Storefront\PublicCrateResource;
use App\Trace\Storefront\PublicCrateView;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PublicCrateController extends Controller
{
    /**
     * What a shopper sees after scanning a crate label. No sign-in. Pass `tenant` (a workspace
     * slug) only when the same code is printed by more than one workspace.
     *
     * @unauthenticated
     */
    public function show(Request $request, string $code, TenantContext $context, PublicCrateView $view)
    {
        $entry = PublicCode::query()
            ->where('code', strtoupper($code))
            ->with('tenant')
            ->limit(10)
            ->get()
            ->filter(fn (PublicCode $entry) => $entry->tenant->isActive() && $entry->tenant->settings->get('public_lookup', false))
            ->when($request->filled('tenant'), fn ($entries) => $entries->filter(fn (PublicCode $entry) => $entry->tenant->slug === $request->string('tenant')->value()));

        if ($entry->count() !== 1) {
            throw new NotFoundHttpException(__('We could not find a crate with that code.'));
        }

        $entry = $entry->first();

        $crate = $context->runAs($entry->tenant, function () use ($entry, $view) {
            $batch = Batch::with('commodity')->findOrFail($entry->batch_id);

            app(AccessAudit::class)->allowed(AccessAction::PUBLIC_CRATE_READ, $batch->code);

            return $view->build($batch);
        });

        return Provider::response()->success(new PublicCrateResource($crate), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }
}
