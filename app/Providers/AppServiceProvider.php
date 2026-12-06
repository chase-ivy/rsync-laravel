<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use App\Database\PostgresConnector;
use App\Mail\BrevoTransport;
use App\Models\Room;
use App\Models\RoomImage;
use App\Models\Tenancy;
use App\Support\RoomFilters;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Postgres: timezone + search_path in one statement per connection (fewer round trips to Supabase).
        $this->app->bind('db.connector.pgsql', PostgresConnector::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // MAIL_MAILER=brevo sends email through Brevo's web API (see App\Mail\BrevoTransport).
        Mail::extend('brevo', fn () => new BrevoTransport((string) config('services.brevo.key'), (int) config('services.brevo.timeout', 10)));

        // On the live site every link must be https:// (Render serves the app over HTTPS only).
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
            // Debug pages show code and settings to anyone (security review L8): warn loudly if left on.
            if (config('app.debug')) {
                \Illuminate\Support\Facades\Log::critical('APP_DEBUG is true in production. Set APP_DEBUG=false.');
            }
        }

        // Chat: at most 20 messages a minute per person (all conversations together), with a plain answer.
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(20)
            ->by('messages:' . ($request->user()?->user_id ?? $request->ip()))
            ->response(fn () => response()->json([
                'status' => 'error',
                'message' => 'You are sending messages very quickly. Please wait a minute, then try again.',
            ], 429)));

        // The public room list is cached for a minute (RoomFilters::listed()); any change to a room,
        // its photos or its tenants shows up at once.
        foreach ([Room::class, RoomImage::class, Tenancy::class] as $model) {
            // Inside a DB transaction, clear only after it commits, so no request re-caches the old rows meanwhile.
            $model::saved(fn () => DB::afterCommit(fn () => RoomFilters::forgetListed()));
            $model::deleted(fn () => DB::afterCommit(fn () => RoomFilters::forgetListed()));
        }
    }
}
