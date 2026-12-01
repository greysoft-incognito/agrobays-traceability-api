<?php

namespace App\Http\Controllers\Field;

use App\Core\Capture\DeviceCodeAllocator;
use App\Enums\HttpStatus;
use App\Helpers\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\Field\LabelRangeResource;
use Illuminate\Http\Request;

class LabelCodeController extends Controller
{
    public const MAX_LABELS = 1000;

    public const LABEL_PREFIX = 'AB';

    /**
     * Reserve a block of crate label codes for printing. Record the print run afterwards with a
     * `labels.printed` event.
     */
    public function reserve(Request $request, DeviceCodeAllocator $codes)
    {
        $valid = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:'.self::MAX_LABELS],
            'printer' => ['nullable', 'string', 'max:80'],
        ]);

        $range = $codes->reserve($valid['printer'] ?? 'printer', $request->user()->id, self::LABEL_PREFIX, $valid['count']);

        return Provider::response()->success(new LabelRangeResource($range), HttpStatus::CREATED, [
            'message' => __('Label codes reserved.'),
        ]);
    }
}
