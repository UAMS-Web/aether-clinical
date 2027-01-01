<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support;

use Illuminate\Support\Collection as IlluminateCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWeb\Aether\Clinical\Jobs\RefreshProviderEligibilityForDatedLocations;
use UAMSWeb\Aether\Clinical\Support\Locations\ProviderQualification;

/**
 * Evaluates people entries against `config('clinical_provider_profile')` for UAMS
 * Health clinical provider profile eligibility.
 */
final class ClinicalProviderProfileEligibility
{
    /**
     * Whether the people entry satisfies all base rules and at least one path.
     *
     * @param  Entry  $entry  People collection entry to evaluate
     * @return bool True when eligible for a UAMS Health clinical provider profile
     */
    public function qualifies(Entry $entry): bool
    {
        // Load declarative rules from config
        /** @var array<string, mixed> $config */
        $config = \is_array(\config('clinical_provider_profile', []))
            ? \config('clinical_provider_profile', [])
            : [];

        // Check base requirements (all must pass)
        /** @var array<array-key, array<string, mixed>> $base */
        $base = \is_array($config['base'] ?? null)
            ? $config['base']
            : [];

        if (! $this->rulesAllPass(
            $entry,
            $base
        )) {
            return false;
        }

        // Check alternative paths (any path may qualify)
        $paths = $config['paths'] ?? [];

        // Guard non-iterable config values before iterating paths
        if (! \is_array($paths)) {
            $paths = [];
        }

        foreach ($paths as $rules) {
            // Skip non-array path definitions from config
            if (! \is_array($rules)) {
                continue;
            }

            // Check whether this path's rules all pass
            /** @var array<array-key, array<string, mixed>> $pathRules */
            $pathRules = $rules;

            if ($this->rulesAllPass(
                $entry,
                $pathRules
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * Evaluate a list of rules; short-circuit on first failure.
     *
     * @param  Entry  $entry  People entry providing field values
     * @param  array<array-key, array<string, mixed>>  $rules  Rule rows from config
     * @return bool True when every rule passes
     */
    private function rulesAllPass(Entry $entry, array $rules): bool
    {
        return array_all($rules, fn (array $rule): bool => $this->rulePasses(
            $entry,
            $rule
        ) || $this->exceptionApplies(
            $entry,
            $rule['unless'] ?? null
        ));
    }

    /**
     * Whether a rule's `unless` rule passes, which lets the rule it is on pass.
     *
     * @param  Entry  $entry  People entry providing field values
     * @param  mixed  $unless  The `unless` rule, when the rule carries one
     * @return bool True when there is an exception and it passes
     */
    private function exceptionApplies(Entry $entry, mixed $unless): bool
    {
        if (! \is_array($unless)) {
            return false;
        }

        /** @var array<string, mixed> $unless */
        return $this->rulePasses(
            $entry,
            $unless
        );
    }

    /**
     * Dispatch by operator to the matching evaluator.
     *
     * @param  Entry  $entry  People entry providing field values
     * @param  array<string, mixed>  $rule  Single rule row from config
     * @return bool True when the rule passes
     */
    private function rulePasses(
        Entry $entry,
        array $rule
    ): bool {
        $field = $rule['field'] ?? null;

        // Reject rules without a field handle
        if (! \is_string($field) || $field === '') {
            return false;
        }

        // Equivalent for the '' default: any text that names no operator reaches the same default arm.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $operator = $rule['operator'] ?? '';

        // Read the raw field value (no default so missing stays null)
        $actual = $entry->get($field);

        return match ($operator) {
            'equals' => $this->matchesEquals(
                $actual,
                $rule['value'] ?? null
            ),
            'not_equals' => $this->matchesNotEquals(
                $actual,
                $rule['value'] ?? null
            ),
            'not_empty' => $this->isNonEmpty($actual),
            'contains_any' => $this->fieldContainsAnySlug(
                $actual,
                $rule['values'] ?? []
            ),
            'has_published_entry' => $this->countedEntries($actual) !== [],
            'has_qualifying_location' => $this->hasQualifyingLocation(
                $entry,
                $actual,
                $rule['team_field'] ?? null
            ),
            'has_replicator_row' => $this->hasReplicatorRow(
                $actual,
                $rule['set'] ?? null,
                $rule['filled'] ?? null
            ),
            default => false,
        };
    }

    /**
     * Strict-ish equality; booleans compare after normalization so unset reads as false.
     *
     * @param  mixed  $actual  Raw field value from the entry
     * @param  mixed  $expected  Config comparison value
     * @return bool True when values compare equal per operator semantics
     */
    private function matchesEquals(
        mixed $actual,
        mixed $expected
    ): bool {
        // Compare booleans with normalized toggle semantics
        if (\is_bool($expected)) {
            return $this->normalizeToBool($actual) === $expected;
        }

        // Compare strings case-insensitively for subtype-like fields
        if (\is_string($expected)) {
            return \is_string($actual)
                && \strcasecmp(
                    $actual,
                    $expected
                ) === 0;
        }

        // Fallback to identity for other expected types
        return $actual === $expected;
    }

    /**
     * Inverse of equals for the expected config value.
     *
     * @param  mixed  $actual  Raw field value from the entry
     * @param  mixed  $expected  Config comparison value
     * @return bool True when values differ per operator semantics
     */
    private function matchesNotEquals(
        mixed $actual,
        mixed $expected
    ): bool {
        // Invert equals result for booleans and strings
        if (\is_bool($expected)) {
            return $this->normalizeToBool($actual) !== $expected;
        }

        if (\is_string($expected)) {
            return ! \is_string($actual)
                || \strcasecmp(
                    $actual,
                    $expected
                ) !== 0;
        }

        return $actual !== $expected;
    }

    /**
     * Coerce Statamic-style toggles to bool (null counts as false).
     *
     * @param  mixed  $value  Raw toggle from the entry or imports
     * @return bool Normalized boolean
     */
    private function normalizeToBool(mixed $value): bool
    {
        // The string 'false' is the one import form a plain cast reads as true. Every other
        // form casts as intended: true, 'true', '1' and 1 to true; false, null, '', '0' and 0
        // to false.
        if ($value === 'false') {
            return false;
        }

        return (bool) $value;
    }

    /**
     * True when the value has at least one element (arrays, collections).
     *
     * @param  mixed  $value  Raw field value (e.g. locations entry IDs)
     * @return bool True when non-empty per supported shapes
     */
    private function isNonEmpty(mixed $value): bool
    {
        // Treat null and empty string as empty
        if ($value === null || $value === '') {
            return false;
        }

        // Check array length
        if (\is_array($value)) {
            return $value !== [];
        }

        // Check Laravel collection count
        if ($value instanceof IlluminateCollection) {
            return $value->isNotEmpty();
        }

        // Other scalars are non-empty when present
        return true;
    }

    /**
     * The entries the value names that exist, whose status is published and that readers may see.
     *
     * Drafts and IDs that resolve to no entry do not count, so a person linked only to
     * draft or deleted locations reads the same as one linked to none (UAMS-Web/uams-statamic-archive#3123). The status,
     * not the published flag, decides it: `clinical_locations` keeps a future-dated entry
     * published but private, so a scheduled location counts only from its date (UAMS-Web/uams-statamic-archive#3178).
     * {@see RefreshProviderEligibilityForDatedLocations} re-indexes the linked
     * people when that date passes.
     *
     * An entry marked "Editors Only" does not count either: the lists and the profile hide it
     * from readers, so a person linked to no other would have a profile without a location
     * (UAMS-Web/aether-clinical#532).
     *
     * @param  mixed  $value  Entry field (a list or collection of entry IDs, or one ID)
     * @return list<Entry> The referenced entries that count
     */
    private function countedEntries(mixed $value): array
    {
        // Normalize a collection or a single ID to a list of IDs
        if ($value instanceof IlluminateCollection) {
            $value = $value->all();
        }

        if (! \is_array($value)) {
            $value = [$value];
        }

        $counted = [];

        foreach ($value as $id) {
            // Skip anything that cannot be an entry ID
            if (! \is_string($id)) {
                continue;
            }

            $referenced = EntryFacade::find($id);

            if ($referenced instanceof Entry && $referenced->status() === 'published' && $referenced->value('editors_only') !== true) {
                $counted[] = $referenced;
            }
        }

        return $counted;
    }

    /**
     * Whether a linked location that counts waives the individual appointments for this person.
     *
     * A location set to every provider qualifies anyone linked to it. A location set to treatment team
     * members qualifies a person whose `$teamField` is on. A location left on the usual rules, or
     * holding any other value, qualifies no one (UAMS-Web/aether-clinical#185, UAMS-Web/aether-clinical#186).
     *
     * @param  Entry  $person  People entry providing the treatment team switch
     * @param  mixed  $locations  Entry field (a list or collection of location IDs, or one ID)
     * @param  mixed  $teamField  Handle of the person's treatment team switch
     * @return bool True when at least one location that counts qualifies the person
     */
    private function hasQualifyingLocation(
        Entry $person,
        mixed $locations,
        mixed $teamField
    ): bool {
        $onTeam = \is_string($teamField) && $this->normalizeToBool($person->get($teamField));

        foreach ($this->countedEntries($locations) as $location) {
            $choice = ProviderQualification::fromStored($location->get(ProviderQualification::FIELD));

            if ($choice === ProviderQualification::EveryProvider || ($choice === ProviderQualification::TreatmentTeam && $onTeam)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an enabled replicator row of one set holds a value in every named sub-field.
     *
     * @param  mixed  $value  Entry field (a list of replicator rows)
     * @param  mixed  $set  Handle of the set a row must be
     * @param  mixed  $filled  Sub-field handles that must each hold a value
     * @return bool True when at least one row matches
     */
    private function hasReplicatorRow(
        mixed $value,
        mixed $set,
        mixed $filled
    ): bool {
        if ($value instanceof IlluminateCollection) {
            $value = $value->all();
        }

        // A rule that names no sub-field would match an empty row, so it matches none
        if (! \is_array($value) || ! \is_string($set) || ! \is_array($filled) || $filled === []) {
            return false;
        }

        foreach ($value as $row) {
            if (! \is_array($row) || ($row['type'] ?? null) !== $set || ($row['enabled'] ?? true) === false) {
                continue;
            }

            if (array_all($filled, fn (mixed $handle): bool => \is_string($handle) && $this->isFilled($row[$handle] ?? null))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a replicator sub-field holds a value.
     *
     * A role title is stored as a payload that is not empty when blank: it has a value when it
     * names a role, or holds its own text when unstructured.
     *
     * @param  mixed  $value  Raw sub-field value
     * @return bool True for non-blank text, a list with such an item, or a role title with one
     */
    private function isFilled(mixed $value): bool
    {
        if (\is_string($value)) {
            return \trim($value) !== '';
        }

        if (! \is_array($value)) {
            return false;
        }

        if (\array_is_list($value)) {
            return array_any($value, fn (mixed $item): bool => $this->isFilled($item));
        }

        return $this->isFilled(($value['mode'] ?? null) === 'unstructured' ? $value['value'] ?? null : $value['role'] ?? null);
    }

    /**
     * Whether any credential slug matches the configured allow list (case-insensitive).
     *
     * @param  mixed  $value  Entry field (list of taxonomy term slugs)
     * @param  mixed  $allowed  Config list of slug strings
     * @return bool True when at least one slug intersects the allow list
     */
    private function fieldContainsAnySlug(
        mixed $value,
        mixed $allowed
    ): bool {
        // Normalize allow list to lowercase string keys
        if (! \is_array($allowed)) {
            return false;
        }

        $allowedSet = [];

        foreach ($allowed as $slug) {
            // Skip non-string entries in config
            if (! \is_string($slug)) {
                continue;
            }

            $trimmed = \trim($slug);

            // Skip empty strings. Equivalent: the `$key !== ''` check below never lets an
            // empty slug match, so a '' key in the set changes nothing. The two back each other up.
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            if ($trimmed === '') {
                continue;
            }

            // Equivalent for the stored value: membership is read with isset(), true for false too.
            // @pest-mutate-ignore: TrueToFalse
            $allowedSet[\strtolower($trimmed)] = true;
        }

        // Fail fast when nothing is configured to match. Equivalent without the return: an
        // empty set matches no slug, so the walk below returns the same false.
        // @pest-mutate-ignore: RemoveEarlyReturn
        if ($allowedSet === []) {
            return false;
        }

        // Normalize stored credentials to a flat slug list
        if ($value instanceof IlluminateCollection) {
            $value = $value->all();
        }

        // Non-array stored values cannot satisfy contains_any
        if (! \is_array($value)) {
            return false;
        }

        foreach ($value as $slug) {
            // Compare each slug after trimming and lowercasing
            if (! \is_string($slug) && ! \is_int($slug)) {
                continue;
            }

            $key = \strtolower(\trim((string) $slug));

            // Check membership in the allowed slug set. Equivalent for the '' check: the set
            // never holds an empty key (see above).
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            if ($key !== '' && isset($allowedSet[$key])) {
                return true;
            }
        }

        return false;
    }
}
