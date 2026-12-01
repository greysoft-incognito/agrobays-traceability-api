<?php

namespace App\Profiles;

use App\Trace\Assurance\Contracts\ProfileDefinition;

/**
 * A profile as the catalog lists it: built, with its latest version, or planned for a later phase.
 */
final class CatalogEntry
{
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $description,
        public readonly ?ProfileDefinition $latest = null,
        public readonly ?string $plannedFor = null,
    ) {}
}
