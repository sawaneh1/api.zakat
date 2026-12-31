<?php

use App\Http\Controllers\Api\V1\Admin\CampaignAdminController;
use App\Http\Controllers\Api\V1\Admin\DonationAdminController;
use App\Http\Controllers\Api\V1\Admin\MosqueAdminController;
use App\Http\Controllers\Api\V1\Admin\NisabController as AdminNisabController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\UserAdminController;
use App\Http\Controllers\Api\V1\Admin\VoiceAdminController;
use App\Http\Controllers\Api\V1\VoiceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\CampaignDocumentController;
use App\Http\Controllers\Api\V1\CampaignMessageController;
use App\Http\Controllers\Api\V1\DonationController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\LessonAdminController;
use App\Http\Controllers\Api\V1\Admin\OrganizationAdminController;
use App\Http\Controllers\Api\V1\CollectionCenterController;
use App\Http\Controllers\Api\V1\CountryController;
use App\Http\Controllers\Api\V1\Admin\CountryAdminController;
use App\Http\Controllers\Api\V1\CollectionController;
use App\Http\Controllers\Api\V1\Collector\CollectorAssignmentController;
use App\Http\Controllers\Api\V1\Org\CashPaymentController;
use App\Http\Controllers\Api\V1\Org\CollectionOrgController;
use App\Http\Controllers\Api\V1\Org\CollectorController;
use App\Http\Controllers\Api\V1\InstitutionController;
use App\Http\Controllers\Api\V1\Webhooks\JokoorWebhookController;
use App\Http\Controllers\Api\V1\Payouts\BeneficiaryPayoutController;
use App\Http\Controllers\Api\V1\Admin\PayoutAdminController;
use App\Http\Controllers\Api\V1\LessonController;
use App\Http\Controllers\Api\V1\MosqueController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrgFitrController;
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
            Route::patch('phone', [AuthController::class, 'updatePhone'])->name('auth.phone');
            Route::post('become-seeker', [AuthController::class, 'becomeSeeker'])->name('auth.become-seeker');
            Route::post('email/verification-notification', [AuthController::class, 'sendEmailVerification'])
                ->middleware('throttle:auth')->name('verification.send');
        });
    });

    // ---- Zakat -------------------------------------------------------------
    Route::prefix('zakat')->name('zakat.')->group(function () {
        Route::get('nisab-current', [ZakatController::class, 'nisabCurrent'])->name('nisab-current');
        Route::post('calculate', [ZakatController::class, 'calculate'])
            ->middleware('throttle:calculations')->name('calculate');
        Route::get('fitr', [ZakatController::class, 'fitr'])->name('fitr');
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

    // ---- Payment provider webhooks (signature-verified, no auth) -----------
    Route::post('webhooks/jokoor', JokoorWebhookController::class)->name('webhooks.jokoor');

    // ---- Beneficiary payouts (seekers, mosque admins, org admins) ----------
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('payouts/balances', [BeneficiaryPayoutController::class, 'balances'])->name('payouts.balances');
        Route::get('payouts/ledger', [BeneficiaryPayoutController::class, 'ledger'])->name('payouts.ledger');
        Route::get('payouts', [BeneficiaryPayoutController::class, 'index'])->name('payouts.index');
        Route::post('payouts', [BeneficiaryPayoutController::class, 'store'])->name('payouts.store');
        Route::post('payout-accounts', [BeneficiaryPayoutController::class, 'storeAccount'])->name('payout-accounts.store');
        Route::delete('payout-accounts/{account}', [BeneficiaryPayoutController::class, 'destroyAccount'])->name('payout-accounts.destroy');
    });

    // ---- Campaigns ---------------------------------------------------------
    Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    // Registered before {campaign} so "mine" is not read as an id.
    Route::get('campaigns/mine', [CampaignController::class, 'mine'])->middleware('auth:sanctum')->name('campaigns.mine');
    Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('campaigns/{campaign}/resubmit', [CampaignController::class, 'resubmit'])->name('campaigns.resubmit');
        Route::post('campaigns/{campaign}/documents', [CampaignDocumentController::class, 'store'])
            ->middleware('throttle:uploads')->name('campaigns.documents.store');
        Route::post('campaigns/{campaign}/messages', [CampaignMessageController::class, 'store'])
            ->middleware('throttle:uploads')->name('campaigns.messages.store');
        Route::post('campaigns/{campaign}/messages/read', [CampaignMessageController::class, 'read'])->name('campaigns.messages.read');
        Route::scopeBindings()->group(function () {
            Route::get('campaigns/{campaign}/messages/{message}/voice', [CampaignMessageController::class, 'voice'])->name('campaigns.messages.voice');
            Route::get('campaigns/{campaign}/documents/{document}', [CampaignDocumentController::class, 'show'])->name('campaigns.documents.show');
            Route::delete('campaigns/{campaign}/documents/{document}', [CampaignDocumentController::class, 'destroy'])->name('campaigns.documents.destroy');
        });
        Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
        Route::patch('campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
    });

    // ---- Mosques -----------------------------------------------------------
    Route::get('mosques', [MosqueController::class, 'index'])->name('mosques.index');
    Route::get('mosques/{mosque}', [MosqueController::class, 'show'])->name('mosques.show');
    Route::post('mosques', [MosqueController::class, 'store'])
        ->middleware('auth:sanctum')->name('mosques.store');

    // ---- Countries ---------------------------------------------------------
    Route::get('countries', [CountryController::class, 'index'])->name('countries.index');

    // ---- Voices in local languages (public) --------------------------------
    Route::get('voice', [VoiceController::class, 'index'])->name('voice.index');
    Route::get('voice/audio/{file}', [VoiceController::class, 'audio'])->name('voice.audio');
    Route::get('voice/{language}', [VoiceController::class, 'show'])->name('voice.show');

    // ---- Institutions ------------------------------------------------------
    Route::get('institutions', [InstitutionController::class, 'index'])->name('institutions.index');

    // ---- In-kind collections (payer-facing) --------------------------------
    Route::post('collections', [CollectionController::class, 'store'])->name('collections.store');
    Route::get('collections/{collection:reference}', [CollectionController::class, 'track'])->name('collections.track');
    Route::post('collections/{collection:reference}/confirm', [CollectionController::class, 'confirm'])
        ->name('collections.confirm');

    // ---- Organization-scoped collection management -------------------------
    Route::prefix('org')->name('org.')->middleware('auth:sanctum')->group(function () {
        Route::get('organization', [OrganizationController::class, 'mine'])->name('organization');
        Route::get('collections/{collection}', [CollectionOrgController::class, 'show'])->name('collections.show');
        Route::get('collections', [CollectionOrgController::class, 'index'])->name('collections.index');
        Route::post('collections/{collection}/transition', [CollectionOrgController::class, 'transition'])
            ->name('collections.transition');
        Route::post('collections/{collection}/photos', [CollectionOrgController::class, 'photo'])
            ->name('collections.photos');

        // Payer confirmation (fraud control): OTP or signature
        Route::post('collections/{collection}/request-otp', [CollectionOrgController::class, 'requestOtp'])
            ->name('collections.request-otp');
        Route::post('collections/{collection}/confirm-otp', [CollectionOrgController::class, 'confirmOtp'])
            ->name('collections.confirm-otp');
        Route::post('collections/{collection}/confirm-signature', [CollectionOrgController::class, 'confirmSignature'])
            ->name('collections.confirm-signature');

        // In-person cash payments
        Route::get('cash-payments', [CashPaymentController::class, 'index'])->name('cash-payments.index');
        Route::post('cash-payments', [CashPaymentController::class, 'store'])->name('cash-payments.store');

        // Food to buy and give out before Eid for people who paid their Zakat al-Fitr
        Route::get('fitr', OrgFitrController::class)->name('fitr');

        // Collector management (org admins)
        Route::get('collectors', [CollectorController::class, 'index'])->name('collectors.index');
        Route::post('collectors', [CollectorController::class, 'store'])->name('collectors.store');
        Route::get('collectors/{collector}', [CollectorController::class, 'show'])->name('collectors.show');
        Route::delete('collectors/{collector}', [CollectorController::class, 'destroy'])->name('collectors.destroy');
    });

    // ---- Collector self-service (dedicated collector interface) ------------
    Route::prefix('collector')->name('collector.')->middleware('auth:sanctum')->group(function () {
        Route::get('assignments', [CollectorAssignmentController::class, 'index'])->name('assignments');
        Route::get('summary', [CollectorAssignmentController::class, 'summary'])->name('summary');
    });

    // ---- Lessons & FAQ (public educational content) ------------------------
    Route::get('lessons', [LessonController::class, 'index'])->name('lessons.index');
    Route::get('faqs', [LessonController::class, 'faqs'])->name('faqs.index');
    Route::get('lessons/{lesson:slug}', [LessonController::class, 'show'])->name('lessons.show');

    // ---- Organizations (directory + registration) --------------------------
    Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
    Route::get('organizations/{organization:slug}/centers', [CollectionCenterController::class, 'index'])
        ->name('organizations.centers.index');
    Route::get('organizations/{organization:slug}', [OrganizationController::class, 'show'])
        ->name('organizations.show');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('organizations', [OrganizationController::class, 'store'])->name('organizations.store');
        Route::patch('organizations/{organization}', [OrganizationController::class, 'update'])
            ->name('organizations.update');
        Route::post('organizations/{organization}/centers', [CollectionCenterController::class, 'store'])
            ->name('organizations.centers.store');
        Route::patch('collection-centers/{center}', [CollectionCenterController::class, 'update'])
            ->name('collection-centers.update');
        Route::delete('collection-centers/{center}', [CollectionCenterController::class, 'destroy'])
            ->name('collection-centers.destroy');
    });

    // ---- Admin (platform owner, and country admins inside their country) ---
    Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'admin'])->group(function () {
        // Countries (only the platform owner can change them)
        Route::get('countries', [CountryAdminController::class, 'index'])->name('countries.index');
        Route::patch('countries/{country}/fitr', [CountryAdminController::class, 'fitr'])->name('countries.fitr');
        Route::middleware('owner')->group(function () {
            // Voices: the app's sentences recorded in local languages
            Route::get('voice/{language}', [VoiceAdminController::class, 'index'])->name('voice.index');
            Route::post('voice/words', [VoiceAdminController::class, 'storeWord'])->name('voice.words.store');
            Route::delete('voice/words/{phrase}', [VoiceAdminController::class, 'destroyWord'])->name('voice.words.destroy');
            Route::post('voice/phrases/{phrase}/{language}', [VoiceAdminController::class, 'save'])->name('voice.save');
            Route::post('voice/phrases/{phrase}/{language}/publish', [VoiceAdminController::class, 'publish'])->name('voice.publish');
            Route::get('voice/phrases/{phrase}/{language}/audio', [VoiceAdminController::class, 'audio'])->name('voice.audio');

            Route::post('countries', [CountryAdminController::class, 'store'])->name('countries.store');
            Route::post('countries/{country}/status', [CountryAdminController::class, 'status'])->name('countries.status');
            Route::post('countries/{country}/admins', [CountryAdminController::class, 'inviteAdmin'])->name('countries.admins.store');
            Route::post('organizations/{organization}/make-main', [CountryAdminController::class, 'makeMain'])->name('organizations.make-main');
        });

        // Nisab
        Route::get('nisab', [AdminNisabController::class, 'index'])->name('nisab.index');
        Route::post('nisab', [AdminNisabController::class, 'store'])->name('nisab.store');
        Route::post('nisab/{nisab}/approve', [AdminNisabController::class, 'approve'])->name('nisab.approve');
        Route::post('nisab/{nisab}/reject', [AdminNisabController::class, 'reject'])->name('nisab.reject');

        // Campaigns
        Route::get('campaigns', [CampaignAdminController::class, 'index'])->name('campaigns.index');
        Route::get('campaigns/{campaign}', [CampaignAdminController::class, 'show'])->name('campaigns.show');
        Route::post('campaigns/{campaign}/verify', [CampaignAdminController::class, 'verify'])->name('campaigns.verify');
        Route::post('campaigns/{campaign}/request-info', [CampaignAdminController::class, 'requestInfo'])->name('campaigns.request-info');
        Route::post('campaigns/{campaign}/messages', [CampaignAdminController::class, 'message'])->name('campaigns.messages');
        Route::post('campaigns/{campaign}/approve', [CampaignAdminController::class, 'approve'])->name('campaigns.approve');
        Route::post('campaigns/{campaign}/reject', [CampaignAdminController::class, 'reject'])->name('campaigns.reject');

        // Mosques
        Route::get('mosques', [MosqueAdminController::class, 'index'])->name('mosques.index');
        Route::post('mosques/{mosque}/verify', [MosqueAdminController::class, 'verify'])->name('mosques.verify');
        Route::post('mosques/{mosque}/reject', [MosqueAdminController::class, 'reject'])->name('mosques.reject');

        // Donations
        Route::get('donations', [DonationAdminController::class, 'index'])->name('donations.index');

        // Lessons & FAQ (educational content management)
        Route::get('lessons', [LessonAdminController::class, 'index'])->name('lessons.index');
        Route::post('lessons', [LessonAdminController::class, 'store'])->name('lessons.store');
        Route::get('lessons/{lesson}', [LessonAdminController::class, 'show'])->name('lessons.show');
        Route::patch('lessons/{lesson}', [LessonAdminController::class, 'update'])->name('lessons.update');
        Route::delete('lessons/{lesson}', [LessonAdminController::class, 'destroy'])->name('lessons.destroy');

        // Organizations (platform-wide oversight)
        Route::get('organizations', [OrganizationAdminController::class, 'index'])->name('organizations.index');
        Route::get('organizations/{organization}', [OrganizationAdminController::class, 'show'])->name('organizations.show');
        Route::post('organizations/{organization}/approve', [OrganizationAdminController::class, 'approve'])->name('organizations.approve');
        Route::post('organizations/{organization}/reject', [OrganizationAdminController::class, 'reject'])->name('organizations.reject');
        Route::post('organizations/{organization}/suspend', [OrganizationAdminController::class, 'suspend'])->name('organizations.suspend');

        // Audit trail
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

        // Users
        Route::get('users', [UserAdminController::class, 'index'])->name('users.index');
        Route::patch('users/{user}/status', [UserAdminController::class, 'updateStatus'])->name('users.status');

        // Money: beneficiaries, payout accounts, payouts (four-eyes), refunds
        Route::get('beneficiaries', [PayoutAdminController::class, 'beneficiaries'])->name('beneficiaries.index');
        Route::get('beneficiaries/{type}/{id}', [PayoutAdminController::class, 'beneficiary'])->name('beneficiaries.show');
        Route::get('ledger', [PayoutAdminController::class, 'ledger'])->name('ledger.index');
        Route::get('payout-accounts', [PayoutAdminController::class, 'accounts'])->name('payout-accounts.index');
        Route::post('payout-accounts', [PayoutAdminController::class, 'storeAccount'])->name('payout-accounts.store');
        Route::post('payout-accounts/{account}/verify', [PayoutAdminController::class, 'verifyAccount'])->name('payout-accounts.verify');
        Route::post('payout-accounts/{account}/reject', [PayoutAdminController::class, 'rejectAccount'])->name('payout-accounts.reject');
        Route::get('payouts', [PayoutAdminController::class, 'index'])->name('payouts.index');
        Route::post('payouts', [PayoutAdminController::class, 'store'])->name('payouts.store');
        Route::post('payouts/{payout}/approve', [PayoutAdminController::class, 'approve'])->name('payouts.approve');
        Route::post('payouts/{payout}/reject', [PayoutAdminController::class, 'reject'])->name('payouts.reject');
        Route::post('payouts/{payout}/mark-transferred', [PayoutAdminController::class, 'markTransferred'])->name('payouts.mark-transferred');
        Route::post('payouts/{payout}/refresh', [PayoutAdminController::class, 'refresh'])->name('payouts.refresh');
        Route::post('donations/{donation}/refund', [PayoutAdminController::class, 'refund'])->name('donations.refund');

        // Reports
        Route::get('reports/summary', [ReportController::class, 'summary'])->name('reports.summary');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    });
});
