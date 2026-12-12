<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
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
function npiEntry(string $id, string $slug, mixed $npi): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);
    $entry->shouldReceive('slug')->andReturn($slug);
    $entry->shouldReceive('get')->with('npi')->andReturn($npi);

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
            npiEntry('l1', 'main-campus', [['type' => 'new_set', 'item' => '5555555555']]),
            npiEntry('l2', 'clinic', [['type' => 'new_set', 'item' => '6666666666']]),
        ],
    );
    fakePressGaney(
        [['npi' => '1111111111'], ['npi' => '2222222222'], ['npi' => '2222222222'], ['entityMappings' => ['NPI' => '7777777777']], ['id' => 'no-npi']],
        [
            ['code' => '5555555555', 'codeType' => 'NPI'],
            ['code' => '15_49385_1', 'codeType' => 'PX_ID'],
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
        ->expectsOutputToContain('l2 (clinic): 6666666666')
        ->expectsOutputToContain('Press Ganey location codeType values: NPI 1, PX_ID 1')
        ->assertSuccessful();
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
