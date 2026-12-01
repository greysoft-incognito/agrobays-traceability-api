<?php

namespace App\Core\Support;

/**
 * The one JSON encoding that snapshot and document hashes are computed over.
 */
final class CanonicalJson
{
    public const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    public static function encode(array $data): string
    {
        return json_encode($data, self::FLAGS);
    }

    public static function hash(array $data): string
    {
        return hash('sha256', self::encode($data));
    }
}
