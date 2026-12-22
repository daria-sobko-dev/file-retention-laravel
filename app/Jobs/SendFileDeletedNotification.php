<?php

namespace App\Jobs;

use App\Mail\FileDeletedMail;
use App\Models\StoredFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The message that travels through RabbitMQ. It carries only the file id;
 * the worker reads the rest from the database when it handles the message.
 */
class SendFileDeletedNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds between retries if sending the email fails. */
    public array $backoff = [10, 30, 60, 300];

    public function __construct(public readonly string $fileId)
    {
        $this->onConnection(config('filestore.notification_connection'));
    }

    public function handle(): void
    {
        // Atomic claim, same idea as the deletion itself: RabbitMQ delivers at least once, so the
        // same message can reach two workers at the same moment. Only the one that flips
        // notified_at from NULL sends the email; the other sees 0 rows and stops.
        $claimed = StoredFile::onlyTrashed()
            ->whereKey($this->fileId)
            ->whereNull('notified_at')
            ->update(['notified_at' => now()]);

        if ($claimed === 0) {
            return; // unknown id, or the email already went out
        }

        $file = StoredFile::onlyTrashed()->findOrFail($this->fileId);

        try {
            Mail::to(config('filestore.notify_email'))->send(new FileDeletedMail($file));
        } catch (Throwable $e) {
            // Release the claim so the retry (or a re-published message) can send it.
            StoredFile::onlyTrashed()->whereKey($this->fileId)->update(['notified_at' => null]);

            throw $e;
        }
    }

    /**
     * All retries used up (e.g. the mail server was down for longer than the backoff).
     * The job stays in failed_jobs, so nothing is lost silently: it's logged as an error
     * and can be re-sent with `php artisan queue:retry all` once mail works again.
     */
    public function failed(?Throwable $e): void
    {
        Log::error('File-deleted notification failed after all retries; re-send with `php artisan queue:retry all`', [
            'file_id' => $this->fileId,
            'error' => $e?->getMessage(),
        ]);
    }
}
