<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\PressGaney;

/**
 * Reconciles the identifiers on CMS entries with the identifiers Press Ganey holds
 * (NPIs for providers, Press Ganey record IDs for locations), as counts and
 * named lists, without guessing: an unmatched or duplicated identifier is reported,
 * never resolved.
 *
 * Pure: it reads arrays and returns arrays, so the command that gathers the
 * entries and the Press Ganey pages is the only part that touches the world.
 */
final class IdentifierMatcher
{
    /**
     * An NPI as compared: surrounding and inner whitespace removed, upper-cased.
     *
     * @param  mixed  $value  Any stored value
     * @return ?string Null when the value is not a non-empty string or integer
     */
    public function normalize(mixed $value): ?string
    {
        if (\is_int($value)) {
            $value = (string) $value;
        }

        if (! \is_string($value)) {
            return null;
        }

        // `preg_replace()` returns null only on a regex error, which the fixed pattern without
        // the `u` flag cannot raise; the cast only narrows the type for static analysis.
        // @pest-mutate-ignore: RemoveStringCast
        $normalized = strtoupper((string) preg_replace('/\s+/', '', $value));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Every NPI in a stored value: a plain value, or a replicator's sets, each carrying an `item`.
     *
     * @param  mixed  $value  The entry's `npi` value
     * @return list<string>
     */
    public function extract(mixed $value): array
    {
        if (! \is_array($value)) {
            $single = $this->normalize($value);

            return $single === null ? [] : [$single];
        }

        $npis = [];

        foreach ($value as $set) {
            $npi = $this->normalize(\is_array($set) ? ($set['item'] ?? null) : $set);

            if ($npi !== null) {
                $npis[] = $npi;
            }
        }

        return $npis;
    }

    /**
     * The ID Press Ganey gives a location record: `id`, which every record carries and none repeats,
     * unlike `code`, which only the records with a `codeType` hold.
     *
     * @param  array<string, mixed>  $record  A location record
     * @return ?string Null when the record carries no ID
     */
    public function locationId(array $record): ?string
    {
        return $this->normalize($record['id'] ?? null);
    }

    /**
     * The NPI a Press Ganey provider carries: `npi`, else an `NPI` entry in `entityMappings`.
     *
     * @param  array<string, mixed>  $record  A provider record
     * @return ?string Null when the record carries no NPI
     */
    public function providerNpi(array $record): ?string
    {
        return $this->normalize($record['npi'] ?? null) ?? $this->mappedNpi($record);
    }

    /**
     * Match CMS entries' identifiers against Press Ganey's.
     *
     * @param  array<string, list<string>>  $cms  Entry id to its identifiers
     * @param  list<?string>  $pressGaney  One identifier (or null when the record has none) per Press Ganey record
     * @param  bool  $tenDigits  Whether an identifier that is not 10 digits is reported as malformed (true for NPIs, false for location IDs)
     */
    public function match(array $cms, array $pressGaney, bool $tenDigits = true): MatchReport
    {
        /** @var array<string, list<string>> $owners */
        $owners = [];
        $malformed = [];

        foreach ($cms as $id => $npis) {
            foreach ($npis as $npi) {
                $owners[$npi][] = $id;

                if ($tenDigits && preg_match('/^\d{10}$/', $npi) !== 1) {
                    $malformed[$id][] = $npi;
                }
            }
        }

        /** @var array<string, int> $held */
        $held = [];
        $without = 0;

        foreach ($pressGaney as $npi) {
            if ($npi === null) {
                $without++;

                continue;
            }

            $held[$npi] = ($held[$npi] ?? 0) + 1;
        }

        $duplicated = [];

        foreach ($owners as $npi => $ids) {
            $distinct = array_values(array_unique($ids));

            if (count($distinct) > 1) {
                // PHP turns a numeric string key into an integer key either way, so the cast changes nothing a caller can read.
                // @pest-mutate-ignore: RemoveStringCast
                $duplicated[(string) $npi] = $distinct;
            }
        }

        $unmatched = [];
        $matched = 0;
        $withNpi = 0;

        foreach ($cms as $id => $npis) {
            if ($npis === []) {
                continue;
            }

            $withNpi++;
            $missing = array_values(array_filter($npis, static fn (string $npi): bool => ! isset($held[$npi])));

            if ($missing === []) {
                $matched++;
            } else {
                $unmatched[$id] = $missing;
            }
        }

        $duplicatedAtPressGaney = [];

        foreach ($held as $npi => $count) {
            if ($count > 1) {
                // PHP turns a numeric string key into an integer key either way, so the cast changes nothing a caller can read.
                // @pest-mutate-ignore: RemoveStringCast
                $duplicatedAtPressGaney[(string) $npi] = $count;
            }
        }

        $pressGaneyOnly = [];

        foreach (array_keys($held) as $npi) {
            if (! isset($owners[$npi])) {
                $pressGaneyOnly[] = (string) $npi;
            }
        }

        return new MatchReport(
            cmsEntriesWithNpi: $withNpi,
            cmsDistinctNpis: count($owners),
            cmsMalformed: $malformed,
            cmsDuplicated: $duplicated,
            pressGaneyRecords: count($pressGaney),
            pressGaneyWithoutNpi: $without,
            pressGaneyDuplicated: $duplicatedAtPressGaney,
            matchedEntries: $matched,
            unmatchedEntries: $unmatched,
            pressGaneyOnly: $pressGaneyOnly,
        );
    }

    /**
     * The `NPI` entry of a record's `entityMappings`, whatever the key's case.
     *
     * @param  array<string, mixed>  $record  A provider or location record
     */
    private function mappedNpi(array $record): ?string
    {
        $mappings = $record['entityMappings'] ?? null;

        if (! \is_array($mappings)) {
            return null;
        }

        foreach ($mappings as $key => $value) {
            if (strtoupper((string) $key) === 'NPI') {
                return $this->normalize($value);
            }
        }

        return null;
    }
}
