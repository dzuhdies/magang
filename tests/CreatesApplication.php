<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use RuntimeException;

trait CreatesApplication
{
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if ($app['config']->get('app.env') !== 'testing' || ! str_contains(strtolower($database), 'test')) {
            throw new RuntimeException(
                "Refusing to run tests against non-test environment or database [{$connection}: {$database}]."
            );
        }

        return $app;
    }
}
