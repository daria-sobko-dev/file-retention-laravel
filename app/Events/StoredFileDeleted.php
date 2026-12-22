<?php

namespace App\Events;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use Illuminate\Foundation\Events\Dispatchable;

/** Fired once per file, after the deletion has been committed. */
class StoredFileDeleted
{
    use Dispatchable;

    public function __construct(
        public readonly StoredFile $file,
        public readonly DeletionReason $reason,
    ) {}
}
