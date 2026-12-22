<?php

namespace App\Services;

use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class FileStorageService
{
    public function store(UploadedFile $upload): StoredFile
    {
        $disk = Storage::disk(config('filestore.disk'));

        // Random name + extension taken from the detected content type.
        // The user's file name is stored as metadata only and never touches the filesystem.
        $extension = $upload->guessExtension() ?: 'bin';
        $path = $disk->putFileAs(now()->format('Y/m/d'), $upload, Str::uuid()->toString().'.'.$extension);

        try {
            return StoredFile::create([
                'original_name' => $this->cleanName($upload->getClientOriginalName()),
                'path' => $path,
                'mime_type' => $upload->getMimeType(),
                'size' => $upload->getSize(),
                'expires_at' => now()->addMinutes(config('filestore.ttl_minutes')),
            ]);
        } catch (Throwable $e) {
            $disk->delete($path); // don't leave an orphan file if the DB insert fails

            throw $e;
        }
    }

    /** Strip control characters and any path part; keep the name readable. */
    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';

        return Str::limit(trim($name) !== '' ? trim($name) : 'file', 200, '');
    }
}
