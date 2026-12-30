<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/**
 * The provider spotlight's two headings meant for screen readers only carry the class the host
 * site's stylesheet hides (UAMS-Web/aether-clinical#390).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderSpotlightHeadingsTest.php
 */
it('hides the section headings from view and keeps them naming their sections', function (string $id, string $text): void {
    $html = (string) Antlers::parse('{{ partial:clinical_resources/provider_spotlight }}', [], true);

    expect($html)->toContain('<h2 id="'.$id.'" class="sr-only">'.$text.'</h2>')
        ->and($html)->toContain('aria-labelledby="'.$id.'"')
        ->and($html)->not->toContain('visually-hidden');
})->with([
    'description' => ['spotlight-description-heading', 'Description'],
    'questions and answers' => ['spotlight-qa-heading', 'Questions and Answers'],
]);
