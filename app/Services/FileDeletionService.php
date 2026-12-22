<?php

namespace App\Services;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The only place where stored files are deleted.
 * Used by the controller (manual delete) and by the purge command (expiry).
 */
class FileDeletionService
{
    public function __construct(private readonly DeletionNotifier $notifier) {}

    /**
     * Returns true if this call deleted the file, false if it was already deleted
     * (for example, a manual delete and the scheduler hit the same file at once).
     */
    public function delete(StoredFile $file, DeletionReason $reason): bool
    {
        $deleted = DB::transaction(function () use ($file, $reason) {
            // Atomic claim: only one caller can move the row from "active" to "deleted".
            // (SoftDeletes already adds "deleted_at IS NULL"; it's written out here because the claim depends on it.)
            // Whoever gets 0 affected rows lost the race and must not notify again.
            $claimed = StoredFile::query()
                ->whereKey($file->getKey())
                ->whereNull('deleted_at')
                ->update([
                    'deleted_at' => now(),
                    'deleted_reason' => $reason->value,
                ]);

            if ($claimed === 0) {
                return false;
            }

            // If removing the file throws, the transaction rolls back and the row stays
            // active, so the next purge run tries again. Deleting a missing file is not an error.
            Storage::disk(config('filestore.disk'))->delete($file->path);

            return true;
        });

        if ($deleted) {
            // Published only after commit, so nobody is told about a deletion that rolled back.
            // The atomic claim above guarantees this line runs once per file.
            $this->notifier->publish($file);
        }

        return $deleted;
    }
}
