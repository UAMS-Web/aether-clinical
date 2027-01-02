<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as StatamicAssetContainer;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * A list of related entries works out only the fields it prints (UAMS-Web/aether-clinical#609).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ListedEntriesFieldsTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    // The location card reads its picture field, which asks for the container
    config()->set('filesystems.disks.listed-entries', ['driver' => 'local', 'root' => sys_get_temp_dir().'/aether-clinical-listed-entries-'.getmypid(), 'url' => '/images']);
    $images = mustBe(StatamicAssetContainer::class, AssetContainer::make('images'), 'the asset container');
    $images->disk('listed-entries');
    $images->save();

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

it('does not work out a field the list never prints', function (string $field, string $collection): void {
    /** @var Statamic\Entries\Collection $made */
    $made = Collection::make($collection);
    $made->save();

    $worked = 0;
    Collection::computed($collection, 'never_printed', function () use (&$worked): string {
        $worked++;

        return 'unused';
    });

    $entry = mustBe(StatamicEntry::class, Entry::make(), 'the listed entry');
    $entry->collection($collection);
    $entry->id('open-place');
    $entry->slug('open-place');
    $entry->data(['title' => 'Open Place']);
    $entry->save();

    $html = (string) Antlers::parse('{{ partial:clinical_expertise/related }}', [$field => [Entry::find('open-place')]], true);

    expect($html)->toContain('Open Place')
        ->and($worked)->toBe(0);
})->with([
    'locations' => ['clinical_locations', 'clinical_locations'],
    'areas of expertise' => ['clinical_expertise_related', 'clinical_expertise'],
    'news' => ['related_news', 'posts'],
]);
