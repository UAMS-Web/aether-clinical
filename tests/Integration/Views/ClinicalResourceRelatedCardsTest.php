<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;

/**
 * Each related card of a clinical resource page shows its own values and none of the page's.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ClinicalResourceRelatedCardsTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');

    foreach (['clinical_expertise', 'clinical_locations', 'clinical_resources'] as $handle) {
        CollectionFacade::make($handle)->routes('/'.$handle.'/{slug}')->save();
    }
});

/**
 * The related section of a resource page whose own excerpt and introduction are "Page text".
 */
function relatedCardsHtml(string $collection): string
{
    return str_replace('&nbsp;', ' ', (string) Antlers::parse('{{ partial:clinical_resources/related }}', [
        $collection => Entry::query()->where('collection', $collection),
        'excerpt' => 'Page text',
        'intro' => 'Page text',
    ], true));
}

it("shows each card its own description and none of the page's", function (string $collection, string $field): void {
    foreach (['first' => [$field => 'Own description'], 'second' => []] as $slug => $data) {
        Entry::make()->collection($collection)->id($slug)->slug($slug)->published(true)
            ->data(['title' => 'Title '.$slug, ...$data])->saveQuietly();
    }

    $html = relatedCardsHtml($collection);

    expect($html)->toContain('Title first')
        ->toContain('Title second')
        ->toContain('Own description')
        ->not->toContain('Page text')
        ->and(substr_count($html, 'Own description'))->toBe(1);
})->with([
    'areas of expertise' => ['clinical_expertise', 'excerpt'],
    'related resources' => ['clinical_resources', 'intro'],
]);

it("names a location card from its own fields, never the page's", function (): void {
    foreach (['first' => ['generic_name' => 'Own name'], 'second' => []] as $slug => $data) {
        Entry::make()->collection('clinical_locations')->id($slug)->slug($slug)->published(true)
            ->data(['title' => 'Title '.$slug, ...$data])->saveQuietly();
    }

    $html = (string) Antlers::parse('{{ partial:clinical_resources/related }}', [
        'clinical_locations' => Entry::query()->where('collection', 'clinical_locations'),
        'generic_name' => 'Page text',
    ], true);

    expect($html)->toContain('Own name')
        ->toContain('Title second')
        ->not->toContain('Page text');
});
