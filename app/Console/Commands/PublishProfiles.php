<?php

namespace App\Console\Commands;

use App\Profiles\ProfileCatalog;
use App\Trace\Assurance\ProfilePublisher;
use Illuminate\Console\Command;
use RuntimeException;

class PublishProfiles extends Command
{
    protected $signature = 'profiles:publish';

    protected $description = 'Publish every built profile version that is not published yet, and refuse changes to published ones';

    public function handle(ProfileCatalog $catalog, ProfilePublisher $publisher): int
    {
        foreach ($catalog->definitions() as $definition) {
            try {
                $version = $publisher->publish($definition);
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            $this->line($version->wasRecentlyCreated
                ? "Published {$version->label()}"
                : "{$version->label()} is already published");
        }

        return self::SUCCESS;
    }
}
