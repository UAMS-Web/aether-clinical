<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Mockery\LegacyMockInterface;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use UAMSWeb\Aether\Clinical\Listeners\AddProviderFieldsToPersonBlueprint;

/**
 * The provider fields are injected into the person blueprint (UAMS-Web/aether-clinical#6).
 *
 * `tests/Fixtures/person-sections.json` records the tabs, sections and field handles of
 * `aether-people`'s `person` blueprint before the ten fields left it. The tests rebuild that
 * blueprint without the ten, run the listener, and compare with the record.
 *
 * @command  vendor/bin/pest tests/Integration/PersonBlueprintFieldsTest.php
 */

/**
 * The handles the add-on injects.
 */
const INJECTED_HANDLES = [
    'podcast_guest_name_uams_health_talk',
    'clinical_specializations',
    'service_line',
    'clinical_locations',
    'expertise',
    'special_interest_clinical_conditions',
    'special_interest_clinical_services',
    'conditions',
    'treatments',
    'clinical_resources',
    'related_providers',
];

/**
 * The computed handles the add-on declares in the Computed Fields section, in display order
 * (UAMS-Web/aether-clinical#31).
 */
const COMPUTED_HANDLES = [
    'clinical_provider_profile_eligible_query',
    'brand_organizations',
    'asp_filter',
    'regions',
    'clinical_provider_entry',
];

/**
 * Read the recorded person layout.
 *
 * @return array<string, list<array{display: string, fields: list<string>}>> Sections keyed by tab handle.
 */
function recordedPersonLayout(): array
{
    /** @var array<string, list<array{display: string, fields: list<string>}>> */
    return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/person-sections.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The layout the listener leaves: the recorded one, with the computed fields ahead of the import.
 *
 * @return array<string, list<array{display: string, fields: list<string>}>> Sections keyed by tab handle.
 */
function expectedPersonLayout(): array
{
    $layout = recordedPersonLayout();
    // The care team field is newer than the record
    $after = array_search('Clinical Resources', array_column($layout['clinical_role'], 'display'), true);
    array_splice($layout['clinical_role'], (int) $after + 1, 0, [['display' => 'Care Team', 'fields' => ['related_providers']]]);
    $section = $layout['computed_fields'][0];
    $layout['computed_fields'][0] = ['display' => $section['display'], 'fields' => [...COMPUTED_HANDLES, ...$section['fields']]];

    return $layout;
}

/**
 * Build a person blueprint from the recorded layout, leaving out the injected fields and any
 * section that held nothing else, as the people add-on's blueprint does.
 *
 * @param  string  $namespace  The blueprint namespace.
 * @param  string  $handle  The blueprint handle.
 */
function personBlueprintWithout(string $namespace = 'collections.people', string $handle = 'person'): StatamicBlueprint
{
    $tabs = [];
    foreach (recordedPersonLayout() as $tab => $sections) {
        // A section made only of injected fields is not in the people blueprint at all
        $sections = array_values(array_filter(
            $sections,
            fn (array $section): bool => $section['fields'] === [] || array_diff($section['fields'], INJECTED_HANDLES) !== [],
        ));

        $tabs[$tab] = ['display' => $tab, 'sections' => array_map(
            fn (array $section): array => [
                'display' => $section['display'],
                'fields' => array_map(
                    fn (string $field): array => ['handle' => $field, 'field' => ['type' => 'text']],
                    array_values(array_diff($section['fields'], INJECTED_HANDLES)),
                ),
            ],
            $sections,
        )];
    }

    $blueprint = new StatamicBlueprint;
    $blueprint->setHandle($handle);
    $blueprint->setNamespace($namespace);
    $blueprint->setContents(['tabs' => $tabs]);

    return $blueprint;
}

/**
 * Read the tabs of a blueprint's contents.
 *
 * @return array<string, array{sections: list<array{display: string, fields: list<array{handle: string, field: mixed, config?: mixed}>}>}> The tabs by handle.
 */
function tabsOf(StatamicBlueprint $blueprint): array
{
    /** @var array<string, array{sections: list<array{display: string, fields: list<array{handle: string, field: mixed, config?: mixed}>}>}> $tabs */
    $tabs = $blueprint->contents()['tabs'];

    return $tabs;
}

/**
 * Read the layout of a blueprint as the recorded layout is shaped.
 *
 * @return array<string, list<array{display: string, fields: list<string>}>> Sections keyed by tab handle.
 */
function layoutOf(StatamicBlueprint $blueprint): array
{
    $layout = [];
    foreach (tabsOf($blueprint) as $tab => $contents) {
        foreach ($contents['sections'] as $section) {
            $layout[$tab][] = ['display' => $section['display'], 'fields' => array_map(
                fn (array $field): string => $field['handle'],
                $section['fields'],
            )];
        }
    }

    return $layout;
}

it('puts the provider fields in the tabs, sections and order the person blueprint had', function (): void {
    $blueprint = personBlueprintWithout();

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    expect(layoutOf($blueprint))->toBe(expectedPersonLayout());
});

it("puts the removed sections back in their places on the people add-on's own blueprint", function (): void {
    // Read the blueprint aether-people ships, which has none of the four sections
    $blueprint = mustBe(StatamicBlueprint::class, Blueprint::in('collections/people')->get('person'), 'the person blueprint');

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    /** @var array<string, array{sections: list<array{display?: string, collapsible?: bool}>}> $tabs */
    $tabs = $blueprint->contents()['tabs'];
    $names = fn (string $tab): array => array_map(fn (array $section): string => $section['display'] ?? '', $tabs[$tab]['sections']);

    expect($names('associated_media'))->toBe(['Featured Videos', 'UAMS Health Talk Podcast', 'Reference Webpages'])
        ->and($tabs['associated_media']['sections'][1]['collapsible'] ?? false)->toBeTrue()
        ->and(array_slice($names('clinical_role'), 4, 5))->toBe(['Areas of Expertise', 'Conditions', 'Treatments and Procedures', 'Clinical Resources', 'Care Team'])
        ->and($tabs['clinical_role']['sections'][5])->not->toHaveKey('collapsible');
});

it('declares the five computed fields read-only, with the handles and labels aether-people gave them', function (): void {
    $blueprint = personBlueprintWithout();

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $found = [];
    foreach (tabsOf($blueprint)['computed_fields']['sections'] as $section) {
        foreach ($section['fields'] as $field) {
            if (in_array($field['handle'], COMPUTED_HANDLES, true)) {
                $found[$field['handle']] = json_encode($field, JSON_THROW_ON_ERROR);
            }
        }
    }

    expect(array_keys($found))->toBe(COMPUTED_HANDLES)
        ->and($found['clinical_provider_profile_eligible_query'] ?? '')->toContain('"display":"Is this person eligible for a UAMS Health clinical provider profile?"', '"visibility":"computed"')
        ->and($found['brand_organizations'] ?? '')->toContain('"field":"uamsweb_schema.brand_organizations"', '"display":"Third-Party Brand Organization"', '"visibility":"computed"')
        ->and($found['asp_filter'] ?? '')->toContain('"display":"Ajax Search Pro Search Filter"', '"visibility":"computed"')
        ->and($found['regions'] ?? '')->toContain('"field":"aether-shared::uamsweb_common_address.regions"', '"visibility":"computed"')
        ->and($found['clinical_provider_entry'] ?? '')->toContain('"display":"Clinical Provider Entry"', '"max_items":1', '"visibility":"computed"');
});

it('keeps the field reference and configuration each field had', function (): void {
    $blueprint = personBlueprintWithout();

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $found = [];
    foreach (tabsOf($blueprint) as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (in_array($field['handle'], INJECTED_HANDLES, true)) {
                    $found[$field['handle']] = json_encode($field, JSON_THROW_ON_ERROR);
                }
            }
        }
    }

    expect($found)->toHaveCount(11)
        ->and($found['related_providers'] ?? '')->toContain('"field":"aether-clinical::uamsweb_common_fad.providers"', '"query_scopes":["exclude_self","clinical_provider_eligible_people"]', '"localizable":false')
        ->and($found['service_line'] ?? '')->toContain('"field":"aether-clinical::uamsweb_common_fad.service_line"', '"localizable":false')
        ->and($found['clinical_locations'] ?? '')->toContain('"validate":["required_unless:clinical_separated_query,true","sometimes"]');
});

it('does not add a computed field an imported fieldset already supplies', function (): void {
    $blueprint = personBlueprintWithout();
    $tabs = tabsOf($blueprint);
    Fieldset::addNamespace('probe', __DIR__.'/../Fixtures/ProbeFieldsets');
    $tabs['computed_fields']['sections'][0]['fields'] = [['import' => 'probe::clinical_computed']];
    $blueprint->setContents(['tabs' => $tabs]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $handles = array_map(fn (array $field): string => is_string($handle = data_get($field, 'handle')) ? $handle : 'import', tabsOf($blueprint)['computed_fields']['sections'][0]['fields']);
    expect($handles)->toBe(['import'])
        ->and($blueprint->hasField('clinical_provider_entry'))->toBeTrue();
});

it('adds nothing on a second dispatch', function (): void {
    $blueprint = personBlueprintWithout();
    $listener = new AddProviderFieldsToPersonBlueprint;

    $listener->handle(new EntryBlueprintFound($blueprint));
    $listener->handle(new EntryBlueprintFound($blueprint));

    expect(layoutOf($blueprint))->toBe(expectedPersonLayout());
});

it('leaves a blueprint other than the person blueprint alone', function (string $namespace, string $handle): void {
    $blueprint = personBlueprintWithout($namespace, $handle);
    $before = layoutOf($blueprint);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    expect(layoutOf($blueprint))->toBe($before);
})->with([
    'another people blueprint' => ['collections.people', 'people_group'],
    'another collection' => ['collections.pages', 'person'],
]);

it('skips a field whose tab is missing and keeps the rest', function (): void {
    $blueprint = personBlueprintWithout();
    $tabs = tabsOf($blueprint);
    unset($tabs['associated_media']);
    $blueprint->setContents(['tabs' => $tabs]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $handles = collect(layoutOf($blueprint))->flatten()->all();
    expect($handles)->not->toContain('podcast_guest_name_uams_health_talk')
        ->and($handles)->toContain('expertise');
});

it('adds a missing section with no section to follow at the end of its tab', function (): void {
    $blueprint = personBlueprintWithout();
    $tabs = tabsOf($blueprint);
    $tabs['clinical_role']['sections'] = array_values(array_filter(
        $tabs['clinical_role']['sections'],
        fn (array $section): bool => $section['display'] !== 'Locations',
    ));
    $blueprint->setContents(['tabs' => $tabs]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $sections = layoutOf($blueprint)['clinical_role'];
    expect(end($sections))->toBe(['display' => 'Locations', 'fields' => ['clinical_locations']]);
});

it('leaves the person blueprint without the fields when the listener is not run', function (): void {
    $blueprint = personBlueprintWithout();

    foreach (INJECTED_HANDLES as $handle) {
        expect($blueprint->hasField($handle))->toBeFalse();
    }
});

/**
 * Build a person blueprint with the given tabs, each a list of sections.
 *
 * @param  array<string, list<array<string, mixed>>>  $tabs  Sections keyed by tab handle.
 */
function personBlueprintWithTabs(array $tabs): StatamicBlueprint
{
    $blueprint = new StatamicBlueprint;
    $blueprint->setHandle('person');
    $blueprint->setNamespace('collections.people');
    $blueprint->setContents(['tabs' => array_map(fn (array $sections): array => ['sections' => $sections], $tabs)]);

    return $blueprint;
}

/**
 * A section holding text fields with the given handles.
 *
 * @param  list<string>  $handles  The field handles.
 * @return array{display: string, fields: list<array{handle: string, field: array{type: string}}>} The section.
 */
function personSectionOf(string $display, array $handles): array
{
    return ['display' => $display, 'fields' => array_map(fn (string $handle): array => ['handle' => $handle, 'field' => ['type' => 'text']], $handles)];
}

it('leaves an event whose blueprint is not a blueprint alone', function (): void {
    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound(null));
})->throwsNoExceptions();

it('logs each field whose tab the blueprint lacks', function (): void {
    /** @var LegacyMockInterface $log */
    $log = Log::spy();

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound(personBlueprintWithTabs([])));

    // One warning for each of the sixteen fields, each naming its tab and field
    $log->shouldHaveReceived('warning')->times(16);
    $log->shouldHaveReceived('warning', ['The person blueprint has no associated_media tab, so the podcast_guest_name_uams_health_talk field was not added.'])->once();
});

it('does not add a field a prefixed import supplies under its prefixed handle', function (): void {
    Fieldset::addNamespace('probe', __DIR__.'/../Fixtures/ProbeFieldsets');
    $blueprint = personBlueprintWithTabs([
        'computed_fields' => [['display' => 'Computed Fields', 'fields' => [['import' => 'probe::clinical_computed_unprefixed', 'prefix' => 'clinical_']]]],
    ]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $handles = array_map(fn (array $field): string => is_string($handle = data_get($field, 'handle')) ? $handle : 'import', tabsOf($blueprint)['computed_fields']['sections'][0]['fields']);
    expect($handles)->toBe(['import', 'brand_organizations', 'asp_filter', 'regions']);
});

it('puts a field with no sibling first in a section that already has fields', function (): void {
    $blueprint = personBlueprintWithTabs(['clinical_role' => [personSectionOf('Locations', ['first_field', 'second_field'])]]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    expect(layoutOf($blueprint)['clinical_role'][0])->toBe(['display' => 'Locations', 'fields' => ['clinical_locations', 'first_field', 'second_field']]);
});

it('places a field in the first of two sections with its display name', function (): void {
    $blueprint = personBlueprintWithTabs(['clinical_role' => [personSectionOf('Locations', ['first_field']), personSectionOf('Locations', ['second_field'])]]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $sections = layoutOf($blueprint)['clinical_role'];
    expect(array_slice($sections, 0, 2))->toBe([
        ['display' => 'Locations', 'fields' => ['clinical_locations', 'first_field']],
        ['display' => 'Locations', 'fields' => ['second_field']],
    ]);
});

it('adds a missing section after the first of two sections it follows', function (): void {
    $blueprint = personBlueprintWithTabs(['associated_media' => [personSectionOf('Featured Videos', ['first_field']), personSectionOf('Featured Videos', ['second_field'])]]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $displays = array_map(fn (array $section): string => $section['display'], layoutOf($blueprint)['associated_media']);
    expect($displays)->toBe(['Featured Videos', 'UAMS Health Talk Podcast', 'Featured Videos']);
});

it('adds a missing section with its display, its fields, then its collapsible flag', function (): void {
    $blueprint = personBlueprintWithTabs(['associated_media' => [personSectionOf('Featured Videos', ['first_field'])]]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $section = tabsOf($blueprint)['associated_media']['sections'][1];
    expect(array_keys($section))->toBe(['display', 'fields', 'collapsible'])
        ->and($section['display'])->toBe('UAMS Health Talk Podcast')
        ->and(array_column($section['fields'], 'handle'))->toBe(['podcast_guest_name_uams_health_talk']);
});

it('registers the listener for the entry blueprint event', function (): void {
    expect(app('events')->hasListeners(EntryBlueprintFound::class))->toBeTrue();
});

it('parses the fields file once when many person blueprints are resolved', function (): void {
    AddProviderFieldsToPersonBlueprint::flush();
    $before = AddProviderFieldsToPersonBlueprint::parseCount();

    // Each blueprint differs from the last, so each one is placed and reads the fields
    for ($i = 0; $i < 5; $i++) {
        $blueprint = personBlueprintWithout();
        $tabs = tabsOf($blueprint);
        $tabs['clinical_role']['sections'][] = ['display' => 'Extra '.$i, 'fields' => []];
        $blueprint->setContents(['tabs' => $tabs]);

        (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));
    }

    expect(AddProviderFieldsToPersonBlueprint::parseCount() - $before)->toBe(1);
});

it('gives a blueprint the same layout whether or not an earlier one was placed', function (): void {
    AddProviderFieldsToPersonBlueprint::flush();
    $cold = personBlueprintWithout();
    $warm = personBlueprintWithout();

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($cold));
    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($warm));

    expect(layoutOf($warm))->toBe(layoutOf($cold))
        ->and(layoutOf($warm))->toBe(expectedPersonLayout())
        ->and($warm->contents())->toBe($cold->contents());
});

it('places the fields into a blueprint that changed since the last one was placed', function (): void {
    AddProviderFieldsToPersonBlueprint::flush();
    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound(personBlueprintWithout()));

    $edited = personBlueprintWithout();
    $tabs = tabsOf($edited);
    $tabs['clinical_role']['sections'][] = ['display' => 'Added Later', 'fields' => [['handle' => 'added_later', 'field' => ['type' => 'text']]]];
    $edited->setContents(['tabs' => $tabs]);

    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($edited));

    $handles = collect(layoutOf($edited))->flatten()->all();
    expect($handles)->toContain('added_later', 'expertise', 'clinical_locations');
});

it('places a field again once the fieldset a blueprint imports stops supplying it', function (): void {
    AddProviderFieldsToPersonBlueprint::flush();

    // Build the blueprint, with the computed fields section holding only the import
    $importing = function (): StatamicBlueprint {
        $blueprint = personBlueprintWithout();
        $tabs = tabsOf($blueprint);
        $tabs['computed_fields']['sections'][0]['fields'] = [['import' => 'changing::computed']];
        $blueprint->setContents(['tabs' => $tabs]);

        return $blueprint;
    };

    // The handles of the computed fields section once the listener has run
    $placed = function (StatamicBlueprint $blueprint): array {
        (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

        return array_map(fn (array $field): string => is_string($handle = data_get($field, 'handle')) ? $handle : 'import', tabsOf($blueprint)['computed_fields']['sections'][0]['fields']);
    };

    // Saving a namespaced fieldset needs the namespace registered, and writes under the test host's fieldset directory, which is removed below
    Fieldset::addNamespace('changing', sys_get_temp_dir().'/aether-clinical-no-such-fieldsets');
    $directory = __DIR__.'/../Fixtures/HostFieldsets/vendor/changing';
    $fieldset = mustBe(Statamic\Fields\Fieldset::class, Fieldset::make('changing::computed'), 'the fieldset');

    try {
        // The fieldset supplies the field, so the listener adds nothing for it
        $fieldset->setContents(['title' => 'Computed', 'fields' => [['handle' => 'clinical_provider_entry', 'field' => ['type' => 'text']]]]);
        $fieldset->save();
        $before = $placed($importing());

        // The fieldset changes in the same process, and an identical blueprint is resolved again
        $fieldset->setContents(['title' => 'Computed', 'fields' => [['handle' => 'unrelated_field', 'field' => ['type' => 'text']]]]);
        $fieldset->save();
        $after = $placed($importing());
    } finally {
        app('files')->deleteDirectory($directory);
    }

    expect($before)->toContain('import')
        ->and($before)->not->toContain('clinical_provider_entry')
        ->and($after)->toContain('import', 'clinical_provider_entry');
});
