<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreListingRequest;
use App\Http\Requests\UpdateListingRequest;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\SsrfException;
use App\Support\SsrfGuard;

class ListingController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Listing::class);

        // Query-string parameters are input too: validate them.
        $filters = $request->validate([
            'q'           => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'page'        => ['nullable', 'integer', 'min:1'],
            'per_page'    => ['nullable', 'integer'],
            // Column names cannot be bound as parameters, so they come from an allow-list.
            'sort'        => ['nullable', 'string', 'in:title,price,created_at'],
            'dir'         => ['nullable', 'string', 'in:asc,desc'],
        ]);

        $query = Listing::with(['user:id,name', 'category:id,name']);

        if (! empty($filters['q'])) {
            // % and _ typed by the user are searched literally, not used as wildcards.
            // "!" is the escape character (works the same in MySQL and in the SQLite used by the tests).
            $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']);
            $query->whereRaw("title LIKE ? ESCAPE '!'", ['%' . $term . '%']);
        }
        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        // Safe: the column comes from the allow-list validated above, never from raw user text.
        $query->orderBy($filters['sort'] ?? 'created_at', $filters['dir'] ?? 'desc')->orderByDesc('id');

        // per_page is forced between 1 and 100: per_page=100000 can never return the whole table.
        $perPage = min(max((int) ($filters['per_page'] ?? 12), 1), 100);

        $page = $query->paginate($perPage);
        $page->through(fn ($listing) => (new ListingResource($listing))->resolve());

        return $page;   // JSON keeps the same shape: data, last_page, ...
    }

    public function show(Listing $listing)
    {
        Gate::authorize('view', $listing);

        return new ListingResource($listing->load(['user:id,name', 'category:id,name']));
    }

    public function store(StoreListingRequest $request)
    {
        Gate::authorize('create', Listing::class);

        $data = $request->validated();

        $listing = $request->user()->listings()->create([
            'title'       => $data['title'],
            'description' => $data['description'],
            'price'       => $data['price'],
            'category_id' => $data['category_id'],
            'image_path'  => $this->storeImage($request),
        ]);

        Audit::log('listing.created', $request->user(), $listing, ['price' => $listing->price]);

        return (new ListingResource($listing->load(['user:id,name', 'category:id,name'])))
            ->response()->setStatusCode(201);
    }

    public function update(UpdateListingRequest $request, Listing $listing)
    {
        Gate::authorize('update', $listing);   // ListingPolicy::update (owner only)

        $listing->update($request->validated());

        Audit::log('listing.updated', $request->user(), $listing, ['fields' => array_keys($request->validated())]);

        return new ListingResource($listing->load(['user:id,name', 'category:id,name']));
    }

    public function destroy(Request $request, Listing $listing)
    {
        Gate::authorize('delete', $listing);   // owner or admin

        if ($listing->image_path) {
            Storage::disk('public')->delete($listing->image_path);
        }
        Audit::log('listing.deleted', $request->user(), $listing, ['title' => $listing->title]);   // before delete, so the id still exists
        $listing->delete();

        return response()->noContent();
    }

    private function storeImage(Request $request): ?string
    {
        if ($request->hasFile('image')) {
            return $request->file('image')->store('listings', 'public');
        }

        if ($request->filled('image_url')) {
            // Chapter 7: SSRF guard (https only, public addresses only, no redirects, size and type limits).
            try {
                [$bytes, $extension] = app(SsrfGuard::class)->fetchImage($request->input('image_url'));
            } catch (SsrfException $e) {
                throw ValidationException::withMessages(['image_url' => $e->getMessage()]);
            }

            $path = 'listings/' . Str::random(40) . '.' . $extension;
            Storage::disk('public')->put($path, $bytes);

            return $path;
        }

        return null;
    }
}
