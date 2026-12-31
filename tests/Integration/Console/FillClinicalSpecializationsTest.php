<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Revisions\Revision;
use UAMSWeb\Aether\Clinical\Console\Commands\FillClinicalSpecializations;

covers(FillClinicalSpecializations::class);

/**
 * Filling Clinical Specialization from NPI records (UAMS-Web/aether-clinical#363), with the
 * registry faked. No request leaves the test.
 *
 * @command vendor/bin/pest tests/Integration/Console/FillClinicalSpecializationsTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('fill-specializations');
    Http::preventStrayRequests();

    specializationEntry('clinical_specializations', 'internal', ['title' => 'Internal Medicine', 'code' => '207R00000X', 'code_valid' => true, 'extension_query' => false]);
    specializationEntry('clinical_specializations', 'dentist', ['title' => 'Dentist', 'code' => '122300000X', 'code_valid' => true, 'extension_query' => false]);
    specializationEntry('clinical_specializations', 'pathology', ['title' => 'Pathology', 'code' => '207Z00000X', 'code_valid' => false, 'extension_query' => false]);
});

/**
 * @param  array<string, mixed>  $data
 */
function specializationEntry(string $collection, string $slug, array $data): void
{
    $entry = new EntryInstance;
    $entry->collection($collection);
    $entry->locale('default');
    $entry->id($slug);
    $entry->slug($slug);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * A clinical provider with an NPI.
 *
 * @param  mixed  $data  Values over the defaults.
 */
function specializationProvider(string $slug, string $npi, mixed $data = []): void
{
    specializationEntry('people', $slug, array_merge(['title' => ucfirst($slug), 'npi' => $npi, 'clinical_role_query' => true, 'direct_patient_care_query' => true], (array) $data));
}

/**
 * Fake the registry: each NPI's primary code, `null` for no record, or `false` for a server error.
 */
function specializationRegistry(mixed $answers): void
{
    Http::fake(function (Request $request) use ($answers) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $number = is_string($query['number'] ?? null) ? $query['number'] : '';
        $code = ((array) $answers)[$number] ?? null;

        if ($code === false) {
            return Http::response('', 500);
        }

        return Http::response(['results' => $code === null ? [] : [['taxonomies' => [['code' => $code, 'primary' => true]]]]]);
    });
}

function heldSpecialization(string $id): mixed
{
    Blink::flush();

    return mustBe(EntryInstance::class, Entry::find($id), 'the person '.$id)->get('clinical_specializations');
}

/**
 * One provider for each outcome.
 */
function specializationCases(): void
{
    specializationProvider('empty', '1000000001');
    specializationProvider('same', '1000000002', ['clinical_specializations' => ['internal']]);
    specializationProvider('other', '1000000003', ['clinical_specializations' => ['dentist']]);
    specializationProvider('unknown', '1000000004');
    specializationProvider('student', '1000000005');
    specializationProvider('grouping', '1000000006');
    specializationProvider('hospital', '1000000007');
    specializationProvider('broken', '1000000008');

    specializationRegistry([
        '1000000001' => '207R00000X',
        '1000000002' => '207R00000X',
        '1000000003' => '207R00000X',
        '1000000005' => '390200000X',
        '1000000006' => '207Z00000X',
        '1000000007' => '282N00000X',
        '1000000008' => false,
    ]);
}

/**
 * The report's lines under one heading.
 */
function reportSection(string $output, string $heading): string
{
    $found = preg_match('/^'.preg_quote($heading, '/').' \(\d+\)\R((?:  .*\R?)*)/m', $output, $match);

    return $found === 1 ? $match[1] : '';
}

it('reports each provider under one heading and changes nothing without --write', function (): void {
    specializationCases();

    $status = Artisan::call('nppes:fill-specializations');
    $output = Artisan::output();

    expect($status)->toBe(1)
        ->and(reportSection($output, 'Would fill'))->toContain('Empty [empty]: 207R00000X')
        ->and(reportSection($output, 'Differs'))->toContain('Other [other]: the primary code is 207R00000X')
        ->and(reportSection($output, 'Already right'))->toContain('Same [same]')
        ->and(reportSection($output, 'No answer'))->toContain(
            'Unknown [unknown]: the registry has no record',
            'Student [student]: 390200000X is the student code',
            'Grouping [grouping]: 207Z00000X only groups other codes',
            'Hospital [hospital]: no Clinical Specialization entry for 282N00000X',
        )->not->toContain('Broken')
        ->and(reportSection($output, 'Lookup or save failed'))->toContain('Broken [broken]: The NPI registry answered with HTTP 500.')
        ->and(heldSpecialization('empty'))->toBeNull();
});

it('fills only the empty field, and changes nothing the second time', function (): void {
    specializationCases();

    Artisan::call('nppes:fill-specializations', ['--write' => true]);

    $first = Artisan::output();

    expect(reportSection($first, 'Filled'))->toContain('Empty [empty]')
        ->and($first)->toContain('Saved Empty [empty]: 207R00000X')
        ->and(heldSpecialization('empty'))->toBe(['internal'])
        ->and(heldSpecialization('other'))->toBe(['dentist'])
        ->and(heldSpecialization('grouping'))->toBeNull();

    Artisan::call('nppes:fill-specializations', ['--write' => true]);
    $second = Artisan::output();

    expect($second)->toContain('Filled (0)')
        ->and(reportSection($second, 'Already right'))->toContain('Empty [empty]', 'Same [same]');
});

it('reports a registry that cannot be reached as a failure, and goes on', function (): void {
    specializationProvider('first', '1000000001');
    specializationProvider('second', '1000000002');
    Http::fake(static function (Request $request) {
        if (str_contains($request->url(), '1000000001')) {
            throw new ConnectionException('timed out');
        }

        return Http::response(['results' => []]);
    });

    expect(Artisan::call('nppes:fill-specializations'))->toBe(1);
    $output = Artisan::output();

    expect(reportSection($output, 'Lookup or save failed'))->toContain('First [first]: The NPI registry could not be reached.')
        ->and(reportSection($output, 'No answer'))->toContain('Second [second]');
});

it('reports a save that fails, and goes on', function (): void {
    specializationProvider('first', '1000000001');
    specializationProvider('second', '1000000002');
    specializationRegistry(['1000000001' => '207R00000X', '1000000002' => '207R00000X']);
    Event::listen(EntrySaving::class, static function (EntrySaving $event): void {
        if (mustBe(EntryInstance::class, $event->entry, 'the entry')->id() === 'first') {
            throw new RuntimeException('read-only');
        }
    });

    expect(Artisan::call('nppes:fill-specializations', ['--write' => true]))->toBe(1);
    $output = Artisan::output();

    expect(reportSection($output, 'Lookup or save failed'))->toContain('First [first]: 207R00000X was not saved')
        ->and(reportSection($output, 'Filled'))->toContain('Second [second]');
});

it('does not fill a person with unpublished changes', function (): void {
    config()->set('statamic.revisions.enabled', true);
    config()->set('statamic.editions.pro', true);
    config()->set('statamic.revisions.path', storage_path('framework/testing/revisions-'.uniqid()));

    $people = CollectionFacade::make('people');
    $people->revisionsEnabled(true);
    $people->save();
    specializationProvider('pending', '1000000001');
    specializationRegistry(['1000000001' => '207R00000X']);
    $copy = mustBe(EntryInstance::class, Entry::find('pending'), 'the person')->makeWorkingCopy();
    mustBe(Revision::class, $copy, 'the working copy')->save();

    Artisan::call('nppes:fill-specializations', ['--write' => true]);
    $output = Artisan::output();

    expect(reportSection($output, 'Has unpublished changes'))->toContain('Pending [pending]')
        ->and($output)->toContain('Filled (0)')
        ->and(heldSpecialization('pending'))->toBeNull();
});

it('treats a stored value that is not an entry ID as a value', function (): void {
    specializationProvider('odd', '1000000001', ['clinical_specializations' => [1234]]);
    specializationRegistry(['1000000001' => '207R00000X']);

    Artisan::call('nppes:fill-specializations', ['--write' => true]);

    expect(reportSection(Artisan::output(), 'Differs'))->toContain('Odd [odd]')
        ->and(heldSpecialization('odd'))->toBe([1234]);
});

it('asks about nobody the field does not apply to', function (array $data): void {
    specializationProvider('left', '1000000001', $data);
    Http::fake();

    expect(Artisan::call('nppes:fill-specializations', ['--write' => true]))->toBe(0);
    Http::assertNothingSent();
})->with([
    'no NPI' => [['npi' => '']],
    'no clinical role' => [['clinical_role_query' => false]],
    'no patient care' => [['direct_patient_care_query' => false]],
    'a resident' => [['trainee_type' => 'resident']],
    'a fellow' => [['trainee_type' => 'fellow']],
]);
