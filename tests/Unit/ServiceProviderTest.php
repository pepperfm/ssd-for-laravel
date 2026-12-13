<?php

declare(strict_types=1);

use Pepperfm\Ssd\Providers\SsdServiceProvider;

test('provider remains manually registerable and publishes the compatibility config', function (): void {
    $directory = sys_get_temp_dir() . '/ssd-provider-' . bin2hex(random_bytes(8));
    $original = app()->configPath();
    mkdir($directory);

    try {
        app()->useConfigPath($directory);
        app()->register(SsdServiceProvider::class, true);

        expect(config('ssd'))->toBeArray();
        $this->artisan('vendor:publish', [
            '--tag' => 'ssd-config',
            '--provider' => SsdServiceProvider::class,
        ])->assertExitCode(0);

        expect(is_file($directory . '/ssd.php'))->toBeTrue()
            ->and(require $directory . '/ssd.php')->toBe([]);
    } finally {
        app()->useConfigPath($original);
        app('files')->deleteDirectory($directory);
    }
});
