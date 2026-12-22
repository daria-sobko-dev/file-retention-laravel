<?php

namespace App\Mail;

use App\Models\StoredFile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class FileDeletedMail extends Mailable
{
    public function __construct(public readonly StoredFile $file) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'File deleted: '.$this->file->original_name);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.file-deleted', text: 'mail.file-deleted-text');
    }
}
