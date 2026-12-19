<?php

namespace App\Http\Controllers;

use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Models\ListingImage;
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
    public function options(): array
    {
        Gate::authorize('listings.view');
        $categories = DB::table('categories')->where('active', true)->orderBy('name')->pluck('id', 'name');

        $rooms = DB::table('pickup_locations')->where('active', true)->orderBy('name')->get(['name', 'instructions']);

        return [
            'categories' => $categories->keys()->map(fn ($name) => (string) $name),
            'category_ids' => (object) $categories->all(),
            'locations' => $rooms->pluck('name'),
            'location_instructions' => (object) $rooms->pluck('instructions', 'name')->filter()->all(),
        ];
    }

    public function index(Request $request)
    {
        Gate::authorize('listings.view');
        Gate::authorize('profiles.view');
        $filters = $request->validate([
            'q' => 'nullable|string|max:120',
            'category' => 'nullable|string|max:100',
            'type' => 'nullable|in:sale,donation',
            'condition' => 'nullable|string|max:50',
            'location' => 'nullable|string|max:100',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'scope' => 'nullable|in:mine,saved',
            'sort' => 'nullable|in:newest,price_asc,price_desc',
        ]);
        $member = $request->user();
        $query = Listing::forViewer($member);

        if ($request->scope === 'mine') {
            $query->where('owner_id', $member->id);
        } else {
            $query->open();
            if ($request->scope === 'saved') {
                Gate::authorize('favorites.manage');
                $query->whereHas('savedBy', fn ($users) => $users->whereKey($member->id));
            }
        }

        foreach (['category', 'type', 'condition', 'location'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['q'])) {
            $query->whereLike('title', '%'.$filters['q'].'%');
        }
        // Donations have a null stored price and count as free in discovery.
        if (($filters['min_price'] ?? 0) > 0) {
            $query->where('price', '>=', $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $query->where(fn ($prices) => $prices->where('price', '<=', $filters['max_price'])->orWhereNull('price'));
        }
        if (in_array($request->sort, ['price_asc', 'price_desc'])) {
            $query->orderBy(DB::raw('COALESCE(price, 0)'), $request->sort === 'price_asc' ? 'asc' : 'desc');
        }

        return ListingResource::collection($query->latest()->latest('id')->get());
    }

    public function show(Request $request, Listing $listing): ListingResource
    {
        Gate::authorize('profiles.view');
        $item = Listing::forViewer($request->user())->findOrFail($listing->id);
        abort_unless(Gate::allows('view', $item), 404);

        return new ListingResource($item);
    }

    public function photo(ListingImage $photo)
    {
        Gate::authorize('listings.view');
        $listing = $photo->listing;
        abort_unless($listing->visibleToMembers(), 404);

        return Storage::response($photo->path);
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
        $request->validate([
            'photos' => 'sometimes|array|min:1|max:5',
            'photos.*' => 'bail|required|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:min_width=1,min_height=1',
        ]);

        $paths = [];
        try {
            foreach ($request->file('photos', []) as $photo) {
                $paths[] = Storage::putFile('listings', $photo);
            }

            [$saved, $oldPaths] = DB::transaction(function () use ($listing, $editing, $attributes, $paths, $request) {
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
                if ($editing && $current->isDonation()) {
                    $current->reconcileStock();
                } else {
                    $current->save();
                }

                $old = [];
                if ($paths) {
                    $old = $current->photos()->pluck('path')->all();
                    $current->photos()->delete();
                    foreach ($paths as $path) {
                        $current->photos()->create(compact('path'));
                    }
                }

                return [$current, $old];
            });
        } catch (Throwable $error) {
            if ($paths) {
                Storage::delete($paths);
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
