<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class CoverPreview
{
    // Generate only the cover, once at upload. Never decode a large original on a read.
    public static function store(UploadedFile $file, string $path): ?string
    {
        $bytes = PhotoEncoder::webp($file, 640, 78, onlyShrink: true);
        if (! $bytes || strlen($bytes) >= $file->getSize()) {
            return null;
        }

        $target = $path.'.preview.webp';

        return Storage::put($target, $bytes) ? $target : null;
    }
}
