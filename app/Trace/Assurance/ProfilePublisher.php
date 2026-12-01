<?php

namespace App\Trace\Assurance;

use App\Core\Assurance\Models\ProfileVersion;
use App\Core\Support\CanonicalJson;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\Contracts\Requirement;
use RuntimeException;

/**
 * Records profile versions as published. A published version is locked: publishing it again
 * with a different contract or rule set fails.
 */
class ProfilePublisher
{
    public function publish(ProfileDefinition $profile): ProfileVersion
    {
        $published = $this->find($profile);
        $fingerprint = $this->fingerprint($profile);

        if ($published && $published->fingerprint !== $fingerprint) {
            throw new RuntimeException(__(':profile is published and locked. Release its changes as a new version.', [
                'profile' => $published->label(),
            ]));
        }

        return $published ?? ProfileVersion::create([
            'slug' => $profile->slug(),
            'version' => $profile->version(),
            'name' => $profile->name(),
            'contract' => $profile->contract(),
            'fingerprint' => $fingerprint,
        ]);
    }

    public function find(ProfileDefinition $profile): ?ProfileVersion
    {
        return ProfileVersion::where('slug', $profile->slug())->where('version', $profile->version())->first();
    }

    public function fingerprint(ProfileDefinition $profile): string
    {
        return CanonicalJson::hash([
            'slug' => $profile->slug(),
            'version' => $profile->version(),
            'contract' => $profile->contract(),
            'requirements' => array_map(fn (Requirement $requirement) => $requirement->key(), $profile->requirements()),
            'document' => [$profile->documentType(), $profile->numberPrefix()],
        ]);
    }
}
