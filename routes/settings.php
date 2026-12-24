<?php

use App\Http\Controllers\Settings\MailboxController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TwoFactorAuthenticationController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Settings\CompanySettingsController;
use App\Http\Controllers\Settings\AiSettingsController;
use App\Http\Controllers\Settings\OutreachAgentSettingsController;
use App\Http\Controllers\Settings\TenderAgentSettingsController;
use App\Http\Controllers\Web\ApprovalController;
use Sledeci\KenyaTax\Http\Controllers\EtimsController;
use App\Http\Controllers\Web\RfpController;
use App\Http\Controllers\Web\TenderController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::middleware(['auth', 'onboarding.complete'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    // Main settings dashboard
    Route::get('settings/dashboard', [SettingsController::class, 'index'])
        ->name('settings.index');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->middleware('verified')->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('user-password.edit');

    // Security page (password, two-factor, passkeys) - used by the settings layout nav.
    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(array_merge(
            ['verified'],
            Features::canManageTwoFactorAuthentication()
                && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword')
                    ? ['password.confirm']
                    : []
        ))
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware(['verified', 'throttle:6,1'])
        ->name('user-password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/appearance');
    })->middleware('verified')->name('appearance.edit');

    // Everyone's own mailbox
    Route::get('settings/email', [MailboxController::class, 'edit'])->name('settings.email');
    Route::post('settings/email/connect', [MailboxController::class, 'connect'])->name('settings.email.connect');
    Route::get('settings/email/callback', [MailboxController::class, 'callback'])->name('settings.email.callback');
    Route::delete('settings/email', [MailboxController::class, 'destroy'])->name('settings.email.destroy');

    Route::get('settings/two-factor', [TwoFactorAuthenticationController::class, 'show'])
        ->name('two-factor.show');

    // Company-wide settings (admin / super-admin only)
    Route::get('settings/company', [CompanySettingsController::class, 'edit'])
        ->name('settings.company')
        ->middleware('role:super-admin|admin');
    Route::patch('settings/company', [CompanySettingsController::class, 'update'])
        ->name('settings.company.update')
        ->middleware('role:super-admin|admin');
    Route::post('settings/company/logo', [CompanySettingsController::class, 'uploadLogo'])
        ->name('settings.company.logo')
        ->middleware('role:super-admin|admin');
    Route::delete('settings/company/logo', [CompanySettingsController::class, 'deleteLogo'])
        ->name('settings.company.logo.destroy')
        ->middleware('role:super-admin|admin');
    Route::patch('settings/company/homepage', [CompanySettingsController::class, 'updateHomepage'])
        ->name('settings.company.homepage')
        ->middleware('role:super-admin|admin');

    Route::get('settings/ai', [AiSettingsController::class, 'edit'])
        ->name('settings.ai');
    Route::patch('settings/ai', [AiSettingsController::class, 'update'])
        ->name('settings.ai.update');
    Route::post('settings/ai/subscribe', [AiSettingsController::class, 'subscribe'])
        ->name('settings.ai.subscribe');
    Route::post('settings/ai/cancel', [AiSettingsController::class, 'cancelSubscription'])
        ->name('settings.ai.cancel');
    Route::get('settings/ai/checkout/success', [AiSettingsController::class, 'checkoutSuccess'])
        ->name('settings.ai.checkout-success');
    Route::get('settings/tender-agent', [TenderAgentSettingsController::class, 'edit'])
        ->name('settings.tender-agent')
        ->middleware('role:super-admin|admin');
    Route::patch('settings/tender-agent', [TenderAgentSettingsController::class, 'update'])
        ->name('settings.tender-agent.update')
        ->middleware('role:super-admin|admin');
    Route::middleware('role:super-admin|admin')->group(function () {
        Route::get('settings/outreach-agent', [OutreachAgentSettingsController::class, 'edit'])->name('settings.outreach-agent');
        Route::patch('settings/outreach-agent', [OutreachAgentSettingsController::class, 'update'])->name('settings.outreach-agent.update');
        Route::post('settings/outreach-agent/test', [OutreachAgentSettingsController::class, 'test'])->middleware('throttle:5,1')->name('settings.outreach-agent.test');
    });
    Route::get('settings/company/test-etims', [CompanySettingsController::class, 'testEtims'])
        ->name('settings.company.test-etims')
        ->middleware('role:super-admin|admin');
});
