<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\Tests\TestCase;

require_once __DIR__.'/Support/IsolatedStache.php';
require_once __DIR__.'/Support/MutateRun.php';
require_once __DIR__.'/Support/Paths.php';
require_once __DIR__.'/Support/PendingArtisan.php';
require_once __DIR__.'/Support/TermRepositoryMock.php';
require_once __DIR__.'/Support/Throwables.php';
require_once __DIR__.'/Support/TypeNarrowing.php';

// Every Integration test runs against a throwaway Stache, blueprint directory and stand-in host collections
pest()->extend(TestCase::class)->beforeEach(function (): void {
    // @phpstan-ignore method.internal, offsetAccess.nonOffsetAccessible
    $GLOBALS['__probe_order'][] = $this::class.'::'.$this->name();
    isolateStacheAndBlueprintsIn('clinical');
})->in('Integration');
