<?php

use App\Http\Controllers\OnboardingController;
use Illuminate\Support\Facades\Route;

/*
| Names deliberately have no "web." prefix, so EnforceModuleAccess never
| applies to them. Included from routes/web.php.
*/
Route::middleware(['auth', 'verified'])
    ->prefix('onboarding')
    ->name('onboarding.')
    ->group(function () {
        Route::get('/', [OnboardingController::class, 'show'])->name('show');
        Route::post('/complete', [OnboardingController::class, 'complete'])->name('complete');
        Route::patch('/{step}', [OnboardingController::class, 'update'])->name('update');
    });