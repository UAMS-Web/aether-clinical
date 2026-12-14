<?php

declare(strict_types=1);

use Statamic\Addons\Manifest;

// Statamic writes `addons.php` while booting, so two workers sharing the file can fail each other on Windows
test('a parallel worker writes an add-on manifest of its own', function (): void {
    $token = $_SERVER['TEST_TOKEN'];
    $this->assertIsString($token);

    expect(str_replace('\\', '/', (string) app(Manifest::class)->manifestPath))
        ->toEndWith("/storage/framework/testing/bootstrap-{$token}/cache/addons.php");
})->skip(fn (): bool => ! isset($_SERVER['TEST_TOKEN']), 'Only a parallel run has a worker token');
