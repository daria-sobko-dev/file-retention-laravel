<?php

namespace Tests\Integration;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use App\Services\FileDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use Tests\TestCase;

/**
 * End to end against real services: MySQL + RabbitMQ (CI service containers).
 * Deletes a file and then reads the message straight from the RabbitMQ queue,
 * bypassing Laravel, to prove it really landed there.
 *
 * Run: INTEGRATION=1 DB_CONNECTION=mysql ... php artisan test --testsuite=Integration
 */
class RabbitMqNotificationTest extends TestCase
{
    use RefreshDatabase;

    private AMQPStreamConnection $amqp;

    private AMQPChannel $channel;

    private string $queue;

    protected function setUp(): void
    {
        if (! getenv('INTEGRATION')) {
            $this->markTestSkipped('Set INTEGRATION=1 with MySQL and RabbitMQ running.');
        }

        parent::setUp();

        config(['filestore.notification_connection' => 'rabbitmq']);
        Storage::fake('uploads');

        $host = config('queue.connections.rabbitmq.hosts.0');
        $this->queue = config('queue.connections.rabbitmq.queue');
        $this->amqp = new AMQPStreamConnection($host['host'], $host['port'], $host['user'], $host['password'], $host['vhost']);
        $this->channel = $this->amqp->channel();
        // Same flags the Laravel driver uses (durable), so this matches the real queue.
        $this->channel->queue_declare($this->queue, false, true, false, false);
        $this->channel->queue_purge($this->queue);
    }

    protected function tearDown(): void
    {
        if (isset($this->amqp)) {
            $this->channel->close();
            $this->amqp->close();
        }
        parent::tearDown();
    }

    public function test_a_deletion_puts_exactly_one_message_on_the_rabbitmq_queue(): void
    {
        $this->assertSame('mysql', config('database.default'), 'This test is meant to run against MySQL.');

        Storage::disk('uploads')->put('it/report.pdf', '%PDF-1.4 test');
        $file = StoredFile::create([
            'original_name' => 'report.pdf',
            'path' => 'it/report.pdf',
            'mime_type' => 'application/pdf',
            'size' => 13,
            'expires_at' => now()->addDay(),
        ]);

        $service = app(FileDeletionService::class);
        $this->assertTrue($service->delete($file, DeletionReason::Manual));
        $this->assertFalse($service->delete($file, DeletionReason::Expired)); // second delete: no new message

        $message = $this->channel->basic_get($this->queue, true);
        $this->assertNotNull($message, 'No message found on the RabbitMQ queue.');

        $payload = json_decode($message->getBody(), true);
        $this->assertSame('App\\Jobs\\SendFileDeletedNotification', $payload['displayName']);
        $this->assertStringContainsString($file->id, $payload['data']['command']);
        $this->assertSame(2, $message->get('delivery_mode'), 'Messages should be persistent.');

        $this->assertNull($this->channel->basic_get($this->queue, true), 'Expected exactly one message.');
        $this->assertNotNull(StoredFile::withTrashed()->find($file->id)->notification_queued_at);
    }
}
