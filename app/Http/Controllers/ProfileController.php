<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Support\Audit;

class ProfileController extends Controller
{
    // PATCH /api/v1/me
    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $user->update($request->validated());   // only name and phone can arrive here

        Audit::log('user.profile_updated', $user, $user, ['fields' => array_keys($request->validated())]);

        return new UserResource($user->fresh());
    }
}
