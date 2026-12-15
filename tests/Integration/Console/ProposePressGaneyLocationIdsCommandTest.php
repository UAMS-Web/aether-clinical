<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Query\Builder;
use UAMSWeb\Aether\Clinical\Console\Commands\ProposePressGaneyLocationIds;
use UAMSWeb\Aether\Clinical\PressGaney\PressGaneyDirectory;

covers(ProposePressGaneyLocationIds::class);

/**
 * The read-only `press-ganey:propose-location-ids` report (UAMS-Web/aether-clinical#218): Press Ganey is
 * faked over HTTP and the entry query is faked, so nothing leaves the process.
 *
 * @command  vendor/bin/pest tests/Integration/Console/ProposePressGaneyLocationIdsCommandTest.php
 */
uses(MockeryPHPUnitIntegration::class);

beforeEach(function (): void {
    config(['press_ganey.app_id' => 'app-id-value', 'press_ganey.app_secret' => 'app-secret-value']);
    app()->bind(PressGaneyDirectory::class, fn (): PressGaneyDirectory => new PressGaneyDirectory(0));
    Http::preventStrayRequests();
});

/**
 * A location entry the command reads an id, a slug, names, an address and the held IDs from.
 */
function proposalLocation(string $id, ?string $slug, mixed $title, mixed $generic, mixed $address, mixed $held): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);
    $entry->shouldReceive('slug')->andReturn($slug);
    $entry->shouldReceive('get')->with('title')->andReturn($title);
    $entry->shouldReceive('get')->with('generic_name')->andReturn($generic);
    $entry->shouldReceive('get')->with('address')->andReturn($address);
    $entry->shouldReceive('get')->with('press_ganey_id')->andReturn($held);

    return $entry;
}

/**
 * Fake the location entry query.
 *
 * @param  array<int, Entry>  $entries
 */
function fakeProposalQuery(array $entries): void
{
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')->with('collection', 'clinical_locations')->andReturnSelf();
    $builder->shouldReceive('get')->andReturn(collect($entries));

    EntryFacade::shouldReceive('query')->once()->andReturn($builder);
}

/**
 * Fake the token call and the locations directory, one page.
 *
 * @param  array<int, array<string, mixed>>  $locations
 */
function fakeProposalPressGaney(array $locations, ?int $total = null): void
{
    Http::fake([
        '*/token/create*' => Http::response(['accessToken' => 'tok-secret-value'], 200),
        '*/entity/locations*' => Http::response([
            'data' => $locations, 'totalCount' => $total ?? count($locations), 'totalPages' => 1, 'currentPage' => 1, 'pageSize' => 100,
        ], 200),
    ]);
}

/**
 * Run the command, returning the PendingCommand unstored so it runs in the statement that chains on it.
 */
function proposeRun(string $command = 'press-ganey:propose-location-ids'): PendingCommand
{
    return pendingArtisan($command);
}

it('proposes, names the ambiguous and the missing, and counts the ones already holding an ID', function (): void {
    fakeProposalQuery([
        proposalLocation('l1', 'main-campus', 'Main Campus', null, ['street_address' => '1 Main Street', 'postal_code' => '72205-1111'], null),
        proposalLocation('l2', 'twin', 'Twin Clinic', 'Twin', ['street_address' => '2 Side St'], []),
        proposalLocation('l3', 'nowhere', 'Nowhere', 5, 'not an array', []),
        proposalLocation('l4', 'held', 'Held Clinic', null, null, [['type' => 'new_set', 'item' => '300']]),
        proposalLocation('l5', null, 'Main Campus', null, ['street_address' => '1 Main St', 'postal_code' => 72205], []),
    ]);
    fakeProposalPressGaney([
        ['id' => 100, 'displayName' => 'Main Campus', 'address1' => '1 Main St', 'zip' => '72205'],
        ['id' => 200, 'displayName' => 'Twin Clinic', 'address1' => '2 Side St'],
        ['id' => 201, 'displayName' => 'Twin Clinic', 'address1' => '2 Side St'],
        ['id' => 300, 'displayName' => 'Held Clinic', 'address1' => '3 Held Rd'],
        ['id' => 400, 'displayName' => 'Unmatched Place', 'address1' => '9 Far Rd'],
    ]);

    proposeRun()
        ->expectsOutputToContain('Press Ganey ID proposals for locations')
        ->expectsOutputToContain('CMS entries: 5, already holding an ID (left alone): 1')
        ->expectsOutputToContain('Press Ganey records read: 5 of 5 reported')
        ->expectsOutputToContain('Entries proposed: 2; ambiguous: 1; missing: 1; Press Ganey records no entry matches: 1')
        ->expectsOutputToContain('Proposed (add the ID to the entry): 2')
        ->expectsOutputToContain('l1 (main-campus): 100 Main Campus (name and address)')
        ->expectsOutputToContain('l5 (-): 100 Main Campus (name and address)')
        ->expectsOutputToContain('Ambiguous (more than one candidate, none proposed): 1')
        ->expectsOutputToContain('l2 (twin): 200 Twin Clinic, 201 Twin Clinic')
        ->expectsOutputToContain('Missing (no candidate): 1')
        ->expectsOutputToContain('l3 (nowhere)')
        ->expectsOutputToContain('Press Ganey IDs proposed for more than one entry: 1')
        ->expectsOutputToContain('100: l1, l5')
        ->expectsOutputToContain('Press Ganey records no entry matches: 1')
        ->expectsOutputToContain('400 Unmatched Place')
        ->assertExitCode(0);
});

it('flags a directory read that returned fewer records than Press Ganey reports', function (): void {
    fakeProposalQuery([]);
    fakeProposalPressGaney([['id' => 1, 'displayName' => 'A']], 3);

    proposeRun()
        ->expectsOutputToContain('Press Ganey records read: 1 of 3 reported (MISMATCH)')
        ->assertExitCode(0);
});

it('limits each list to --list names and says how many more there are', function (): void {
    fakeProposalQuery([
        proposalLocation('m1', 'one', 'Zed', null, null, []),
        proposalLocation('m2', 'two', 'Yak', null, null, []),
        proposalLocation('m3', 'three', 'Xan', null, null, []),
    ]);
    fakeProposalPressGaney([]);

    proposeRun('press-ganey:propose-location-ids --list=1')
        ->expectsOutputToContain('Missing (no candidate): 3')
        ->expectsOutputToContain('m1 (one)')
        ->expectsOutputToContain('... 2 more (--list=-1 names all)')
        ->doesntExpectOutputToContain('m2 (two)')
        ->assertExitCode(0);
});

it('names every entry with --list=-1 and none with --list=0', function (): void {
    fakeProposalQuery([proposalLocation('m1', 'one', 'Zed', null, null, []), proposalLocation('m2', 'two', 'Yak', null, null, [])]);
    fakeProposalPressGaney([]);

    proposeRun('press-ganey:propose-location-ids --list=-1')
        ->expectsOutputToContain('m1 (one)')
        ->expectsOutputToContain('m2 (two)')
        ->doesntExpectOutputToContain('more (--list=-1')
        ->assertExitCode(0);

    fakeProposalQuery([proposalLocation('m1', 'one', 'Zed', null, null, [])]);
    fakeProposalPressGaney([]);

    proposeRun('press-ganey:propose-location-ids --list=0')
        ->expectsOutputToContain('Missing (no candidate): 1')
        ->doesntExpectOutputToContain('m1 (one)')
        ->assertExitCode(0);
});

it('calls nothing and fails when the credential is not set', function (): void {
    config(['press_ganey.app_id' => '', 'press_ganey.app_secret' => '']);

    proposeRun()
        ->expectsOutputToContain('Set PRESS_GANEY_APP_ID and PRESS_GANEY_APP_SECRET in this environment; nothing was called.')
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('reports a refused Press Ganey call and fails without printing the token, the credential or a URL', function (): void {
    Http::fake(['*' => Http::response('denied', 401)]);

    proposeRun()
        ->doesntExpectOutputToContain('tok-secret-value')
        ->doesntExpectOutputToContain('app-secret-value')
        ->doesntExpectOutputToContain('http')
        ->assertExitCode(1);
});

it('prints no credential, token or request address on a successful run', function (): void {
    fakeProposalQuery([proposalLocation('l1', 'one', 'A', null, null, [])]);
    fakeProposalPressGaney([['id' => 1, 'displayName' => 'A']]);

    proposeRun()
        ->doesntExpectOutputToContain('tok-secret-value')
        ->doesntExpectOutputToContain('app-secret-value')
        ->doesntExpectOutputToContain('app-id-value')
        ->doesntExpectOutputToContain('http')
        ->assertExitCode(0);
});
