<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VoiceClip
{
    // Accept only our fixed-layout, mono PCM WAV. No arbitrary containers or metadata.
    private const BYTES_PER_MS = 32;

    private const BARS = 40;

    public static function store(UploadedFile $file): array
    {
        $bytes = $file->getSize() - 44;
        $header = 'RIFF'.pack('V', 36 + $bytes).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16)
            .'data'.pack('V', $bytes);
        if ($bytes < 300 * self::BYTES_PER_MS || $bytes > 60000 * self::BYTES_PER_MS ||
            $bytes % 2 !== 0 || ! str_starts_with($wav = $file->get(), $header)) {
            throw ValidationException::withMessages(['voice' => 'Record a voice message of up to one minute.']);
        }

        // Sample a fixed number of points per bar so long clips never expand into huge PHP arrays.
        $peaks = [];
        for ($bar = 0; $bar < self::BARS; $bar++) {
            $peak = 0;
            for ($point = 0; $point < 128; $point++) {
                $index = (int) (($bar + $point / 128) * ($bytes / 2) / self::BARS);
                $sample = unpack('v', $wav, 44 + 2 * $index)[1];
                $peak = max($peak, min($sample, 65536 - $sample));
            }
            $peaks[] = (int) round(100 * sqrt($peak / 32768));
        }

        $path = 'voices/'.Str::uuid().'.wav';
        Storage::put($path, $wav, 'private');

        return ['body' => 'Voice message', 'voice_path' => $path, 'voice_ms' => (int) ceil($bytes / self::BYTES_PER_MS), 'voice_peaks' => $peaks];
    }
}
