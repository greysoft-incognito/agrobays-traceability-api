<?php

namespace App\Http\Controllers\Templates;

use App\Enums\HttpStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Templates\ContentTemplateCollection;
use App\Http\Resources\Templates\ContentTemplateResource;
use App\Support\Templates\ContentTemplates;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Platform admins replace the wording and images of certificates, the public crate page and
 * other content, and put them back to the defaults.
 */
class ContentTemplateController extends Controller
{
    public function __construct(protected ContentTemplates $templates) {}

    public function index()
    {
        Permission::CONTENT_TEMPLATES->authorize();

        return new ContentTemplateCollection(collect($this->templates->all()));
    }

    public function show(string $template)
    {
        Permission::CONTENT_TEMPLATES->authorize();

        return new ContentTemplateResource($this->templates->get($template));
    }

    /**
     * Replace text fields. Send a field as null to put it back to its default.
     */
    public function update(Request $request, string $template)
    {
        Permission::CONTENT_TEMPLATES->authorize();

        $current = $this->templates->get($template);
        $rules = ['fields' => ['required', 'array']];

        foreach ($current->fields() as $name => $field) {
            if ($field['kind'] === 'text') {
                $rules["fields.{$name}"] = ['nullable', 'string', 'max:'.($field['max'] ?? 1000)];
            }
        }

        $data = $request->validate($rules);
        $saved = $this->templates->saveText($template, array_intersect_key($data['fields'], $current->fields()), $request->user()->id);

        return (new ContentTemplateResource($saved))->respond(HttpStatus::OK, __('Template saved.'));
    }

    /**
     * Put every field of the template back to its default.
     */
    public function destroy(string $template)
    {
        Permission::CONTENT_TEMPLATES->authorize();

        return (new ContentTemplateResource($this->templates->reset($template)))
            ->respond(HttpStatus::OK, __('Template reset to its defaults.'));
    }

    /**
     * Upload an image field, such as the certificate logo. It is stored as a JPEG up to 600 px.
     */
    public function storeImage(Request $request, string $template, string $field)
    {
        Permission::CONTENT_TEMPLATES->authorize();

        $request->validate(['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $saved = $this->templates->saveImage($template, $field, $request->file('image'), $request->user()->id);

        return (new ContentTemplateResource($saved))->respond(HttpStatus::OK, __('Image saved.'));
    }

    public function showImage(string $template, string $field): Response
    {
        Permission::CONTENT_TEMPLATES->authorize();

        $image = $this->templates->get($template)->image($field) ?? throw new NotFoundHttpException(__('No image saved.'));

        return response($image, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=60']);
    }

    public function destroyImage(Request $request, string $template, string $field)
    {
        Permission::CONTENT_TEMPLATES->authorize();

        return (new ContentTemplateResource($this->templates->removeImage($template, $field, $request->user()->id)))
            ->respond(HttpStatus::OK, __('Image removed.'));
    }
}
