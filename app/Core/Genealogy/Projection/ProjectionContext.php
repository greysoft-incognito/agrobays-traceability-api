<?php

namespace App\Core\Genealogy\Projection;

use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Enums\EventFlag;

/**
 * One event on its way into the genealogy: the data it carries, the event it replaces (for a
 * correction), who captured it, the flags found while inspecting it, and the stored event once it exists.
 */
class ProjectionContext
{
    public ?Event $event = null;

    /**
     * @var array<int, array{flag: string, detail: string}>
     */
    protected array $flags = [];

    /**
     * @var array<int, int>
     */
    protected array $skippedFacts = [];

    public function __construct(
        public readonly string $type,
        public readonly array $payload,
        public readonly ?Event $replaces = null,
        public readonly ?int $userId = null,
    ) {}

    public function flag(EventFlag $flag, string $detail): void
    {
        $this->flags[] = ['flag' => $flag->value, 'detail' => $detail];
    }

    /**
     * @return array<int, array{flag: string, detail: string}>
     */
    public function flags(): array
    {
        return $this->flags;
    }

    public function skipFact(int $index): void
    {
        $this->skippedFacts[] = $index;
    }

    public function skipsFact(int $index): bool
    {
        return in_array($index, $this->skippedFacts, true);
    }

    public function replacedId(): ?string
    {
        return $this->replaces?->id;
    }
}
