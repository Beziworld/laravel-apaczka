<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Tests;

use Beziworld\Apaczka\ApaczkaServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string APP_ID = 'test_app_id';

    public const string APP_SECRET = 'test_app_secret';

    protected function getPackageProviders($app): array
    {
        return [ApaczkaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('apaczka.app_id', self::APP_ID);
        $app['config']->set('apaczka.app_secret', self::APP_SECRET);
        $app['config']->set('apaczka.sandbox', true);
    }
}
