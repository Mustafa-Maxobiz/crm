<?php

namespace App\Providers;

use App\Services\CrmRealtime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Webkul\User\Services\ActiveRoleService;

class BroadcastServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Keep the application's web session and CSRF protection. Do not use
        // Broadcast::routes(), which excludes CSRF middleware by default.
        Route::post('/broadcasting/auth', function (Request $request) {
            $user = $request->user('user');
            abort_unless(app(CrmRealtime::class)->enabled() && $user && $user->status, 403);
            $roles = app(ActiveRoleService::class);
            abort_if($roles->requiresRoleSelection($user), 403);
            $role = $roles->getActiveRole($user);
            abort_unless($role && ($role->permission_type === 'all' || ! empty($role->permissions)), 403);
            $request->validate([
                'socket_id' => ['required', 'string', 'max:80', 'regex:/^[0-9]+\.[0-9]+$/D'],
                'channel_name' => ['required', 'string', 'max:100', 'regex:/^private-crm\.user\.[1-9][0-9]*$/D'],
            ]);

            // Resolve the configured driver only after opt-in/auth checks.
            require base_path('routes/channels.php');

            return Broadcast::auth($request);
        })->middleware(['web', 'auth:user', 'throttle:120,1'])->name('crm.broadcast.auth');
    }
}
