<?php

namespace App\Core\Registry;

use App\Core\Registry\Enums\OriginKind;
use App\Core\Registry\Models\Origin;
use App\Core\Support\CodeSequence;
use Illuminate\Validation\ValidationException;

/**
 * Registers origins with server-assigned codes, keeping geometry and accuracy as captured.
 */
class OriginRegistry
{
    public function __construct(protected CodeSequence $codes) {}

    /**
     * @param  array{actor_id: string, name: string, kind: string, geometry: array, capture_method: string, accuracy_m?: ?float, site_id?: ?string, code?: ?string}  $data
     */
    public function register(array $data): Origin
    {
        $kind = OriginKind::from($data['kind']);

        if (($data['geometry']['type'] ?? null) !== $kind->geometryType()) {
            throw ValidationException::withMessages([
                'geometry' => __('A :kind origin needs a :type geometry.', ['kind' => $kind->value, 'type' => $kind->geometryType()]),
            ]);
        }

        $origin = Origin::create([
            ...$data,
            'code' => $data['code'] ?? $this->codes->next(Origin::CODE_PREFIX),
            'kind' => $kind,
        ]);

        return Origin::findOrFail($origin->id);
    }
}
