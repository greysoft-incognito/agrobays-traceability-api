<?php

namespace App\Support;

use App\Helpers\Provider;

/**
 * Limits platform admins tune from the configurations: how much a field device downloads at a
 * time and how long one database query may run for an API request. Values are kept in range.
 */
class RuntimeLimits
{
    public const FIELD_DOWNLOAD_DEFAULT = 500;

    public const FIELD_DOWNLOAD_RANGE = [50, 5000];

    public const QUERY_TIMEOUT_DEFAULT = 30;

    public const QUERY_TIMEOUT_MAX = 300;

    /**
     * Most origins, and most batches, one field download returns.
     */
    public static function fieldDownload(): int
    {
        [$min, $max] = self::FIELD_DOWNLOAD_RANGE;

        return max($min, min($max, (int) Provider::config('field_download_limit', self::FIELD_DOWNLOAD_DEFAULT)));
    }

    /**
     * Seconds a query may run for an API request; 0 means no limit.
     */
    public static function queryTimeout(): int
    {
        return max(0, min(self::QUERY_TIMEOUT_MAX, (int) Provider::config('query_timeout', self::QUERY_TIMEOUT_DEFAULT)));
    }
}
