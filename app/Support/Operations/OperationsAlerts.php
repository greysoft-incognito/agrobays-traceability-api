<?php

namespace App\Support\Operations;

use App\Enums\SmsProvider;
use App\Helpers\Provider;
use App\Notifications\OperationsAlert;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Sends operations problems to the addresses in the `ops_alert_emails` and `ops_alert_phones`
 * settings. The same set of problems is sent at most once a day; a new set is sent at once.
 */
class OperationsAlerts
{
    public const CACHE_KEY = 'ops:alerts:last';

    public const REPEAT_HOURS = 24;

    /**
     * @param  list<string>  $problems
     * @return bool Whether an alert went out.
     */
    public function report(array $problems): bool
    {
        if (! $problems) {
            Cache::forget(self::CACHE_KEY);

            return false;
        }

        $recipients = $this->recipients();
        $fingerprint = hash('sha256', implode("\n", $problems));
        $last = Cache::get(self::CACHE_KEY);

        if (! $recipients || ($last && $last['fingerprint'] === $fingerprint && now()->subHours(self::REPEAT_HOURS)->getTimestamp() < $last['at'])) {
            return false;
        }

        Notification::send($recipients, new OperationsAlert($problems));
        Cache::forever(self::CACHE_KEY, ['fingerprint' => $fingerprint, 'at' => now()->getTimestamp()]);

        return true;
    }

    protected function recipients(): ?AnonymousNotifiable
    {
        $emails = $this->list('ops_alert_emails');
        $phones = $this->list('ops_alert_phones');

        if (! $emails && ! $phones) {
            return null;
        }

        $notifiable = new AnonymousNotifiable;

        if ($emails) {
            $notifiable->route('mail', $emails);
        }

        if ($phones) {
            $notifiable->route(SmsProvider::getChannel(), $phones);
        }

        return $notifiable;
    }

    /**
     * @return list<string>
     */
    protected function list(string $key): array
    {
        return str((string) Provider::config($key, ''))->explode(',')->map(fn ($item) => trim($item))->filter()->values()->all();
    }
}
