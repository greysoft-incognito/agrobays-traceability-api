<?php

namespace App\Support\Messages;

use Illuminate\Support\Str;

/**
 * A message's wording with its placeholders filled in. Values are escaped in the email, and the
 * Markdown body becomes the lines the email layout prints, with a link-only paragraph as a button.
 */
class RenderedMessage
{
    /**
     * @param  array<string, scalar|null>  $params
     */
    public function __construct(protected MessageTemplate $template, protected array $params) {}

    public function subject(): string
    {
        return $this->fill((string) $this->template->raw('subject'));
    }

    /**
     * @return list<string|array{link: string, title: string}>
     */
    public function lines(): array
    {
        $blocks = preg_split('/\R{2,}/', trim((string) $this->template->raw('body'))) ?: [];

        return collect($blocks)
            ->filter(fn (string $block) => trim($block) !== '')
            ->map(function (string $block) {
                if (preg_match('/^\[([^\]]+)\]\(([^)\s]+)\)$/', trim($block), $button)) {
                    return ['link' => $this->fill($button[2], escape: false), 'title' => $this->fill($button[1], escape: false)];
                }

                return $this->fill(trim(Str::markdown($block, ['html_input' => 'strip', 'allow_unsafe_links' => false])), escape: true);
            })
            ->values()
            ->all();
    }

    /**
     * The email body as plain text, buttons as their links.
     */
    public function plain(): string
    {
        return collect($this->lines())
            ->map(fn ($line) => is_array($line) ? "{$line['title']}: {$line['link']}" : html_entity_decode(strip_tags($line)))
            ->implode("\n\n");
    }

    /**
     * The text message, or the plain email body for a message that has no SMS wording.
     */
    public function sms(): string
    {
        $sms = $this->template->raw('sms');

        return $sms === null ? $this->plain() : $this->fill($sms, escape: false);
    }

    protected function fill(string $text, bool $escape = false): string
    {
        $params = collect($this->params)
            ->map(fn ($value) => $escape ? e((string) $value) : (string) $value)
            ->sortKeysUsing(fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return strtr($text, $params->mapWithKeys(fn (string $value, string $name) => [":{$name}" => $value])->all());
    }
}
