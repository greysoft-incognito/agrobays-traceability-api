<?php

namespace App\Core\Registry;

use App\Core\Dictionary\Models\DictionaryKey;
use App\Core\Registry\Models\CommodityType;
use InvalidArgumentException;

/**
 * Installs a starter commodity from config/commodity-templates.php into the current tenant:
 * its commodity type and dictionary keys. Running it again updates them in place.
 */
class CommodityInstaller
{
    /**
     * @return array<string, array{name: string, unit: string, dictionary_keys: int}>
     */
    public function templates(): array
    {
        return collect(config('commodity-templates'))
            ->map(fn (array $template) => [
                'name' => $template['commodity']['name'],
                'unit' => $template['commodity']['unit'],
                'dictionary_keys' => count($template['dictionary']),
            ])
            ->all();
    }

    public function install(string $template): CommodityType
    {
        $config = config("commodity-templates.{$template}")
            ?? throw new InvalidArgumentException("Unknown commodity template {$template}.");

        $commodity = CommodityType::updateOrCreate(['key' => $config['commodity']['key']], $config['commodity']);

        foreach ($config['dictionary'] as $key) {
            DictionaryKey::updateOrCreate(['key' => $key['key']], $key);
        }

        return $commodity;
    }
}
