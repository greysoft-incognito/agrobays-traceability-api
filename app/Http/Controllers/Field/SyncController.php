<?php

namespace App\Http\Controllers\Field;

use App\Core\Capture\EventIngestor;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Field\FieldBootstrapResource;
use App\Http\Resources\Field\SyncResultResource;
use App\Trace\Field\FieldBootstrap;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SyncController extends Controller
{
    public const MAX_EVENTS = 100;

    /**
     * Reference data, open batches, tasks and code blocks for a field device. Pass the last
     * `cursor` as `since` to get only origins and batches that changed after it. Code blocks
     * belong to the `X-Device-Id` header's device, or else to the sign-in token.
     */
    public function bootstrap(Request $request, FieldBootstrap $bootstrap)
    {
        $request->validate(['since' => ['nullable', 'date']]);

        if (strlen((string) $request->header('X-Device-Id')) > 128) {
            throw ValidationException::withMessages(['device_id' => __('The device id may not be longer than 128 characters.')]);
        }

        $tenant = app(TenantContext::class)->tenant();
        $deviceId = $request->header('X-Device-Id') ?: 'token:'.(data_get($request->user()->currentAccessToken(), 'id') ?? 'user-'.$request->user()->id);

        $data = $bootstrap->build(
            $tenant,
            $request->user()->id,
            $deviceId,
            $request->filled('since') ? CarbonImmutable::parse($request->input('since')) : null,
            $request->user()->seesIdentitiesIn($tenant),
        );

        return Provider::response()->success(new FieldBootstrapResource($data), HttpStatus::OK, [
            'message' => HttpStatus::message(HttpStatus::OK),
        ]);
    }

    /**
     * Record queued events from a device, in order. Each event is stored or refused on its own,
     * so one bad entry does not hold back the rest.
     */
    public function push(Request $request, EventIngestor $ingestor)
    {
        $request->validate([
            'device_id' => ['required', 'string', 'max:128'],
            'events' => ['required', 'array', 'min:1', 'max:'.self::MAX_EVENTS],
            'events.*' => ['required', 'array'],
            'events.*.id' => ['required', 'uuid'],
        ]);

        $deviceId = $request->string('device_id')->value();

        $results = collect($request->input('events'))->map(function (array $envelope) use ($ingestor, $request, $deviceId) {
            try {
                [$event, $created] = $ingestor->ingest($envelope, $request->user()->id, $deviceId);
            } catch (ValidationException $exception) {
                return $this->rejected($envelope['id'], 'invalid', collect($exception->errors())->flatten()->implode(' '));
            } catch (HttpException $exception) {
                return $this->rejected($envelope['id'], 'conflict', $exception->getMessage());
            }

            return [
                'id' => $event->id,
                'status' => $created ? ($event->status === 'flagged' ? 'flagged' : 'accepted') : 'duplicate',
                'flags' => collect($event->flags)->map(fn (array $flag) => ['code' => $flag['flag'], 'message' => $flag['detail']])->all(),
            ];
        });

        return Provider::response()->success(new SyncResultResource($results->all()), HttpStatus::OK, [
            'message' => __(':count synced.', ['count' => trans_choice(':count event|:count events', $results->count())]),
        ]);
    }

    protected function rejected(string $id, string $code, string $message): array
    {
        return ['id' => $id, 'status' => 'rejected', 'flags' => [['code' => $code, 'message' => $message]]];
    }
}
