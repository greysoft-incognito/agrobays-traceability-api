<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\RespondsWithEnvelope;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\ResourceCollection;

/**
 * Base for every API collection: a resource-modifier collection that carries the response envelope.
 */
abstract class ApiCollection extends ResourceCollection
{
    use RespondsWithEnvelope;

    /**
     * The `links` and `meta` sent with a paginated collection, keyed by `config/resource-modifier.php`.
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return $default;
    }
}
