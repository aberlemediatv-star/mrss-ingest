<?php

namespace App\Providers;

use App\Models\ApiSettings;
use App\Models\CredentialAccount;
use App\Models\Customer;
use App\Models\FeedChannel;
use App\Models\FtpDestination;
use App\Models\User;
use App\Observers\AuditableModelObserver;
use App\Services\CredentialMergeService;
use App\Services\DropboxTokenRefresher;
use App\Services\GoogleTokenRefresher;
use App\Services\OAuthAccountNaming;
use App\Services\OAuthConnectState;
use App\Services\VimeoTokenRefresher;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use GuzzleHttp\Client;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use MrssIngest\Config;
use MrssIngest\FeedGenerator;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, fn () => new Client(['timeout' => 60]));

        $this->app->singleton(Config::class, fn () => Config::fromLaravelConfig());

        $this->app->singleton(GoogleTokenRefresher::class, fn ($app) => new GoogleTokenRefresher(
            $app->make(Client::class),
        ));

        $this->app->singleton(VimeoTokenRefresher::class, fn () => new VimeoTokenRefresher);

        $this->app->singleton(DropboxTokenRefresher::class, fn () => new DropboxTokenRefresher);

        $this->app->singleton(OAuthConnectState::class, fn () => new OAuthConnectState);

        $this->app->singleton(OAuthAccountNaming::class, fn () => new OAuthAccountNaming);

        $this->app->singleton(CredentialMergeService::class, fn ($app) => new CredentialMergeService(
            $app->make(GoogleTokenRefresher::class),
            $app->make(VimeoTokenRefresher::class),
            $app->make(DropboxTokenRefresher::class),
        ));

        $this->app->singleton(FeedGenerator::class, fn ($app) => new FeedGenerator(
            $app->make(Config::class),
            $app->make(Client::class),
            $app->make(CredentialMergeService::class),
        ));
    }

    public function boot(): void
    {
        $observer = new AuditableModelObserver;
        FeedChannel::observe($observer);
        Customer::observe($observer);
        CredentialAccount::observe($observer);
        FtpDestination::observe($observer);
        User::observe($observer);

        RateLimiter::for('feed-show', function (Request $request) {
            $slug = (string) $request->route('slug', '');

            return Limit::perMinute((int) config('mrss.feed_rate_limit_per_minute', 120))
                ->by($request->ip().':'.$slug);
        });

        RateLimiter::for('feed-legacy', function (Request $request) {
            return Limit::perMinute((int) config('mrss.feed_legacy_rate_limit_per_minute', 30))
                ->by($request->ip());
        });

        try {
            ApiSettings::applyToConfig();
        } catch (\Throwable) {
        }

        if (filled(config('services.google.client_id')) && filled(config('services.google.client_secret'))) {
            FilamentView::registerRenderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): string => Blade::render(
                    '<div class="mt-4 flex justify-center"><a href="{{ $url }}" class="text-sm text-primary-600 hover:underline">Mit Google anmelden</a></div>',
                    ['url' => route('auth.google.redirect')],
                ),
            );
        }
    }
}
