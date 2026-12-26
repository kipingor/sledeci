<?php

use App\Http\Controllers\Settings\CompanySettingsController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\AgentController;
use App\Http\Controllers\Web\MarketingPostController;
use App\Http\Controllers\Web\MorningBriefController;
use App\Http\Controllers\Web\DeliveryController;
use App\Http\Controllers\Web\MailgunWebhookController;
use App\Http\Controllers\OutreachOptOutController;
use Illuminate\Support\Facades\Route;

// Payment-provider callbacks (M-Pesa, Airtel Money, MTN) are registered by the
// kenya-payments package; see packages/kenya-payments/routes/webhooks.php.

// ── Mailgun inbound webhook ────────────────────────────────────────────────────
Route::post('/webhooks/mailgun/inbound', [MailgunWebhookController::class, 'inbound'])
    ->name('webhooks.mailgun.inbound')
    ->withoutMiddleware(['web', 'auth', 'verified']);


// ── Public company logo (for app, emails, and auth pages) ──────────────────
Route::get('/brand/logo', [CompanySettingsController::class, 'logo'])->name('brand.logo');

// ── Public website: home, about, solutions, terms, contact, careers ─────────
require __DIR__.'/site.php';

Route::middleware(['auth', 'verified', 'onboarding.complete', 'module.access'])
    ->name('web.')
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/agents', [AgentController::class, 'index'])->name('agents.index');
        Route::patch('/agents/{agent}', [AgentController::class, 'update'])->name('agents.update');
        Route::get('/marketing', [MarketingPostController::class, 'index'])->name('marketing.index');
        Route::post('/marketing', [MarketingPostController::class, 'store'])->name('marketing.store');
        Route::patch('/marketing/{post}', [MarketingPostController::class, 'update'])->name('marketing.update');
        Route::patch('/dashboard/morning-brief', MorningBriefController::class)->name('dashboard.morning-brief');

        // Load authenticated domain routes from routes/domain/*.php.
        foreach (glob(__DIR__.'/domain/*.php') as $routeFile) {
            require $routeFile;
        }
    });

// ── Public delivery confirmation (no auth) ────────────────────────────────────
// Customers confirm a delivery from an emailed link, so these sit outside the
// auth group. Names keep the "web." prefix used by emails and the frontend.
Route::get('/delivery-confirm/{token}', [DeliveryController::class, 'confirmPage'])->name('web.deliveries.confirm-page');
Route::post('/delivery-confirm/{token}', [DeliveryController::class, 'confirmByToken'])->name('web.deliveries.confirm-by-token');

// ── Public opt-out from outreach emails (no auth, signed link) ────────────────
Route::middleware('signed')->group(function () {
    Route::get('/opt-out/{prospect}', [OutreachOptOutController::class, 'show'])->name('outreach.opt-out');
    Route::post('/opt-out/{prospect}', [OutreachOptOutController::class, 'store'])->name('outreach.opt-out.store');
});

require __DIR__.'/onboarding.php';
require __DIR__.'/settings.php';
