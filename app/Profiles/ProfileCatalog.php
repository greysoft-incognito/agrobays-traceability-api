<?php

namespace App\Profiles;

use App\Profiles\DomesticMovement\DomesticMovementV1;
use App\Profiles\EuDeforestation\EuDeforestationV1;
use App\Profiles\UsFoodSafety\UsFoodSafetyV1;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\DocumentFormats;

/**
 * Every destination profile the platform has built.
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
        return [new DomesticMovementV1, new EuDeforestationV1, new UsFoodSafetyV1];
    }

    /**
     * @return array<int, CatalogEntry>
     */
    public function entries(): array
    {
        return collect($this->definitions())
            ->groupBy(fn (ProfileDefinition $definition) => $definition->slug())
            ->map(fn ($versions) => $versions->last())
            ->map(fn (ProfileDefinition $latest) => new CatalogEntry($latest->slug(), $latest->name(), $latest->description(), $latest))
            ->values()
            ->all();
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
