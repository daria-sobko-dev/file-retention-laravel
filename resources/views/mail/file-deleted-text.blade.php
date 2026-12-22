A file was deleted

{!! $file->original_name !!} ({{ number_format($file->size / 1024, 1) }} KB) was {{ $file->deleted_reason?->label() ?? 'deleted' }}.

Uploaded: {{ $file->created_at->toDateTimeString() }} UTC
Deleted:  {{ $file->deleted_at->toDateTimeString() }} UTC
Reason:   {{ $file->deleted_reason?->value }}
