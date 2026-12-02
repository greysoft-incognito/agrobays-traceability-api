<?php

namespace App\Http\Resources\Templates;

use App\Http\Resources\ApiResource;
use App\Support\Templates\Template;
use Illuminate\Http\Request;

/**
 * A public template's text, placeholders filled in, keyed by field name.
 *
 * @mixin Template
 */
class PublicTemplateResource extends ApiResource
{
    /**
     * @return array<string, string>
     */
    public function toArray(Request $request): array
    {
        /** @var Template $template */
        $template = $this->resource;

        return collect($template->fields())
            ->filter(fn (array $field) => $field['kind'] === 'text')
            ->map(fn (array $field, string $name) => $template->text($name))
            ->all();
    }
}
