<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\Listing;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    public function index(Listing $listing)
    {
        Gate::authorize('view', $listing);

        return CommentResource::collection($listing->comments()->with('user:id,name')->latest()->get());
    }

    public function store(StoreCommentRequest $request, Listing $listing)
    {
        Gate::authorize('create', Comment::class);

        $comment = $listing->comments()->make(['body' => $request->validated()['body']]);
        $comment->user_id = $request->user()->id;
        $comment->save();

        return (new CommentResource($comment->load('user:id,name')))->response()->setStatusCode(201);
    }
}
