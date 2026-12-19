<?php

/**
 * Antlers keeps tag-assignment tracing in static state that Statamic clears when a response is created.
 *
 * A test that calls `Antlers::parse()` directly creates no response, so a render that leaves an assignment
 * traced lets a later render read a variable its own scope never defined. `tests/Pest.php` clears the state
 * before every Integration test (UAMS-Web/aether-clinical#258); the two tests below run in this order, the
 * first leaves the state dirty and the second finds it clean.
 *
 * @command  vendor/bin/pest tests/Integration/Views/AntlersRuntimeStateIsolationTest.php
 */

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\View\Antlers\Language\Runtime\GlobalRuntimeState;

beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
});

/**
 * Render a template that assigns a variable and then renders a partial tag, which Statamic leaves traced.
 *
 * @return string The variable as a second, empty-scope render reads it.
 */
function renderAfterLeavingAssignmentTraced(): string
{
    Antlers::parse('{{ $isolation_probe = 7 }}{{ partial:people/provider/primary_location }}', [], true);

    return trim((string) Antlers::parse('[{{ isolation_probe }}]', [], true));
}

it('leaves an assignment traced after a render, as Statamic does until a response clears it', function (): void {
    // The premise: without a reset, the variable survives into an unrelated render
    expect(renderAfterLeavingAssignmentTraced())->toBe('[7]')
        ->and(GlobalRuntimeState::$traceTagAssignments)->toBeTrue();
});

it('starts the next test with the runtime state cleared', function (): void {
    expect(GlobalRuntimeState::$traceTagAssignments)->toBeFalse()
        ->and(GlobalRuntimeState::$tracedRuntimeAssignments)->toBe([])
        ->and(trim((string) Antlers::parse('[{{ isolation_probe }}]', [], true)))->toBe('[]');
});
