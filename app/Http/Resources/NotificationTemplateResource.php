<?php

namespace App\Http\Resources;

use App\Support\Messages\MessageTemplate;
use Illuminate\Http\Request;

/**
 * An email or SMS message for the admin editor: its current wording and its defaults.
 * Fields a message does not use (subject and body without email, sms without SMS) are null.
 *
 * @mixin MessageTemplate
 */
class NotificationTemplateResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MessageTemplate $template */
        $template = $this->resource;

        return [
            'key' => $template->key,
            'label' => $template->label(),
            /** @var list<'mail'|'sms'> */
            'channels' => $template->channels(),
            /** Placeholders the wording may use, written as :name. @var list<string> */
            'args' => $template->args(),
            'subject' => $template->raw('subject'),
            /** Markdown, rendered into the standard email layout. A paragraph that is only a link becomes a button. */
            'body' => $template->raw('body'),
            'sms' => $template->raw('sms'),
            'custom' => $template->isCustom(),
            /** @var list<'subject'|'body'|'sms'> */
            'custom_fields' => array_values(array_filter($template->fields(), fn (string $field) => $template->isCustom($field))),
            /** @var array{subject: string|null, body: string|null, sms: string|null} */
            'defaults' => [
                'subject' => $template->default('subject'),
                'body' => $template->default('body'),
                'sms' => $template->default('sms'),
            ],
            'updated_at' => $template->updatedAt,
        ];
    }
}
