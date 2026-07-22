<?php

use App\Http\Controllers\Api\V1\Admin\CampaignAdminController;
use App\Http\Controllers\Api\V1\Admin\MosqueAdminController;
use App\Http\Controllers\Api\V1\Admin\NisabController as AdminNisabController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\UserAdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\DonationController;
use App\Http\Controllers\Api\V1\InstitutionController;
use App\Http\Controllers\Api\V1\MosqueController;
use App\Http\Controllers\Api\V1\ZakatController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // ---- Auth (optional — guests can skip this entirely) -------------------
    // Note: verification routes are named WITHOUT the "auth." prefix because
    // Laravel's built-in VerifyEmail notification resolves "verification.verify".
    Route::prefix('auth')->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('register', [AuthController::class, 'register'])->name('auth.register');
            Route::post('login', [AuthController::class, 'login'])->name('auth.login');
            Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot-password');
            Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('auth.reset-password');

            // Email verification via signed URL (identity carried by the signature).
            Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
                ->middleware('signed')->name('verification.verify');
        });

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');
            Route::get('me', [AuthController::class, 'me'])->name('auth.me');
            Route::post('email/verification-notification', [AuthController::class, 'sendEmailVerification'])
                ->middleware('throttle:auth')->name('verification.send');
        });
    });

    // ---- Zakat -------------------------------------------------------------
    Route::prefix('zakat')->name('zakat.')->group(function () {
        Route::get('nisab-current', [ZakatController::class, 'nisabCurrent'])->name('nisab-current');
        Route::post('calculate', [ZakatController::class, 'calculate'])
            ->middleware('throttle:calculations')->name('calculate');
        Route::get('calculations/history', [ZakatController::class, 'history'])
            ->middleware('auth:sanctum')->name('history');
    });

    // ---- Donations (Zakat + Sadaqah — guest-friendly) ----------------------
    Route::prefix('donations')->name('donations.')->group(function () {
        Route::post('initiate', [DonationController::class, 'initiate'])
            ->middleware('throttle:donations')->name('initiate');
        Route::post('{donation}/confirm', [DonationController::class, 'confirm'])->name('confirm');
        Route::get('history', [DonationController::class, 'history'])
            ->middleware('auth:sanctum')->name('history');
        Route::get('{donation}/receipt', [DonationController::class, 'receipt'])->name('receipt');
    });

    // ---- Campaigns ---------------------------------------------------------
    Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
        Route::patch('campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
    });

    // ---- Mosques -----------------------------------------------------------
    Route::get('mosques', [MosqueController::class, 'index'])->name('mosques.index');
    Route::get('mosques/{mosque}', [MosqueController::class, 'show'])->name('mosques.show');
    Route::post('mosques', [MosqueController::class, 'store'])
        ->middleware('auth:sanctum')->name('mosques.store');

    // ---- Institutions ------------------------------------------------------
    Route::get('institutions', [InstitutionController::class, 'index'])->name('institutions.index');

    // ---- Admin (super_admin only) -----------------------------------------
    Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'admin'])->group(function () {
        // Nisab
        Route::get('nisab', [AdminNisabController::class, 'index'])->name('nisab.index');
        Route::post('nisab', [AdminNisabController::class, 'store'])->name('nisab.store');
        Route::post('nisab/{nisab}/approve', [AdminNisabController::class, 'approve'])->name('nisab.approve');
        Route::post('nisab/{nisab}/reject', [AdminNisabController::class, 'reject'])->name('nisab.reject');

        // Campaigns
        Route::post('campaigns/{campaign}/approve', [CampaignAdminController::class, 'approve'])->name('campaigns.approve');
        Route::post('campaigns/{campaign}/reject', [CampaignAdminController::class, 'reject'])->name('campaigns.reject');

        // Mosques
        Route::post('mosques/{mosque}/verify', [MosqueAdminController::class, 'verify'])->name('mosques.verify');
        Route::post('mosques/{mosque}/reject', [MosqueAdminController::class, 'reject'])->name('mosques.reject');

        // Users
        Route::get('users', [UserAdminController::class, 'index'])->name('users.index');
        Route::patch('users/{user}/status', [UserAdminController::class, 'updateStatus'])->name('users.status');

        // Reports
        Route::get('reports/summary', [ReportController::class, 'summary'])->name('reports.summary');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    });
});
