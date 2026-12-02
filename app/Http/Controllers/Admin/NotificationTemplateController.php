<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HttpStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationTemplateCollection;
use App\Http\Resources\NotificationTemplateResource;
use App\Support\Messages\MessageTemplates;
use Illuminate\Http\Request;

/**
 * Platform admins replace the wording of the emails and text messages the platform sends.
 */
class NotificationTemplateController extends Controller
{
    public const MAX_SUBJECT = 150;

    public const MAX_BODY = 5000;

    public const MAX_SMS = 320;

    public function __construct(protected MessageTemplates $templates) {}

    /**
     * Every message, as the admin saved it or else its default.
     */
    public function index()
    {
        Permission::NOTIFICATIONS_TEMPS->authorize();

        return new NotificationTemplateCollection(collect($this->templates->all()));
    }

    public function show(string $template)
    {
        Permission::NOTIFICATIONS_TEMPS->authorize();

        return new NotificationTemplateResource($this->templates->get($template));
    }

    /**
     * Replace a message's wording. Send a field as null to put it back to its default; fields the
     * message does not use are ignored.
     */
    public function update(Request $request, string $template)
    {
        Permission::NOTIFICATIONS_TEMPS->authorize();

        $this->templates->get($template);

        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:'.self::MAX_SUBJECT],
            'body' => ['nullable', 'string', 'max:'.self::MAX_BODY],
            'sms' => ['nullable', 'string', 'max:'.self::MAX_SMS],
        ]);

        return (new NotificationTemplateResource($this->templates->save($template, $data, $request->user()->id)))
            ->respond(HttpStatus::OK, __('Message saved.'));
    }

    /**
     * Put a message back to its default wording.
     */
    public function destroy(string $template)
    {
        Permission::NOTIFICATIONS_TEMPS->authorize();

        return (new NotificationTemplateResource($this->templates->reset($template)))
            ->respond(HttpStatus::OK, __('Message reset to its default.'));
    }
}
