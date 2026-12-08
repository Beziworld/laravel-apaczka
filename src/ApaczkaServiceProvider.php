<?php

declare(strict_types=1);

namespace Beziworld\Apaczka;

use Beziworld\Apaczka\Console\PingCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the Apaczka client, the push tracking webhook route, the console command and the "about" section.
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

        $this->app->singleton(ApaczkaClient::class, static function (Application $app): ApaczkaClient {
            $config = $app->make(ApaczkaConfig::class);

            $logger = $config->logChannel === null ? null : $app->make('log')->channel($config->logChannel);

            return new ApaczkaClient(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });
    }

    public function boot(): void
    {
        if ((bool) $this->app->make(Config::class)->get('apaczka.webhook.enabled', true)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/apaczka.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/apaczka.php' => $this->app->configPath('apaczka.php')], 'apaczka-config');
            $this->commands([PingCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds an "Apaczka" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('Apaczka', function (): array {
            $config = $this->app->make(Config::class);
            $configured = static fn(string $key): bool => is_scalar($value = $config->get($key)) && trim((string) $value) !== '';
            $webhook = (bool) $config->get('apaczka.webhook.enabled', true);
            $path = $config->get('apaczka.webhook.path');

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-apaczka')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-apaczka')
                    : 'unknown',
                'Environment' => filter_var($config->get('apaczka.sandbox', false), FILTER_VALIDATE_BOOL) ? 'sandbox' : 'production',
                'Credentials' => $configured('apaczka.app_id') && $configured('apaczka.app_secret')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Webhook' => $webhook && is_string($path) ? '/' . ltrim($path, '/') : 'disabled',
                'Log channel' => is_string($channel = $config->get('apaczka.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
