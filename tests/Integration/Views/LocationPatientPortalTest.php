<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/*
|--------------------------------------------------------------------------
| The patient portal of a location profile (UAMS-Web/uams-statamic#92)
|--------------------------------------------------------------------------
|
| Every location profile shows its portal before the related lists, as WordPress does
| (UAMS-Web/aether-clinical#630). A location without a portal, or with the `_none` term, shows no section.
|
| @command vendor/bin/pest tests/Integration/Views/LocationPatientPortalTest.php
*/

beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);

    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }
});

/**
 * The location profile, rendered with the given portal and one related area of expertise.
 *
 * @param  array<string, mixed>|null  $portal
 */
function renderLocationWithPortal(?array $portal): string
{
    return (string) Antlers::parse('{{ partial:clinical_locations/show }}', [
        'title' => 'Heart Clinic',
        'about' => '<p>About the clinic.</p>',
        'expertise' => [['title' => 'Cardiology', 'url' => '/expertise/cardiology']],
        'portals' => $portal,
    ], true);
}

it('shows the portal after the location text and before the related lists', function (): void {
    $html = renderLocationWithPortal([
        'title' => 'Enterprise MyChart',
        'slug' => 'enterprise-mychart',
        'official_website' => 'https://mychart.example.test/',
        'link_text' => 'Log in to MyChart',
        'content' => '<p>See your test results.</p>',
    ]);

    expect($html)
        ->toContain('<h2 data-jump-link="Patient Portal">Enterprise MyChart</h2>')
        ->toContain('<p>See your test results.</p>')
        ->toContain('href="https://mychart.example.test/"')
        ->toContain('>Log in to MyChart</a>')
        ->and(strpos($html, 'id="portal-info"'))
        ->toBeGreaterThan((int) strpos($html, 'id="description"'))
        ->toBeLessThan((int) strpos($html, '/expertise/cardiology'));

    // Both earlier sections are on the page, so the order above compares real positions
    expect($html)->toContain('id="description"')->toContain('/expertise/cardiology');
});

it('names the portal in the link when it has no link text', function (): void {
    expect(renderLocationWithPortal([
        'title' => 'Enterprise MyChart',
        'slug' => 'enterprise-mychart',
        'official_website' => 'https://mychart.example.test/',
    ]))->toContain('>Log in to Enterprise MyChart</a>')->not->toContain('text-container');
});

it('shows no link for a portal without an address', function (): void {
    expect(renderLocationWithPortal(['title' => 'Enterprise MyChart', 'slug' => 'enterprise-mychart']))
        ->toContain('id="portal-info"')
        ->not->toContain('btn-white');
});

it('shows no portal section without a portal', function (?array $portal): void {
    /** @var array<string, mixed>|null $portal */
    expect(renderLocationWithPortal($portal))
        ->toContain('/expertise/cardiology')
        ->not->toContain('portal-info')
        ->not->toContain('Patient Portal');
})->with([
    'no portal chosen' => [null],
    'the None portal' => [['title' => 'None', 'slug' => '_none']],
]);

it('escapes the portal name and link text, and refuses a script address', function (): void {
    $html = renderLocationWithPortal([
        'title' => 'Spock & "Bones"',
        'slug' => 'spock-and-bones',
        'official_website' => 'javascript:alert(1)',
        'link_text' => 'Log in "now" <script>alert(1)</script>',
    ]);

    expect($html)
        ->toContain('Spock &amp; &quot;Bones&quot;</h2>')
        ->toContain('Log in &quot;now&quot; alert(1)</a>')
        ->not->toContain('javascript:')
        ->not->toContain('<script>alert(1)');
});
