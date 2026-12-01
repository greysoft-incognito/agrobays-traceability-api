<?php

namespace App\Trace\Assurance\Contracts;

/**
 * A profile that reads facts the core does not define. Its keys are added to a workspace's data
 * dictionary, owned by the profile, when the workspace enables it.
 */
interface DeclaresDictionaryKeys
{
    /**
     * @return array<int, array{key: string, label: string, group: string, value_type: string, unit?: string|null, options?: array<int, string>, subjects: array<int, string>, help?: string|null}>
     */
    public function dictionaryKeys(): array;
}
