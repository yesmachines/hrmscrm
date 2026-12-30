<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'employee_document_id',
    'version_no',
    'file_path',
    'uploaded_by',
    'uploaded_date',
    'change_notes',
])]
class EmployeeDocumentFile extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'uploaded_date' => 'datetime',
        ];
    }

    public function employeeDocument(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocument::class);
    }

    public static function usesLocalFallbackDisk(): bool
    {
        return ! app()->isProduction()
            && blank(config('filesystems.disks.s3.bucket'))
            && Storage::disk('s3') instanceof AwsS3V3Adapter;
    }

    /**
     * Resolve a signed S3 URL (or direct URL) for the stored document file.
     */
    public function fileUrl(): ?string
    {
        if (! $this->file_path) {
            return null;
        }

        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }

        if (self::usesLocalFallbackDisk()) {
            return Storage::disk('public')->exists($this->file_path)
                ? Storage::disk('public')->url($this->file_path)
                : null;
        }

        $disk = Storage::disk('s3');

        return $disk->providesTemporaryUrls()
            ? $disk->temporaryUrl($this->file_path, now()->addMinutes(60))
            : $disk->url($this->file_path);
    }
}
