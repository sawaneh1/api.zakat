<?php

namespace App\Providers;

use App\Models\Campaign;
use App\Models\CollectionRequest;
use App\Models\Lesson;
use App\Models\Mosque;
use App\Models\NisabRate;
use App\Models\Organization;
use App\Policies\CampaignPolicy;
use App\Policies\CollectionRequestPolicy;
use App\Policies\LessonPolicy;
use App\Policies\MosquePolicy;
use App\Policies\NisabPolicy;
use App\Policies\OrganizationPolicy;
use App\Services\PriceFeeds\FakePriceFetcher;
use App\Services\PriceFeeds\PriceFetcherInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Support\CurrentCountry::class);
        $this->app->bind(\App\Services\Sms\SmsSender::class, fn ($app) => config('zakat.sms.driver') === 'jokoor'
            ? $app->make(\App\Services\Sms\JokoorSmsSender::class)
            : $app->make(\App\Services\Sms\LogSmsSender::class));
        // Resolve the gold/silver price feed by configured driver. Only the fake
        // driver exists today; real drivers are added here without touching the
        // job that consumes this contract.
        $this->app->bind(PriceFetcherInterface::class, function () {
            return match (config('zakat.price_feed.driver')) {
                default => new FakePriceFetcher(),
            };
        });
    }

    public function boot(): void
    {
        // The API has no HTML pages: reset emails link to the web app's
        // /reset-password screen, which posts the token back to the API.
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(
            fn ($user, string $token) => rtrim((string) config('app.frontend_url'), '/')
                .'/reset-password?token='.$token.'&email='.urlencode($user->getEmailForPasswordReset())
        );

        Gate::policy(Campaign::class, CampaignPolicy::class);
        Gate::policy(CollectionRequest::class, CollectionRequestPolicy::class);
        Gate::policy(Lesson::class, LessonPolicy::class);
        Gate::policy(Mosque::class, MosquePolicy::class);
        Gate::policy(NisabRate::class, NisabPolicy::class);
        Gate::policy(Organization::class, OrganizationPolicy::class);

        $this->configureRateLimiters();
    }

    /**
     * Throttles for abuse-prone public endpoints. Keyed by authenticated user
     * when present, otherwise by client IP.
     */
    private function configureRateLimiters(): void
    {
        // Credential-guessing / account-enumeration surface.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Guest Zakat calculations.
        RateLimiter::for('calculations', fn (Request $request) => Limit::perMinute(30)->by(
            $request->user()?->id ?: $request->ip()
        ));

        // Document uploads.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(20)->by(
            $request->user()?->id ?: $request->ip()
        ));

        // Guest donation initiation.
        RateLimiter::for('donations', fn (Request $request) => Limit::perMinute(15)->by(
            $request->user()?->id ?: $request->ip()
        ));
    }
}
