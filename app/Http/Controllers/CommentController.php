<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    // GET /api/listings/{listing}/comments (public)
    public function index(Listing $listing)
    {
        return $listing->comments()->with('user:id,name')->latest()->get();
    }

    // POST /api/listings/{listing}/comments (logged in)
    public function store(Request $request, Listing $listing)
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:500'],
        ]);

        $comment = $listing->comments()->make(['body' => $data['body']]);
        $comment->user_id = $request->user()->id;      // the author comes from the session, not from the request
        $comment->save();

        return response()->json($comment->load('user:id,name'), 201);
    }
}
