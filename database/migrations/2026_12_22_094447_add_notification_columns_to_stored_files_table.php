<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stored_files', function (Blueprint $table) {
            // Set when the message reached RabbitMQ. NULL on a deleted row means "publish again"
            // (RabbitMQ was down at the time); the purge command retries those rows.
            $table->timestamp('notification_queued_at')->nullable()->after('deleted_reason');
            // Set by the worker after the email went out; protects against a redelivered message.
            $table->timestamp('notified_at')->nullable()->after('notification_queued_at');
            $table->index(['deleted_at', 'notification_queued_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stored_files', function (Blueprint $table) {
            $table->dropIndex(['deleted_at', 'notification_queued_at']);
            $table->dropColumn(['notification_queued_at', 'notified_at']);
        });
    }
};
