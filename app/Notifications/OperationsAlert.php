<?php

namespace App\Notifications;

use App\Enums\SmsProvider;
use App\Helpers\Provider;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\Twilio\TwilioSmsMessage;
use Toneflix\KudiSmsNotification\KudiSmsMessage;

/**
 * Tells the people on call what the operations check found.
 */
class OperationsAlert extends Notification
{
    /**
     * @param  list<string>  $problems
     */
    public function __construct(public array $problems) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return collect(['mail', SmsProvider::getChannel()])
            ->filter(fn (string $channel) => $notifiable->routeNotificationFor($channel, $this))
            ->values()
            ->all();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(trans_choice(':app: :count operations problem|:app: :count operations problems', count($this->problems), ['app' => Provider::config('app_name', config('app.name'))]))
            ->line(__('The hourly operations check found:'));

        foreach ($this->problems as $problem) {
            $message->line("- {$problem}");
        }

        return $message->line(__('docs/RUNBOOK.md says what to do for each one.'));
    }

    public function toTwilio(object $notifiable): TwilioSmsMessage
    {
        return SmsProvider::getMessage($this->sms());
    }

    public function toKudiSms(object $notifiable): KudiSmsMessage
    {
        return SmsProvider::getMessage($this->sms());
    }

    protected function sms(): string
    {
        $first = $this->problems[0];
        $more = count($this->problems) - 1;

        return $more ? __(':first (+:more more, see email)', ['first' => $first, 'more' => $more]) : $first;
    }
}
