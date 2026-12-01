<?php

namespace App\Core\Support\Casts;

use App\Core\Support\CanonicalJson;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores an array in its canonical JSON text, so a hash of the decoded value matches the hash
 * taken before it was saved.
 */
class AsCanonicalJson implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        return $value === null ? null : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : CanonicalJson::encode($value);
    }
}
