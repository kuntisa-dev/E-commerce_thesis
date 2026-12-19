<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ResultPage
{
    private function __construct(public Collection $items, public bool $hasMore) {}

    /** Fetch one extra record instead of counting every match. The caller supplies a stable order. */
    public static function from(Request $request, Builder|Relation $query, int $limit = 24): self
    {
        $page = $request->validate(['page' => 'sometimes|integer|min:1|max:1000000'])['page'] ?? 1;
        $items = $query->offset(($page - 1) * $limit)->limit($limit + 1)->get();
        $hasMore = $items->count() > $limit;
        if ($hasMore) {
            $items->pop();
        }

        return new self($items, $hasMore);
    }

    /** Preserve the list-shaped response used by existing clients. */
    public function respond(mixed $data): JsonResponse
    {
        return response()->json($data)->header('X-Has-More', $this->hasMore ? '1' : '0');
    }
}
