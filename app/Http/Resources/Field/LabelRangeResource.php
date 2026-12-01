<?php

namespace App\Http\Resources\Field;

use App\Core\Capture\Models\DeviceCodeRange;
use App\Core\Support\CodeSequence;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin DeviceCodeRange
 */
class LabelRangeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $codes = app(CodeSequence::class);

        return [
            'prefix' => $this->prefix,
            'from' => $this->first,
            'to' => $this->last,
            'width' => $this->width,
            'first_code' => $codes->format($this->prefix, $this->first, $this->width),
            'last_code' => $codes->format($this->prefix, $this->last, $this->width),
        ];
    }
}
