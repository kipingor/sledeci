<?php

use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OnboardingBrandingController;
use App\Http\Controllers\ModulesController;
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
        Route::post('/message', [OnboardingController::class, 'message'])->middleware('throttle:30,1')->name('message');
        Route::post('/ai-key', [OnboardingController::class, 'saveAiKey'])->middleware('throttle:10,1')->name('ai-key');
        Route::post('/complete', [OnboardingController::class, 'complete'])->name('complete');
        Route::patch('/{step}', [OnboardingController::class, 'update'])->name('update');
        Route::post('/logo', [OnboardingBrandingController::class, 'uploadLogo'])->name('logo.upload');
        Route::delete('/logo', [OnboardingBrandingController::class, 'destroyLogo'])->name('logo.destroy');
        Route::post('/modules', [ModulesController::class, 'update'])->name('modules.update');
        Route::post('/theme', [OnboardingBrandingController::class, 'theme'])->name('theme.update');
    });
