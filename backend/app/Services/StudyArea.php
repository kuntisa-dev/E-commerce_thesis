<?php

namespace App\Services;

final class StudyArea
{
    // Match words or phrases in English, and substrings in unspaced Khmer titles.
    public static function forTitle(string $title): string
    {
        $words = ' '.preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($title)).' ';
        foreach (config('study_areas') as $area => $keywords) {
            foreach ($keywords as $keyword) {
                $needle = preg_match('/\p{Khmer}/u', $keyword) ? $keyword : " $keyword ";
                if (str_contains($words, $needle)) {
                    return $area;
                }
            }
        }

        return 'General';
    }
}
