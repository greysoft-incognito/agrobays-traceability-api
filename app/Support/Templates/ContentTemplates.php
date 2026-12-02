<?php

namespace App\Support\Templates;

use App\Models\ContentTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reads content templates and saves or resets an admin's replacements for them.
 */
class ContentTemplates
{
    protected const CACHE_PREFIX = 'content-templates:';

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys(config('content-templates.templates', []));
    }

    public function has(string $key): bool
    {
        return config("content-templates.templates.{$key}") !== null;
    }

    /**
     * @return list<Template>
     */
    public function all(): array
    {
        return array_map(fn (string $key) => $this->get($key), $this->keys());
    }

    public function get(string $key): Template
    {
        $definition = config("content-templates.templates.{$key}") ?? throw new NotFoundHttpException(__('Unknown template.'));
        $saved = Cache::rememberForever(self::CACHE_PREFIX.$key, fn () => ContentTemplate::where('key', $key)->first()?->only(['fields', 'updated_at']));

        return new Template($key, $definition, $saved['fields'] ?? [], $saved['updated_at'] ?? null);
    }

    /**
     * Saves replacement text. A null value puts that field back to its default.
     *
     * @param  array<string, string|null>  $fields
     */
    public function saveText(string $key, array $fields, ?int $userId): Template
    {
        $template = $this->get($key);
        $overrides = $template->overrides;

        foreach ($fields as $field => $value) {
            if (! $template->hasField($field, 'text')) {
                continue;
            }

            if ($value === null || $value === $template->fields()[$field]['default']) {
                unset($overrides[$field]);
            } else {
                $overrides[$field] = $value;
            }
        }

        return $this->store($key, $overrides, $userId);
    }

    public function saveImage(string $key, string $field, UploadedFile $file, ?int $userId): Template
    {
        $template = $this->get($key);

        if (! $template->hasField($field, 'image')) {
            throw new NotFoundHttpException(__('Unknown image field.'));
        }

        $path = "templates/{$key}/{$field}-".Str::random(12).'.jpg';
        $this->disk()->put($path, app(TemplateImage::class)->toJpeg($file));
        $this->deleteFile($template->overrides[$field] ?? null);

        return $this->store($key, [...$template->overrides, $field => $path], $userId);
    }

    public function removeImage(string $key, string $field, ?int $userId): Template
    {
        $template = $this->get($key);
        $overrides = $template->overrides;

        if (! $template->hasField($field, 'image')) {
            throw new NotFoundHttpException(__('Unknown image field.'));
        }

        $this->deleteFile($overrides[$field] ?? null);
        unset($overrides[$field]);

        return $this->store($key, $overrides, $userId);
    }

    /**
     * Puts every field of the template back to its default.
     */
    public function reset(string $key): Template
    {
        $template = $this->get($key);

        foreach ($template->fields() as $field => $definition) {
            if ($definition['kind'] === 'image') {
                $this->deleteFile($template->overrides[$field] ?? null);
            }
        }

        ContentTemplate::where('key', $key)->delete();
        Cache::forget(self::CACHE_PREFIX.$key);

        return $this->get($key);
    }

    /**
     * @param  array<string, string>  $overrides
     */
    protected function store(string $key, array $overrides, ?int $userId): Template
    {
        ContentTemplate::updateOrCreate(['key' => $key], ['fields' => $overrides, 'updated_by' => $userId]);
        Cache::forget(self::CACHE_PREFIX.$key);

        return $this->get($key);
    }

    protected function deleteFile(?string $path): void
    {
        if ($path) {
            $this->disk()->delete($path);
        }
    }

    protected function disk()
    {
        return Storage::disk(config('content-templates.disk'));
    }
}
