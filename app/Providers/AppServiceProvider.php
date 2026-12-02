<?php

namespace App\Providers;

use App\Jobs\SendMessageJob;
use App\WhatsApp\WhatsAppManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WhatsAppManager::class);
    }

    public function boot(): void
    {
        // Detecta consultas N+1 y asignaciones masivas silenciosas durante el desarrollo.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Límite de envíos por número de WhatsApp (rate_limit_per_minute del canal).
        RateLimiter::for('hub-outbound', fn (SendMessageJob $job) => Limit::perMinute(max(1, $job->perMinute))->by('channel:'.$job->channelId));

        // Webhooks de Meta/Twilio por IP y API por empresa.
        RateLimiter::for('provider-webhooks', fn (Request $request) => Limit::perMinute(600)->by($request->ip()));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(600)->by($request->attributes->get('tenant')?->id ?: $request->ip()));
    }
}
