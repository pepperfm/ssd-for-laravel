<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests;

use Pepperfm\Ssd\Providers\SsdServiceProvider;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    /**
     * {@inheritdoc}
     */
    protected function getPackageProviders($app): array
    {
        return [
            SsdServiceProvider::class,
        ];
    }
}
