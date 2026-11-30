<?php

namespace Label84\TagManager\Tests;

use Label84\TagManager\TagManagerServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            TagManagerServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

        $app['config']->set('tagmanager.id', 'GTM-TEST');
        $app['config']->set('tagmanager.enabled', true);
    }
}
