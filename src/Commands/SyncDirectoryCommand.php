<?php

namespace ReducatesAccount\Sso\Commands;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use ReducatesAccount\Sso\Directory\DirectorySyncService;
use ReducatesAccount\Sso\Exceptions\ReducatesAccountException;

final class SyncDirectoryCommand extends Command
{
    protected $signature = 'reducates-account:directory:sync
                            {--since= : ISO-8601 timestamp; only sync records updated at or after it}';

    protected $description = 'Walk the Reducates Account directory (M2M) and fire DirectoryUserRetrieved per record';

    public function handle(DirectorySyncService $service): int
    {
        $since = null;

        if ($this->option('since') !== null) {
            try {
                $since = CarbonImmutable::parse((string) $this->option('since'));
            } catch (InvalidFormatException) {
                $this->components->error('Invalid --since value; use an ISO-8601 timestamp, e.g. 2026-09-01T00:00:00Z.');

                return self::FAILURE;
            }
        }

        $count = 0;
        $startedAt = microtime(true);

        try {
            $service->users($since)->each(static function () use (&$count): void {
                $count++;
            });
        } catch (ReducatesAccountException $exception) {
            $this->components->error('Directory sync failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Processed %d directory record(s) in %.1fs.',
            $count,
            microtime(true) - $startedAt,
        ));

        return self::SUCCESS;
    }
}
