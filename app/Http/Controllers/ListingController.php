<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreListingRequest;
use App\Http\Requests\UpdateListingRequest;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
        ]);

        $query = Listing::with(['user:id,name', 'category:id,name'])->latest();

        if (! empty($filters['q'])) {
            // % and _ typed by the user are searched literally, not used as wildcards.
            // "!" is the escape character (works the same in MySQL and in the SQLite used by the tests).
            $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']);
            $query->whereRaw("title LIKE ? ESCAPE '!'", ['%' . $term . '%']);
        }
        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        $page = $query->paginate(12);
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
            // Chapter 7 will restrict which addresses the server may call (SSRF protection).
            $response = Http::timeout(5)->get($request->input('image_url'));
            if ($response->successful()) {
                $path = 'listings/' . Str::random(40) . '.jpg';
                Storage::disk('public')->put($path, $response->body());
                return $path;
            }
        }

        return null;
    }
}
