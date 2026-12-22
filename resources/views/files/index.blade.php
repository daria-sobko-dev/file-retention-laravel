@extends('layouts.app')

@section('title', 'Manage files')

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="h3 mb-0">Your files</h1>
    <a href="{{ route('files.create') }}" class="btn btn-primary">Upload files</a>
</div>

<div id="alerts" aria-live="polite"></div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th scope="col">Name</th>
                <th scope="col" class="text-nowrap">Size</th>
                <th scope="col" class="text-nowrap">Uploaded</th>
                <th scope="col" class="text-nowrap">Deleted in</th>
                <th scope="col" class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody id="files-body">
            @foreach ($files as $file)
                <tr data-id="{{ $file->id }}">
                    <td class="file-name">{{ $file->original_name }}</td>
                    <td class="text-nowrap" data-bytes="{{ $file->size }}">{{ number_format($file->size / 1024, 1) }} KB</td>
                    <td class="text-nowrap" data-datetime="{{ $file->created_at->toIso8601String() }}">{{ $file->created_at->toDateTimeString() }} UTC</td>
                    <td class="text-nowrap" data-expires="{{ $file->expires_at->toIso8601String() }}">…</td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('files.download', $file) }}" class="btn btn-sm btn-outline-secondary">Download</a>
                        <button type="button" class="btn btn-sm btn-outline-danger js-delete"
                                data-url="{{ route('files.destroy', $file) }}"
                                data-name="{{ $file->original_name }}">Delete</button>
                    </td>
                </tr>
            @endforeach
            <tr id="empty-row" @if($files->isNotEmpty()) class="d-none" @endif>
                <td colspan="5" class="text-center text-body-secondary py-5">
                    No files yet. <a href="{{ route('files.create') }}">Upload one</a>.
                </td>
            </tr>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="delete-modal" tabindex="-1" aria-labelledby="delete-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="delete-modal-title">Delete this file?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0"><strong class="file-name" id="delete-modal-name"></strong> will be deleted now. This can't be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="delete-confirm">Delete file</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/files.js') }}"></script>
@endpush
