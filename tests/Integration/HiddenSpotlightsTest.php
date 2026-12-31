<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Statamic\Auth\File\User as FileUser;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\ResponseCreated;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Field;
use Statamic\Query\Scopes\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\StaticCaching\Invalidator;
use UAMSWeb\Aether\Clinical\Listeners\RefreshSpotlightsOfSavedProvider;
use UAMSWeb\Aether\Clinical\Listeners\ShowHiddenSpotlightNotice;
use UAMSWeb\Aether\Clinical\Modifiers\WithoutHiddenSpotlights;
use UAMSWeb\Aether\Clinical\Scopes\HideEditorsOnlySpotlights;
use UAMSWeb\Aether\Clinical\Scopes\HideEditorsOnlySpotlightSearchResults;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\Clinical\Support\ProviderEligibilityIndexRefresher;
use UAMSWeb\Aether\Clinical\Support\Spotlights\HiddenSpotlights;
use UAMSWeb\Aether\Search\Contracts\EntryVisibility;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusionRules;

/**
 * A Provider Spotlight whose featured provider is "Editors Only" is hidden from the public (#181).
 *
 * @command  vendor/bin/pest tests/Integration/HiddenSpotlightsTest.php
 */

/**
 * Save an entry without firing the add-on's save listeners.
 *
 * @param  array<string, mixed>  $data
 */
function hiddenSpotlightEntry(string $collection, string $id, array $data = [], ?string $blueprint = null, string $date = '2026-01-01'): EntryInstance
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection($collection);
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->data(['title' => $id, ...$data]);

    if ($blueprint !== null) {
        $entry->blueprint($blueprint);
    }

    if ($collection === 'clinical_resources') {
        $entry->date($date);
    }

    $entry->saveQuietly();

    return $entry;
}

/**
 * The saved entry, read again.
 */
function hiddenSpotlight(string $id): EntryInstance
{
    Blink::flush();

    return mustBe(EntryInstance::class, Entry::find($id), 'the entry '.$id);
}

/**
 * The ids a query of the clinical resources finds after a scope has narrowed it.
 *
 * @return list<string>
 */
function hiddenSpotlightIds(Scope $scope): array
{
    $query = mustBe(EntryQueryBuilder::class, Entry::query(), 'a query');
    $query->where('collection', 'clinical_resources');

    $scope->apply($query, []);

    $found = $query->get();

    $ids = [];
    foreach (is_iterable($found) ? $found : [] as $entry) {
        $id = mustBe(EntryInstance::class, $entry, 'a result')->id();
        $ids[] = is_string($id) ? $id : '';
    }

    sort($ids);

    return $ids;
}

/**
 * Dispatch the response event for an entry and return the response it leaves.
 */
function hiddenSpotlightResponse(EntryInstance $entry): Response
{
    $response = new Response('the spotlight', 200);
    ResponseCreated::dispatch($response, $entry);

    return $response;
}

/**
 * The data of a person who has a public provider profile page.
 *
 * @return array<string, mixed>
 */
function hiddenSpotlightProvider(): array
{
    return [
        'uams_worker_query' => true,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none',
        'clinical_role_query' => true,
        'direct_patient_care_query' => true,
        'clinical_locations' => ['sickbay'],
        'credentials' => ['md'],
    ];
}

/**
 * Sign in a super user.
 */
function hiddenSpotlightSignIn(): void
{
    $user = mustBe(FileUser::class, User::make(), 'a user');
    $user->id('spotlight-editor');
    $user->email('editor@example.test');
    $user->data(['super' => true]);
    $user->save();

    test()->actingAs($user);
}

beforeEach(function (): void {
    Stache::clear();
    Collection::make('people')->save();
    $resources = mustBe(CollectionInstance::class, Collection::make('clinical_resources'), 'the collection');
    $resources->dated(true);
    $resources->save();

    Collection::make('clinical_locations')->save();
    hiddenSpotlightEntry('clinical_locations', 'sickbay');

    hiddenSpotlightEntry('people', 'mccoy', [...hiddenSpotlightProvider(), 'editors_only' => true]);
    hiddenSpotlightEntry('people', 'chapel', hiddenSpotlightProvider());

    hiddenSpotlightEntry('clinical_resources', 'hidden', ['featured_provider' => 'mccoy'], 'provider_spotlight', '2026-01-01');
    hiddenSpotlightEntry('clinical_resources', 'shown', ['featured_provider' => 'chapel'], 'provider_spotlight', '2026-02-01');
    hiddenSpotlightEntry('clinical_resources', 'article', ['featured_provider' => 'mccoy'], 'article', '2026-03-01');
});

it('hides the spotlight of an "Editors Only" provider and no other resource', function (): void {
    $spotlights = new HiddenSpotlights;

    expect($spotlights->isHidden(hiddenSpotlight('hidden')))->toBeTrue()
        ->and($spotlights->isHidden(hiddenSpotlight('shown')))->toBeFalse()
        ->and($spotlights->isHidden(hiddenSpotlight('article')))->toBeFalse()
        ->and($spotlights->isHidden(hiddenSpotlight('mccoy')))->toBeFalse()
        ->and($spotlights->ids())->toBe(['hidden']);
});

it('restores the spotlight when the provider is no longer "Editors Only"', function (): void {
    $provider = hiddenSpotlight('mccoy');
    $provider->set('editors_only', false);
    $provider->saveQuietly();

    expect((new HiddenSpotlights)->isHidden(hiddenSpotlight('hidden')))->toBeFalse()
        ->and((new HiddenSpotlights)->ids())->toBe([])
        ->and(hiddenSpotlight('hidden')->published())->toBeTrue()
        ->and(hiddenSpotlight('hidden')->get('editors_only'))->toBeNull();
});

it('hides a spotlight whenever its provider has no profile page', function (string $field, mixed $value): void {
    $provider = hiddenSpotlight('chapel');

    if ($field === 'published') {
        $provider->published($value === true);
    } else {
        $provider->set($field, $value);
    }

    $provider->saveQuietly();

    expect((new HiddenSpotlights)->isHidden(hiddenSpotlight('shown')))->toBeTrue()
        ->and((new HiddenSpotlights)->ids())->toBe(['hidden', 'shown']);
})->with([
    'not eligible for a clinical profile' => ['clinical_role_query', false],
    'listed only' => ['visibility_level', 'listed'],
    'withheld' => ['visibility_level', 'withheld'],
    'password protected' => ['password_protected', true],
    'unpublished' => ['published', false],
]);

it('hides a spotlight whose provider is gone, and leaves one that names nobody', function (): void {
    hiddenSpotlightEntry('clinical_resources', 'orphan', ['featured_provider' => 'nobody'], 'provider_spotlight');
    hiddenSpotlightEntry('clinical_resources', 'unset', [], 'provider_spotlight');

    expect((new HiddenSpotlights)->ids())->toBe(['hidden', 'orphan'])
        ->and((new HiddenSpotlights)->isHidden(hiddenSpotlight('orphan')))->toBeTrue()
        ->and((new HiddenSpotlights)->isHidden(hiddenSpotlight('unset')))->toBeFalse()
        ->and((new HiddenSpotlights)->hidingProvider(hiddenSpotlight('orphan')))->toBeNull();
});

it('keeps a resource the site would not list out of the sitemap', function (string $field, mixed $value): void {
    $article = hiddenSpotlight('article');
    $article->set($field, $value);
    $article->saveQuietly();

    expect(app(SitemapInclusionRules::class)->all()['clinical_resources'](hiddenSpotlight('article'), null))->toBeFalse();
})->with([
    'toggled off' => ['include_in_xml_sitemap', false],
    'Editors Only' => ['editors_only', true],
    'password protected' => ['password_protected', true],
]);

it("clears a deleted provider's spotlights from the static cache", function (): void {
    $invalidator = Mockery::mock(Invalidator::class);
    $invalidator->shouldReceive('invalidate')->once()->withArgs(static fn (EntryInstance $entry): bool => $entry->id() === 'shown');

    new RefreshSpotlightsOfSavedProvider(new HiddenSpotlights, mustBe(Invalidator::class, $invalidator, 'the invalidator double'))
        ->handle(new EntryDeleted(hiddenSpotlight('chapel')));
});

it('clears the spotlights of a provider whose location changed', function (): void {
    $invalidator = Mockery::mock(Invalidator::class);
    $invalidator->shouldReceive('invalidate')->withArgs(static fn (EntryInstance $entry): bool => $entry->id() === 'shown')->once();
    $invalidator->shouldReceive('invalidate');
    app()->instance(Invalidator::class, $invalidator);

    app(ProviderEligibilityIndexRefresher::class)->refreshPeopleLinking(['sickbay']);
});

it('leaves a hidden spotlight out of a location page', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/clinical_locations/show.antlers.html');

    expect($source)->toContain('clinical_resources | without_hidden_spotlights', '{{ $listed_resources }}')
        ->and($source)->not->toContain(':entries="clinical_resources"', '{{ clinical_resources }}');
});

it('keeps a hidden spotlight out of the sitemap', function (): void {
    $rule = app(SitemapInclusionRules::class)->all()['clinical_resources'];

    expect($rule(hiddenSpotlight('hidden'), null))->toBeFalse()
        ->and($rule(hiddenSpotlight('shown'), null))->toBeTrue()
        ->and($rule(hiddenSpotlight('article'), null))->toBeTrue();
});

it('redirects a visitor without any of the page', function (): void {
    $response = hiddenSpotlightResponse(hiddenSpotlight('hidden'));

    expect($response->getStatusCode())->toBe(302)
        ->and($response->headers->get('Location'))->toBe('/')
        ->and($response->getContent())->toBe('');
});

it('leaves the other pages alone', function (string $id): void {
    $response = hiddenSpotlightResponse(hiddenSpotlight($id));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('the spotlight')
        ->and($response->headers->has('X-Statamic-Private'))->toBeFalse();
})->with(['shown', 'article']);

it('lets an editor open the page and keeps it out of the static cache', function (): void {
    hiddenSpotlightSignIn();

    $response = hiddenSpotlightResponse(hiddenSpotlight('hidden'));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('the spotlight')
        ->and($response->headers->get('X-Statamic-Private'))->toBe('true');
});

it('leaves a hidden spotlight out of a listing for every reader', function (): void {
    expect(hiddenSpotlightIds(new HideEditorsOnlySpotlights))->toBe(['article', 'shown']);

    hiddenSpotlightSignIn();

    expect(hiddenSpotlightIds(new HideEditorsOnlySpotlights))->toBe(['article', 'shown']);
});

it('leaves it out of search results only for a reader who may not open it', function (): void {
    expect(hiddenSpotlightIds(new HideEditorsOnlySpotlightSearchResults))->toBe(['article', 'shown']);

    hiddenSpotlightSignIn();

    expect(hiddenSpotlightIds(new HideEditorsOnlySpotlightSearchResults))->toBe(['article', 'hidden', 'shown']);
});

it("adds its search scope to the host's and wraps the suggestions' visibility", function (): void {
    expect(config()->string('aether-search.always_scope'))->toContain('hide_editors_only_spotlight_search_results');

    $visibility = app(EntryVisibility::class);

    expect($visibility->canView(hiddenSpotlight('hidden')))->toBeFalse()
        ->and($visibility->canView(hiddenSpotlight('shown')))->toBeTrue();

    hiddenSpotlightSignIn();

    expect($visibility->canView(hiddenSpotlight('hidden')))->toBeTrue();
});

it('appends its search scope to the one a host already names', function (mixed $host, string $expected): void {
    config(['aether-search.always_scope' => $host]);
    new ReflectionMethod(ServiceProvider::class, 'hideEditorsOnlySpotlightsFromSearch')->invoke(app()->getProvider(ServiceProvider::class));

    expect(config('aether-search.always_scope'))->toBe($expected);
})->with([
    'a host scope' => ['host_scope', 'host_scope|hide_editors_only_spotlight_search_results'],
    'an empty string' => ['', 'hide_editors_only_spotlight_search_results'],
    'no setting' => [null, 'hide_editors_only_spotlight_search_results'],
]);

it('drops the hidden spotlight from a related list and sorts newest first when asked', function (): void {
    $entries = [hiddenSpotlight('hidden'), hiddenSpotlight('shown'), hiddenSpotlight('article')];
    $ids = static fn (array $listed): array => array_map(static fn (mixed $entry): mixed => $entry instanceof EntryInstance ? $entry->id() : null, $listed);

    expect($ids((new WithoutHiddenSpotlights)->index($entries, [], [])))->toBe(['shown', 'article'])
        ->and($ids((new WithoutHiddenSpotlights)->index($entries, ['newest'], [])))->toBe(['article', 'shown'])
        ->and((string) Antlers::parse('{{ list | without_hidden_spotlights | length }}', ['list' => $entries], true))->toBe('2');
});

it('says on the edit screen why the spotlight is hidden', function (): void {
    app()->instance('request', Request::create('/cp/collections/clinical_resources/entries/hidden'));

    $blueprint = mustBe(Blueprint::class, hiddenSpotlight('hidden')->blueprint(), 'the blueprint');
    $field = mustBe(Field::class, $blueprint->field(ShowHiddenSpotlightNotice::FIELD), 'the notice field');

    expect($field->get('html'))->toContain('mccoy', 'no public provider profile page');

    expect(mustBe(Blueprint::class, hiddenSpotlight('shown')->blueprint(), 'the blueprint')->hasField(ShowHiddenSpotlightNotice::FIELD))->toBeFalse();
});

it('adds no notice to a spotlight outside the Control Panel', function (): void {
    expect(mustBe(Blueprint::class, hiddenSpotlight('hidden')->blueprint(), 'the blueprint')->hasField(ShowHiddenSpotlightNotice::FIELD))->toBeFalse();
});

it("clears a saved provider's spotlights from the static cache", function (): void {
    $invalidator = Mockery::mock(Invalidator::class);
    $invalidator->shouldReceive('invalidate')->once()->withArgs(static fn (EntryInstance $entry): bool => $entry->id() === 'hidden');
    $listener = new RefreshSpotlightsOfSavedProvider(new HiddenSpotlights, mustBe(Invalidator::class, $invalidator, 'the invalidator double'));

    // The article naming the same provider is invalidated too, as it features them
    $invalidator->shouldReceive('invalidate')->once()->withArgs(static fn (EntryInstance $entry): bool => $entry->id() === 'article');

    $listener->handle(new EntrySaved(hiddenSpotlight('mccoy')));
    $listener->handle(new EntrySaved(hiddenSpotlight('shown')));
});
