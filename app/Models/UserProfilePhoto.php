<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class UserProfilePhoto extends Model
{
    protected $fillable = ['contents', 'mime_type'];

    protected $hidden = ['contents'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decodedContents(): string
    {
        $contents = base64_decode($this->contents, true);
        if (! is_string($contents)) {
            throw new RuntimeException('Foto profil di database tidak dapat dibaca.');
        }

        return $contents;
    }
}
