<?php

namespace App\Support\Messages;

use Carbon\Carbon;

/**
 * One message from config/messages.php with an admin's replacements laid over it.
 */
final class MessageTemplate
{
    public const FIELDS = ['subject', 'body', 'sms'];

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, string>  $overrides
     */
    public function __construct(
        public readonly string $key,
        public readonly array $definition,
        public readonly array $overrides = [],
        public readonly ?Carbon $updatedAt = null,
    ) {}

    public function label(): string
    {
        return __($this->definition['label'] ?? $this->key);
    }

    /**
     * @return list<'mail'|'sms'>
     */
    public function channels(): array
    {
        return $this->definition['channels'] ?? ['mail'];
    }

    public function sendsBy(string $channel): bool
    {
        return in_array($channel, $this->channels(), true);
    }

    /**
     * @return list<string>
     */
    public function args(): array
    {
        return $this->definition['args'] ?? [];
    }

    /**
     * The fields this message uses: subject and body for email, sms for text messages.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return [
            ...($this->sendsBy('mail') ? ['subject', 'body'] : []),
            ...($this->sendsBy('sms') ? ['sms'] : []),
        ];
    }

    public function default(string $field): ?string
    {
        return in_array($field, $this->fields(), true) ? ($this->definition[$field] ?? null) : null;
    }

    /**
     * The field as the admin saved it, or else its default, with placeholders unfilled.
     */
    public function raw(string $field): ?string
    {
        return $this->overrides[$field] ?? $this->default($field);
    }

    public function isCustom(?string $field = null): bool
    {
        return $field ? isset($this->overrides[$field]) : $this->overrides !== [];
    }
}
