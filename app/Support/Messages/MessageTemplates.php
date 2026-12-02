<?php

namespace App\Support\Messages;

use App\Models\NotificationTemplate;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reads the platform's email and SMS messages and saves or resets an admin's wording for them.
 */
class MessageTemplates
{
    protected const CACHE_PREFIX = 'message-templates:';

    public function has(string $key): bool
    {
        return config("messages.templates.{$key}") !== null;
    }

    /**
     * @return list<MessageTemplate>
     */
    public function all(): array
    {
        return array_map(fn (string $key) => $this->get($key), array_keys(config('messages.templates', [])));
    }

    public function get(string $key): MessageTemplate
    {
        $definition = config("messages.templates.{$key}") ?? throw new NotFoundHttpException(__('Unknown message.'));
        $saved = Cache::rememberForever(
            self::CACHE_PREFIX.$key,
            fn () => NotificationTemplate::where('key', $key)->first()?->only(['subject', 'body', 'sms', 'updated_at']),
        );

        $overrides = array_filter(array_intersect_key($saved ?? [], array_flip(MessageTemplate::FIELDS)), fn ($value) => $value !== null);

        return new MessageTemplate($key, $definition, $overrides, $saved['updated_at'] ?? null);
    }

    /**
     * Saves replacement wording. A null field goes back to its default.
     *
     * @param  array<string, string|null>  $fields
     */
    public function save(string $key, array $fields, ?int $userId): MessageTemplate
    {
        $template = $this->get($key);
        $overrides = $template->overrides;

        foreach ($template->fields() as $field) {
            if (! array_key_exists($field, $fields)) {
                continue;
            }

            $value = $fields[$field];

            if ($value === null || $value === $template->default($field)) {
                unset($overrides[$field]);
            } else {
                $overrides[$field] = $value;
            }
        }

        if ($overrides === []) {
            return $this->reset($key);
        }

        NotificationTemplate::updateOrCreate(['key' => $key], [
            'subject' => $overrides['subject'] ?? null,
            'body' => $overrides['body'] ?? null,
            'sms' => $overrides['sms'] ?? null,
            'updated_by' => $userId,
        ]);
        Cache::forget(self::CACHE_PREFIX.$key);

        return $this->get($key);
    }

    public function reset(string $key): MessageTemplate
    {
        $this->get($key);

        NotificationTemplate::where('key', $key)->delete();
        Cache::forget(self::CACHE_PREFIX.$key);

        return $this->get($key);
    }
}
