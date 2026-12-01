<?php

namespace App\Http\Resources\Registry;

use App\Core\Registry\Models\Site;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * @mixin Site
 */
class SiteResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'kind' => $this->kind,
        ];
    }
}
