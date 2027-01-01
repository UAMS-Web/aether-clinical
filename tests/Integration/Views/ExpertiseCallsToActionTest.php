<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\PassThroughStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * An area of expertise prints its own call to action bars after its text, and the "Make an
 * Appointment" band at the end whether or not it has bars (UAMS-Web/aether-clinical#544).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ExpertiseCallsToActionTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('clinical_provider_eligible', PassThroughStandIn::class);
});

/**
 * The parts of an area of expertise page this test looks at, in the order they print.
 *
 * @param  array<string, mixed>  $page
 * @return list<string>
 */
function areaCallsToAction(array $page): array
{
    $source = (string) file_get_contents(servedResourcePath('views/clinical_expertise/show.antlers.html'));
    // Mark where the "On this page" links stand
    $source = str_replace('{{ jump_links }}', '[links]{{ jump_links }}', $source);

    $html = (string) Antlers::parse($source, $page + ['title' => 'Heart Care', 'url' => '/expertise/heart'], true);
    preg_match_all('/\[host:layout\/article\]|\[links\]|\[call to action:[^\]]*\]|id="(?:related-expertise|appointment-info)"/', $html, $parts);

    return $parts[0];
}

it('prints the bars of an area after its text and the band at the end', function (): void {
    expect(areaCallsToAction([
        'cta' => [['block_heading' => 'First'], ['block_heading' => 'Second']],
        'clinical_expertise_related' => [['title' => 'Vein Care', 'url' => '/expertise/vein']],
    ]))->toBe([
        '[host:layout/article]', '[call to action:First]', '[call to action:Second]', '[links]', 'id="related-expertise"', 'id="appointment-info"',
    ]);
});

it('prints only the band for an area without bars', function (): void {
    expect(areaCallsToAction(['cta' => null]))->toBe(['[host:layout/article]', '[links]', 'id="appointment-info"']);
});

it('prints no bar for an area without bars under a parent with bars', function (): void {
    $parent = ['title' => 'Medicine', 'cta' => [['block_heading' => 'Parent']]];

    expect(areaCallsToAction(['cta' => null, 'parent' => $parent]))->toBe(['[host:layout/article]', '[links]', 'id="appointment-info"']);
});

it('prints the band when an entry still stores the removed switch', function (): void {
    expect(areaCallsToAction(['cta' => [['block_heading' => 'First']], 'cta_inherit_disabled' => true]))
        ->toBe(['[host:layout/article]', '[call to action:First]', '[links]', 'id="appointment-info"']);
});
