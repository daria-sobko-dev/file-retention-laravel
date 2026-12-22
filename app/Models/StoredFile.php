<?php

namespace App\Models;

use App\Enums\DeletionReason;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StoredFile extends Model
{
    use HasUlids, SoftDeletes;

    protected $fillable = [
        'original_name',
        'path',
        'mime_type',
        'size',
        'expires_at',
    ];

    // The internal storage path never leaves the server.
    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'expires_at' => 'datetime',
            'deleted_reason' => DeletionReason::class,
        ];
    }

    /** Active files whose retention period is over. */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('expires_at', '<=', now());
    }

    /** Shape used by the JSON API and the jQuery front end. */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->original_name,
            'size' => $this->size,
            'mime_type' => $this->mime_type,
            'uploaded_at' => $this->created_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'download_url' => route('files.download', $this),
            'delete_url' => route('files.destroy', $this),
        ];
    }
}
