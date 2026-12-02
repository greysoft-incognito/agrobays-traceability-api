<?php

namespace App\Http\Resources\Templates;

use App\Http\Resources\ApiResource;
use App\Support\Templates\Template;
use Illuminate\Http\Request;

/**
 * A content template for the admin editor: every field with its default and the admin's replacement.
 *
 * @mixin Template
 */
class ContentTemplateResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Template $template */
        $template = $this->resource;

        return [
            'key' => $template->key,
            'label' => $template->label(),
            'description' => $template->description(),
            /** Shown on public pages, readable without signing in. */
            'public' => $template->isPublic(),
            /** Placeholders text fields may use, written as :name. @var list<string> */
            'args' => $template->args(),
            /**
             * @var list<array{name: string, label: string, kind: 'text'|'image', max: int|null, default: string|null, value: string|null, custom: bool, image_url: string|null}>
             */
            'fields' => collect($template->fields())->map(fn (array $field, string $name) => [
                'name' => $name,
                'label' => __($field['label']),
                'kind' => $field['kind'],
                'max' => $field['max'] ?? null,
                'default' => $field['kind'] === 'text' ? $field['default'] : null,
                'value' => $field['kind'] === 'text' ? $template->raw($name) : null,
                'custom' => $template->isCustom($name),
                'image_url' => $field['kind'] === 'image' && $template->isCustom($name)
                    ? route('admin.templates.images.show', ['template' => $template->key, 'field' => $name])
                    : null,
            ])->values()->all(),
            'updated_at' => $template->updatedAt,
        ];
    }
}
