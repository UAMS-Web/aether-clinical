<?php

declare(strict_types=1);

use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Fields\Blueprint as BlueprintInstance;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseComputedFieldsService;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;

/**
 * The setting that switches the section pages of areas of expertise on and off, and the path a
 * site's URL carries (UAMS-Web/aether-clinical#590).
 *
 * @command  vendor/bin/pest tests/Integration/ExpertiseSectionPagesSettingTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    Site::setSites(['default' => ['name' => 'Health', 'url' => 'http://localhost/health', 'locale' => 'en_US']]);
    $blueprint = mustBe(BlueprintInstance::class, Blueprint::make('clinical_expertise'), 'the blueprint');
    $blueprint->setNamespace('collections.clinical_expertise');
    $blueprint->save();

    $collection = mustBe(CollectionInstance::class, Collection::make('clinical_expertise'), 'the collection');
    $collection->routes('/expertise/{slug}');
    $collection->save();

    $area = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $area->collection('clinical_expertise');
    $area->blueprint('clinical_expertise');
    $area->id('area');
    $area->slug('heart');
    $area->published(true);
    $area->data(['title' => 'Heart', 'clinical_providers' => ['someone']]);
    $area->save();
});

function sectionArea(): EntryInstance
{
    return mustBe(EntryInstance::class, Entry::find('area'), 'the area');
}

it('is off unless a site switches it on', function (): void {
    expect(mustBeArray(require dirname(__DIR__, 2).'/config/aether-clinical.php', 'the config')['expertise_section_pages'])->toBeFalse();
});

it('gives no area a section, a section page or a section menu when off', function (): void {
    config()->set('aether-clinical.expertise_section_pages', false);
    $resolver = app(ClinicalExpertiseSectionResolver::class);

    expect($resolver->populatedSections(sectionArea()))->toBe([])
        ->and($resolver->resolve(sectionArea(), 'providers'))->toBeNull()
        ->and(app(ClinicalExpertiseComputedFieldsService::class)->resolveSectionNav(sectionArea()))->toBe([]);
});

it('gives an area its sections when on', function (): void {
    config()->set('aether-clinical.expertise_section_pages', true);
    $resolver = app(ClinicalExpertiseSectionResolver::class);

    expect($resolver->populatedSections(sectionArea()))->toBe(['providers'])
        ->and($resolver->resolve(sectionArea(), 'providers'))->not->toBeNull()
        ->and(app(ClinicalExpertiseComputedFieldsService::class)->resolveSectionNav(sectionArea()))->toHaveCount(2);
});

it('sends the full resources list to the section page when on, and to the filtered list when off', function (bool $on, string $href): void {
    config()->set('aether-clinical.expertise_section_pages', $on);
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/clinical_expertise/_related.antlers.html');
    $start = (int) strpos($source, '{{ $has_section_pages');
    $template = substr($source, $start, (int) strpos($source, "\n{{", (int) strpos($source, '{{ if $has_section_pages', $start)) - $start);

    $html = (string) Antlers::parse($template.'|{{ $more_url }}|', ['url' => '/health/expertise/heart', 'area_resources_url' => '/health/resources?expertise=heart'], true);

    expect($html)->toContain('|'.$href.'|');
})->with([[false, '/health/resources?expertise=heart'], [true, '/health/expertise/heart/resources']]);

it('finds an area on a site whose address has a path', function (string $path): void {
    expect(app(ClinicalExpertiseSectionResolver::class)->find($path, 'default')?->id())->toBe('area');
})->with(['health/expertise/heart', '/expertise/heart']);

it('does not strip a word that only begins like the site path', function (): void {
    expect(app(ClinicalExpertiseSectionResolver::class)->find('healthy/expertise/heart', 'default'))->toBeNull();
});
