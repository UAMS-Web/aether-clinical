<?php

declare(strict_types=1);

use Statamic\Auth\File\User as FileUser;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Field;
use UAMSWeb\Aether\Clinical\Listeners\HideProviderQualificationField;
use UAMSWeb\Aether\Clinical\Listeners\KeepProviderQualification;
use UAMSWeb\Aether\Clinical\Support\Locations\ProviderQualification;

covers(HideProviderQualificationField::class, KeepProviderQualification::class, ProviderQualification::class);

/**
 * Only a Super Admin sees and sets how providers at a location can qualify (#197).
 *
 * @command  vendor/bin/pest tests/Integration/Listeners/ProviderQualificationFieldTest.php
 */

/**
 * Sign in a user who is, or is not, a Super Admin.
 */
function qualificationSignIn(bool $super): void
{
    $user = mustBe(FileUser::class, User::make(), 'a user');
    $user->id($super ? 'qualification-super' : 'qualification-editor');
    $user->email($super ? 'super@example.test' : 'editor@example.test');
    $user->data(['super' => $super]);
    $user->save();

    test()->actingAs($user);
    Blink::flush();
}

/**
 * A new location, unsaved.
 */
function qualificationLocation(string $id): EntryInstance
{
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection('clinical_locations');
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->blueprint('location');
    $entry->data(['title' => $id]);

    return $entry;
}

/**
 * The saved location, read again.
 */
function savedLocation(string $id): EntryInstance
{
    Blink::flush();

    return mustBe(EntryInstance::class, Entry::find($id), 'the location '.$id);
}

/**
 * The location blueprint as the signed-in user is given it.
 */
function qualificationBlueprint(string $id): Blueprint
{
    return mustBe(Blueprint::class, savedLocation($id)->blueprint(), 'the location blueprint');
}

beforeEach(function (): void {
    Stache::clear();
    Collection::make('clinical_locations')->save();

    $location = qualificationLocation('clinic');
    $location->set(ProviderQualification::FIELD, 'every_provider');
    $location->saveQuietly();

    qualificationLocation('plain')->saveQuietly();
});

it('offers a Super Admin the three choices, usual rules first and default', function (): void {
    qualificationSignIn(super: true);

    $field = mustBe(Field::class, qualificationBlueprint('plain')->field(ProviderQualification::FIELD), 'the field');

    expect(array_column((array) $field->get('options'), 'key'))->toBe(array_column(ProviderQualification::cases(), 'value'))
        ->and($field->get('default'))->toBe(ProviderQualification::UsualRules->value)
        ->and($field->get('display'))->toBe('How can providers here qualify?');
});

it('reads a location with no stored value as the usual rules only', function (): void {
    expect(ProviderQualification::fromStored(savedLocation('plain')->value(ProviderQualification::FIELD)))->toBe(ProviderQualification::UsualRules)
        ->and(ProviderQualification::fromStored(savedLocation('clinic')->value(ProviderQualification::FIELD)))->toBe(ProviderQualification::EveryProvider)
        ->and(ProviderQualification::fromStored('treatment_team'))->toBe(ProviderQualification::TreatmentTeam)
        ->and(ProviderQualification::fromStored('nonsense'))->toBe(ProviderQualification::UsualRules);
});

it('hides the field from a user who is not a Super Admin', function (): void {
    qualificationSignIn(super: false);

    expect(qualificationBlueprint('clinic')->hasField(ProviderQualification::FIELD))->toBeFalse()
        ->and(qualificationBlueprint('clinic')->hasField('title'))->toBeTrue();
});

it('leaves the blueprint whole with no signed-in user', function (): void {
    expect(qualificationBlueprint('clinic')->hasField(ProviderQualification::FIELD))->toBeTrue();
});

it('keeps the stored value through a save by another user, whatever it carries', function (?string $sent): void {
    qualificationSignIn(super: false);

    $location = savedLocation('clinic');
    $location->set(ProviderQualification::FIELD, $sent);
    $location->save();

    expect(savedLocation('clinic')->get(ProviderQualification::FIELD))->toBe('every_provider');
})->with(['another choice' => 'treatment_team', 'nothing' => null]);

it('stores no value another user sends for a location that had none', function (): void {
    qualificationSignIn(super: false);

    $existing = savedLocation('plain');
    $existing->set(ProviderQualification::FIELD, 'every_provider');
    $existing->save();

    $new = qualificationLocation('copy');
    $new->set(ProviderQualification::FIELD, 'every_provider');
    $new->save();

    expect(savedLocation('plain')->get(ProviderQualification::FIELD))->toBeNull()
        ->and(savedLocation('copy')->get(ProviderQualification::FIELD))->toBeNull();
});

it('stores the value a Super Admin sets', function (): void {
    qualificationSignIn(super: true);

    $location = savedLocation('clinic');
    $location->set(ProviderQualification::FIELD, 'treatment_team');
    $location->save();

    expect(savedLocation('clinic')->get(ProviderQualification::FIELD))->toBe('treatment_team');
});

it('keeps the value a save with no signed-in user sets', function (): void {
    $location = savedLocation('plain');
    $location->set(ProviderQualification::FIELD, 'treatment_team');
    $location->save();

    expect(savedLocation('plain')->get(ProviderQualification::FIELD))->toBe('treatment_team');
});
