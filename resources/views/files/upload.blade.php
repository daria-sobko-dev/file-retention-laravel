@extends('layouts.app')

@section('title', 'Upload')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="h3 mb-1">Upload files</h1>
        <p class="text-body-secondary mb-4">
            PDF or DOCX, up to {{ round($maxKb / 1024) }} MB each.
            Files are deleted automatically {{ $ttlMinutes % 60 === 0 ? ($ttlMinutes / 60).' hours' : $ttlMinutes.' minutes' }} after upload.
        </p>

        <div id="dropzone" class="dropzone bg-white mb-4" tabindex="0" role="button"
             aria-label="Choose PDF or DOCX files to upload"
             data-upload-url="{{ route('files.store') }}"
             data-max-bytes="{{ $maxKb * 1024 }}">
            <p class="fs-5 mb-1">Drop files here</p>
            <p class="text-body-secondary mb-3">or</p>
            <span class="btn btn-primary">Choose files</span>
            <input id="file-input" type="file" class="d-none" multiple
                   accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
        </div>

        <ul id="upload-list" class="list-group mb-3" aria-live="polite"></ul>

        <a href="{{ route('files.index') }}" class="link-primary">Go to your files</a>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/upload.js') }}"></script>
@endpush
