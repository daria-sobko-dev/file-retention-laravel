{{-- Plain HTML on purpose: with a Markdown mailable a file named "[text](https://evil)" became a clickable link.
     Here Blade escapes every value and nothing is parsed as Markdown. --}}
<!doctype html>
<html lang="en">
<body style="font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color: #1f2328; line-height: 1.5;">
    <h1 style="font-size: 20px; margin: 0 0 12px;">A file was deleted</h1>
    <p style="margin: 0 0 16px;">
        <strong>{{ $file->original_name }}</strong> ({{ number_format($file->size / 1024, 1) }} KB)
        was {{ $file->deleted_reason?->label() ?? 'deleted' }}.
    </p>
    <table cellpadding="6" style="border-collapse: collapse; font-size: 14px;">
        <tr><td style="color:#59636e;">Uploaded</td><td>{{ $file->created_at->toDateTimeString() }} UTC</td></tr>
        <tr><td style="color:#59636e;">Deleted</td><td>{{ $file->deleted_at->toDateTimeString() }} UTC</td></tr>
        <tr><td style="color:#59636e;">Reason</td><td>{{ $file->deleted_reason?->value }}</td></tr>
    </table>
    <p style="color:#59636e; font-size: 13px; margin-top: 24px;">{{ config('app.name') }}</p>
</body>
</html>
