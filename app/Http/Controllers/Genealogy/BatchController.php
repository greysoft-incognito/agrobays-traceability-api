<?php

namespace App\Http\Controllers\Genealogy;

use App\Core\Access\AccessAudit;
use App\Core\Access\Enums\AccessAction;
use App\Core\Access\Enums\Disclosure;
use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Genealogy\BatchCollection;
use App\Http\Resources\Genealogy\BatchResource;
use App\Http\Resources\Genealogy\GenealogyResource;
use App\Http\Resources\Genealogy\TraceEventCollection;
use App\Http\Resources\Genealogy\TraceStepCollection;
use App\Trace\Genealogy\GenealogyGraph;
use App\Trace\Genealogy\GenealogyQuery;
use App\Trace\Genealogy\TraceDirection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BatchController extends Controller
{
    /**
     * List batches, newest first. Filter by `kind`, `origin_id` or a code prefix in `q`.
     */
    public function index(Request $request)
    {
        $request->validate(['kind' => ['nullable', Rule::enum(BatchKind::class)]]);

        $batches = Batch::query()
            ->with(['commodity', 'origin'])
            ->withSum('outputs', 'quantity')
            ->when($request->string('kind')->value(), fn ($q, $kind) => $q->where('kind', $kind))
            ->when($request->string('origin_id')->value(), fn ($q, $origin) => $q->where('origin_id', $origin))
            ->when($request->string('q')->value(), fn ($q, $code) => $q->where('code', 'ilike', addcslashes($code, '%_\\').'%'))
            ->orderByDesc('produced_at')
            ->orderBy('code')
            ->paginate($this->perPage($request));

        return Provider::response()->success(new BatchCollection($batches), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    public function show(Batch $batch)
    {
        return Provider::response()->success(new BatchResource($batch->load(['commodity', 'origin'])), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * The batch's history, oldest first: events on the batch and on everything upstream of it,
     * from harvest on. Pass `scope=own` for events on this batch only.
     */
    public function events(Request $request, Batch $batch, GenealogyQuery $query)
    {
        $request->validate(['scope' => ['nullable', Rule::in(['lineage', 'own'])]]);

        $batchIds = $request->input('scope') === 'own'
            ? [$batch->id]
            : $query->reach($batch, TraceDirection::BACKWARD, GenealogyGraph::MAX_ANCESTORS)
                ->map(fn ($step) => $step->batch->id)
                ->push($batch->id)
                ->all();

        $events = Event::query()
            ->whereIn('id', DB::table('batch_events')->select('event_id')->whereIn('batch_id', $batchIds))
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->paginate($this->perPage($request));

        return Provider::response()->success(new TraceEventCollection($events), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * The backward genealogy in stage columns, for display. `view=buyer` shows pseudonyms;
     * members who can't see identities always get that view.
     */
    public function genealogy(Request $request, Batch $batch, GenealogyGraph $graph, AccessAudit $audit)
    {
        $request->validate(['view' => ['nullable', Rule::in(['full', 'buyer'])]]);

        $disclosure = Disclosure::for($request->user(), app(TenantContext::class)->tenant(), $request->input('view') === 'buyer');

        if ($request->input('view') === 'full' && ! $disclosure->showsIdentities()) {
            $audit->denied(AccessAction::IDENTITY_READ, $batch->code);
        }

        $audit->allowed(AccessAction::GENEALOGY_READ, $batch->code, ['view' => $disclosure->value]);

        return Provider::response()->success(new GenealogyResource($graph->build($batch, $disclosure)), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Every batch upstream (`direction=backward`, the default) or downstream (`forward`) of this
     * one, with the share of this batch each accounts for or received.
     */
    public function trace(Request $request, Batch $batch, GenealogyQuery $query, AccessAudit $audit)
    {
        $request->validate(['direction' => ['nullable', Rule::enum(TraceDirection::class)]]);

        $audit->allowed(AccessAction::TRACE_READ, $batch->code, ['direction' => $request->input('direction', TraceDirection::BACKWARD->value)]);

        $steps = $query->paginate(
            $batch,
            TraceDirection::from($request->input('direction', TraceDirection::BACKWARD->value)),
            $this->perPage($request),
            max(1, $request->integer('page', 1)),
        );

        return Provider::response()->success(new TraceStepCollection($steps), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }
}
