<?php

declare(strict_types=1);

use Statamic\Addons\Manifest;

// Statamic writes `addons.php` while booting, so two workers sharing the file can fail each other on Windows
test('a parallel worker writes an add-on manifest of its own', function (): void {
    $token = $_SERVER['TEST_TOKEN'] ?? null;

    try {
        // Boot as a worker with a known token, so the answer is the same in a serial run
        $_SERVER['TEST_TOKEN'] = 'manifest-probe';
        $this->refreshApplication();

        expect(str_replace('\\', '/', (string) app(Manifest::class)->manifestPath))
            ->toEndWith('/storage/framework/testing/bootstrap-manifest-probe/cache/addons.php');
    } finally {
        // Give the worker its own token back, so the tests after this one are unaffected
        if ($token === null) {
            unset($_SERVER['TEST_TOKEN']);
        } else {
            $_SERVER['TEST_TOKEN'] = $token;
        }
    }
});
