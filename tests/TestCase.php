<?php

namespace Ahinest\LaravelAdvertising\Tests;

use Ahinest\LaravelAdvertising\Actions\AdvertisingActions;
use Ahinest\LaravelAdvertising\LaravelAdvertisingServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected AdvertisingActions $actions;

    protected function getPackageProviders($app): array
    {
        return [LaravelAdvertisingServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'foreign_key_constraints' => true,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertSuccessful();
        $this->actions = app(AdvertisingActions::class);
    }
}
