<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\LegacyMockInterface;
use Statamic\Entries\Entry;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWeb\Aether\Clinical\Computeds\Ontology\ImpliedOntologyComputedValues;
use UAMSWeb\Aether\Clinical\Listeners\ValidateSpecialInterestsScope;

uses(MockeryPHPUnitIntegration::class);

/*
|--------------------------------------------------------------------------
| ValidateSpecialInterestsScope (UAMS-Web/uams-statamic-archive#1064 B: specialty-scoped save guard)
|--------------------------------------------------------------------------
|
| The special-interest fields on a Provider (people) / Location (clinical_locations)
|: the typed `special_interest_clinical_conditions` and
| `special_interest_clinical_services` pickers: must stay within the entity's own
| specialty-derived candidate set (the transitive overlap the UAMS-Web/uams-statamic-archive#1063 inference draws
| from). This listener enforces that on EVERY save path (Control Panel / REST API /
| programmatic import) over the UNION of both fields, so no out-of-scope selection can
| persist by any route. These mock the injected resolver to isolate the accept/reject
| decision from the overlap query (covered in the resolver test).
|
| @covers \UAMSWeb\Aether\Clinical\Listeners\ValidateSpecialInterestsScope
|
| Accepted equivalents, annotated in the listener: the two `array_values()` calls
| whose keys nothing reads, since the lists are only diffed and tested for
| emptiness. The logged `out_of_scope` list is reindexed, and that one is pinned.
|
| @command vendor/bin/pest tests/Integration/Listeners/ValidateSpecialInterestsScopeTest.php
*/

/**
 * Split a combined special-interest selection into the two typed fields by id prefix:
 * a `svc*` id lands in `special_interest_clinical_services`, everything else (`cond*`
 * and any malformed non-string value) in `special_interest_clinical_conditions`. This
 * lets the existing single-list fixtures exercise the real two-field union the listener
 * reads. A non-array `$selected` (e.g. null) is routed whole to the conditions field so
 * the listener's non-array guard is tested on a real field read.
 *
 * @return array{0: mixed, 1: list<mixed>}
 */
function splitSpecialInterest(mixed $selected): array
{
    if (! is_array($selected)) {
        return [$selected, []];
    }

    $conditions = [];
    $services = [];
    foreach ($selected as $value) {
        if (is_string($value) && str_starts_with($value, 'svc')) {
            $services[] = $value;
        } else {
            $conditions[] = $value;
        }
    }

    return [$conditions, $services];
}

/**
 * An EntrySaving event over a mock entry with the given collection + combined
 * special-interest selection (split across the two typed fields). `$previouslySaved`
 * stubs the persisted "before" state the listener reads to compute the newly-added
 * delta (null = a new, not-yet-persisted entry).
 *
 * @param  ?array<int, mixed>  $previouslySaved
 */
function specialInterestsSavingEvent(string $collection, mixed $selected, ?string $id = 'entry-1', ?array $previouslySaved = null): EntrySaving
{
    [$conditions, $services] = splitSpecialInterest($selected);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('collectionHandle')->andReturn($collection);
    $entry->shouldReceive('get')->with('special_interest_clinical_conditions', [])->andReturn($conditions);
    $entry->shouldReceive('get')->with('special_interest_clinical_services', [])->andReturn($services);
    $entry->shouldReceive('id')->andReturn($id);

    if (is_string($id)) {
        // The listener resolves the persisted entry to read its prior special interests.
        $existing = null;
        if ($previouslySaved !== null) {
            [$prevConditions, $prevServices] = splitSpecialInterest($previouslySaved);
            $existing = Mockery::mock(Entry::class);
            $existing->shouldReceive('get')->with('special_interest_clinical_conditions', [])->andReturn($prevConditions);
            $existing->shouldReceive('get')->with('special_interest_clinical_services', [])->andReturn($prevServices);
        }
        EntryFacade::shouldReceive('find')->with($id)->andReturn($existing);
    }

    return new EntrySaving($entry);
}

/**
 * An EntrySaving event with explicit per-field values (bypassing the prefix split),
 * for cases that must set the two typed fields independently. Models a new entry.
 */
function specialInterestsSavingEventFields(string $collection, mixed $conditions, mixed $services, ?string $id = 'entry-1'): EntrySaving
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('collectionHandle')->andReturn($collection);
    $entry->shouldReceive('get')->with('special_interest_clinical_conditions', [])->andReturn($conditions);
    $entry->shouldReceive('get')->with('special_interest_clinical_services', [])->andReturn($services);
    $entry->shouldReceive('id')->andReturn($id);

    if (is_string($id)) {
        EntryFacade::shouldReceive('find')->with($id)->andReturn(null);
    }

    return new EntrySaving($entry);
}

/**
 * The listener with its resolver stubbed to return $candidates as the in-scope set (or never consulted).
 *
 * @param  array<int, string>  $candidates
 */
function specialInterestsListener(array $candidates, bool $expectResolverCall = true): ValidateSpecialInterestsScope
{
    $resolver = Mockery::mock(ImpliedOntologyComputedValues::class);

    if ($expectResolverCall) {
        $resolver->shouldReceive('candidateOverrideIds')->once()->andReturn($candidates);
    } else {
        $resolver->shouldReceive('candidateOverrideIds')->never();
    }

    return new ValidateSpecialInterestsScope($resolver);
}

it('accepts a selection fully within the specialty-derived candidate set', function (): void {
    // cond-a → conditions field, svc-a → services field: exercises BOTH typed fields.
    $event = specialInterestsSavingEvent('people', ['svc-a', 'cond-a']);
    $listener = specialInterestsListener(['svc-a', 'svc-b', 'cond-a']);

    // Nothing thrown → the in-scope selection is accepted. Asserted through
    // throwableFrom() rather than `->not->toThrow(…)`, which passes on a throwable
    // that is not the named class and so would stay green on a TypeError (UAMS-Web/uams-statamic-archive#1759).
    expect(throwableFrom(fn () => $listener->handle($event)))->toBeNull();
});

it('rejects a selection containing a C/T outside the candidate set', function (): void {
    $event = specialInterestsSavingEvent('people', ['svc-a', 'svc-x']);
    $listener = specialInterestsListener(['svc-a', 'cond-a']);

    expect(fn () => $listener->handle($event))
        ->toThrow(Exception::class, 'must be a condition or service associated');
});

it('rejects an out-of-scope Condition even when the Service selection is in scope', function (): void {
    // cond-x (conditions field) is out of scope; svc-a (services field) is in scope -
    // proves the conditions field is genuinely validated, not just the services field.
    $event = specialInterestsSavingEvent('people', ['cond-x', 'svc-a']);
    $listener = specialInterestsListener(['svc-a']);

    expect(fn () => $listener->handle($event))
        ->toThrow(Exception::class, 'must be a condition or service associated');
});

it('rejects any selection when the entity has no specialties (empty candidate set)', function (): void {
    // Empty candidate set → every selection is out of scope.
    $event = specialInterestsSavingEvent('clinical_locations', ['svc-a']);
    $listener = specialInterestsListener([]);

    expect(fn () => $listener->handle($event))->toThrow(Exception::class);
});

it('skips the scope check for a collection that does not author special interests', function (): void {
    // A clinical_conditions entry is ignored: the resolver is never consulted even
    // if it carries special-interest-shaped values.
    $event = specialInterestsSavingEvent('clinical_conditions', ['svc-a']);
    $listener = specialInterestsListener([], expectResolverCall: false);

    expect(throwableFrom(fn () => $listener->handle($event)))->toBeNull();
});

it('accepts (and issues no overlap query) when no special interest is authored', function (): void {
    $event = specialInterestsSavingEvent('people', []);
    $listener = specialInterestsListener([], expectResolverCall: false);

    expect(throwableFrom(fn () => $listener->handle($event)))->toBeNull();
});

it('accepts a null (unset) field without consulting the resolver', function (): void {
    // An entity that never set the field reads back a non-array value; the guard must
    // short-circuit rather than fall through to the array operations.
    $event = specialInterestsSavingEvent('people', null);
    $listener = specialInterestsListener([], expectResolverCall: false);

    expect(throwableFrom(fn () => $listener->handle($event)))->toBeNull();
});

it('scope-checks only the string entry-ids, ignoring any malformed non-string selection value', function (): void {
    // A well-formed selection is a list of id strings; a stray non-string is dropped
    // (Statamic's entries field drops those too), NOT treated as an out-of-scope
    // reference that would wrongly block the save.
    $event = specialInterestsSavingEvent('people', ['svc-a', 123, null]);
    $listener = specialInterestsListener(['svc-a']); // only svc-a is a candidate

    // 123 / null are ignored → only svc-a checked → in scope → no throw.
    expect(throwableFrom(fn () => $listener->handle($event)))->toBeNull();
});

it('reads the services field even when the conditions field holds a corrupt non-array value', function (): void {
    // A corrupt (non-array) conditions field must not stop the services field from being
    // scope-checked: the guard reads BOTH typed fields (continue past the bad field, not
    // break out of the loop). An out-of-scope service still throws.
    $event = specialInterestsSavingEventFields('people', null, ['svc-x']);
    $listener = specialInterestsListener(['svc-a']); // svc-x is out of scope

    expect(fn () => $listener->handle($event))
        ->toThrow(Exception::class, 'must be a condition or service associated');
});

it('enforces the scope on both Provider and Location saves', function (string $collection): void {
    $event = specialInterestsSavingEvent($collection, ['svc-x']);
    $listener = specialInterestsListener(['svc-a']);

    expect(fn () => $listener->handle($event))->toThrow(Exception::class);
})->with([
    'provider' => ['people'],
    'location' => ['clinical_locations'],
]);

it('grandfathers an already-saved selection: an existing out-of-scope id is not re-checked', function (): void {
    // svc-old was in scope when picked but the entity has since narrowed its expertise,
    // so svc-old is no longer a candidate. This save re-persists svc-old AND adds the
    // in-scope svc-a. Only svc-a is checked; the save is NOT blocked by svc-old.
    $event = specialInterestsSavingEvent('people', ['svc-old', 'svc-a'], id: 'entry-1', previouslySaved: ['svc-old']);
    $listener = specialInterestsListener(['svc-a', 'cond-a']); // candidate set excludes svc-old

    expect(throwableFrom(fn () => $listener->handle($event)))->toBeNull();
});

it('does not scope-check (nor consult the resolver) when a save only removes selections', function (): void {
    // previously [svc-a, svc-b]; now [svc-a]: a pure removal. No newly-added ids, so the
    // resolver is never consulted and an unrelated save cannot be blocked.
    $event = specialInterestsSavingEvent('people', ['svc-a'], id: 'entry-1', previouslySaved: ['svc-a', 'svc-b']);
    $listener = specialInterestsListener([], expectResolverCall: false);

    expect(throwableFrom(fn () => $listener->handle($event)))->toBeNull();
});

it('still rejects a NEWLY-ADDED out-of-scope id even when other selections are grandfathered', function (): void {
    // svc-old is grandfathered (persisted, not re-checked); svc-x is newly added and out
    // of scope → the guarantee holds for additions.
    $event = specialInterestsSavingEvent('people', ['svc-old', 'svc-x'], id: 'entry-1', previouslySaved: ['svc-old']);
    $listener = specialInterestsListener(['svc-a']); // neither svc-old nor svc-x is a candidate; only svc-x is newly added

    expect(fn () => $listener->handle($event))
        ->toThrow(Exception::class, 'must be a condition or service associated');
});

it('reads no saved copy when nothing is authored', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('collectionHandle')->andReturn('people');
    $entry->shouldReceive('get')->andReturn([]);
    $entry->shouldReceive('id')->andReturn('entry-1');
    EntryFacade::shouldReceive('find')->never();

    expect(throwableFrom(fn () => specialInterestsListener([], expectResolverCall: false)->handle(new EntrySaving($entry))))
        ->toBeNull();
});

it('reads no saved copy of a new entry', function (): void {
    // A lookup of a null id would also find nothing, so only the missing call shows
    // that a new entry is taken to have no prior selection without one.
    $event = specialInterestsSavingEvent('people', ['svc-a'], id: null);
    EntryFacade::shouldReceive('find')->never();

    expect(throwableFrom(fn () => specialInterestsListener(['svc-a'])->handle($event)))->toBeNull();
});

it('logs each out-of-scope id once, as a list, with the entry and collection', function (): void {
    /** @var LegacyMockInterface $log */
    $log = Log::spy();
    // svc-x is second in the selection and in both fields, so a log that kept the
    // diff's keys or the duplicate would differ from a plain one-item list.
    $event = specialInterestsSavingEventFields('people', ['svc-a', 'svc-x'], ['svc-x']);

    expect(fn () => specialInterestsListener(['svc-a'])->handle($event))
        ->toThrow(Exception::class, 'must be a condition or service associated');

    $log->shouldHaveReceived('error')->once()->with(
        'ValidateSpecialInterestsScope::handle: Throwing exception: Special interest outside specialty scope',
        ['entry_id' => 'entry-1', 'collection' => 'people', 'out_of_scope' => ['svc-x']],
    );
});

it('refuses as a validation error at each field that holds a refused selection (UAMS-Web/aether-clinical#389)', function (array $selected, array $fields): void {
    /** @var list<string> $fields */
    $listener = specialInterestsListener(['svc-a', 'cond-a']);
    $event = specialInterestsSavingEvent('people', $selected);

    $refusal = mustBe(ValidationException::class, throwableFrom(fn () => $listener->handle($event)), 'the refusal');

    expect($refusal->status)->toBe(422)
        ->and(array_keys($refusal->errors()))->toBe($fields)
        ->and($refusal->validator->errors()->first($fields[0]))->toStartWith('A Special Interest must be a condition or service');
})->with([
    'a condition' => [['cond-x', 'svc-a'], ['special_interest_clinical_conditions']],
    'a service' => [['cond-a', 'svc-x'], ['special_interest_clinical_services']],
    'both' => [['cond-x', 'svc-x'], ['special_interest_clinical_conditions', 'special_interest_clinical_services']],
]);
