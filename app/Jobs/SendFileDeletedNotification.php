<?php

namespace App\Jobs;

use App\Mail\FileDeletedMail;
use App\Models\StoredFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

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
        $file = StoredFile::onlyTrashed()->find($this->fileId);

        // Unknown id, or the email already went out (RabbitMQ delivers at least once,
        // so the same message can arrive twice): nothing to do.
        if (! $file || $file->notified_at) {
            return;
        }

        Mail::to(config('filestore.notify_email'))->send(new FileDeletedMail($file));

        $file->forceFill(['notified_at' => now()])->saveQuietly();
    }
}
