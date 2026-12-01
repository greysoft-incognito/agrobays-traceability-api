<?php

namespace App\Core\Support;

use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Hands out human-readable codes (ORG-0001, AB-0042) from a per-tenant counter per prefix.
 */
class CodeSequence
{
    public const DEFAULT_WIDTH = 4;

    public function __construct(protected TenantContext $context) {}

    public function next(string $prefix, int $width = self::DEFAULT_WIDTH): string
    {
        $range = $this->reserve($prefix, 1);

        return $this->format($prefix, $range['from'], $width);
    }

    /**
     * Reserve a contiguous block of values for a prefix.
     *
     * @return array{prefix: string, from: int, to: int}
     */
    public function reserve(string $prefix, int $count): array
    {
        $row = DB::selectOne(
            'insert into code_sequences (tenant_id, prefix, last_value, created_at, updated_at)
                values (?, ?, ?, now(), now())
                on conflict (tenant_id, prefix)
                do update set last_value = code_sequences.last_value + excluded.last_value, updated_at = now()
                returning last_value',
            [$this->context->id(), $prefix, $count]
        );

        return [
            'prefix' => $prefix,
            'from' => $row->last_value - $count + 1,
            'to' => (int) $row->last_value,
        ];
    }

    public function format(string $prefix, int $value, int $width = self::DEFAULT_WIDTH): string
    {
        return sprintf('%s-%0'.$width.'d', $prefix, $value);
    }
}
