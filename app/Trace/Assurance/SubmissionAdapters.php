<?php

namespace App\Trace\Assurance;

use App\Trace\Assurance\Contracts\SubmissionAdapter;
use InvalidArgumentException;

/**
 * The filing pathways the platform can use, keyed by pathway. Registered at boot.
 */
class SubmissionAdapters
{
    /**
     * @var array<string, SubmissionAdapter>
     */
    protected array $adapters = [];

    public function register(SubmissionAdapter $adapter): void
    {
        $this->adapters[$adapter->pathway()] = $adapter;
    }

    public function has(string $pathway): bool
    {
        return isset($this->adapters[$pathway]);
    }

    public function get(string $pathway): SubmissionAdapter
    {
        return $this->adapters[$pathway] ?? throw new InvalidArgumentException("No submission adapter for {$pathway}.");
    }

    /**
     * @return list<SubmissionAdapter>
     */
    public function all(): array
    {
        return array_values($this->adapters);
    }
}
