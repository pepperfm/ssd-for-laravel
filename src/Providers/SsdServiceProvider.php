<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Providers;

use Illuminate\Support\ServiceProvider;

class SsdServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!$this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__ . '/../../config/config.php' => config_path('ssd.php'),
        ], 'ssd-config');
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/config.php', 'ssd');
    }
}
