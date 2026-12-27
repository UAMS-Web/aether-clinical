<?php

declare(strict_types=1);

use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\EligibleProviderStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The Care Team section of the provider profile (UAMS-Web/uams-statamic#135).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderCareTeamTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder')->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.modifiers')->put('clinical_provider_eligible', EligibleProviderStandIn::class);
});

/**
 * A colleague as an augmented array.
 *
 * @param  array<string, mixed>  $data  Changes to the colleague.
 * @return array<string, mixed>
 */
function careTeamColleague(string $name, array $data = []): array
{
    return $data + [
        'eligible' => true,
        'url' => '/people/'.str($name)->slug(),
        'display_name_full_with_clinical_credentials' => ['text' => $name.', R.N.'],
        'display_name_short_with_prefix' => ['text' => $name],
        'clinical_locations' => [],
        'portrait' => null,
        'clinical_title' => null,
    ];
}

/**
 * Render the section for a provider with the given colleagues.
 *
 * @param  list<array<string, mixed>>  $colleagues
 * @param  array<string, mixed>  $page  The profile's own values.
 */
function renderCareTeam(array $colleagues, array $page = []): string
{
    return (string) Antlers::parse('{{ partial:people/provider/care_team }}', $page + ['related_providers' => $colleagues], true);
}

it('lists the colleagues as provider cards, in the entered order', function (): void {
    $html = renderCareTeam([careTeamColleague('Christine Chapel'), careTeamColleague('Alice Aldrin')]);

    expect($html)->toContain('id="provider-care-team"')
        ->and(substr_count($html, 'class="card provider-card"'))->toBe(2)
        ->and($html)->toContain('href="/people/christine-chapel"')
        ->and(strpos($html, 'Christine Chapel, R.N.'))->toBeLessThan((int) strpos($html, 'Alice Aldrin, R.N.'));
});

it('leaves out a colleague with no public clinical profile', function (): void {
    $html = renderCareTeam([careTeamColleague('Christine Chapel'), careTeamColleague('Alice Aldrin', ['eligible' => false])]);

    expect($html)->toContain('Christine Chapel')
        ->and($html)->not->toContain('Alice Aldrin');
});

it('renders no section when there is nobody to list', function (array $colleagues): void {
    /** @var list<array<string, mixed>> $colleagues */
    expect(trim(renderCareTeam($colleagues)))->toBe('');
})->with([
    'no colleagues' => [[]],
    'only a colleague with no public clinical profile' => [[careTeamColleague('Alice Aldrin', ['eligible' => false])]],
]);

it("does not show the profile's own title or portrait on a colleague's card", function (): void {
    $html = renderCareTeam([careTeamColleague('Christine Chapel')], [
        'clinical_title' => 'Ship Surgeon',
        'portrait' => ['url' => '/assets/mccoy.jpg'],
    ]);

    expect($html)->toContain('Christine Chapel')
        ->and($html)->not->toContain('Ship Surgeon')
        ->and($html)->not->toContain('mccoy.jpg');
});

it('is part of the provider profile', function (): void {
    $html = (string) Antlers::parse('{{ partial:people/provider/profile }}', [
        'title' => 'Leonard McCoy',
        'related_providers' => [careTeamColleague('Christine Chapel')],
    ], true);

    expect($html)->toContain('id="provider-care-team"');
});
