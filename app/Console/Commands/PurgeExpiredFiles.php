<?php

namespace App\Console\Commands;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use App\Services\DeletionNotifier;
use App\Services\FileDeletionService;
use Illuminate\Console\Command;
use Throwable;

class PurgeExpiredFiles extends Command
{
    protected $signature = 'files:purge-expired';

    protected $description = 'Delete files whose retention period is over and notify about each one';

    public function handle(FileDeletionService $deletion, DeletionNotifier $notifier): int
    {
        $deleted = 0;
        $failed = 0;

        // chunkById keeps memory flat and is safe while rows drop out of the query as we delete them.
        StoredFile::query()
            ->expired()
            ->chunkById(100, function ($files) use ($deletion, &$deleted, &$failed) {
                foreach ($files as $file) {
                    try {
                        $deletion->delete($file, DeletionReason::Expired) && $deleted++;
                    } catch (Throwable $e) {
                        // One broken file must not stop the rest; it stays active and is retried next run.
                        $failed++;
                        report($e);
                    }
                }
            });

        // Outbox retry: deletions whose RabbitMQ message didn't go out (broker was down).
        $republished = $notifier->retryPending();

        $this->info("Deleted {$deleted} expired file(s)"
            .($failed ? ", {$failed} failed and will be retried" : '')
            .($republished ? ", re-published {$republished} pending notification(s)" : '').'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
