<?php

declare(strict_types=1);

namespace Beziworld\Apaczka;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the Apaczka client and the push tracking webhook route.
 */
final class ApaczkaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/apaczka.php', 'apaczka');

        $this->app->singleton(ApaczkaConfig::class, static function (Application $app): ApaczkaConfig {
            /** @var array<string, mixed> $config */
            $config = $app->make(Config::class)->get('apaczka', []);

            return ApaczkaConfig::fromArray($config);
        });

        $this->app->singleton(ApaczkaClient::class, static fn(Application $app): ApaczkaClient => new ApaczkaClient(
            $app->make(HttpFactory::class),
            $app->make(ApaczkaConfig::class),
        ));
    }

    public function boot(): void
    {
        if ((bool) $this->app->make(Config::class)->get('apaczka.webhook.enabled', true)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/apaczka.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/apaczka.php' => $this->app->configPath('apaczka.php')], 'apaczka-config');
        }
    }
}
