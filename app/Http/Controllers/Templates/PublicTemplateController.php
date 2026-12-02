<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Http\Resources\Templates\PublicTemplateResource;
use App\Support\Templates\ContentTemplates;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Text of templates shown on public pages, such as the crate lookup page.
 */
class PublicTemplateController extends Controller
{
    public function show(string $template, ContentTemplates $templates)
    {
        $found = $templates->has($template) ? $templates->get($template) : null;

        if (! $found?->isPublic()) {
            throw new NotFoundHttpException(__('Unknown template.'));
        }

        return new PublicTemplateResource($found);
    }
}
