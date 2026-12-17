<?php

namespace App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;

/**
 * The first user to register becomes super-admin.
 * Auto-discovered by Laravel (typed handle method), no manual registration.
 *
 * The lock stops two simultaneous first registrations both claiming it.
 * The role is created if missing, so this works even before seeding.
 */
class AssignFirstUserAsSuperAdmin
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(Registered $event): void
    {
        $user = $event->user;
 
        if (! $user instanceof User) {
            return;
        }
 
        Cache::lock('claim-first-super-admin', 10)->block(5, function () use ($user) {
            Role::findOrCreate('super-admin', 'web');
 
            if (! User::role('super-admin')->exists()) {
                $user->assignRole('super-admin');
            }
        });
    }
}
