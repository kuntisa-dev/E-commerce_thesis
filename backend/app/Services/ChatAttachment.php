<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ChatAttachment
{
    public static function store(UploadedFile $file): array
    {
        $name = $file->getClientOriginalName();
        if (! preg_match('/\A([\p{L}\p{M}\p{N} _()-]{1,100})\.(jpg|jpeg|png|webp|txt)\z/iu', $name, $parts) || trim($parts[1]) === '') {
            self::reject('Use a simple filename ending in .jpg, .jpeg, .png, .webp or .txt with just one dot.');
        }

        $extension = strtolower($parts[2]);
        $photo = $extension !== 'txt';
        $bytes = $photo ? self::photo($file, $extension) : self::text($file);
        $suffix = $photo ? '.webp' : '.txt';
        $name = trim($parts[1]).$suffix;
        $path = 'attachments/'.Str::uuid().$suffix;
        Storage::put($path, $bytes, 'private');

        return [
            'body' => $photo ? 'Photo' : 'File · '.$name,
            'attachment_path' => $path,
            'attachment' => ['type' => $photo ? 'photo' : 'text', 'name' => $name, 'size' => strlen($bytes)],
        ];
    }

    private static function text(UploadedFile $file): string
    {
        if ($file->getSize() > 256 * 1024) {
            self::reject('Text files must be 256 KB or smaller.');
        }
        $bytes = $file->get();
        if (trim($bytes) === '' || ! mb_check_encoding($bytes, 'UTF-8')
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|^\s*#!|<(?=[!?\/a-z])/i', $bytes)
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'text/plain') {
            self::reject('Choose a plain UTF-8 text file without scripts or markup.');
        }

        return $bytes;
    }

    private static function photo(UploadedFile $file, string $extension): string
    {
        $bytes = $file->get();
        $type = @getimagesizefromstring($bytes)[2] ?? null;
        $matches = match ($extension) {
            'jpg', 'jpeg' => $type === IMAGETYPE_JPEG && str_ends_with($bytes, "\xff\xd9"),
            'png' => $type === IMAGETYPE_PNG && str_ends_with($bytes, "IEND\xaeB\x60\x82"),
            'webp' => $type === IMAGETYPE_WEBP && unpack('V', substr($bytes, 4, 4))[1] === strlen($bytes) - 8,
            default => false,
        };
        // Never retain the input container, metadata or arbitrary extra data.
        $clean = $matches ? PhotoEncoder::webp($file, 2048, 86) : null;
        if (! $clean) {
            self::reject('Choose a valid JPEG, PNG or WebP photo up to 16 megapixels.');
        }

        return $clean;
    }

    private static function reject(string $message): never
    {
        throw ValidationException::withMessages(['attachment' => $message]);
    }
}
