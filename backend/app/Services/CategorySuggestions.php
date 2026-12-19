<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class CategorySuggestions
{
    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && in_array(config('suggestions.mode'), ['sample', 'invalid', 'timeout'], true);
    }

    public static function safeInput(string $text): bool
    {
        // Skip ambiguous identifiers, links and contact details, including Khmer digits.
        return preg_match('~[@:/\\\\#]|\p{Cf}|(?:\p{N}[\s().+-]*){5}|\b(?:phone|whatsapp|telegram|facebook|email|contact|norton\s*id|student\s*id|nu[\s-]*\d[\w-]*|pick\s*up|meet\s*(?:at|me)|room|demo-\w+)\b|(?:\w+\.)+(?:com|org|edu|net|kh)\b|ទូរស័ព្ទ|តេឡេក្រាម~iu', $text) === 0;
    }

    public function suggest(string $text): ?array
    {
        $categories = DB::table('categories')->where('active', true)->pluck('name', 'id')->all();
        $start = hrtime(true);
        $id = $this->sample($text, $categories);
        $valid = is_int($id) && isset($categories[$id]);

        DB::table('suggestion_attempts')->insert([
            'created_at' => now(),
            'duration_ms' => (int) ((hrtime(true) - $start) / 1_000_000),
            'outcome' => $valid ? 'suggested' : ($id === null ? 'timeout' : 'invalid'),
        ]);

        return $valid ? ['category_id' => $id, 'category' => $categories[$id]] : null;
    }

    /** Deterministic fixtures for the UI trial. No model, network or spending. */
    private function sample(string $text, array $categories): int|false|null
    {
        $label = match (true) {
            (bool) preg_match('/book|novel|សៀវភៅ/iu', $text) => 'Books',
            (bool) preg_match('/laptop|computer|headphone|camera|keyboard|calculator|កុំព្យូទ័រ/iu', $text) => 'Electronics',
            (bool) preg_match('/bag|backpack|កាបូប/iu', $text) => 'Bags',
            (bool) preg_match('/desk|chair|lamp|កៅអី/iu', $text) => 'Furniture',
            (bool) preg_match('/bike|bicycle|football|កង់/iu', $text) => 'Sports',
            (bool) preg_match('/shirt|jacket|sneaker|shoe|អាវ/iu', $text) => 'Clothing',
            default => 'Other',
        };

        return match (config('suggestions.mode')) {
            'sample' => array_search($label, $categories, true),
            'timeout' => null,
            default => -1,
        };
    }
}
