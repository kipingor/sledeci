<?php

namespace App\Http\Controllers;

use App\Actions\InstallSeedData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Route (inside your authenticated group):
 *   Route::post('settings/install-seed', InstallSeedController::class)->name('settings.install-seed');
 */
class InstallSeedController extends Controller
{
    public function __invoke(Request $request, InstallSeedData $install): RedirectResponse
    {
        abort_unless(
            $request->user()?->hasAnyRole(['super-admin', 'admin']) || $request->user()?->can('manage settings'),
            403
        );

        return $install->handle()
            ? back()->with('success', 'Sample data installed.')
            : back()->with('error', 'Create a user before installing sample data.');
    }
}