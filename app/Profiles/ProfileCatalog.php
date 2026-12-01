<?php

namespace App\Profiles;

use App\Profiles\DomesticMovement\DomesticMovementV1;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\DocumentFormats;

/**
 * Every destination profile the platform knows: the built versions and the ones still planned.
 */
class ProfileCatalog
{
    /**
     * Built profile versions, oldest first within each profile.
     *
     * @return array<int, ProfileDefinition>
     */
    public function definitions(): array
    {
        return [new DomesticMovementV1];
    }

    /**
     * @return array<int, CatalogEntry>
     */
    public function entries(): array
    {
        $built = collect($this->definitions())
            ->groupBy(fn (ProfileDefinition $definition) => $definition->slug())
            ->map(fn ($versions) => $versions->last())
            ->map(fn (ProfileDefinition $latest) => new CatalogEntry($latest->slug(), $latest->name(), $latest->description(), $latest))
            ->values();

        return [
            ...$built,
            new CatalogEntry('eu-deforestation', 'EU Deforestation-focused', __('Plot geolocation, production date, legality evidence. Not relevant to eggs.'), plannedFor: __('Phase 3')),
            new CatalogEntry('us-food-safety', 'US Food-safety-focused', __('Lot codes and key data captured at each tracking event.'), plannedFor: __('Phase 3')),
        ];
    }

    public function definition(string $slug, string $version): ?ProfileDefinition
    {
        return collect($this->definitions())
            ->first(fn (ProfileDefinition $definition) => $definition->slug() === $slug && $definition->version() === $version);
    }

    /**
     * Download formats of a document issued by a profile version, whether or not a workspace still enables it.
     *
     * @param  array{slug: string, version: string}  $profileVersion
     */
    public function documentFormats(array $profileVersion): DocumentFormats
    {
        return new DocumentFormats($this->definition($profileVersion['slug'], $profileVersion['version']));
    }
}
