<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Query\Builder;
use UAMSWeb\Aether\Clinical\Console\Commands\MapPressGaneyIdentifiers;
use UAMSWeb\Aether\Clinical\PressGaney\PressGaneyDirectory;

covers(MapPressGaneyIdentifiers::class);

/**
 * The read-only `press-ganey:map-identifiers` report (UAMS-Web/aether-clinical#134): Press Ganey is
 * faked over HTTP and the entry queries are faked, so nothing leaves the process.
 *
 * @command  vendor/bin/pest tests/Integration/Console/MapPressGaneyIdentifiersCommandTest.php
 */
uses(MockeryPHPUnitIntegration::class);

beforeEach(function (): void {
    config(['press_ganey.app_id' => 'app-id-value', 'press_ganey.app_secret' => 'app-secret-value']);
    app()->bind(PressGaneyDirectory::class, fn (): PressGaneyDirectory => new PressGaneyDirectory(0));
    Http::preventStrayRequests();
});

/**
 * An entry the command reads an id, a slug and an `npi` from.
 */
function npiEntry(string $id, ?string $slug, mixed $npi): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);
    $entry->shouldReceive('slug')->andReturn($slug);
    $entry->shouldReceive('get')->with('npi')->andReturn($npi);

    return $entry;
}

/**
 * A location entry the command reads an id, a slug and a `press_ganey_id` from.
 */
function idEntry(string $id, ?string $slug, mixed $pressGaneyId): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);
    $entry->shouldReceive('slug')->andReturn($slug);
    $entry->shouldReceive('get')->with('press_ganey_id')->andReturn($pressGaneyId);

    return $entry;
}

/**
 * Fake the two collection queries the command makes.
 *
 * @param  array<int, Entry>  $people
 * @param  array<int, Entry>  $locations
 */
function fakeNpiQueries(array $people, array $locations): void
{
    $builder = static function (string $collection, array $entries): Builder {
        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('where')->with('collection', $collection)->andReturnSelf();
        $builder->shouldReceive('get')->andReturn(collect($entries));

        return $builder;
    };

    EntryFacade::shouldReceive('query')->twice()->andReturn(
        $builder('people', $people),
        $builder('clinical_locations', $locations),
    );
}

/**
 * Fake the token call and both directories, one page each.
 *
 * @param  array<int, array<string, mixed>>  $providers
 * @param  array<int, array<string, mixed>>  $locations
 */
function fakePressGaney(array $providers, array $locations, int $locationTotal = -1): void
{
    $page = static fn (array $data, ?int $total = null): array => [
        'data' => $data, 'totalCount' => $total ?? count($data), 'totalPages' => 1, 'currentPage' => 1, 'pageSize' => 100,
    ];

    Http::fake([
        '*/token/create*' => Http::response(['accessToken' => 'tok-secret-value'], 200),
        '*/entity/providers*' => Http::response($page($providers), 200),
        '*/entity/locations*' => Http::response($page($locations, $locationTotal < 0 ? null : $locationTotal), 200),
    ]);
}

/**
 * Run the command, returning the PendingCommand unstored so it runs in the statement that chains on it.
 */
function mapRun(string $command = 'press-ganey:map-identifiers'): PendingCommand
{
    return pendingArtisan($command);
}

it('reports matches, the unmatched, the duplicated and the malformed for both collections', function (): void {
    fakeNpiQueries(
        [
            npiEntry('p1', 'kirk', '1111111111'),
            npiEntry('p2', 'spock', '2222222222'),
            npiEntry('p3', 'mccoy', '3333333333'),
            npiEntry('p4', 'uhura', '3333333333'),
            npiEntry('p5', 'sulu', '12345'),
            npiEntry('p6', 'chekov', null),
        ],
        [
            idEntry('l1', 'main-campus', [['type' => 'new_set', 'item' => '7730702']]),
            idEntry('l2', 'clinic', [['type' => 'new_set', 'item' => '8024834']]),
        ],
    );
    fakePressGaney(
        [['npi' => '1111111111'], ['npi' => '2222222222'], ['npi' => '2222222222'], ['entityMappings' => ['NPI' => '7777777777']], ['id' => 'no-npi']],
        [
            ['id' => 7730702, 'code' => '15_49385_1', 'codeType' => 'PX_ID'],
            ['id' => 7730691, 'code' => '2_2184_49', 'codeType' => 'CLIENT'],
        ],
    );

    mapRun()
        ->expectsOutputToContain('Providers (people entries)')
        ->expectsOutputToContain('CMS entries: 6, with an NPI: 5, distinct NPIs: 4')
        ->expectsOutputToContain('Press Ganey records read: 5 of 5 reported, without an NPI: 1')
        ->expectsOutputToContain('Entries whose every NPI Press Ganey holds: 2; entries with an NPI it does not hold: 3; Press Ganey NPIs no entry holds: 1')
        ->expectsOutputToContain('p3 (mccoy): 3333333333')
        ->expectsOutputToContain('3333333333 (-): p3, p4')
        ->expectsOutputToContain('p5 (sulu): 12345')
        ->expectsOutputToContain('2222222222 x2')
        ->expectsOutputToContain('7777777777')
        ->expectsOutputToContain('Locations (clinical_locations entries)')
        ->expectsOutputToContain('CMS entries: 2, with an ID: 2, distinct IDs: 2')
        ->expectsOutputToContain('Press Ganey records read: 2 of 2 reported, without an ID: 0')
        ->expectsOutputToContain('l2 (clinic): 8024834')
        ->expectsOutputToContain('Press Ganey IDs no entry holds: 1')
        ->expectsOutputToContain('Press Ganey location codeType values: CLIENT 1, PX_ID 1')
        ->assertSuccessful();
});

it('matches a location on its Press Ganey record id, with or without a code, in the ID wording and with no 10 digit check', function (): void {
    fakeNpiQueries(
        [],
        [
            idEntry('l1', 'main', [['type' => 'new_set', 'item' => ' 7730 702 ']]),
            idEntry('l2', 'clinic', [['type' => 'new_set', 'item' => '8024834'], ['type' => 'new_set', 'item' => '7713646']]),
            idEntry('l3', 'north', [['type' => 'new_set', 'item' => '7730691']]),
            idEntry('l4', 'south', [['type' => 'new_set', 'item' => '7730691']]),
            idEntry('l5', 'blank', []),
            idEntry('l6', 'short', [['type' => 'new_set', 'item' => '12345'], ['type' => 'new_set']]),
        ],
    );
    fakePressGaney([], [
        ['id' => 7730702, 'code' => '15_49385_1', 'codeType' => 'PX_ID'],
        ['id' => 7730691, 'codeType' => 'CLIENT'],
        ['id' => 7730691],
        ['code' => '15_49385_2', 'codeType' => 'PX_ID'],
        ['id' => 7713646, 'entityMappings' => ['NPI' => '1111111111']],
    ]);

    Artisan::call('press-ganey:map-identifiers', ['--list' => -1]);
    $output = Artisan::output();

    expect($output)->toContain('  CMS entries: 6, with an ID: 5, distinct IDs: 5')
        ->and($output)->toContain('  Press Ganey records read: 5 of 5 reported, without an ID: 1')
        ->and($output)->toContain('  Entries whose every ID Press Ganey holds: 3; entries with an ID it does not hold: 2; Press Ganey IDs no entry holds: 0')
        ->and($output)->toContain('  Entries with an ID Press Ganey does not hold: 2')
        ->and($output)->toContain('    l2 (clinic): 8024834')
        ->and($output)->toContain('    l6 (short): 12345')
        ->and($output)->not->toContain('l5 (blank)')
        ->and($output)->toContain('  IDs held by more than one entry: 1')
        ->and($output)->toContain('    7730691 (-): l3, l4')
        ->and($output)->toContain('  IDs Press Ganey holds on more than one record: 1')
        ->and($output)->toContain('    7730691 x2')
        ->and($output)->not->toContain('    7713646')
        ->and($output)->not->toContain('1111111111')
        ->and($output)->not->toContain('15_49385_2')
        ->and(substr_count($output, 'that is not 10 digits'))->toBe(1);
});

it('says so when a directory read returned fewer records than it reported', function (): void {
    fakeNpiQueries([], []);
    fakePressGaney([], [['code' => '1', 'codeType' => 'NPI']], 243);

    mapRun()
        ->expectsOutputToContain('Press Ganey records read: 1 of 243 reported (MISMATCH)')
        ->assertSuccessful();
});

it('names at most the requested number of identifiers and says how many more there are', function (): void {
    fakeNpiQueries(
        [npiEntry('p1', 'a', '1111111111'), npiEntry('p2', 'b', '2222222222'), npiEntry('p3', 'c', '3333333333')],
        [],
    );
    fakePressGaney([], []);

    mapRun('press-ganey:map-identifiers --list=1')
        ->expectsOutputToContain('p1 (a): 1111111111')
        ->expectsOutputToContain('... 2 more (--list=-1 names all)')
        ->doesntExpectOutputToContain('p3 (c)')
        ->assertSuccessful();
});

it('names every identifier with --list=-1 and none with --list=0', function (): void {
    fakeNpiQueries([npiEntry('p1', 'a', '1111111111'), npiEntry('p2', 'b', '2222222222')], []);
    fakePressGaney([], []);

    mapRun('press-ganey:map-identifiers --list=-1')
        ->expectsOutputToContain('p2 (b): 2222222222')
        ->assertSuccessful();

    fakeNpiQueries([npiEntry('p1', 'a', '1111111111')], []);
    fakePressGaney([], []);

    mapRun('press-ganey:map-identifiers --list=0')
        ->expectsOutputToContain('... 1 more')
        ->doesntExpectOutputToContain('p1 (a)')
        ->assertSuccessful();
});

it('fails without calling anything when the credential is not set, naming the variables and no value', function (): void {
    config(['press_ganey.app_secret' => null]);
    Http::fake();

    mapRun()
        ->expectsOutputToContain('Set PRESS_GANEY_APP_ID and PRESS_GANEY_APP_SECRET')
        ->doesntExpectOutputToContain('app-id-value')
        ->doesntExpectOutputToContain('Application ID or Secret is not set')
        ->assertFailed();

    Http::assertNothingSent();
});

it('fails with the status and prints neither the secret nor the token when Press Ganey refuses a page', function (): void {
    Http::fake([
        '*/token/create*' => Http::response(['accessToken' => 'tok-secret-value'], 200),
        '*/entity/providers*' => Http::response('slow down', 429),
    ]);

    mapRun()
        ->expectsOutputToContain('refused with HTTP 429')
        ->doesntExpectOutputToContain('app-secret-value')
        ->doesntExpectOutputToContain('tok-secret-value')
        ->assertFailed();
});

it('writes nothing to Press Ganey', function (): void {
    fakeNpiQueries([], []);
    fakePressGaney([], []);

    mapRun()->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => in_array($request->method(), ['GET', 'POST'], true)
        && ($request->method() === 'GET' || str_contains($request->url(), '/token/create')));
    Http::assertNotSent(fn (Request $request): bool => in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true)
        || ($request->method() === 'POST' && ! str_contains($request->url(), '/token/create')));
});

it('tallies each location codeType, counts a record with none, and lists the types in order', function (): void {
    fakeNpiQueries([], []);
    fakePressGaney([], [
        ['code' => '1', 'codeType' => 'ZZ'],
        ['code' => '2', 'codeType' => 'AA'],
        ['code' => '3', 'codeType' => 'zz'],
        ['code' => '4'],
    ]);

    mapRun()
        ->expectsOutputToContain('Press Ganey location codeType values: (none) 1, AA 1, ZZ 2')
        ->assertSuccessful();
});

it('prints a heading and count for every list, indents each name, and skips an entry with no string id', function (): void {
    $withoutId = Mockery::mock(Entry::class);
    $withoutId->shouldReceive('id')->andReturn(null);

    fakeNpiQueries(
        [$withoutId, npiEntry('p1', null, '12345'), npiEntry('p2', 'b', '2222222222')],
        [],
    );
    fakePressGaney([['npi' => '2222222222'], ['npi' => '2222222222'], ['npi' => '8888888888']], []);

    mapRun()
        ->expectsOutputToContain('CMS entries: 2, with an NPI: 2, distinct NPIs: 2')
        ->expectsOutput('  Entries with an NPI Press Ganey does not hold: 1')
        ->expectsOutput('    p1 (): 12345')
        ->expectsOutput('  NPIs held by more than one entry: 0')
        ->expectsOutput('  Entries with an NPI that is not 10 digits: 1')
        ->expectsOutput('  NPIs Press Ganey holds on more than one record: 1')
        ->expectsOutput('    2222222222 x2')
        ->expectsOutput('  Press Ganey NPIs no entry holds: 1')
        ->expectsOutput('    8888888888')
        ->assertSuccessful();
});

it('names a list exactly as long as the limit without saying more remain', function (): void {
    fakeNpiQueries([npiEntry('p1', 'a', '1111111111'), npiEntry('p2', 'b', '2222222222')], []);
    fakePressGaney([], []);

    mapRun('press-ganey:map-identifiers --list=2')
        ->expectsOutput('    p2 (b): 2222222222')
        ->doesntExpectOutputToContain('names all')
        ->assertSuccessful();
});

it('separates each entity block from the one before with a blank line', function (): void {
    fakeNpiQueries([], []);
    fakePressGaney([], []);

    Artisan::call('press-ganey:map-identifiers');

    expect(Artisan::output())->toContain(PHP_EOL.PHP_EOL.'Locations (clinical_locations entries)'.PHP_EOL);
});
