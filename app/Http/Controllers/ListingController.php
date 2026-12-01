<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ListingController extends Controller
{
    // GET /api/listings?q=laptop&category_id=2 (public)
    public function index(Request $request)
    {
        $query = Listing::with(['user:id,name', 'category:id,name'])->latest();

        if ($request->filled('q')) {
            $query->where('title', 'like', '%' . $request->query('q') . '%');   // safe: Laravel binds the value
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->query('category_id'));
        }

        return $query->paginate(12);
    }

    // GET /api/listings/{listing} (public)
    public function show(Listing $listing)
    {
        return $listing->load(['user:id,name', 'category:id,name']);
    }

    // POST /api/listings (logged in)
    public function store(Request $request)
    {
        $data = $request->validate([
            'title'       => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
            'price'       => ['required', 'integer', 'between:100,5000000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'image'       => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'image_url'   => ['nullable', 'url', 'max:500'],   // external call: fetch a picture from a web address
        ]);

        $path = $this->storeImage($request);

        $listing = $request->user()->listings()->create([
            'title'       => $data['title'],
            'description' => $data['description'],
            'price'       => $data['price'],
            'category_id' => $data['category_id'],
            'image_path'  => $path,
        ]);

        return response()->json($listing->load(['user:id,name', 'category:id,name']), 201);
    }

    // PUT /api/listings/{listing} (owner only)
    public function update(Request $request, Listing $listing)
    {
        // Simple ownership check. Chapter 3 replaces it with a Policy.
        abort_unless($listing->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'title'       => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
            'price'       => ['required', 'integer', 'between:100,5000000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
        ]);

        $listing->update($data);

        return $listing->load(['user:id,name', 'category:id,name']);
    }

    // DELETE /api/listings/{listing} (owner or admin)
    public function destroy(Request $request, Listing $listing)
    {
        abort_unless(
            $listing->user_id === $request->user()->id || $request->user()->isAdmin(),
            403
        );

        if ($listing->image_path) {
            Storage::disk('public')->delete($listing->image_path);
        }
        $listing->delete();

        return response()->noContent();
    }

    // Saves the uploaded picture (or one fetched from a URL) under a random name.
    private function storeImage(Request $request): ?string
    {
        if ($request->hasFile('image')) {
            return $request->file('image')->store('listings', 'public');   // random file name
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
