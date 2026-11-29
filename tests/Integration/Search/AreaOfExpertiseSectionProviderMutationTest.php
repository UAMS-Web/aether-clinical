<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionDocument;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionProvider;

covers(AreaOfExpertiseSectionProvider::class);

/**
 * The branches of {@see AreaOfExpertiseSectionProvider} that the content-backed
 * `AreaOfExpertiseSectionSearchTest` cannot reach: a malformed index key, an Area of
 * Expertise with no usable title, URL or locale, the collection filter on `provide()`, and
 * the guards that turn away an entry that is not searchable or has no string id (#875).
 *
 * Each Area of Expertise here is a Mockery `Entry`, and the section resolver is a mock bound
 * in the container, so a case can hand the provider exactly the shape it needs.
 *
 * @command  vendor/bin/pest tests/Integration/Search/AreaOfExpertiseSectionProviderMutationTest.php
 */

/**
 * Pad Pest's mutant-child timeout once per process under `--mutate`.
 */
beforeEach(function (): void {
    padMutateChildTimeout();
});

/**
 * Bind a resolver that reports `locations` as the only populated section, labeled
 * `Related Clinical Locations`, and return it.
 */
function bindAoeSectionResolver(): ClinicalExpertiseSectionResolver
{
    $resolver = Mockery::mock(ClinicalExpertiseSectionResolver::class);
    $resolver->shouldReceive('populatedSections')->andReturn(['locations']);
    $resolver->shouldReceive('resolve')->andReturnUsing(
        static fn (Entry $entry, string $section): ?array => $section === 'locations'
            ? ['section_label' => 'Related Clinical Locations']
            : null,
    );

    app()->instance(ClinicalExpertiseSectionResolver::class, $resolver);

    return $resolver;
}

/**
 * A published, searchable Area of Expertise entry with the given title, URL and locale.
 */
function mockAoeEntry(mixed $title = 'Cancer Care', mixed $url = '/cancer-care', mixed $locale = 'default'): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('status')->andReturn('published');
    $entry->shouldReceive('get')->with('searchable')->andReturn(null);
    $entry->shouldReceive('get')->with('title')->andReturn($title);
    $entry->shouldReceive('id')->andReturn('aoe-1');
    $entry->shouldReceive('url')->andReturn($url);
    $entry->shouldReceive('locale')->andReturn($locale);

    return $entry;
}

/**
 * The document the provider builds for the `locations` section of an entry.
 */
function aoeLocationsDocument(Entry $entry): AreaOfExpertiseSectionDocument
{
    $document = (new AreaOfExpertiseSectionProvider)->documentFor($entry, 'locations');

    expect($document)->toBeInstanceOf(AreaOfExpertiseSectionDocument::class);

    /** @var AreaOfExpertiseSectionDocument $document */
    return $document;
}

it('claims only its own section documents', function (): void {
    $provider = new AreaOfExpertiseSectionProvider;

    expect($provider->contains(new AreaOfExpertiseSectionDocument('aoe-1', 'locations', 'Title', '/url', 'default')))->toBeTrue()
        ->and($provider->contains(Mockery::mock(Entry::class)))->toBeFalse()
        ->and($provider->contains('clinical_expertise_section::aoe-1::locations'))->toBeFalse();
});

it('builds its index membership from the Areas of Expertise collection alone', function (): void {
    bindAoeSectionResolver();

    $query = Mockery::mock(EntryQueryBuilder::class);
    $query->shouldReceive('where')->once()->with('collection', 'clinical_expertise')->andReturnSelf();
    $query->shouldReceive('get')->once()->andReturn(EntryCollection::make([mockAoeEntry()]));
    EntryFacade::shouldReceive('query')->once()->andReturn($query);

    expect((new AreaOfExpertiseSectionProvider)->provide()->all())
        ->toBe(['clinical_expertise_section::aoe-1::locations']);
});

it('rebuilds nothing from a malformed key, without looking up an entry', function (string $key): void {
    bindAoeSectionResolver();
    EntryFacade::shouldReceive('find')->never();

    expect((new AreaOfExpertiseSectionProvider)->find([$key]))->toBeEmpty();
})->with([
    'no separator' => ['aoe-1'],
    'an empty entry id' => ['::locations'],
    'an empty section' => ['aoe-1::'],
    'a second separator' => ['aoe-1::locations::extra'],
]);

it('rebuilds the document for a well-formed key', function (): void {
    bindAoeSectionResolver();
    EntryFacade::shouldReceive('find')->once()->with('aoe-1')->andReturn(mockAoeEntry());

    expect((new AreaOfExpertiseSectionProvider)->find(['aoe-1::locations']))->toHaveCount(1);
});

it('titles a section with its trimmed Area of Expertise title, or the label alone', function (mixed $title, string $expected): void {
    bindAoeSectionResolver();

    expect(aoeLocationsDocument(mockAoeEntry(title: $title))->getSearchValue('title'))->toBe($expected);
})->with([
    'a padded title' => ['  Cancer Care  ', "Cancer Care \u{2014} Related Clinical Locations"],
    'a blank title' => ['   ', 'Related Clinical Locations'],
    'an empty title' => ['', 'Related Clinical Locations'],
    'no title' => [null, 'Related Clinical Locations'],
]);

it('appends the section to the Area of Expertise URL once', function (mixed $url, string $expected): void {
    bindAoeSectionResolver();

    expect(aoeLocationsDocument(mockAoeEntry(url: $url))->getSearchValue('url'))->toBe($expected);
})->with([
    'a plain URL' => ['/cancer-care', '/cancer-care/locations'],
    'a URL with a trailing slash' => ['/cancer-care/', '/cancer-care/locations'],
    'no URL' => [null, '/locations'],
]);

it('takes the site from the entry locale, or the default site without one', function (mixed $locale, string $expected): void {
    bindAoeSectionResolver();

    expect(aoeLocationsDocument(mockAoeEntry(locale: $locale))->getQueryableValue('site'))->toBe($expected);
})->with([
    'a locale' => ['french', 'french'],
    'an empty locale' => ['', 'default'],
    'no locale' => [null, 'default'],
]);

it('falls back to the handle of the default site, whatever it is named', function (): void {
    Site::setSites([
        'main' => ['name' => 'Main', 'url' => '/', 'locale' => 'en_US'],
    ]);
    bindAoeSectionResolver();

    expect(aoeLocationsDocument(mockAoeEntry(locale: ''))->getQueryableValue('site'))->toBe('main');
});

it('resolves its section resolver once and reuses it', function (): void {
    $builds = 0;
    app()->bind(function () use (&$builds): ClinicalExpertiseSectionResolver {
        $builds++;

        $resolver = Mockery::mock(ClinicalExpertiseSectionResolver::class);
        $resolver->shouldReceive('populatedSections')->andReturn(['locations']);
        $resolver->shouldReceive('resolve')->andReturn(['section_label' => 'Related Clinical Locations']);

        return $resolver;
    });

    $provider = new AreaOfExpertiseSectionProvider;
    $entry = mockAoeEntry();
    $provider->sectionReferencesFor($entry);
    $provider->documentFor($entry, 'locations');

    expect($builds)->toBe(1);
});

/**
 * An Area of Expertise entry with the given status, `searchable` toggle and id, and no
 * other stubs, so any read past the guards under test fails the case.
 */
function mockAoeGuardEntry(string $status, mixed $searchable, mixed $id): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('status')->andReturn($status);
    $entry->shouldReceive('get')->with('searchable')->andReturn($searchable);
    $entry->shouldReceive('id')->andReturn($id);

    return $entry;
}

/**
 * Bind a section resolver that must not be asked for anything.
 */
function bindUnusedAoeSectionResolver(): void
{
    $resolver = Mockery::mock(ClinicalExpertiseSectionResolver::class);
    $resolver->shouldReceive('populatedSections')->never();
    $resolver->shouldReceive('resolve')->never();

    app()->instance(ClinicalExpertiseSectionResolver::class, $resolver);
}

it('lists no section references for an entry without a string id, without asking the resolver', function (): void {
    bindUnusedAoeSectionResolver();

    expect((new AreaOfExpertiseSectionProvider)->sectionReferencesFor(mockAoeGuardEntry('published', null, null)))
        ->toBe([]);
});

it('builds no document for an entry that is not searchable, without asking the resolver', function (string $status, mixed $searchable): void {
    bindUnusedAoeSectionResolver();

    expect((new AreaOfExpertiseSectionProvider)->documentFor(mockAoeGuardEntry($status, $searchable, 'aoe-1'), 'locations'))
        ->toBeNull();
})->with([
    'a draft' => ['draft', null],
    'flagged out of search' => ['published', false],
]);

it('builds no document for a populated section of an entry without a string id', function (): void {
    bindAoeSectionResolver();

    expect((new AreaOfExpertiseSectionProvider)->documentFor(mockAoeGuardEntry('published', null, null), 'locations'))
        ->toBeNull();
});
