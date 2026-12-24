<?php

namespace ReducatesAccount\Sso\Commands;

use Illuminate\Console\Command;
use ReducatesAccount\Sso\Models\ReducatesAccountWebhookEvent;

final class PruneWebhookEventsCommand extends Command
{
    protected $signature = 'reducates-account:prune-webhooks {--days=30 : Delete events received more than this many days ago}';

    protected $description = 'Prune processed Reducates Account webhook events';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));

        $deleted = ReducatesAccountWebhookEvent::query()
            ->where('received_at', '<', now()->subDays($days))
            ->delete();

        $this->components->info("Deleted {$deleted} webhook event(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
