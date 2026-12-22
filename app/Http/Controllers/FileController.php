<?php

namespace App\Http\Controllers;

use App\Enums\DeletionReason;
use App\Http\Requests\StoreFileRequest;
use App\Models\StoredFile;
use App\Services\FileDeletionService;
use App\Services\FileStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileController extends Controller
{
    /** Upload page. */
    public function create(): View
    {
        return view('files.upload', [
            'maxKb' => config('filestore.max_kb'),
            'ttlMinutes' => config('filestore.ttl_minutes'),
        ]);
    }

    /** Management page: active files, newest first. */
    public function index(): View
    {
        return view('files.index', [
            'files' => StoredFile::query()->where('expires_at', '>', now())->latest()->get(),
        ]);
    }

    /** AJAX upload, one file per request. */
    public function store(StoreFileRequest $request, FileStorageService $storage): JsonResponse
    {
        $file = $storage->store($request->file('file'));

        return response()->json(['file' => $file->toPublicArray()], 201);
    }

    public function download(StoredFile $file): StreamedResponse
    {
        $disk = Storage::disk(config('filestore.disk'));

        // Past its retention period (purge runs once a minute) or missing on disk: treat as gone.
        abort_if($file->expires_at->isPast() || ! $disk->exists($file->path), 404);

        // Always "attachment" + nosniff: the browser saves the file and never renders or guesses it.
        return $disk->download(
            $file->path,
            $file->original_name,
            ['Content-Type' => $file->mime_type, 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    /** AJAX delete. Soft-deleted files are already excluded by route model binding (404). */
    public function destroy(StoredFile $file, FileDeletionService $deletion): JsonResponse
    {
        if (! $deletion->delete($file, DeletionReason::Manual)) {
            return response()->json(['message' => 'This file has already been deleted.'], 409);
        }

        return response()->json(['deleted' => true]);
    }
}
