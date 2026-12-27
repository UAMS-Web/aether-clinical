<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint;
use Symfony\Component\Yaml\Yaml;

/**
 * Put the provider fields back on the person blueprint, in the sections they had.
 *
 * The `people` collection belongs to `aether-people`, and its `person` blueprint no longer
 * carries the ten fields that read clinical data, or the five computed fields that report it.
 * This add-on owns the clinical collections and the `uamsweb_common_fad` fieldset, so it adds
 * those fields to `collections/people`: with this add-on installed the person blueprint shows
 * them where it did before the move, and without it the blueprint has none of them
 * (UAMS-Web/aether-clinical#6 and #31). `related_providers` is newer than the move
 * (UAMS-Web/uams-statamic#135).
 *
 * `resources/person-blueprint-fields.yaml` records, for each field, the tab and section it
 * sits in, the sibling it follows and the configuration the person blueprint gave it.
 */
final class AddProviderFieldsToPersonBlueprint
{
    /**
     * The blueprint namespace the people collection serves its blueprints under.
     */
    public const string NAMESPACE = 'collections.people';

    /**
     * The handle of the person blueprint.
     */
    public const string HANDLE = 'person';

    /**
     * The fields file as parsed, kept for the life of the process: the file ships with the add-on and does not change.
     *
     * @var list<array{handle: string, field: string|array<string, mixed>, tab: string, section: string, after: string|null, section_after?: string, collapsible?: bool, config?: array<string, mixed>}>|null
     */
    private static ?array $parsed = null;

    // The tests read this count as a difference between two readings, so its starting value is never observed
    // @pest-mutate-ignore: DecrementInteger, IncrementInteger
    /**
     * How many times the fields file has been parsed.
     */
    private static int $parseCount = 0;

    /**
     * The last placement: the contents it was given, the imported handles it saw and the contents it produced.
     *
     * @var array{contents: array<mixed>, imported: list<string>, result: array<mixed>}|null
     */
    private static ?array $placed = null;

    /**
     * Add the provider fields to the person blueprint.
     *
     * A field the blueprint already has is left where it is, so a second dispatch adds nothing.
     * A field whose tab the blueprint lacks is skipped and logged, never placed elsewhere.
     *
     * @param  EntryBlueprintFound  $event  The event Statamic dispatches when it finds an entry blueprint.
     */
    public function handle(EntryBlueprintFound $event): void
    {
        $blueprint = $event->blueprint;

        // Leave every blueprint but the person blueprint alone
        if (! $blueprint instanceof Blueprint || $blueprint->namespace() !== self::NAMESPACE || $blueprint->handle() !== self::HANDLE) {
            return;
        }

        // The contents as found, and the handles the fieldsets they import supply right now
        $contents = $blueprint->contents();
        $imported = self::importedHandlesOf($contents);

        // The same contents and imports as the last blueprint get the same result, so reuse it. A blueprint
        // edited since, or a fieldset whose handles changed, differs on one of the two and is placed afresh.
        if (self::$placed !== null && self::$placed['contents'] === $contents && self::$placed['imported'] === $imported) {
            $blueprint->setContents(self::$placed['result']);

            return;
        }

        // Place each field into the contents
        $result = $contents;
        foreach (self::fields() as $field) {
            $result = self::place($result, $field, $imported);
        }

        self::$placed = ['contents' => $contents, 'imported' => $imported, 'result' => $result];

        $blueprint->setContents($result);
    }

    /**
     * Forget what the listener kept for the life of the process: the parsed fields and the last placement.
     */
    public static function flush(): void
    {
        self::$parsed = null;
        self::$placed = null;
    }

    /**
     * How many times the fields file has been parsed since the process started or the cache was flushed.
     */
    public static function parseCount(): int
    {
        return self::$parseCount;
    }

    /**
     * The fields to add, in the order the person blueprint showed them.
     *
     * @return list<array{handle: string, field: string|array<string, mixed>, tab: string, section: string, after: string|null, section_after?: string, collapsible?: bool, config?: array<string, mixed>}> The field definitions.
     */
    public static function fields(): array
    {
        return self::$parsed ??= self::parseFields();
    }

    /**
     * Read the fields file.
     *
     * @return list<array{handle: string, field: string|array<string, mixed>, tab: string, section: string, after: string|null, section_after?: string, collapsible?: bool, config?: array<string, mixed>}> The field definitions.
     */
    private static function parseFields(): array
    {
        self::$parseCount++;

        $parsed = Yaml::parseFile(\dirname(__DIR__, 2).'/resources/person-blueprint-fields.yaml');
        // The file ships with the add-on and parses to a map with a fields list, so both
        // operands are false and `||` and `&&` give the same result; only a broken file differs.
        // @pest-mutate-ignore: BooleanOrToBooleanAnd
        if (! \is_array($parsed) || ! \is_array($parsed['fields'] ?? null)) {
            throw new RuntimeException('resources/person-blueprint-fields.yaml has no fields list.');
        }

        // A YAML sequence parses to a list, so array_values() returns it unchanged.
        // @pest-mutate-ignore: UnwrapArrayValues
        /** @var list<array{handle: string, field: string|array<string, mixed>, tab: string, section: string, after: string|null, section_after?: string, collapsible?: bool, config?: array<string, mixed>}> */
        return array_values($parsed['fields']);
    }

    /**
     * The handles an imported fieldset gives the blueprint.
     *
     * A fieldset the blueprint imports can supply one of the fields declared here. Adding a field the
     * import already supplies would make Statamic throw a duplicate field exception.
     *
     * @param  array<string, mixed>  $entry  A field entry of a blueprint section.
     * @return list<string> The handles the entry imports, or none when it imports nothing.
     */
    private static function importedHandles(array $entry): array
    {
        if (! \is_string($entry['import'] ?? null)) {
            return [];
        }

        // Prefix each handle the way the blueprint does
        $prefix = \is_string($entry['prefix'] ?? null) ? $entry['prefix'] : '';
        $fieldset = Fieldset::find($entry['import']);

        // The keys of a collection's keys() are already 0, 1, 2 and on, so array_values() changes nothing.
        // @pest-mutate-ignore: UnwrapArrayValues
        return $fieldset === null ? [] : array_values($fieldset->fields()->all()->keys()->map(fn (string $handle): string => $prefix.$handle)->all());
    }

    /**
     * The handles the fieldsets a blueprint's contents import supply, in the order the contents name them.
     *
     * @param  array<mixed>  $contents  The blueprint's contents.
     * @return list<string> The handles, with a repeat where two imports supply one.
     */
    private static function importedHandlesOf(array $contents): array
    {
        /** @var array<string, array{sections?: list<array{fields?: list<array<string, mixed>>}>}> $tabs */
        $tabs = \is_array($contents['tabs'] ?? null) ? $contents['tabs'] : [];

        $handles = [];
        foreach ($tabs as $tab) {
            foreach ($tab['sections'] ?? [] as $section) {
                foreach ($section['fields'] ?? [] as $entry) {
                    array_push($handles, ...self::importedHandles($entry));
                }
            }
        }

        return $handles;
    }

    /**
     * Place one field into blueprint contents.
     *
     * @param  array<mixed>  $contents  The blueprint's contents.
     * @param  array{handle: string, field: string|array<string, mixed>, tab: string, section: string, after: string|null, section_after?: string, collapsible?: bool, config?: array<string, mixed>}  $field  The field to place.
     * @param  list<string>  $imported  The handles the contents' imports supply.
     * @return array<mixed> The contents with the field placed, or unchanged.
     */
    private static function place(array $contents, array $field, array $imported): array
    {
        // Find the tab, or log and stop when the blueprint has none
        /** @var array<string, array{display?: string, sections?: list<array{display?: string, collapsible?: bool, fields?: list<array<string, mixed>>}>}> $tabs */
        $tabs = \is_array($contents['tabs'] ?? null) ? $contents['tabs'] : [];
        if (! isset($tabs[$field['tab']])) {
            Log::warning("The person blueprint has no {$field['tab']} tab, so the {$field['handle']} field was not added.");

            return $contents;
        }

        // Skip a field the blueprint already has
        foreach ($tabs as $tab) {
            foreach ($tab['sections'] ?? [] as $section) {
                foreach ($section['fields'] ?? [] as $existing) {
                    // Field handles are non-numeric strings, which loose and strict in_array() compare alike.
                    // @pest-mutate-ignore: TrueToFalse
                    if (($existing['handle'] ?? null) === $field['handle'] || \in_array($field['handle'], $imported, true)) {
                        return $contents;
                    }
                }
            }
        }

        // Find the section by its display name, or add it where the person blueprint had it
        $sections = $tabs[$field['tab']]['sections'] ?? [];
        $index = null;
        foreach ($sections as $position => $section) {
            if (($section['display'] ?? null) === $field['section']) {
                $index = $position;
                break;
            }
        }

        if ($index === null) {
            $section = ['display' => $field['section'], 'fields' => []];
            if ($field['collapsible'] ?? false) {
                $section['collapsible'] = true;
            }

            // Follow the section it followed, or go last when that one is not there
            $index = \count($sections);
            foreach ($sections as $position => $existing) {
                // A section's display is a string or absent (read as null), which neither `false` nor
                // `true` is identical to, so the default only ever stops a match.
                // @pest-mutate-ignore: FalseToTrue
                if (($existing['display'] ?? null) === ($field['section_after'] ?? false)) {
                    $index = $position + 1;
                    break;
                }
            }

            array_splice($sections, $index, 0, [$section]);
        }

        // Build the entry the way the person blueprint wrote it
        $entry = ['handle' => $field['handle'], 'field' => $field['field']];
        if (isset($field['config'])) {
            $entry['config'] = $field['config'];
        }

        // Insert it first when it had no sibling, and after its sibling otherwise, or last when that sibling is gone
        $fields = $sections[$index]['fields'] ?? [];
        $at = $field['after'] === null ? 0 : \count($fields);
        if ($field['after'] !== null) {
            foreach ($fields as $position => $existing) {
                if (($existing['handle'] ?? null) === $field['after']) {
                    $at = $position + 1;
                    // A blueprint's field handles are unique (Statamic rejects a duplicate), so no
                    // later field matches and carrying on finds the same position.
                    // @pest-mutate-ignore: BreakToContinue
                    break;
                }
            }
        }

        array_splice($fields, $at, 0, [$entry]);
        $sections[$index]['fields'] = $fields;

        $tabs[$field['tab']]['sections'] = $sections;
        $contents['tabs'] = $tabs;

        return $contents;
    }
}
