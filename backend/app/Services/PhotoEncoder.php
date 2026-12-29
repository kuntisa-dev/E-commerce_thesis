<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

final class PhotoEncoder
{
    public static function webp(UploadedFile $file, int $limit, int $quality, bool $onlyShrink = false): ?string
    {
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $info = @getimagesize($file->getRealPath());
        if (! $info) {
            return null;
        }
        [$width, $height, $type] = $info;
        $edge = max($width, $height);
        if (($onlyShrink && $edge <= $limit) || min($width, $height) < 1 || $edge > 16384 || $width * $height > 16000000) {
            return null;
        }

        $orientation = 1;
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($file->getRealPath(), 'IFD0')['Orientation'] ?? 1);
        }
        $source = @imagecreatefromstring($file->get());
        if (! $source) {
            return null;
        }
        $scale = min(1, $limit / $edge);
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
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
            imagewebp($preview, null, $quality);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return $bytes ?: null;
    }
}
