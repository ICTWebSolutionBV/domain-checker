<?php

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasskeyLoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BulkDnsController;
use App\Http\Controllers\BulkDomainCheckController;
use App\Http\Controllers\DomainCheckController;
use App\Http\Controllers\Http3CheckController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\IpLookupController;
use App\Http\Controllers\MailCheckController;
use App\Http\Controllers\MailCheckDemoController;
use App\Http\Controllers\MailMonitorController;
use App\Http\Controllers\MyIpController;
use App\Http\Controllers\RedirectCheckController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\TldController;
use App\Http\Controllers\TransferRequestController;
use Illuminate\Support\Facades\Route;

// Passkey auth options (must be before guest middleware)
Route::get('/passkeys/authentication-options', [PasskeyLoginController::class, 'options'])->name('passkeys.authentication_options');
Route::post('/passkeys/authenticate', [PasskeyLoginController::class, 'login'])->name('passkeys.login');

// Guest routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // throttle:login carries a per-account ceiling as well as a per-IP one,
    // so rotating X-Forwarded-For does not buy unlimited guesses.
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/two-factor', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/two-factor', [TwoFactorController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
    Route::post('/two-factor/cancel', [TwoFactorController::class, 'cancel'])->name('two-factor.cancel');

    // Password reset
    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

// Invite flow (accessible to guests; auto-redirects logged-in users)
Route::get('/invite/{token}', [InviteController::class, 'show'])->name('invite.show');
Route::post('/invite/{token}', [InviteController::class, 'accept'])->name('invite.accept');

// Public domain checker
Route::get('/', [DomainCheckController::class, 'index'])->name('home');
Route::post('/check', [DomainCheckController::class, 'check'])->middleware('throttle:domain-check')->name('domain.check');
Route::post('/bulk-check', [BulkDomainCheckController::class, 'check'])->middleware('throttle:domain-check')->name('bulk.check');
Route::get('/tlds', [TldController::class, 'index'])->name('tlds.index');

// HTTP/3 checker
Route::get('/http3', [Http3CheckController::class, 'index'])->name('http3');
Route::get('/http3/check', [Http3CheckController::class, 'check'])->middleware('throttle:http3-check')->name('http3.check');

// IP lookup
Route::get('/ip', [IpLookupController::class, 'index'])->name('ip');
Route::post('/ip/lookup', [IpLookupController::class, 'lookup'])->middleware('throttle:ip-lookup')->name('ip.lookup');

// My IP
Route::get('/my-ip', [MyIpController::class, 'index'])->name('my-ip');

// Transfer request (client-side copy-to-clipboard, no submission)
Route::get('/transfer', [TransferRequestController::class, 'index'])->name('transfer');

// Redirect checker
Route::get('/redirect', [RedirectCheckController::class, 'index'])->name('redirect');
Route::post('/redirect/check', [RedirectCheckController::class, 'check'])->middleware('throttle:redirect-check')->name('redirect.check');

// Bulk DNS lookup
Route::get('/dns', [BulkDnsController::class, 'index'])->name('dns-bulk');
Route::post('/dns/lookup', [BulkDnsController::class, 'lookup'])->middleware('throttle:dns-bulk')->name('dns-bulk.lookup');

// Mail security check
Route::get('/mail', [MailCheckController::class, 'index'])->name('mail-check');
Route::get('/mail/check', [MailCheckController::class, 'check'])->middleware('throttle:mail-check')->name('mail-check.run');
// Stored scans: the team's when logged in, the guest's own (mail_visitor cookie) otherwise; the controller checks which.
Route::patch('/mail/scans/{mailScan}/checklist', [MailCheckController::class, 'checklist'])->middleware('throttle:60,1')->name('mail-check.checklist');
Route::delete('/mail/scans/{mailScan}', [MailCheckController::class, 'destroy'])->middleware('throttle:60,1')->name('mail-check.destroy');

// Mail-security design variants with fixture data (no DNS involved), local only.
if (app()->environment('local')) {
    Route::get('/mail-check/voorbeeld/{variant?}', [MailCheckDemoController::class, 'show'])->name('mail-check.demo');
}

// Authenticated routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Passkey management
    Route::get('/passkeys/register-options', [SettingsController::class, 'passkeyRegisterOptions'])->name('passkeys.register-options');
    Route::post('/passkeys', [SettingsController::class, 'storePasskey'])->name('passkeys.store');
    // Not {passkey}: laravel/passkeys binds that name to its own model.
    Route::delete('/passkeys/{userPasskey}', [SettingsController::class, 'destroyPasskey'])->name('passkeys.destroy');

    // Settings
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password');

    // API integrations -- one global registrar credential shared by every
    // check, so it belongs behind the same boundary as user management, not
    // with the per-user settings above.
    Route::put('/settings/api', [SettingsController::class, 'updateApiSettings'])
        ->middleware('admin')
        ->name('settings.api');

    // Mail-security monitoring: staff enter the domains; `mail-check:monitor` scans them nightly.
    Route::get('/mail/monitoring', [MailMonitorController::class, 'index'])->name('mail-monitoring');
    Route::post('/mail/monitoring', [MailMonitorController::class, 'store'])->name('mail-monitoring.store');
    Route::post('/mail/monitoring/{monitor}/scan', [MailMonitorController::class, 'scan'])->middleware('throttle:20,1')->name('mail-monitoring.scan');
    Route::delete('/mail/monitoring/{monitor}', [MailMonitorController::class, 'destroy'])->name('mail-monitoring.destroy');
    // Global, like the registrar credential: admins only.
    Route::put('/settings/monitoring', [SettingsController::class, 'updateMonitoring'])
        ->middleware('admin')
        ->name('settings.monitoring');

    // 2FA management
    Route::post('/settings/two-factor/init', [SettingsController::class, 'initTwoFactor'])->name('settings.two-factor.init');
    Route::post('/settings/two-factor/confirm', [SettingsController::class, 'confirmTwoFactor'])->name('settings.two-factor.confirm');
    Route::post('/settings/two-factor/disable', [SettingsController::class, 'disableTwoFactor'])->name('settings.two-factor.disable');

    // Admin: user management
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', AdminUserController::class)->except(['show']);
        Route::post('/users/{user}/password-reset', [AdminUserController::class, 'sendPasswordReset'])->name('users.password-reset');
        Route::post('/users/{user}/reset-2fa', [AdminUserController::class, 'resetTwoFactor'])->name('users.reset-2fa');
        Route::post('/invites', [AdminUserController::class, 'storeInvite'])->name('invites.store');
        Route::post('/invites/{invite}/resend', [AdminUserController::class, 'resendInvite'])->name('invites.resend');
        Route::delete('/invites/{invite}', [AdminUserController::class, 'destroyInvite'])->name('invites.destroy');
    });
});
