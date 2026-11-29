<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use UAMSWeb\Aether\Clinical\Lenses\Gates\ClinicalProviderLensGate;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;

covers(ServiceProvider::class);

/**
 * What installing this add-on registers for the provider layer: the `provider` lens with the people
 * add-on's lens registry, and the four Find-a-Doc blocks with the page builder's registry
 * (UAMS-Web/aether-clinical#9).
 *
 * @command  vendor/bin/pest tests/Integration/ProviderLayerRegistrationTest.php
 */

/**
 * The fieldset each block handle is registered with.
 *
 * @return array<string, string> Fieldset reference by block handle.
 */
function registeredBlockFieldsets(BlockRegistry $registry): array
{
    $entries = new ReflectionProperty($registry, 'entries')->getValue($registry);
    $blocks = is_array($entries) ? ($entries[BlockRegistry::BLOCK] ?? []) : [];

    $fieldsets = [];
    foreach (is_array($blocks) ? $blocks : [] as $handle => $entry) {
        $fieldsets[(string) $handle] = is_array($entry) && is_string($entry['fieldset'] ?? null) ? $entry['fieldset'] : '';
    }

    return $fieldsets;
}

function clinicalServiceProvider(): ServiceProvider
{
    return new ServiceProvider(app());
}

it('registers the provider lens with the people lens registry', function (): void {
    $lens = app(PeopleLensRegistry::class)->get('provider');

    expect($lens)->not->toBeNull()
        ->and($lens?->template)->toBe('people/provider/show')
        ->and($lens?->gate)->toBe(ClinicalProviderLensGate::class)
        ->and($lens?->route)->toBe('provider/{slug}')
        ->and($lens?->sites)->toBe(['health']);
});

it('takes the provider lens from this add-on rather than from the people config', function (): void {
    // The people config carries no `provider` entry here, so only this add-on's registration can supply the lens;
    // a people registry nothing has registered into, as in a host without this add-on, has none either
    expect(config('people_lenses.lenses.provider'))->toBeNull()
        ->and(app(PeopleLensRegistry::class)->get('provider'))->not->toBeNull()
        ->and(new PeopleLensRegistry()->get('provider'))->toBeNull();
});

it('registers the four Find-a-Doc blocks under this add-on, in the host order', function (): void {
    $registry = new BlockRegistry;
    clinicalServiceProvider()->registerBlocksWith($registry);

    expect(registeredBlockFieldsets($registry))->toBe([
        'uamsweb_block_fad_expertise' => 'aether-clinical::uamsweb_block_fad_expertise',
        'uamsweb_block_fad_clinical_resources' => 'aether-clinical::uamsweb_block_fad_clinical_resources',
        'uamsweb_block_fad_locations' => 'aether-clinical::uamsweb_block_fad_locations',
        'uamsweb_block_fad_providers' => 'aether-clinical::uamsweb_block_fad_providers',
    ]);
});

it('registers the blocks in the uams_health group with the order, icon and text the host gave them', function (): void {
    $registry = new BlockRegistry;
    clinicalServiceProvider()->registerBlocksWith($registry);

    $group = $registry->grouped(BlockRegistry::BLOCK)['uams_health'] ?? [];
    $sets = is_array($group['sets'] ?? null) ? $group['sets'] : [];
    $providers = is_array($sets['uamsweb_block_fad_providers'] ?? null) ? $sets['uamsweb_block_fad_providers'] : [];

    expect(array_keys($sets))->toBe([
        'uamsweb_block_fad_expertise',
        'uamsweb_block_fad_clinical_resources',
        'uamsweb_block_fad_locations',
        'uamsweb_block_fad_providers',
    ])
        ->and($providers['display'] ?? null)->toBe('Providers')
        ->and($providers['instructions'] ?? null)->toBe('Filtered list of providers')
        ->and($providers['icon'] ?? null)->toBe('user-avatar');
});

it('leaves a block another add-on already holds, and registers the rest', function (): void {
    // A people release that still carries the provider layer registers the providers block first
    $registry = new BlockRegistry;
    $registry->registerBlock('uamsweb_block_fad_providers', 'aether-people::uamsweb_block_fad_providers', ['group' => 'uams_health']);

    clinicalServiceProvider()->registerBlocksWith($registry);

    expect(registeredBlockFieldsets($registry)['uamsweb_block_fad_providers'])->toBe('aether-people::uamsweb_block_fad_providers')
        ->and(array_keys(registeredBlockFieldsets($registry)))->toHaveCount(4);
});

it('serves the provider fieldset it registers', function (): void {
    expect(Fieldset::find('aether-clinical::uamsweb_block_fad_providers'))->not->toBeNull();
});
