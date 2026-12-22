<?php

namespace App\Services;

use App\Jobs\SendFileDeletedNotification;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Publishes the "file deleted" message to RabbitMQ.
 *
 * The deletion is already committed when this runs. If RabbitMQ is unreachable we don't
 * fail the user's request: notification_queued_at stays NULL and the purge command
 * publishes it again on its next run (a small outbox).
 */
class DeletionNotifier
{
    public function publish(StoredFile $file): bool
    {
        try {
            SendFileDeletedNotification::dispatch($file->getKey());
        } catch (Throwable $e) {
            Log::warning('Could not publish file-deleted notification, will retry', [
                'file_id' => $file->getKey(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        StoredFile::withTrashed()->whereKey($file->getKey())->update(['notification_queued_at' => now()]);

        return true;
    }

    /** Re-publish notifications for deletions whose message never reached RabbitMQ. */
    public function retryPending(): int
    {
        $published = 0;

        StoredFile::onlyTrashed()
            ->whereNull('notification_queued_at')
            // Skip deletions from the last minute: their own publish may still be in progress.
            ->where('deleted_at', '<=', now()->subMinute())
            ->chunkById(100, function ($files) use (&$published) {
                foreach ($files as $file) {
                    if (! $this->publish($file)) {
                        return false; // broker still down: stop now, try again next minute
                    }
                    $published++;
                }
            });

        return $published;
    }
}
