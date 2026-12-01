<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\RespondsWithEnvelope;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * Base for every API resource: a resource-modifier resource that carries the response envelope.
 */
abstract class ApiResource extends JsonResource
{
    use RespondsWithEnvelope;
}
