<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table) {
            // ULID primary key: URLs like /files/01J... can't be enumerated the way /files/1, /files/2 can.
            $table->ulid('id')->primary();
            $table->string('original_name');            // shown to users and used as the download name only
            $table->string('path')->unique();           // random name on the private "uploads" disk
            $table->string('mime_type', 127);           // detected from content on the server
            $table->unsignedBigInteger('size');         // bytes
            $table->timestamp('expires_at')->index();   // the purge command filters on this
            $table->timestamps();
            $table->softDeletes();                      // deleted rows stay as history
            $table->string('deleted_reason', 16)->nullable(); // manual | expired

            $table->index(['deleted_at', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
