<?php

namespace App\Profiles\EuDeforestation;

/**
 * The relevant commodities of Regulation (EU) 2023/1115 (Art. 2(1)) with the HS heading of their
 * raw form from Annex I. Derived products listed in Annex I need their own heading.
 */
final class RelevantCommodities
{
    public const HS_HEADINGS = [
        'cattle' => '0102',
        'cocoa' => '1801',
        'coffee' => '0901',
        'oil_palm' => '1207 10',
        'rubber' => '4001',
        'soya' => '1201',
        'wood' => '4403',
    ];

    protected const ALIASES = ['soy' => 'soya', 'soybeans' => 'soya', 'palm_oil' => 'oil_palm', 'cocoa_beans' => 'cocoa', 'timber' => 'wood'];

    public static function key(string $commodity): ?string
    {
        $key = str($commodity)->lower()->snake()->replace('__', '_')->value();
        $key = self::ALIASES[$key] ?? $key;

        return array_key_exists($key, self::HS_HEADINGS) ? $key : null;
    }

    public static function hsHeading(string $commodity): ?string
    {
        $key = self::key($commodity);

        return $key ? self::HS_HEADINGS[$key] : null;
    }
}
