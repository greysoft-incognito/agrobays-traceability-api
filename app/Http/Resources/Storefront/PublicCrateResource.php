<?php

namespace App\Http\Resources\Storefront;

use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * A crate as a storefront visitor sees it, built by App\Trace\Storefront\PublicCrateView.
 *
 * @property array $resource
 */
class PublicCrateResource extends JsonResource
{
    /**
     * @return array{
     *     code: string,
     *     traced: bool,
     *     facts: array<int, array{label: string, value: string}>,
     *     journey: array<int, array{stage: string, title: string, detail: string, current: bool}>,
     *     privacy_note: string,
     * }
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
