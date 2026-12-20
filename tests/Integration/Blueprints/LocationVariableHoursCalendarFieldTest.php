<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/*
|--------------------------------------------------------------------------
| The location's calendar for variable hours (UAMS-Web/aether-clinical#291)
|--------------------------------------------------------------------------
|
| Inside the branch where a location's hours vary, a yes/no field asks whether they are on a
| calendar. No keeps the written description; Yes shows a required LiveWhale calendar ID instead.
| Statamic evaluates a field's `if` in the Control Panel only, so the test reads the conditions the
| blueprint declares and applies the two operators it uses (`equals` and `not`) to the three states:
| hours that do not vary, hours that vary without a calendar, and hours on a calendar.
|
| @command vendor/bin/pest tests/Integration/Blueprints/LocationVariableHoursCalendarFieldTest.php
*/

/**
 * The location blueprint's hours fields that matter here, keyed by handle, with `if` and `validate` read.
 *
 * @return array<string, array{if: array<string, string>, validate: list<string>}>
 */
function locationVariableHoursFields(): array
{
    /** @var array{tabs: array<string, array{sections: list<array{fields: list<array<string, mixed>>}>}>} $parsed */
    $parsed = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));

    $wanted = ['hours_calendar_query', 'hours_calendar_id', 'variable_hours_description'];
    $found = [];

    foreach ($parsed['tabs'] as $tab) {
        foreach ($tab['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                $handle = $field['handle'] ?? null;

                if (! in_array($handle, $wanted, true)) {
                    continue;
                }

                // A field is either an inline definition or a reference carrying its overrides in `config`
                /** @var array{if?: array<string, string>, validate?: list<string>} $config */
                $config = $field['config'] ?? $field['field'];

                $found[$handle] = ['if' => $config['if'] ?? [], 'validate' => $config['validate'] ?? []];
            }
        }
    }

    expect(array_keys($found))->toEqualCanonicalizing($wanted);

    return $found;
}

/**
 * Whether every condition of a field passes for the values, under the two operators the blueprint uses.
 *
 * @param  array<string, string>  $conditions
 * @param  array<string, bool|null>  $values
 */
function locationVariableHoursShows(array $conditions, array $values): bool
{
    foreach ($conditions as $handle => $condition) {
        $actual = $values[$handle] ?? null;

        $passes = match ($condition) {
            'equals true' => $actual === true,
            'equals false' => $actual === false,
            'not true' => $actual !== true,
            default => throw new RuntimeException("Unhandled condition `{$condition}` on `{$handle}`."),
        };

        if (! $passes) {
            return false;
        }
    }

    return true;
}

/**
 * The fields of the new branch an editor sees, and of those the ones that are required.
 *
 * @param  array<string, bool|null>  $values
 * @return array{shown: list<string>, required: list<string>}
 */
function locationVariableHoursState(array $values): array
{
    $shown = [];
    $required = [];

    foreach (locationVariableHoursFields() as $handle => $field) {
        if (! locationVariableHoursShows($field['if'], $values)) {
            continue;
        }

        $shown[] = $handle;

        if (in_array('required', $field['validate'], true)) {
            $required[] = $handle;
        }
    }

    sort($shown);
    sort($required);

    return ['shown' => $shown, 'required' => $required];
}

it('shows none of the new fields when the hours do not vary', function (): void {
    expect(locationVariableHoursState(['hours_variable_query' => false]))->toBe(['shown' => [], 'required' => []]);
});

it('shows the question and the description, both required, when the hours vary without a calendar', function (): void {
    $expected = ['hours_calendar_query', 'variable_hours_description'];

    expect(locationVariableHoursState(['hours_variable_query' => true, 'hours_calendar_query' => false]))
        ->toBe(['shown' => $expected, 'required' => $expected]);
});

it('shows the question and the calendar ID, both required, and no description, when the hours are on a calendar', function (): void {
    $expected = ['hours_calendar_id', 'hours_calendar_query'];

    expect(locationVariableHoursState(['hours_variable_query' => true, 'hours_calendar_query' => true]))
        ->toBe(['shown' => $expected, 'required' => $expected]);
});

it('keeps the description for a location saved before the calendar question existed', function (): void {
    expect(locationVariableHoursState(['hours_variable_query' => true, 'hours_calendar_query' => null])['shown'])
        ->toBe(['hours_calendar_query', 'variable_hours_description']);
});
