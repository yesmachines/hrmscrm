<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class SocialMedia extends Model
{
    use HasFactory;

    protected $fillable = [
        'post_id',
        'file_type',
        'file_path',
        'thumbnail_path',
        'priority',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'post_id');
    }

    protected function filePath(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => $this->resolveMediaUrl($value),
        );
    }

    protected function thumbnailPath(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => $this->resolveMediaUrl($value),
        );
    }

    private function resolveMediaUrl(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        $disk = Storage::disk('s3');

        return $disk->providesTemporaryUrls()
            ? $disk->temporaryUrl($value, now()->addMinutes(60))
            : $disk->url($value);
    }
}
