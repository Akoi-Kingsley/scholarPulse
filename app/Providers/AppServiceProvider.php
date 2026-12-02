<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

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
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('ai-tutor', function (Request $request) {
            return Limit::perMinute(10)
                ->by((string) ($request->user()?->id ?: $request->ip()))
                ->response(function (Request $request, array $headers) {
                    $retryAfter = max(1, (int) ($headers['Retry-After'] ?? 30));

                    return response()->json([
                        'message' => "You're sending AI Tutor requests too quickly. Please wait {$retryAfter} seconds before trying again.",
                        'error_code' => 'rate_limited',
                        'retry_after' => $retryAfter,
                    ], 429, $headers);
                });
        });

        // Only apply SQLite PRAGMA directives when running on the SQLite driver
        try {
            if (DB::connection()->getDriverName() === 'sqlite') {
                DB::statement('PRAGMA foreign_keys=ON');
            }
        } catch (\Throwable) {
            // Skip PRAGMA during early bootstrap or when DB is unavailable (e.g. build step)
        }

        File::ensureDirectoryExists(storage_path('framework/views'));
        File::ensureDirectoryExists(storage_path('framework/cache'));
        File::ensureDirectoryExists(storage_path('app/public/study_plans'));
        File::ensureDirectoryExists(storage_path('app/public/avatars'));
        File::ensureDirectoryExists(storage_path('app/public/outlines'));

        if (! @is_writable(sys_get_temp_dir())) {
            $fallbackTemp = storage_path('framework/cache');
            putenv('TMP='.$fallbackTemp);
            putenv('TEMP='.$fallbackTemp);
        }

        if (app()->environment('production')) {
            try {
                if (! Schema::hasTable('users')) {
                    Artisan::call('migrate', ['--force' => true]);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}