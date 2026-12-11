<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

class PruneReadNotifications extends Command
{
    protected $signature = 'clinic:prune-notifications';

    protected $description = 'Delete read clinic notifications older than 60 days';

    public function handle(): int
    {
        $deleted = DatabaseNotification::query()
            ->whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays(60))
            ->delete();

        $this->info(__('Deleted :count old read notifications.', ['count' => $deleted]));

        return self::SUCCESS;
    }
}
