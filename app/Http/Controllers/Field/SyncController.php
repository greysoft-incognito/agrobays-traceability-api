<?php

namespace App\Http\Controllers\Field;

use App\Core\Capture\DeviceRegistry;
use App\Core\Capture\EventIngestor;
use App\Core\Tenancy\TenantContext;
use App\Enums\HttpStatus;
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
    public function bootstrap(Request $request, FieldBootstrap $bootstrap, DeviceRegistry $devices)
    {
        $request->validate(['since' => ['nullable', 'date']]);

        if (strlen((string) $request->header('X-Device-Id')) > 128) {
            throw ValidationException::withMessages(['device_id' => __('The device id may not be longer than 128 characters.')]);
        }

        $tenant = app(TenantContext::class)->tenant();
        $deviceId = $request->header('X-Device-Id') ?: 'token:'.(data_get($request->user()->currentAccessToken(), 'id') ?? 'user-'.$request->user()->id);

        $devices->seen($deviceId, $request->user()->id);

        $data = $bootstrap->build(
            $tenant,
            $request->user()->id,
            $deviceId,
            $request->filled('since') ? CarbonImmutable::parse($request->input('since')) : null,
            $request->user()->seesIdentitiesIn($tenant),
        );

        return new FieldBootstrapResource($data);
    }

    /**
     * Record queued events from a device, in order. Each event is stored or refused on its own,
     * so one bad entry does not hold back the rest. `queued` is how many events the device still
     * holds after this push; it feeds the command center's waiting-to-sync count.
     */
    public function push(Request $request, EventIngestor $ingestor, DeviceRegistry $devices)
    {
        $request->validate([
            'device_id' => ['required', 'string', 'max:128'],
            'queued' => ['nullable', 'integer', 'min:0', 'max:1000000'],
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

        $devices->seen($deviceId, $request->user()->id, $request->filled('queued') ? $request->integer('queued') : null);

        return (new SyncResultResource($results->all()))->respond(HttpStatus::OK, __(':count synced.', ['count' => trans_choice(':count event|:count events', $results->count())]));
    }

    protected function rejected(string $id, string $code, string $message): array
    {
        return ['id' => $id, 'status' => 'rejected', 'flags' => [['code' => $code, 'message' => $message]]];
    }
}
