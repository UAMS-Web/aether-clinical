<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The provider card takes an optional class for its `div.card` (UAMS-Web/aether-people#179).
 *
 * The partial is rendered with and without the parameter, and the two `card-list-doctors` callers
 * are read for the argument they pass.
 *
 * @command  vendor/bin/pest tests/Integration/Views/FadProviderCardClassTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

/**
 * Render the provider card partial with the given arguments.
 *
 * @param  string  $arguments  Extra partial arguments, as written in a template.
 * @param  array<string, mixed>  $data  Fields of the provider, over the defaults.
 * @return string The rendered card.
 */
function renderProviderCard(string $arguments = '', array $data = []): string
{
    return (string) Antlers::parse(
        '{{ partial:page_builder/components/fad_provider_card '.$arguments.' }}',
        ['url' => '/people/jane-doe', 'clinical_locations' => [], ...$data],
        true,
    );
}

/**
 * A view file's text, with line endings normalized.
 *
 * @param  string  $path  Path relative to the package root.
 * @return string The file's contents.
 */
function providerCardCaller(string $path): string
{
    return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3).'/'.$path));
}

it('renders the card with a bare class attribute when no class is passed', function (): void {
    expect(renderProviderCard())->toContain('<div class="card">');
});

it('renders the card with a bare class attribute when the class is empty', function (): void {
    expect(renderProviderCard('card_class=""'))->toContain('<div class="card">');
});

it('adds the passed class after card and changes nothing else', function (): void {
    $without = renderProviderCard();
    $with = renderProviderCard('card_class="provider-card"');

    expect($with)->toContain('<div class="card provider-card">')
        ->and(str_replace(' provider-card', '', $with))->toBe($without);
});

it('keeps the facet attributes beside the class', function (): void {
    expect(renderProviderCard('fad_facet="true" card_class="provider-card"'))
        ->toContain('<div class="card provider-card" data-fad-card');
});

it('escapes the class so it cannot break out of the attribute', function (): void {
    $html = renderProviderCard('card_class=\'x" onclick="y\'');

    expect($html)->not->toContain('onclick="y"');
});

it('passes the class from the providers block, in both of its lists', function (): void {
    $block = providerCardCaller('resources/views/page_builder/_uamsweb_block_fad_providers.antlers.html');

    expect(substr_count($block, 'fad_provider_card fad_facet="true" hide_locations="true" card_class="provider-card"'))->toBe(1)
        ->and(substr_count($block, 'fad_provider_card hide_locations="true" card_class="provider-card"'))->toBe(1)
        ->and(substr_count($block, 'partial:page_builder/components/fad_provider_card'))->toBe(2);
});

it('lists no locations on a card that hides them, and does on the providers list page', function (): void {
    $render = static fn (string $arguments): string => (string) Antlers::parse(
        '{{ partial:page_builder/components/fad_provider_card '.$arguments.' }}',
        ['url' => '/people/jane-doe', 'clinical_locations' => [['title' => 'East Clinic']]],
        true,
    );

    expect($render(''))->toContain('<ul class="card-locations">')->toContain('East Clinic')
        ->and($render('hide_locations="true"'))->not->toContain('card-locations')->not->toContain('East Clinic');

    // The shared card list hides them only where its caller asks; the block on a page passes it in both lists
    expect(providerCardCaller('resources/views/find_a_doc/_provider_cards.antlers.html'))
        ->toContain('partial:page_builder/components/fad_provider_card')
        ->not->toContain('hide_locations="true"')
        ->and(substr_count(providerCardCaller('resources/views/page_builder/_uamsweb_block_fad_providers.antlers.html'), 'hide_locations="true"'))->toBe(2);
});

it('names the profile link with the full name and credentials', function (): void {
    expect(renderProviderCard('', [
        'display_name_short_with_prefix' => ['text' => 'Dr. Kirk'],
        'display_name_full_with_clinical_credentials' => ['text' => 'James T. Kirk, M.D.'],
    ]))->toMatch('#<a href="/people/jane-doe"[^>]*\saria-label="View profile for James T\. Kirk, M\.D\."\s[^>]*>View Profile</a>#');
});
