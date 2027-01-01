<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/**
 * The provider lists on area of expertise pages name each person by their display name, never by
 * the entry's sorting title (UAMS-Web/aether-clinical#491).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderListNamesTest.php
 */
const LISTED_TITLE = 'McCoy, Leonard (Bones)';

it('leaves a provider with no display name out of the providers section', function (): void {
    $source = (string) file_get_contents(servedResourcePath('views/clinical_expertise/section.antlers.html'));
    $start = (int) strpos($source, '<ul class="aoe-section-list aoe-section-providers">');
    $list = substr($source, $start, (int) strpos($source, '</ul>', $start) - $start);

    $html = (string) Antlers::parse($list, ['eligible_providers' => [['title' => LISTED_TITLE, 'url' => '/provider/mccoy']]], true);

    expect($html)->not->toContain('<li')->not->toContain('Bones');
});

it('names each provider by display name in the providers section of an area', function (): void {
    $source = (string) file_get_contents(servedResourcePath('views/clinical_expertise/section.antlers.html'));
    $start = (int) strpos($source, '<ul class="aoe-section-list aoe-section-providers">');
    $list = substr($source, $start, (int) strpos($source, '</ul>', $start) - $start);

    $html = (string) Antlers::parse($list, ['eligible_providers' => [[
        'title' => LISTED_TITLE,
        'url' => '/provider/mccoy',
        'display_name_full_with_clinical_credentials' => ['text' => 'Leonard McCoy, M.D.'],
    ]]], true);

    expect($html)->toContain('>Leonard McCoy, M.D.</a>')
        ->toContain('data-name="leonard mccoy, m.d."')
        ->not->toContain('Bones')
        ->not->toContain('bones');
});
