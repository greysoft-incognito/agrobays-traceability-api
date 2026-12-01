<?php

namespace App\Core\Capture\Schemas;

use Illuminate\Support\Collection;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * The published JSON Schemas for event envelopes and payloads, and validation against them.
 */
class EventSchemaRegistry
{
    public const BASE_URI = 'https://agrobays.com/schemas/events/';

    protected ?array $index = null;

    protected ?Validator $validator = null;

    public function __construct(protected string $directory) {}

    /**
     * @return Collection<int, array{type: string, stage: ?string, version: int, file: string}>
     */
    public function events(): Collection
    {
        return collect($this->index()['events']);
    }

    public function types(): array
    {
        return $this->events()->pluck('type')->all();
    }

    public function has(string $type, ?int $version = null): bool
    {
        return $this->find($type, $version) !== null;
    }

    /**
     * The schema entry for a type, defaulting to its newest version.
     *
     * @return array{type: string, stage: ?string, version: int, file: string}|null
     */
    public function find(string $type, ?int $version = null): ?array
    {
        return $this->events()
            ->where('type', $type)
            ->when($version, fn (Collection $events) => $events->where('version', $version))
            ->sortByDesc('version')
            ->first();
    }

    public function path(string $file): ?string
    {
        $path = realpath($this->directory.DIRECTORY_SEPARATOR.basename($file));

        return $path && str_starts_with($path, realpath($this->directory)) && is_file($path) ? $path : null;
    }

    public function envelopeFile(): string
    {
        return $this->index()['envelope'];
    }

    /**
     * Validate an event envelope. Returns a list of error messages keyed by JSON pointer.
     *
     * @return array<string, array<int, string>>
     */
    public function validateEnvelope(array $envelope): array
    {
        $data = $this->toJsonValue($envelope);

        if (isset($data->payload) && $data->payload === []) {
            $data->payload = new \stdClass;
        }

        return $this->validateAgainst($data, $this->envelopeFile());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function validatePayload(string $type, int $version, array $payload): array
    {
        $entry = $this->find($type, $version);

        if (! $entry) {
            return ['/type' => ["Unknown event type or version: {$type} v{$version}"]];
        }

        return $this->validateAgainst($this->toJsonValue($payload), $entry['file']);
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function validateAgainst(mixed $data, string $file): array
    {
        $result = $this->validator()->validate($data, self::BASE_URI.$file);

        return $result->isValid() ? [] : (new ErrorFormatter)->format($result->error());
    }

    /**
     * Convert a decoded PHP array into the JSON value shape the validator expects; a top-level
     * empty array is treated as an empty object.
     */
    protected function toJsonValue(array $data): mixed
    {
        return $data === []
            ? new \stdClass
            : json_decode(json_encode($data, JSON_PRESERVE_ZERO_FRACTION));
    }

    protected function validator(): Validator
    {
        if (! $this->validator) {
            $this->validator = new Validator;
            $this->validator->setMaxErrors(10);
            $this->validator->setStopAtFirstError(false);
            $this->validator->resolver()->registerPrefix(self::BASE_URI, $this->directory);
        }

        return $this->validator;
    }

    protected function index(): array
    {
        return $this->index ??= json_decode(
            file_get_contents($this->directory.DIRECTORY_SEPARATOR.'index.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
    }
}
