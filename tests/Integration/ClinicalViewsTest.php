<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;
use UAMSWeb\Aether\Clinical\Http\Controllers\ClinicalExpertiseSectionController;

/**
 * The clinical templates, the search cards and the expertise section route are served from the
 * add-on (UAMS-Web/aether-clinical#8).
 *
 * The templates keep their names, so the collections' own `template` settings and the host's
 * layout keep resolving them, and a copy a host keeps in its own `resources/views` wins.
 *
 * @command  vendor/bin/pest tests/Integration/ClinicalViewsTest.php
 */

/**
 * The view names the add-on serves, read from its files.
 *
 * @return list<string> Names in Laravel's dotted form, such as `clinical_expertise.index`.
 */
function servedViewNames(): array
{
    $root = dirname(__DIR__, 2).'/resources/views';
    $names = [];
    foreach (glob($root.'/*/*.antlers.html') ?: [] as $file) {
        $names[] = basename(dirname($file)).'.'.basename($file, '.antlers.html');
    }

    sort($names);

    return $names;
}

it('serves the 35 clinical templates under their own names', function (): void {
    $names = servedViewNames();

    expect($names)->toHaveCount(35)
        ->and(array_filter($names, fn (string $name): bool => ! View::exists($name)))->toBe([]);
});

it('serves the four search cards in the search namespace', function (string $card): void {
    expect(View::exists("aether-search::cards.{$card}"))->toBeTrue();
})->with(['_clinical_expertise', '_clinical_expertise_section', '_clinical_locations', '_clinical_resources']);

it('serves a template from the add-on when the host has no copy', function (): void {
    $path = View::getFinder()->find('clinical_expertise.index');

    expect(realpath($path))->toBe(realpath(dirname(__DIR__, 2).'/resources/views/clinical_expertise/index.antlers.html'));
});

it('lets a host copy of a template win', function (): void {
    // Make a host views directory holding a copy, and put it ahead of the add-on's location
    $host = sys_get_temp_dir().'/aether-clinical-host-'.uniqid('', true);
    mkdir($host.'/clinical_expertise', 0o777, true);
    file_put_contents($host.'/clinical_expertise/index.antlers.html', 'host copy');

    try {
        $finder = View::getFinder();
        if (! $finder instanceof FileViewFinder) {
            throw new LogicException('The view finder is not a file view finder.');
        }

        $finder->prependLocation($host);
        View::flushFinderCache();

        expect(realpath($finder->find('clinical_expertise.index')))->toBe(realpath($host.'/clinical_expertise/index.antlers.html'));
    } finally {
        @unlink($host.'/clinical_expertise/index.antlers.html');
        @rmdir($host.'/clinical_expertise');
        @rmdir($host);
    }
});

it('routes the expertise sections at the same URL pattern as before', function (): void {
    // Find the section route among the registered routes
    $found = null;
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->uri() === '{entry}/{section}' && $route->getActionName() === ClinicalExpertiseSectionController::class) {
            $found = $route;
        }
    }

    expect($found)->not->toBeNull()
        ->and($found?->methods())->toContain('GET')
        ->and($found?->gatherMiddleware())->toContain('statamic.web')
        ->and($found?->wheres['entry'] ?? null)->toBe('(?!api/).*')
        ->and($found?->wheres['section'] ?? null)->toBe(ClinicalExpertiseSectionResolver::routeConstraint());
});
