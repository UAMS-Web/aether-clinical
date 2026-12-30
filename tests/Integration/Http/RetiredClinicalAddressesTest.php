<?php

declare(strict_types=1);

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Statamic\Entries\Collection as EntryCollection;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Exceptions\NotFoundHttpException;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\StaticCaching\Cacher;
use UAMSWeb\Aether\Clinical\Tests\TestCase;

/**
 * The old WordPress addresses of conditions and treatments (UAMS-Web/aether-clinical#441).
 */
beforeEach(function (): void {
    foreach (['pages' => '/{slug}', 'clinical_expertise' => '/expertise/{slug}'] as $handle => $route) {
        $collection = mustBe(EntryCollection::class, CollectionFacade::findByHandle($handle) ?? CollectionFacade::make($handle), 'a collection');
        $collection->routes($route);
        $collection->save();
    }

    retiredEntry('pages', 'expertise');
    $areas = retiredExpertise();
    $areas->mount('expertise');
    $areas->save();
});

/**
 * Save an entry whose id is also its slug.
 *
 * @param  array<string, mixed>  $data
 */
function retiredEntry(string $collection, string $id, array $data = [], bool $published = true, ?string $blueprint = null, ?string $slug = null): EntryInstance
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($slug ?? $id);
    $entry->published($published);

    if ($blueprint !== null) {
        $entry->blueprint($blueprint);
    }

    $entry->data(['title' => $id, ...$data]);
    $entry->saveQuietly();

    return $entry;
}

function retiredExpertise(): EntryCollection
{
    return mustBe(EntryCollection::class, CollectionFacade::findByHandle('clinical_expertise'), 'the areas of expertise');
}

function retiredArea(string $id, bool $published = true): void
{
    retiredEntry('clinical_expertise', $id, published: $published, blueprint: 'clinical_expertise');
}

/**
 * The status and, for a redirect, the path and query string an address answers with.
 *
 * @return array{0: int, 1: ?string, 2: array<array-key, mixed>}
 */
function retiredAnswer(string $path, string $method = 'GET'): array
{
    $test = mustBe(TestCase::class, TestCase::$running, 'a running test');
    $response = $test->call($method, $path);
    $location = $response->headers->get('Location');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    return [$response->getStatusCode(), $location === null ? null : (string) parse_url($location, PHP_URL_PATH), $query];
}

it('leads to the first published area in the order listed', function (string $collection, string $postType): void {
    retiredArea('heart');
    retiredArea('closed', published: false);
    retiredArea('lung');
    retiredEntry($collection, 'angina', [
        'clinical_expertise' => ['closed', 'lung', 'heart'],
        'original_wordpress_url' => "https://uamshealth.com/{$postType}/angina-pectoris/",
    ]);

    [$status, $path, $query] = retiredAnswer("/{$postType}/angina-pectoris/");

    expect($status)->toBe(301)
        ->and($path)->toBe('/expertise/lung')
        ->and($query)->toBe([
            'utm_source' => "uamshealth.com/{$postType}/angina-pectoris",
            'utm_medium' => 'redirects',
            'utm_campaign' => 'redirects_404',
            'utm_content' => "single-{$postType}",
            'utm_specs' => 'angina-pectoris',
        ]);

    // The stored address, not the entry's slug, is the old one
    expect(retiredAnswer("/{$postType}/angina")[0])->toBe(404);
})->with([
    ['clinical_conditions', 'condition'],
    ['clinical_services', 'treatment'],
]);

it('uses the slug of an entry with no stored address, and follows a change of areas', function (): void {
    retiredArea('heart');
    retiredArea('lung');
    $entry = retiredEntry('clinical_conditions', 'angina', ['clinical_expertise' => ['heart']]);

    expect(retiredAnswer('/condition/angina')[1])->toBe('/expertise/heart');

    $entry->set('clinical_expertise', ['lung']);
    $entry->saveQuietly();

    expect(retiredAnswer('/condition/angina')[1])->toBe('/expertise/lung');
});

it('leads to the list page without a published area or an unpublished entry', function (array $areas, bool $published): void {
    retiredArea('heart');
    retiredArea('closed', published: false);
    retiredEntry('clinical_conditions', 'angina', ['clinical_expertise' => $areas], $published);

    [$status, $path, $query] = retiredAnswer('/condition/angina');

    expect([$status, $path, $query['utm_content']])->toBe([301, '/expertise', 'single-condition']);
})->with([
    'no area' => [[], true],
    'unpublished area' => [['closed'], true],
    'a page that is no area' => [['expertise'], true],
    'unpublished entry' => [['heart'], false],
]);

it('leads the archive addresses to the list page', function (string $postType): void {
    [$status, $path, $query] = retiredAnswer("/{$postType}/");

    expect([$status, $path])->toBe([301, '/expertise'])
        ->and($query)->not->toHaveKey('utm_specs')
        ->and($query['utm_content'])->toBe("archive-{$postType}");
})->with(['condition', 'treatment']);

it('leaves an unknown slug, another address and a write a 404', function (string $path, string $method): void {
    retiredEntry('clinical_conditions', 'angina');

    expect(retiredAnswer($path, $method)[0])->toBeIn([404, 405]);
})->with([
    ['/condition/unknown', 'GET'],
    ['/condition/angina/more', 'GET'],
    ['/conditions/angina', 'GET'],
    ['/condition/angina', 'POST'],
]);

it('stays a 404 without a published list page', function (): void {
    $areas = retiredExpertise();
    $areas->mount(null);
    $areas->save();

    expect(retiredAnswer('/condition')[0])->toBe(404);
});

it('leaves an address something else answers', function (): void {
    // Answers as the redirects add-on does an editor's rule: in place of Statamic's 404
    NotFoundHttpException::renderUsing(fn (): RedirectResponse => redirect('/elsewhere', 302));
    retiredEntry('clinical_conditions', 'angina');

    expect(retiredAnswer('/condition/angina'))->toBe([302, '/elsewhere', []]);

    // Removing the rule brings the computed address back
    NotFoundHttpException::renderUsing(fn (): null => null);

    expect(retiredAnswer('/condition/angina')[1])->toBe('/expertise');
});

it('keeps no 404 in a page cache, so a later redirect or change of areas is read', function (): void {
    config()->set('statamic.static_caching.strategy', 'half');
    retiredArea('heart');
    retiredArea('lung');
    $entry = retiredEntry('clinical_conditions', 'angina', ['clinical_expertise' => ['heart']]);

    expect(retiredAnswer('/condition/angina')[1])->toBe('/expertise/heart')
        ->and(app(Cacher::class)->hasCachedPage(Request::create('http://localhost/condition/angina')))->toBeFalse();

    // Saved quietly, so nothing clears a cached page for the address
    $entry->set('clinical_expertise', ['lung']);
    $entry->saveQuietly();

    expect(retiredAnswer('/condition/angina')[1])->toBe('/expertise/lung');

    // Answers as the redirects add-on does a rule written after the first visit
    NotFoundHttpException::renderUsing(fn (): RedirectResponse => redirect('/elsewhere', 302));

    expect(retiredAnswer('/condition/angina')[1])->toBe('/elsewhere');

    NotFoundHttpException::renderUsing(fn (): null => null);
});

it('answers for the published entry first, then the first by slug, when two share an address', function (): void {
    retiredArea('heart');
    retiredArea('lung');
    $url = 'https://uamshealth.com/condition/flu/';
    retiredEntry('clinical_conditions', 'a-draft', ['original_wordpress_url' => $url, 'clinical_expertise' => ['heart']], published: false);
    retiredEntry('clinical_conditions', 'c-flu', ['original_wordpress_url' => $url, 'clinical_expertise' => ['heart']]);
    retiredEntry('clinical_conditions', 'b-flu', ['original_wordpress_url' => $url, 'clinical_expertise' => ['lung']]);

    expect(retiredAnswer('/condition/flu')[1])->toBe('/expertise/lung');
});

it('matches an address in any letter case, and a slug stored percent-encoded', function (string $path, string $stored): void {
    retiredArea('heart');
    retiredEntry('clinical_conditions', 'entry', ['original_wordpress_url' => $stored, 'clinical_expertise' => ['heart']]);

    expect(retiredAnswer($path)[1])->toBe('/expertise/heart');
})->with([
    'capitals' => ['/Condition/Flu', 'https://uamshealth.com/condition/flu/'],
    'encoded' => ['/condition/m%C3%A9ni%C3%A8re', 'https://uamshealth.com/condition/m%c3%a9ni%c3%a8re/'],
    'query on the stored address' => ['/condition/flu', 'https://uamshealth.com/condition/flu?x=1'],
]);
