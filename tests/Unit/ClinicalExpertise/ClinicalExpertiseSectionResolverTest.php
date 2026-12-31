<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Facade;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Contracts\Entries\EntryRepository;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Value;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;

uses(MockeryPHPUnitIntegration::class);

// No application is booted here, so nothing else resets a facade a test swaps for a mock.
afterEach(function (): void {
    Facade::clearResolvedInstances();
});

/**
 * @covers \UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver
 *
 * The routed-section resolver is the 404 gate + section map for UAMS-Web/uams-statamic-archive#1058's
 * `/{entry}/{section}` virtual subpages. These tests pin the section enum (which
 * also constrains the route), the blueprint guard, and the populated-vs-empty
 * decision, using a mocked Entry so no Stache is required. The structure-children
 * branch is driven through the protected `hasPublishedExpertiseChildren` seam.
 *
 * Mutation: 100% on UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver (87 mutants, all tested; Windows, #885).
 *
 * @command  vendor/bin/pest tests/Unit/ClinicalExpertise/ClinicalExpertiseSectionResolverTest.php
 */

/**
 * Require a resolved section payload, failing the test with a clear message when the resolver returned none.
 *
 * @param  array<string, mixed>|null  $payload  What the resolver returned.
 * @param  string  $what  What the payload is, for the failure message.
 * @return array<string, mixed> The payload.
 */
function requireSectionPayload(?array $payload, string $what): array
{
    if ($payload === null) {
        throw new LogicException("The resolver returned no {$what}.");
    }

    return $payload;
}

/**
 * Build a mocked clinical_expertise-collection entry.
 *
 * @param  array<string, mixed>  $values  handle => stored value
 */
function fakeExpertiseEntry(string $blueprintHandle, array $values, ?string $id = 'aoe-1'): Entry
{
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->allows('handle')->andReturn($blueprintHandle);

    /** @var Entry&MockInterface $entry */
    $entry = Mockery::mock(Entry::class);
    $entry->allows('blueprint')->andReturn($blueprint);
    $entry->allows('id')->andReturn($id);
    $entry->allows('value')->andReturnUsing(fn (string $handle): mixed => $values[$handle] ?? null);
    // The augmented image is empty when the stored path names an asset that is gone
    $entry->allows('augmentedValue')->andReturnUsing(fn (string $handle): Value => new Value(($values[$handle] ?? null) === 'gone.jpg' ? null : 'augmented '.$handle));

    return $entry;
}

/**
 * A resolver whose structure-children check is forced, so the `specialties`
 * branch is testable without a live structure tree, and whose "Editors Only" entries are
 * the ids named.
 *
 * @param  list<string>  $editorsOnly
 */
function resolverWithChildren(bool $hasChildren, array $editorsOnly = []): ClinicalExpertiseSectionResolver
{
    return new class($hasChildren, $editorsOnly) extends ClinicalExpertiseSectionResolver
    {
        /**
         * @param  list<string>  $editorsOnly
         */
        public function __construct(private bool $hasChildren, private array $editorsOnly) {}

        protected function isEditorsOnly(string $id): bool
        {
            return \in_array($id, $this->editorsOnly, true);
        }

        protected function hasPublishedExpertiseChildren(Entry $entry): bool
        {
            return $this->hasChildren;
        }
    };
}

it('exposes the five routed section tokens in order', function (): void {
    expect(ClinicalExpertiseSectionResolver::tokens())
        ->toBe(['providers', 'locations', 'specialties', 'related', 'resources']);
});

it('single-sources the route constraint from the section tokens', function (): void {
    expect(ClinicalExpertiseSectionResolver::routeConstraint())
        ->toBe('providers|locations|specialties|related|resources');
});

it('recognizes known section tokens and rejects unknown ones', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;

    expect($resolver->isKnownSection('providers'))->toBeTrue();
    expect($resolver->isKnownSection('resources'))->toBeTrue();
    expect($resolver->isKnownSection('conditions'))->toBeFalse();
    expect($resolver->isKnownSection('overview'))->toBeFalse();
});

it('404s (null) when the entry is not a clinical_expertise entry', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;
    $entry = fakeExpertiseEntry('basic_page', ['clinical_providers' => ['p1']]);

    expect($resolver->resolve($entry, 'providers'))->toBeNull();
});

it('404s (null) for an unknown section token even on an AoE entry', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_providers' => ['p1']]);

    expect($resolver->resolve($entry, 'conditions'))->toBeNull();
});

it('404s (null) when a relationship section has no related items', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;

    expect($resolver->resolve(fakeExpertiseEntry('clinical_expertise', ['clinical_providers' => []]), 'providers'))->toBeNull();
    expect($resolver->resolve(fakeExpertiseEntry('clinical_expertise', ['clinical_locations' => null]), 'locations'))->toBeNull();
    expect($resolver->resolve(fakeExpertiseEntry('clinical_expertise', []), 'resources'))->toBeNull();
});

it('resolves a populated relationship section with its overrides and load id', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;
    $entry = fakeExpertiseEntry('clinical_expertise', [
        'clinical_providers' => ['p1', 'p2'],
        'clinical_providers_fpage_intro' => 'Meet the team.',
        'clinical_providers_fpage_excerpt' => 'Short desc.',
        'clinical_providers_fpage_excerpt_query' => true,
        'clinical_providers_fpage_featured_image' => 'img-1',
    ], id: 'cardiology');

    $payload = requireSectionPayload($resolver->resolve($entry, 'providers'), 'payload');

    expect($payload)->toMatchArray([
        'section' => 'providers',
        'section_label' => 'Related Clinical Providers',
        'source' => 'clinical_providers',
        'override_prefix' => 'clinical_providers',
        'is_children' => false,
        'load' => 'cardiology',
        'section_intro' => 'Meet the team.',
        'section_excerpt' => 'Short desc.',
        'section_excerpt_query' => true,
        'section_featured_image' => 'img-1',
    ]);

    // Strict identity so a swapped/dropped override-field concat (which yields a
    // null value) cannot pass under toMatchArray's loose comparison.
    expect($payload['section_label'])->toBe('Related Clinical Providers');
    expect($payload['section_intro'])->toBe('Meet the team.');
    expect($payload['section_excerpt'])->toBe('Short desc.');
    expect($payload['section_excerpt_query'])->toBe(true);
    expect($payload['section_featured_image'])->toBe('img-1');
});

it('returns an empty load when the entry has no string id', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_providers' => ['p1']], id: null);

    $payload = $resolver->resolve($entry, 'providers');

    $payload = requireSectionPayload($payload, 'payload');

    expect($payload['load'])->toBe('');
});

it('404s a relationship section whose value is an empty string', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_resources' => '']);

    expect($resolver->resolve($entry, 'resources'))->toBeNull();
});

it('reads the descendant-prefixed overrides for the structure-children section', function (): void {
    $resolver = resolverWithChildren(true);
    $entry = fakeExpertiseEntry('clinical_expertise', [
        'clinical_expertise_descendant_fpage_intro' => 'Sub-specialties.',
    ]);

    $payload = $resolver->resolve($entry, 'specialties');

    $payload = requireSectionPayload($payload, 'payload');

    expect($payload['source'])->toBe('@children');
    expect($payload['is_children'])->toBeTrue();
    expect($payload['override_prefix'])->toBe('clinical_expertise_descendant');
    expect($payload['section_label'])->toBe('Sub-specialties');
    expect($payload['section_intro'])->toBe('Sub-specialties.');
});

it('resolves each relationship section with its own label and override prefix', function (string $section, string $source, string $label): void {
    $entry = fakeExpertiseEntry('clinical_expertise', [
        $source => ['item-1'],
        $source.'_fpage_intro' => 'Intro for '.$section,
    ]);

    $payload = requireSectionPayload((resolverWithChildren(false))->resolve($entry, $section), 'payload');

    expect($payload['section_label'])->toBe($label)
        ->and($payload['source'])->toBe($source)
        ->and($payload['override_prefix'])->toBe($source)
        ->and($payload['section_intro'])->toBe('Intro for '.$section);
})->with([
    'locations' => ['locations', 'clinical_locations', 'Related Clinical Locations'],
    'related' => ['related', 'clinical_expertise_related', 'Related Areas of Expertise'],
    'resources' => ['resources', 'clinical_resources', 'Related Clinical Resources'],
]);

/**
 * Swap the Entry facade's repository for one whose query expects exactly the published-children
 * filter on the given parent id, and answers with the given count.
 *
 * `swap()` rather than `shouldReceive()`: the latter resolves the facade's current root to pick
 * the mock class, and in a worker an earlier booted test has left a container that can no
 * longer build the repository, so it throws `BindingResolutionException` depending on test order.
 */
function expectPublishedChildrenQuery(string $parentId, int $count): void
{
    $query = Mockery::mock(EntryQueryBuilder::class);
    $query->expects('where')->with('collection', 'clinical_expertise')->andReturnSelf();
    $query->expects('where')->with('parent', $parentId)->andReturnSelf();
    $query->expects('where')->with('blueprint', 'clinical_expertise')->andReturnSelf();
    $query->expects('where')->with('hide_from_parent_list', '!=', true)->andReturnSelf();
    $query->expects('whereStatus')->with('published')->andReturnSelf();
    $query->expects('count')->andReturn($count);

    $repository = Mockery::mock(EntryRepository::class);
    $repository->expects('query')->andReturn($query);

    EntryFacade::swap($repository);
}

it('counts published clinical_expertise children of the entry for the specialties section', function (int $count, bool $populated): void {
    expectPublishedChildrenQuery('aoe-1', $count);

    $sections = (new ClinicalExpertiseSectionResolver)->populatedSections(fakeExpertiseEntry('clinical_expertise', []));

    expect(in_array('specialties', $sections, true))->toBe($populated);
})->with([
    'no children' => [0, false],
    'one child' => [1, true],
    'several children' => [3, true],
]);

it('treats an entry with no string id as having no children, without querying', function (): void {
    $repository = Mockery::mock(EntryRepository::class);
    $repository->shouldNotReceive('query');
    EntryFacade::swap($repository);

    expect((new ClinicalExpertiseSectionResolver)->resolve(fakeExpertiseEntry('clinical_expertise', [], id: null), 'specialties'))
        ->toBeNull();
});

it('404s the specialties section when the entry has no published expertise children', function (): void {
    $resolver = resolverWithChildren(false);
    $entry = fakeExpertiseEntry('clinical_expertise', []);

    expect($resolver->resolve($entry, 'specialties'))->toBeNull();
});

it('treats a single non-array relationship value as populated', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_resources' => 'r1']);

    expect($resolver->resolve($entry, 'resources'))->not->toBeNull();
});

it('lists only the populated relationship section tokens, in order', function (): void {
    // No published children (specialties excluded); providers + resources populated.
    $resolver = resolverWithChildren(false);
    $entry = fakeExpertiseEntry('clinical_expertise', [
        'clinical_providers' => ['p1'],
        'clinical_resources' => ['r1'],
    ]);

    expect($resolver->populatedSections($entry))->toBe(['providers', 'resources']);
});

it('includes the specialties token when the AoE has published children', function (): void {
    $resolver = resolverWithChildren(true);
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_providers' => ['p1']]);

    expect($resolver->populatedSections($entry))->toBe(['providers', 'specialties']);
});

it('lists no populated sections for a non-AoE entry', function (): void {
    $resolver = resolverWithChildren(false);
    $entry = fakeExpertiseEntry('basic_page', ['clinical_providers' => ['p1']]);

    expect($resolver->populatedSections($entry))->toBe([]);
});

it('treats a section whose related entries are all "Editors Only" as empty', function (string $section, string $source): void {
    $entry = fakeExpertiseEntry('clinical_expertise', [$source => ['staff-1', 'staff-2']]);
    $resolver = resolverWithChildren(false, ['staff-1', 'staff-2']);

    expect($resolver->resolve($entry, $section))->toBeNull()
        ->and($resolver->populatedSections($entry))->not->toContain($section);
})->with([
    'locations' => ['locations', 'clinical_locations'],
    'related areas' => ['related', 'clinical_expertise_related'],
]);

it('keeps a section that still has one listed entry', function (): void {
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_locations' => ['staff-1', 'open-1']]);

    expect(resolverWithChildren(false, ['staff-1'])->populatedSections($entry))->toContain('locations');
});

it('gives a section its own document title, naming the area and the section', function (mixed $title, string $expected): void {
    $entry = fakeExpertiseEntry('clinical_expertise', ['title' => $title, 'clinical_providers' => ['p1']]);
    $payload = requireSectionPayload((new ClinicalExpertiseSectionResolver)->resolve($entry, 'providers'), 'providers payload');

    expect($payload['document_title'])->toBe($expected)
        ->and($payload)->not->toHaveKeys(['title', 'excerpt', 'featured_image_16_9']);
})->with([
    'a titled area' => ['Heart Care', 'Heart Care: Related Clinical Providers'],
    'no title' => [null, 'Related Clinical Providers'],
    'an empty title' => ['', 'Related Clinical Providers'],
]);

it('takes the short description from the field the toggle names', function (array $values, ?string $expected): void {
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_providers' => ['p1']] + $values);
    $payload = requireSectionPayload((new ClinicalExpertiseSectionResolver)->resolve($entry, 'providers'), 'providers payload');

    expect($payload['excerpt'] ?? null)->toBe($expected);
})->with([
    'the short description' => [['clinical_providers_fpage_excerpt' => 'Short.', 'clinical_providers_fpage_intro' => 'Intro.'], 'Short.'],
    'the intro, when the toggle is on' => [['clinical_providers_fpage_excerpt_query' => true, 'clinical_providers_fpage_excerpt' => 'Short.', 'clinical_providers_fpage_intro' => 'Intro.'], 'Intro.'],
    'a toggle on with no intro, leaving the area description' => [['clinical_providers_fpage_excerpt_query' => true, 'clinical_providers_fpage_excerpt' => 'Short.'], null],
    'only spaces, leaving the area description' => [['clinical_providers_fpage_excerpt' => '  '], null],
]);

it('gives a section with its own image that image for the social tags', function (): void {
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_providers' => ['p1'], 'clinical_providers_fpage_featured_image' => 'own.jpg']);
    $payload = requireSectionPayload((new ClinicalExpertiseSectionResolver)->resolve($entry, 'providers'), 'providers payload');

    expect(mustBe(Value::class, $payload['featured_image_16_9'] ?? null, 'the image')->value())->toBe('augmented clinical_providers_fpage_featured_image');
});

it('leaves the area image in place when the section image is gone', function (): void {
    $entry = fakeExpertiseEntry('clinical_expertise', ['clinical_providers' => ['p1'], 'clinical_providers_fpage_featured_image' => 'gone.jpg']);
    $payload = requireSectionPayload((new ClinicalExpertiseSectionResolver)->resolve($entry, 'providers'), 'providers payload');

    expect($payload)->not->toHaveKey('featured_image_16_9');
});
