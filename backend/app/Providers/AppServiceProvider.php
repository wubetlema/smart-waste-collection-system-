<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $cacheStore = config('cache.default');
        $cacheDriver = config('cache.stores.'.$cacheStore.'.driver');

        if (app()->isProduction() && in_array($cacheDriver, ['array', 'file'], true)) {
            throw new LogicException(
                'Production login rate limiting requires shared cache storage; configure database, Redis, or another shared cache store.'
            );
        }

        // Password changes are limited per account (and, more loosely, per source IP) so the
        // cap follows the account rather than every request sharing one IP-wide bucket.
        RateLimiter::for('password', function (Request $request): array {
            $key = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(5)->by('password:account:'.$key),
                Limit::perMinute(30)->by('password:ip:'.$request->ip()),
            ];
        });
    }
}
