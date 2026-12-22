<?php

namespace Tests\Feature;

use App\Enums\DeletionReason;
use App\Jobs\SendFileDeletedNotification;
use App\Mail\FileDeletedMail;
use App\Models\StoredFile;
use App\Services\FileDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        Queue::fake();
    }

    private function storedFile(array $attributes = []): StoredFile
    {
        $path = 'test/'.uniqid().'.pdf';
        Storage::disk('uploads')->put($path, '%PDF-1.4 test');

        return StoredFile::create(array_merge([
            'original_name' => 'report.pdf',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => 13,
            'expires_at' => now()->addDay(),
        ], $attributes));
    }

    public function test_manual_delete_removes_the_file_and_queues_one_message(): void
    {
        $file = $this->storedFile();

        $this->deleteJson(route('files.destroy', $file))->assertOk()->assertJson(['deleted' => true]);

        Storage::disk('uploads')->assertMissing($file->path);

        $row = StoredFile::withTrashed()->find($file->id);
        $this->assertNotNull($row->deleted_at);
        $this->assertSame(DeletionReason::Manual, $row->deleted_reason);
        $this->assertNotNull($row->notification_queued_at);

        Queue::assertPushed(SendFileDeletedNotification::class, 1);
        Queue::assertPushed(SendFileDeletedNotification::class, fn ($job) => $job->fileId === $file->id);
    }

    public function test_repeated_delete_does_not_send_a_second_notification(): void
    {
        $file = $this->storedFile();
        $service = app(FileDeletionService::class);

        $this->assertTrue($service->delete($file, DeletionReason::Manual));
        // Same model instance, as if a second request or the scheduler still held it in memory.
        $this->assertFalse($service->delete($file, DeletionReason::Expired));
        $this->deleteJson(route('files.destroy', $file->id))->assertNotFound();

        Queue::assertPushed(SendFileDeletedNotification::class, 1);
        $this->assertSame(DeletionReason::Manual, StoredFile::withTrashed()->find($file->id)->deleted_reason);
    }

    public function test_purge_deletes_only_expired_files(): void
    {
        $expired = $this->storedFile(['expires_at' => now()->subMinute()]);
        $fresh = $this->storedFile(['expires_at' => now()->addHour()]);

        $this->artisan('files:purge-expired')->assertSuccessful();

        Storage::disk('uploads')->assertMissing($expired->path);
        Storage::disk('uploads')->assertExists($fresh->path);
        $this->assertSoftDeleted($expired);
        $this->assertNotSoftDeleted($fresh);
        $this->assertSame(DeletionReason::Expired, StoredFile::withTrashed()->find($expired->id)->deleted_reason);

        Queue::assertPushed(SendFileDeletedNotification::class, 1);
        Queue::assertPushed(SendFileDeletedNotification::class, fn ($job) => $job->fileId === $expired->id);
    }

    public function test_files_expire_after_the_configured_ttl(): void
    {
        config(['filestore.ttl_minutes' => 2]);
        $this->freezeSecond();
        $file = $this->storedFile(['expires_at' => now()->addMinutes(config('filestore.ttl_minutes'))]);

        $this->travel(1)->minutes();
        $this->artisan('files:purge-expired');
        $this->assertNotSoftDeleted($file);

        $this->travel(1)->minutes();
        $this->artisan('files:purge-expired');
        $this->assertSoftDeleted($file);
    }

    public function test_purge_republishes_notifications_that_never_reached_the_broker(): void
    {
        // A deletion committed while RabbitMQ was down: deleted, but no notification_queued_at.
        $file = $this->storedFile();
        $file->forceFill(['deleted_at' => now()->subMinutes(5), 'deleted_reason' => 'manual'])->saveQuietly();

        $this->artisan('files:purge-expired')->assertSuccessful();

        Queue::assertPushed(SendFileDeletedNotification::class, fn ($job) => $job->fileId === $file->id);
        $this->assertNotNull(StoredFile::withTrashed()->find($file->id)->notification_queued_at);
    }

    public function test_worker_sends_the_email_once_even_if_the_message_is_delivered_twice(): void
    {
        Mail::fake();
        $file = $this->storedFile(['original_name' => 'contract.pdf']);
        app(FileDeletionService::class)->delete($file, DeletionReason::Manual);

        $job = new SendFileDeletedNotification($file->id);
        $job->handle();
        $job->handle(); // RabbitMQ is at-least-once: the same message can arrive again

        Mail::assertSent(FileDeletedMail::class, 1);
        Mail::assertSent(FileDeletedMail::class, fn ($mail) => $mail->hasTo('reviewer@example.com')
            && $mail->file->original_name === 'contract.pdf');
    }

    public function test_a_failed_email_releases_the_claim_so_the_retry_can_send_it(): void
    {
        $file = $this->storedFile();
        app(FileDeletionService::class)->delete($file, DeletionReason::Manual);
        $job = new SendFileDeletedNotification($file->id);

        // First attempt: the mail server fails (the "array" mailer from phpunit.xml, made to throw).
        Event::listen(MessageSending::class, fn () => throw new \RuntimeException('SMTP down'));
        try {
            $job->handle();
            $this->fail('The mail error should reach the queue so the job is retried.');
        } catch (\RuntimeException) {
        }
        $this->assertNull(StoredFile::withTrashed()->find($file->id)->notified_at);

        // Retry: mail works again, the email goes out once.
        Event::forget(MessageSending::class);
        $job->handle();
        $job->handle();
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        $this->assertNotNull(StoredFile::withTrashed()->find($file->id)->notified_at);
    }

    public function test_deleting_a_missing_file_returns_a_plain_404_message(): void
    {
        $this->deleteJson('/files/01JZZZZZZZZZZZZZZZZZZZZZZZ')
            ->assertNotFound()
            ->assertExactJson(['message' => 'File not found. It may have been deleted already.']);
    }

    public function test_email_does_not_turn_a_file_name_into_a_link(): void
    {
        $file = $this->storedFile(['original_name' => '[Reset your password](https://evil.example).pdf']);
        app(FileDeletionService::class)->delete($file, DeletionReason::Manual);

        $html = (new FileDeletedMail(StoredFile::withTrashed()->find($file->id)))->render();

        $this->assertStringNotContainsString('href="https://evil.example"', $html);
        $this->assertStringContainsString('[Reset your password](https://evil.example).pdf', $html);
    }
}
