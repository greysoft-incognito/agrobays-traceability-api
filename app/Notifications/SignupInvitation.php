<?php

namespace App\Notifications;

use App\Helpers\Provider;
use App\Models\SignupInvite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails an invite link, worded by the `signup_invite` message.
 */
class SignupInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(SignupInvite $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(SignupInvite $notifiable): MailMessage
    {
        $webUrl = rtrim((string) config('app.web_url'), '/');

        return Provider::messageParser('signup_invite', [
            'email' => $notifiable->email,
            'code' => $notifiable->code,
            'link' => "{$webUrl}/signup?invite={$notifiable->code}",
            'app_url' => $webUrl,
            'app_name' => Provider::config('app_name'),
            'inviter' => $notifiable->inviter?->fullname ?: __('The :app team', ['app' => Provider::config('app_name')]),
            'workspace' => $notifiable->workspace?->name ?? Provider::config('app_name'),
            'expires' => $notifiable->expires_at?->toFormattedDayDateString() ?? __('never'),
        ])->toMail();
    }
}
