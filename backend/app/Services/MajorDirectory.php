<?php

namespace App\Services;

use Illuminate\Support\Collection;

final class MajorDirectory
{
    private array $names = [];

    private array $terms = [];

    public function __construct()
    {
        foreach (config('majors') as $name => $aliases) {
            $this->terms[$name] = array_map('mb_strtolower', [$name, ...$aliases]);
            foreach ($this->terms[$name] as $term) {
                $this->names[$term] = $name;
            }
        }
    }

    /** @return list<string> Lowercase values for exact, parameterized SQL matching. */
    public function equivalents(string $input): array
    {
        $term = mb_strtolower(trim($input));

        return isset($this->names[$term]) ? $this->terms[$this->names[$term]] : [$term];
    }

    public function area(?string $program): ?string
    {
        $term = mb_strtolower(trim($program ?? ''));
        $name = mb_strtolower($this->names[$term] ?? $term);
        foreach (array_keys(config('study_areas')) as $area) {
            if ($area !== 'General' && in_array($name, array_map('mb_strtolower', [$area, ...(config('area_majors')[$area] ?? [])]), true)) {
                return $area;
            }
        }

        return null;
    }

    public function choices(Collection $visibleMajors): Collection
    {
        $available = [];
        foreach ($visibleMajors as $name) {
            $available[$this->names[mb_strtolower($name)] ?? $name] = true;
        }

        // Unrecognized university labels are searchable without a code or catalog update.
        $catalog = config('majors');
        $names = array_unique([...array_keys($catalog), ...array_keys($available)]);
        natcasesort($names);

        return collect($names)->map(fn ($name) => [
            'name' => (string) $name,
            'aliases' => $catalog[$name] ?? [],
            'available' => isset($available[$name]),
        ])->sortByDesc('available')->values();
    }
}
