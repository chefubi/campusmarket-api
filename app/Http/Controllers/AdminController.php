<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeRoleRequest;
use App\Http\Requests\ChangeStatusRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\Listing;
use App\Models\LoginAttempt;
use App\Models\LoginLockout;
use App\Models\Order;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

// Administrator-only endpoints. Every method starts with Gate::authorize (UserPolicy).
class AdminController extends Controller
{
    // GET /api/admin/overview
    public function overview()
    {
        Gate::authorize('manage', User::class);

        return [
            'counts' => [
                'users'    => User::count(),
                'listings' => Listing::count(),
                'orders'   => Order::count(),
            ],
            'users' => User::orderBy('id')->get()->map(fn ($u) => array_merge(
                (new AdminUserResource($u))->resolve(),
                ['status' => $u->status, 'last_login_at' => $u->last_login_at, 'last_login_ip' => $u->last_login_ip]
            )),
        ];
    }

    // GET /api/admin/security : who is blocked, and the latest login tries
    public function security()
    {
        Gate::authorize('manage', User::class);

        return [
            'lockouts' => LoginLockout::active()->orderByDesc('id')->get()
                ->map(fn ($l) => [
                    'id' => $l->id, 'type' => $l->type, 'ip' => $l->ip, 'reason' => $l->reason,
                    'failed_count' => $l->failed_count, 'blocked_until' => $l->blocked_until,
                ]),
            'attempts' => LoginAttempt::with('user:id,name')->orderByDesc('id')->limit(50)->get()
                ->map(fn ($a) => [
                    'id' => $a->id, 'ip' => $a->ip, 'successful' => $a->successful,
                    'user' => $a->user?->name, 'created_at' => $a->created_at,
                ]),
        ];
    }

    // DELETE /api/admin/lockouts/{lockout} : release a block early
    public function releaseLockout(LoginLockout $lockout)
    {
        Gate::authorize('manage', User::class);

        $lockout->forceFill(['released_at' => now(), 'released_by' => auth()->id()])->save();
        Audit::log('lockout.released', null, null, ['lockout_id' => $lockout->id, 'ip' => $lockout->ip]);

        return response()->noContent();
    }

    // PATCH /api/admin/users/{user}/role
    public function changeRole(ChangeRoleRequest $request, User $user)
    {
        $old = $user->role;
        $user->forceFill(['role' => $request->validated()['role']])->save();   // role is not mass-assignable on purpose

        Audit::log('user.role_changed', $request->user(), $user, ['from' => $old, 'to' => $user->role]);

        return new AdminUserResource($user);
    }

    // PATCH /api/admin/users/{user}/status : suspend or reactivate
    public function changeStatus(ChangeStatusRequest $request, User $user)
    {
        $old = $user->status;
        $user->forceFill(['status' => $request->validated()['status']])->save();

        Audit::log('user.status_changed', $request->user(), $user, ['from' => $old, 'to' => $user->status]);

        if ($user->status === 'suspended') {
            DB::table('sessions')->where('user_id', $user->id)->delete();   // log him out everywhere, now
        }

        return new AdminUserResource($user);
    }
}
