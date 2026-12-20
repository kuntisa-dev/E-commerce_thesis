<?php

namespace App\Services;

use App\Models\User;

final class StudyArea
{
    public const LIMIT = 3;

    public static function forTitle(string $title): string
    {
        return self::suggest($title, '', '', null)[0];
    }

    public static function profile(User $member): ?string
    {
        $program = $member->role === 'student' ? $member->major : $member->department;

        return app(MajorDirectory::class)->area($program);
    }

    /** @return list<string> Title matches first, then supporting detail, then a narrow fallback for course material. */
    public static function suggest(string $title, string $description, string $category, ?string $profile): array
    {
        $matches = [];
        foreach ([$title, $description] as $text) {
            $words = ' '.preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($text)).' ';
            foreach (config('study_areas') as $area => $keywords) {
                foreach ($keywords as $keyword) {
                    $needle = preg_match('/\p{Khmer}/u', $keyword) ? $keyword : " $keyword ";
                    if (str_contains($words, $needle)) {
                        $matches[$area] = true;
                        break;
                    }
                }
            }
        }

        return $matches ? array_slice(array_keys($matches), 0, self::LIMIT)
            : [$category === 'Books' && $profile ? $profile : 'General'];
    }
}
