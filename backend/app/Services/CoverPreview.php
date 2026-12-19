<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class CoverPreview
{
    // Generate only the cover, once at upload. Never decode a large original on a read.
    public static function store(UploadedFile $file, string $path): ?string
    {
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        [$width, $height, $type] = getimagesize($file->getRealPath());
        $edge = max($width, $height);
        if ($edge <= 640 || $width * $height > 16000000) {
            return null;
        }

        $orientation = 1;
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($file->getRealPath(), 'IFD0')['Orientation'] ?? 1);
        }
        $source = imagecreatefromstring($file->get());
        if (! $source) {
            return null;
        }
        $w = max(1, (int) round($width * 640 / $edge));
        $h = max(1, (int) round($height * 640 / $edge));
        $preview = imagecreatetruecolor($w, $h);
        imagealphablending($preview, false);
        imagesavealpha($preview, true);
        imagecopyresampled($preview, $source, 0, 0, 0, 0, $w, $h, $width, $height);
        unset($source);

        // Apply the phone orientation to the small copy before discarding its metadata.
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($preview, IMG_FLIP_HORIZONTAL);
        }
        $degrees = match ($orientation) {
            3, 4 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };
        if ($degrees) {
            $preview = imagerotate($preview, $degrees, 0);
        }
        ob_start();
        try {
            imagewebp($preview, null, 78);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $bytes || strlen($bytes) >= $file->getSize()) {
            return null;
        }

        $target = $path.'.preview.webp';

        return Storage::put($target, $bytes) ? $target : null;
    }
}
