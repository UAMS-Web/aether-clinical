<?php

declare(strict_types=1);

use Statamic\Auth\File\User;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\People\EditingScope\EditingScope;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;

covers(ServiceProvider::class);

/*
|--------------------------------------------------------------------------
| Locations register with the people editing scope
|--------------------------------------------------------------------------
|
| `clinical_locations` registers with the registry in `uams-web/aether-people` so a clinic's
| editors change their own locations only (UAMS-Web/aether-clinical#126, decided on
| UAMS-Web/aether-clinical#125). `clinical_resources` links to no organization, and the
| reference collections have no owner, so none of them is registered.
|
| @command vendor/bin/pest tests/Integration/EditingScopeRegistrationTest.php
*/

/**
 * An unsaved entry of a collection, on its served blueprint.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $blueprint  The blueprint handle.
 * @param  array<string, mixed>  $data  The entry data.
 */
function scopeTestEntry(string $collection, string $blueprint, array $data = []): Entry
{
    $entry = new Entry;
    $entry->collection((new Collection)->handle($collection));
    $entry->blueprint($blueprint);
    $entry->data($data);

    return $entry;
}

/**
 * An unsaved, non-super user in no group.
 */
function scopeTestEditor(): User
{
    $user = new User;
    $user->id('scope-test-editor');
    $user->email('editor@example.test');

    return $user;
}

it('registers the locations collection with the editing scope', function (): void {
    expect(app(EditingScopeRegistry::class)->has('clinical_locations'))->toBeTrue();
});

it('leaves every other clinical collection out of the editing scope', function (string $collection): void {
    expect(app(EditingScopeRegistry::class)->has($collection))->toBeFalse();
})->with([
    'clinical_resources' => 'clinical_resources',
    'clinical_conditions' => 'clinical_conditions',
    'clinical_expertise' => 'clinical_expertise',
    'clinical_services' => 'clinical_services',
    'clinical_specializations' => 'clinical_specializations',
    'patient_types' => 'patient_types',
]);

it('registers locations without naming fields, so the scope reads every organization link', function (): void {
    expect(app(EditingScopeRegistry::class)->fields('clinical_locations'))->toBeNull();
});

it('declares the care team field as a sync that rewrites people', function (): void {
    expect(app(EditingScopeRegistry::class)->syncs('people'))->toContain(['field' => 'related_providers', 'target' => 'people']);
});

it('reads the service line of a location as its organizations', function (): void {
    $entry = scopeTestEntry('clinical_locations', 'location', ['service_line' => ['org-a', 'org-b']]);

    expect(app(EditingScope::class)->entryOrganizationIds($entry))->toBe(['org-a', 'org-b']);
});

it('reads no organization from a location that links to none', function (): void {
    $entry = scopeTestEntry('clinical_locations', 'location');

    expect(app(EditingScope::class)->entryOrganizationIds($entry))->toBe([]);
});

it('keeps a scoped editor out of a location that links to none of their organizations', function (): void {
    $scope = app(EditingScope::class);
    $entry = scopeTestEntry('clinical_locations', 'location', ['service_line' => ['org-a']]);
    $editor = scopeTestEditor();

    expect($scope->governs($entry))->toBeTrue()
        ->and($scope->mayActOn($editor, $entry))->toBeFalse();
});

it('leaves a resource to Statamic, whoever asks', function (): void {
    $scope = app(EditingScope::class);
    $entry = scopeTestEntry('clinical_resources', 'article');
    $editor = scopeTestEditor();

    expect($scope->governs($entry))->toBeFalse()
        ->and($scope->mayActOn($editor, $entry))->toBeTrue();
});
