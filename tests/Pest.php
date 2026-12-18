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

use Statamic\View\State\StateManager;
use UAMSWeb\Aether\Clinical\Tests\TestCase;

require_once __DIR__.'/Support/IsolatedStache.php';
require_once __DIR__.'/Support/MutateRun.php';
require_once __DIR__.'/Support/Paths.php';
require_once __DIR__.'/Support/PendingArtisan.php';
require_once __DIR__.'/Support/TermRepositoryMock.php';
require_once __DIR__.'/Support/Throwables.php';
require_once __DIR__.'/Support/TypeNarrowing.php';

// Every Integration test runs against a throwaway Stache, blueprint directory and stand-in host collections
// and a clean Antlers runtime: Statamic clears the runtime's static state when a response is created, and a test that calls
// `Antlers::parse()` directly creates none, so a render that leaves tag assignments traced would otherwise change the next
// test's render (UAMS-Web/aether-clinical#258)
pest()->extend(TestCase::class)->beforeEach(function (): void {
    StateManager::resetState();
    isolateStacheAndBlueprintsIn('clinical');
})->in('Integration');
