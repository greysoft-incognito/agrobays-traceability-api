<?php

namespace App\Listeners;

use App\Core\Assurance\Models\ProfileVersion;
use Illuminate\Foundation\Events\DiagnosingHealth;
use RuntimeException;

/**
 * Makes `/up` fail when the database is unreachable or no profile version is published.
 */
class CheckHealth
{
    public function handle(DiagnosingHealth $event): void
    {
        if (! ProfileVersion::query()->exists()) {
            throw new RuntimeException('No profile version is published.');
        }
    }
}
