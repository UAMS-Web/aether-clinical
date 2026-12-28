<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The "Related News" list on an area of expertise page (UAMS-Web/uams-statamic#57), over a stand-in
 * for the host's `related_list` partial that prints the heading and link text it is given.
 *
 * @command  vendor/bin/pest tests/Integration/Views/RelatedNewsListTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsLabeled');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

/**
 * Render the area page's related lists.
 *
 * @param  array<string, mixed>  $context
 */
function relatedNewsHtml(array $context): string
{
    return (string) Antlers::parse('{{ partial:clinical_expertise/related }}', $context, true);
}

it('lists the news in the order given, with its heading and jump link, when nothing else is related', function (): void {
    $html = relatedNewsHtml(['related_news' => [
        ['title' => 'Second Story', 'url' => '/second'],
        ['title' => 'First Story', 'url' => '/first'],
    ]]);

    expect($html)->toContain('[Related News|News|<a href="/second">Second Story</a><a href="/first">First Story</a>]');
});

it('renders nothing when there is no news and nothing else is related', function (array $context): void {
    /** @var array<string, mixed> $context */
    expect(trim(relatedNewsHtml($context)))->toBe('');
})->with([
    'no post names the area' => [['related_news' => []]],
    'no add-on supplies the value' => [[]],
]);
