<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HttpStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationTemplateCollection;
use App\Http\Resources\NotificationTemplateResource;
use App\Models\NotificationTemplate;
use Illuminate\Http\Request;

class NotificationTemplateController extends Controller
{
    /**
     * Every message, as the admin saved it or else its default.
     */
    public function index()
    {
        Permission::NOTIFICATIONS_TEMPS->authorize();

        $defaults = NotificationTemplate::loadDefaults();
        $saved = NotificationTemplate::query()->whereIn('key', $defaults->pluck('key'))->get()->keyBy('key');

        return new NotificationTemplateCollection($defaults->map(fn (NotificationTemplate $default) => $saved->get($default->key) ?? $default));
    }

    /**
     * Display the specified resource.
     */
    public function show(NotificationTemplate $template)
    {
        Permission::NOTIFICATIONS_TEMPS->authorize();

        return new NotificationTemplateResource($template);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, NotificationTemplate $template)
    {
        Permission::NOTIFICATIONS_TEMPS->authorize();

        if (! $template->exists) {
            $template = new NotificationTemplate(['key' => $template->key, 'allowed' => $template->allowed]);
        }

        $template->sms = $request->sms;
        $template->args = $request->args;
        $template->html = $request->boolean('active') ? $request->html : null;
        $template->lines = $request->lines;
        $template->plain = $request->plain;
        $template->active = $request->boolean('active');
        $template->subject = $request->subject;
        $template->footnote = $request->footnote;
        $template->copyright = $request->copyright;
        $template->save();

        return (new NotificationTemplateResource($template))->respond(HttpStatus::OK, __('Notification template successfully saved.'));
    }

    /**
     * Put a message back to its default.
     */
    public function destroy(NotificationTemplate $template)
    {
        Permission::NOTIFICATIONS_TEMPS->authorize();

        $template->delete();

        return (new NotificationTemplateResource($template->resolveRouteBinding($template->key)))->respond(HttpStatus::OK, __('Notification template has been reset to default state.'));
    }
}
