<?php

namespace Lc\Nit;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

final class NitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nitgt.php', 'nitgt');
        $this->app->bind(NitClient::class, fn ($app) => new NitClient(
            $app->make(Factory::class),
            (string) config('nitgt.url'),
            (string) config('nitgt.token'),
            (int) config('nitgt.timeout'),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class]);
        }

        $this->publishes([__DIR__.'/../config/nitgt.php' => config_path('nitgt.php')], 'nitgt-config');
    }
}
