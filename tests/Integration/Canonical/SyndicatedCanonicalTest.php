<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\Canonical\SyndicatedSourceResolver;
use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;

/**
 * A syndicated clinical resource's canonical URL (UAMS-Web/aether-clinical#304).
 *
 * @command  vendor/bin/pest tests/Integration/Canonical/SyndicatedCanonicalTest.php
 */
it('registers the syndicated source rule with the canonical resolver when the add-on boots', function (): void {
    $context = [
        'syndication_query' => true,
        'syndication_url' => 'https://source.example.org/article',
        'permalink' => 'https://site.example.org/resources/article',
    ];

    expect(app(CanonicalUrl::class)->resolve($context))->toBe('https://source.example.org/article');
});

it('gives the syndication URL when the toggle is on and the URL is set', function (): void {
    $url = (new SyndicatedSourceResolver)->resolve([
        'syndication_query' => true,
        'syndication_url' => 'https://source.example.org/article',
    ]);

    expect($url)->toBe('https://source.example.org/article');
});

it('falls through to the next source when the toggle is off or the URL is not a usable string', function (array $context): void {
    expect((new SyndicatedSourceResolver)->resolve($context))->toBeNull();
})->with([
    'toggle off' => [['syndication_query' => false, 'syndication_url' => 'https://source.example.org/article']],
    'toggle absent' => [['syndication_url' => 'https://source.example.org/article']],
    'url empty' => [['syndication_query' => true, 'syndication_url' => '']],
    'url blank' => [['syndication_query' => true, 'syndication_url' => '   ']],
    'url absent' => [['syndication_query' => true]],
    'url not a string' => [['syndication_query' => true, 'syndication_url' => ['https://source.example.org/article']]],
]);

it('lets a stored canonical override win over the syndication URL', function (): void {
    $context = [
        'robots_canonical_meta' => 'https://override.example.org/page',
        'syndication_query' => true,
        'syndication_url' => 'https://source.example.org/article',
    ];

    expect(app(CanonicalUrl::class)->resolve($context))->toBe('https://override.example.org/page');
});

it('leaves a resource with the toggle off on its own permalink', function (): void {
    $context = [
        'syndication_query' => false,
        'syndication_url' => 'https://source.example.org/article',
        'permalink' => 'https://site.example.org/resources/article',
    ];

    expect(app(CanonicalUrl::class)->resolve($context))->toBe('https://site.example.org/resources/article');
});
