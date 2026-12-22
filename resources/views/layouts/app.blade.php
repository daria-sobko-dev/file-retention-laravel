<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Read by public/js/app.js and sent as X-CSRF-TOKEN on every AJAX request. --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · File Retention</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <style>
        .dropzone { border: 2px dashed var(--bs-border-color); border-radius: .75rem; padding: 3rem 1rem; text-align: center; cursor: pointer; transition: background-color .15s, border-color .15s; }
        .dropzone.is-dragover, .dropzone:focus-visible { border-color: var(--bs-primary); background: var(--bs-primary-bg-subtle); outline: none; }
        .file-name { word-break: break-all; }
        .progress { height: .5rem; }
    </style>
</head>
<body class="bg-body-tertiary">
<nav class="navbar navbar-expand bg-white border-bottom mb-4">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="{{ route('files.create') }}">File Retention</a>
        <div class="navbar-nav">
            <a class="nav-link @if(request()->routeIs('files.create')) active @endif" href="{{ route('files.create') }}">Upload</a>
            <a class="nav-link @if(request()->routeIs('files.index')) active @endif" href="{{ route('files.index') }}">Manage files</a>
        </div>
    </div>
</nav>

<main class="container pb-5">
    @yield('content')
</main>

<script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/app.js') }}"></script>
@stack('scripts')
</body>
</html>
