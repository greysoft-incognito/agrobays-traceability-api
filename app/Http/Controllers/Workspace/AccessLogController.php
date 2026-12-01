<?php

namespace App\Http\Controllers\Workspace;

use App\Core\Access\Enums\AccessChannel;
use App\Core\Access\Models\AccessLog;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workspace\AccessLogCollection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccessLogController extends Controller
{
    /**
     * Who read or changed what in this workspace, newest first. Filter by `channel`, `decision`
     * or `subject` (a batch, crate or actor code).
     */
    public function index(Request $request)
    {
        $request->validate([
            'channel' => ['nullable', Rule::enum(AccessChannel::class)],
            'decision' => ['nullable', Rule::in(['allowed', 'denied'])],
        ]);

        $logs = AccessLog::query()
            ->with('user')
            ->when($request->string('channel')->value(), fn ($q, $channel) => $q->where('channel', $channel))
            ->when($request->string('decision')->value(), fn ($q, $decision) => $q->where('decision', $decision))
            ->when($request->string('subject')->value(), fn ($q, $subject) => $q->where('subject_ref', $subject))
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return Provider::response()->success(new AccessLogCollection($logs), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }
}
