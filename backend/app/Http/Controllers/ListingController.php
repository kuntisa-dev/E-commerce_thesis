<?php

namespace App\Http\Controllers;

use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use App\Services\CoverPreview;
use App\Services\MajorDirectory;
use App\Services\StudyArea;
use App\Support\ResultPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ListingController
{
    public function options(Request $request, MajorDirectory $directory): array
    {
        Gate::authorize('listings.view');
        Gate::authorize('profiles.view');
        // Derive choices only from current, discoverable posts, never the full member directory.
        $studies = User::active()->where('role', 'student')
            ->whereIn('id', Listing::discoverable()->select('owner_id'))
            ->distinct()->toBase()->get(['major', 'study_year']);
        $majors = $studies->pluck('major')->filter(fn ($value) => $value !== null)->uniqueStrict()->sort()->values();
        $categories = DB::table('categories')->where('active', true)->orderBy('name')->pluck('id', 'name');

        $rooms = DB::table('pickup_locations')->where('active', true)->orderBy('name')->get(['name', 'instructions']);

        return [
            'majors' => $majors,
            'major_directory' => $directory->choices($majors),
            'study_areas' => config('study_areas'),
            'profile_area' => StudyArea::profile($request->user()),
            'area_limit' => StudyArea::LIMIT,
            'study_years' => $studies->pluck('study_year')->filter()->unique()->sort()->values(),
            'categories' => $categories->keys()->map(fn ($name) => (string) $name),
            'category_ids' => (object) $categories->all(),
            'locations' => $rooms->pluck('name'),
            'location_instructions' => (object) $rooms->pluck('instructions', 'name')->filter()->all(),
        ];
    }

    public function index(Request $request, MajorDirectory $directory)
    {
        Gate::authorize('listings.view');
        Gate::authorize('profiles.view');
        $filters = $request->validate([
            'q' => 'nullable|string|max:120',
            'category' => 'nullable|string|max:100',
            'study_area' => 'nullable|string|max:60',
            'type' => 'nullable|in:sale,donation',
            'condition' => 'nullable|string|max:50',
            'location' => 'nullable|string|max:100',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'scope' => 'nullable|in:mine,saved',
            'major' => 'nullable|string|max:255',
            'study_year' => 'nullable|integer|min:1|max:32767',
            'sort' => 'nullable|in:newest,for_you,price_asc,price_desc,category,poster,study_year,major',
        ]);
        $member = $request->user();
        // Reuse the active owner for search, study filters and sorting. Only hydrate this page.
        $owners = User::active()->select('id', 'name', 'role', 'major', 'study_year');
        $query = Listing::forViewer($member)->joinSub($owners, 'poster', 'poster.id', '=', 'listings.owner_id');

        if ($request->scope === 'mine') {
            $query->where('owner_id', $member->id);
        } else {
            $query->discoverable();
            if ($request->scope === 'saved') {
                Gate::authorize('favorites.manage');
                $query->whereHas('savedBy', fn ($users) => $users->whereKey($member->id));
            }
        }

        if (isset($filters['study_area'])) {
            $query->whereJsonContains('study_areas', $filters['study_area']);
        }
        foreach (['category', 'type', 'condition', 'location'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['major']) || isset($filters['study_year'])) {
            $query->where('poster.role', 'student');
            if (isset($filters['major'])) {
                $query->whereIn(DB::raw('LOWER(poster.major)'), $directory->equivalents($filters['major']));
            }
            if (isset($filters['study_year'])) {
                $query->where('poster.study_year', $filters['study_year']);
            }
        }
        if (isset($filters['q'])) {
            $pattern = '%'.$filters['q'].'%';
            $terms = $directory->equivalents($filters['q']);
            // Shortcuts like CS should not match the end of the category Electronics.
            $shortcut = count($terms) > 1 && preg_match('/^[a-z.]{2,5}$/i', $filters['q']);
            $category = $shortcut ? $filters['q'].'%' : $pattern;
            $query->where(fn ($match) => $match->whereLike('title', $pattern)
                ->orWhereLike('category', $category)
                ->orWhereLike('poster.name', $pattern)
                ->orWhere(fn ($student) => $student->where('poster.role', 'student')
                    ->where(fn ($study) => $study->whereIn(DB::raw('LOWER(poster.major)'), $terms)
                        ->when(! $shortcut, fn ($partial) => $partial->orWhereLike('poster.major', $pattern)))));
        }
        // Donations have a null stored price and count as free in discovery.
        if (($filters['min_price'] ?? 0) > 0) {
            $query->where('price', '>=', $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $query->where(fn ($prices) => $prices->where('price', '<=', $filters['max_price'])->orWhereNull('price'));
        }
        $sort = $filters['sort'] ?? 'newest';
        if ($sort === 'for_you' && ! isset($filters['scope'])) {
            $query->where('owner_id', '!=', $member->id)->where('status', 'available');
            if ($area = StudyArea::profile($member)) {
                // Rank the entire filtered result before paging. Avoid multiplying rows for multi-area items.
                if (DB::getDriverName() === 'pgsql') {
                    $query->orderByRaw('(listings.study_areas @> ?::jsonb) DESC', [json_encode([$area])]);
                } else {
                    $query->orderByRaw('EXISTS (SELECT 1 FROM json_each(listings.study_areas) WHERE value = ?) DESC', [$area]);
                }
                if ($member->role === 'student' && $member->study_year) {
                    $query->orderByRaw('CASE WHEN target_year = ? THEN 0 WHEN target_year IS NULL THEN 1 ELSE 2 END', [$member->study_year]);
                }
            }
        } elseif (in_array($sort, ['price_asc', 'price_desc'], true)) {
            $query->orderBy(DB::raw('COALESCE(price, 0)'), $sort === 'price_asc' ? 'asc' : 'desc');
        } elseif ($sort === 'category') {
            $query->orderByRaw('LOWER(category)');
        } elseif ($sort === 'poster') {
            $query->orderByRaw('LOWER(poster.name)');
        } elseif ($sort === 'study_year' || $sort === 'major') {
            $key = $sort === 'study_year' ? 'poster.study_year' : 'LOWER(poster.major)';
            $query->orderByRaw("CASE WHEN poster.role = 'student' THEN $key END ASC NULLS LAST");
        }

        $page = ResultPage::from($request, $query->latest('listings.created_at')->latest('listings.id'));

        return $page->respond(ListingResource::collection($page->items));
    }

    public function show(Request $request, Listing $listing): ListingResource
    {
        Gate::authorize('profiles.view');
        $item = Listing::forViewer($request->user())->findOrFail($listing->id);
        abort_unless(Gate::allows('view', $item), 404);

        return new ListingResource($item);
    }

    public function photo(Request $request, ListingImage $photo)
    {
        Gate::authorize('listings.view');
        $listing = $photo->listing;
        abort_unless($listing->visibleToMembers(), 404);

        $path = $request->boolean('preview') ? $photo->preview_path : $photo->path;
        abort_unless($path, 404);

        return Storage::response($path);
    }

    public function store(Request $request)
    {
        Gate::authorize('listings.create');

        return $this->save($request, new Listing(['owner_id' => $request->user()->id]));
    }

    public function update(Request $request, Listing $listing)
    {
        Gate::authorize('update', $listing);

        return $this->save($request, $listing);
    }

    private function save(Request $request, Listing $listing)
    {
        $editing = $listing->exists;
        $rules = [
            'title' => 'required|string|max:120',
            'description' => 'required|string|max:4000',
            'category' => 'required|string|exists:categories,name',
            'target_year' => 'nullable|integer|between:1,8',
            'location' => 'required|string|exists:pickup_locations,name',
            'condition' => 'required|in:New,Like new,Good,Fair',
            'type' => ['required', Rule::in($editing ? [$listing->type] : ['sale', 'donation'])],
            'price' => 'exclude_unless:type,sale|required|numeric|decimal:0,2|min:0.01|max:9999999999.99',
            'currency' => 'exclude_unless:type,sale|required|in:USD,KHR',
            'quantity' => 'exclude_unless:type,donation|required|integer|between:1,100000',
            'collection_times' => 'exclude_unless:type,donation|required|string|max:255',
            'instructions' => 'exclude_unless:type,donation|required|string|max:2000',
        ];
        $attributes = Validator::make($request->all() + $listing->only(array_keys($rules)), $rules)->validate();
        $validAreas = Rule::in(array_keys(config('study_areas')));
        $request->validate([
            'study_area' => ['nullable', 'string', $validAreas],
            'study_areas' => ['nullable', 'array', 'list', 'max:'.StudyArea::LIMIT],
            'study_areas.*' => ['required', 'string', 'distinct', $validAreas],
            'photos' => 'sometimes|array|min:1|max:5',
            'photos.*' => 'bail|required|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:min_width=1,min_height=1',
        ]);

        if ($request->has(['study_area', 'study_areas']) && $request->input('study_area') !== $request->input('study_areas.0')) {
            throw ValidationException::withMessages(['study_areas' => 'Send one set of study areas.']);
        }
        $areas = $request->input('study_areas') ?? ($request->filled('study_area') ? [$request->input('study_area')] : []);
        if (count($areas) > 1 && in_array('General', $areas, true)) {
            throw ValidationException::withMessages(['study_areas' => 'Choose General alone or select specific areas.']);
        }

        $paths = [];
        $preview = null;
        try {
            foreach ($request->file('photos', []) as $photo) {
                $paths[] = Storage::putFile('listings', $photo);
                if (count($paths) === 1) {
                    $preview = rescue(fn () => CoverPreview::store($photo, $paths[0]));
                }
            }

            [$saved, $oldPaths] = DB::transaction(function () use ($listing, $editing, $attributes, $paths, $preview, $request, $areas) {
                $current = $editing ? Listing::lockForUpdate()->findOrFail($listing->id) : $listing;
                abort_if($current->isClosed() || $current->moderation_status !== 'visible', 422, 'This listing is closed.');

                // Only a changed choice needs to be active. Preserve historical references.
                foreach (['category' => 'categories', 'location' => 'pickup_locations'] as $field => $table) {
                    if ((! $editing || ($request->has($field) && $attributes[$field] !== $current->$field))
                        && ! DB::table($table)->where('name', $attributes[$field])->where('active', true)->sharedLock()->first()) {
                        $errors[$field] = "Choose an active $field.";
                    }
                }
                if (isset($errors)) {
                    throw ValidationException::withMessages($errors);
                }

                // A partial update must preserve concurrent edits to other fields.
                $current->fill($editing ? array_intersect_key($attributes, $request->all()) : $attributes);
                if ($request->hasAny(['study_areas', 'study_area'])) {
                    $current->study_area_manual = (bool) $areas;
                    $current->study_areas = $areas;
                }
                if ($editing && $current->isDonation()) {
                    $current->reconcileStock();
                } else {
                    $current->save();
                }

                $old = [];
                if ($paths) {
                    $old = $current->photos()->get(['path', 'preview_path'])
                        ->flatMap(fn ($image) => [$image->path, $image->preview_path])->filter()->values()->all();
                    $current->photos()->delete();
                    foreach ($paths as $index => $path) {
                        $current->photos()->create(['path' => $path, 'preview_path' => $index === 0 ? $preview : null]);
                    }
                }

                return [$current, $old];
            });
        } catch (Throwable $error) {
            if ($paths) {
                Storage::delete(array_filter([...$paths, $preview]));
            }
            throw $error;
        }
        if ($oldPaths) {
            rescue(fn () => Storage::delete($oldPaths));
        }

        return $this->show($request, $saved)->response()->setStatusCode($editing ? 200 : 201);
    }

    public function status(Request $request, Listing $listing): ListingResource
    {
        Gate::authorize('update', $listing);
        $data = $request->validate(['status' => 'required|in:available,reserved,sold']);
        abort_if($listing->isDonation(), 422, 'Donation status follows the number of copies left.');

        $saved = DB::transaction(function () use ($listing, $data) {
            $current = Listing::lockForUpdate()->findOrFail($listing->id);
            abort_if($current->isClosed() || $current->moderation_status !== 'visible', 422, 'This listing is closed.');
            $current->update($data);

            return $current;
        });

        return $this->show($request, $saved);
    }

    public function destroy(Request $request, Listing $listing)
    {
        Gate::authorize('withdraw', $listing);
        DB::transaction(function () use ($listing) {
            $current = Listing::lockForUpdate()->findOrFail($listing->id);
            abort_if($current->status === 'completed' || $current->moderation_status !== 'visible', 422, 'This listing is closed.');
            $current->close('withdrawn');
        });

        return response()->noContent();
    }

    public function favorite(Request $request, Listing $listing)
    {
        Gate::authorize('favorites.manage');
        $member = $request->user();
        if ($request->isMethod('delete')) {
            $listing->savedBy()->detach($member);
        } else {
            abort_if($listing->isClosed() || ! $listing->visibleToMembers(), 422, 'This listing is closed.');
            DB::table('favorites')->insertOrIgnore(['listing_id' => $listing->id, 'user_id' => $member->id]);
        }

        return response()->noContent();
    }
}
