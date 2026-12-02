<?php

namespace App\Support\Templates;

use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * One content template: its defaults from config/content-templates.php with an admin's
 * replacements laid over them.
 */
final class Template
{
    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, string>  $overrides
     */
    public function __construct(
        public readonly string $key,
        public readonly array $definition,
        public readonly array $overrides = [],
        public readonly ?Carbon $updatedAt = null,
    ) {}

    public function label(): string
    {
        return __($this->definition['label']);
    }

    public function description(): string
    {
        return __($this->definition['description']);
    }

    public function isPublic(): bool
    {
        return (bool) ($this->definition['public'] ?? false);
    }

    /**
     * @return list<string>
     */
    public function args(): array
    {
        return $this->definition['args'] ?? [];
    }

    /**
     * @return array<string, array{label: string, kind: string, max?: int, default: string|null}>
     */
    public function fields(): array
    {
        return $this->definition['fields'];
    }

    public function hasField(string $field, ?string $kind = null): bool
    {
        $definition = $this->fields()[$field] ?? null;

        return $definition !== null && ($kind === null || $definition['kind'] === $kind);
    }

    public function isCustom(string $field): bool
    {
        return isset($this->overrides[$field]);
    }

    /**
     * The field's text with its placeholders filled in.
     *
     * @param  array<string, string>  $args
     */
    public function text(string $field, array $args = []): string
    {
        $text = $this->overrides[$field] ?? __((string) $this->fields()[$field]['default']);
        $args = ['app_name' => (string) config('app.name'), ...$args];

        uksort($args, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return strtr($text, collect($args)->mapWithKeys(fn ($value, $name) => [":{$name}" => (string) $value])->all());
    }

    /**
     * The field's text as saved, placeholders and all.
     */
    public function raw(string $field): ?string
    {
        return $this->overrides[$field] ?? $this->fields()[$field]['default'];
    }

    /**
     * The stored image's bytes, or null when the field has no image.
     */
    public function image(string $field): ?string
    {
        $path = $this->overrides[$field] ?? null;
        $disk = Storage::disk(config('content-templates.disk'));

        return $path && $disk->exists($path) ? $disk->get($path) : null;
    }
}
