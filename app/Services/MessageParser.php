<?php

namespace App\Services;

use App\Helpers\Provider;
use App\Support\Messages\MessageTemplates;
use App\Support\Messages\RenderedMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Builds a message from config/messages.php, with any wording an admin saved, for the email
 * layout and for SMS.
 */
class MessageParser
{
    public string $subject = '';

    /**
     * @var list<string|array{link: string, title: string}>
     */
    public array $lines = [];

    public string $plainBody = '';

    public bool $notFound = false;

    /**
     * @var array{footnote?: string, copyright?: string}
     */
    public array $meta = [];

    protected ?RenderedMessage $rendered = null;

    /**
     * @param  string  $configKey  Key under `messages.templates`
     * @param  array<int, mixed>  $params  Models and arrays whose scalar values fill the placeholders
     */
    public function __construct(public string $configKey, protected array $params = []) {}

    public function parse(): self
    {
        $templates = app(MessageTemplates::class);
        $params = $this->params();

        if (! $templates->has($this->configKey)) {
            $this->notFound = true;

            return $this;
        }

        $this->rendered = new RenderedMessage($templates->get($this->configKey), $params);
        $this->subject = $this->rendered->subject();
        $this->lines = $this->rendered->lines();
        $this->plainBody = $this->rendered->plain();

        $footer = ['year' => date('Y'), 'app_name' => $params['app_name']];
        $this->meta['footnote'] = e(strtr(config('messages.footnote'), $this->placeholders($footer)));
        $this->meta['copyright'] = e(strtr(config('messages.copyright'), $this->placeholders($footer)));

        return $this;
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->view(['email', 'email-plain'], [
                'meta' => $this->meta,
                'lines' => $this->lines,
                'subject' => $this->subject,
            ]);
    }

    public function toPlain(): string
    {
        return $this->plainBody;
    }

    public function toSms(): string
    {
        return $this->rendered?->sms() ?? '';
    }

    /**
     * @return array<string, scalar|null>
     */
    protected function params(): array
    {
        $params = collect($this->params)
            ->map(fn ($value) => $value instanceof Model ? $value->toArray() : $value)
            ->map(fn ($value) => is_array($value) ? $value : [])
            ->collapse()
            ->filter(fn ($value) => is_scalar($value) || $value === null)
            ->all();

        $params['app_name'] ??= Provider::config('app_name') ?: config('app.name');

        return $params;
    }

    /**
     * @param  array<string, scalar|null>  $values
     * @return array<string, string>
     */
    protected function placeholders(array $values): array
    {
        return collect($values)->mapWithKeys(fn ($value, $name) => [":{$name}" => (string) $value])->all();
    }
}
