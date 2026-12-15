<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Statamic\Entries\Entry as EntryModel;
use Statamic\Facades\Entry;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\PressGaney\IdentifierMatcher;
use UAMSWeb\Aether\Clinical\PressGaney\MatchReport;
use UAMSWeb\Aether\Clinical\PressGaney\PressGaneyDirectory;
use UAMSWeb\Aether\Clinical\PressGaney\PressGaneyException;

/**
 * Read-only report of how Press Ganey's provider and location identifiers
 * reconcile to `people` and `clinical_locations` entries (UAMS-Web/aether-clinical#134).
 * Providers match on the `npi` field. Locations match on the `press_ganey_id` list
 * (a repeater of IDs) against the record's `id`, because no Press Ganey location record carries an NPI and
 * only some carry a `code` (UAMS-Web/aether-clinical#216).
 *
 * It reads the entries and Press Ganey's two directories and prints counts and
 * named lists of unmatched and duplicated identifiers. It writes nothing to
 * either side, and it never prints the credential, a token or a request URL.
 * Run it where the credential is set and the full `people` set is imported.
 */
#[Description('Report how Press Ganey provider and location identifiers match people and clinical_locations entries (read-only)')]
#[Signature('press-ganey:map-identifiers {--list=25 : How many identifiers to name in each list (0 names none, -1 names all)}')]
class MapPressGaneyIdentifiers extends Command
{
    /**
     * Gather both sides, match them and print the report.
     */
    public function handle(PressGaneyDirectory $directory, IdentifierMatcher $matcher): int
    {
        if (! $directory->hasCredentials()) {
            $this->error('Set PRESS_GANEY_APP_ID and PRESS_GANEY_APP_SECRET in this environment; nothing was called.');

            return self::FAILURE;
        }

        try {
            $token = $directory->token();
            $providers = $directory->providers($token);
            $locations = $directory->locations($token);
        } catch (PressGaneyException $pressGaneyException) {
            $this->error($pressGaneyException->getMessage());

            return self::FAILURE;
        }

        $limit = (int) $this->option('list');

        $people = $this->entries('people', 'npi', $matcher);
        $this->section(
            'Providers (people entries)',
            $matcher->match($people['npis'], array_map($matcher->providerNpi(...), $providers['records'])),
            $providers,
            $people['labels'],
            $limit,
            true,
        );

        $places = $this->entries('clinical_locations', 'press_ganey_id', $matcher);
        $this->section(
            'Locations (clinical_locations entries)',
            $matcher->match($places['npis'], array_map($matcher->locationId(...), $locations['records'])),
            $locations,
            $places['labels'],
            $limit,
            false,
        );

        $codeTypes = [];

        foreach ($locations['records'] as $record) {
            $type = $matcher->normalize($record['codeType'] ?? null) ?? '(none)';
            $codeTypes[$type] = ($codeTypes[$type] ?? 0) + 1;
        }

        ksort($codeTypes);
        $this->line('Press Ganey location codeType values: '.implode(', ', array_map(
            static fn (string $type, int $count): string => $type.' '.$count,
            array_keys($codeTypes),
            $codeTypes,
        )));

        return self::SUCCESS;
    }

    /**
     * Each entry's identifiers, keyed by entry id, and each entry's slug for naming it.
     *
     * @param  string  $field  The entry field holding the identifiers: `npi` or the `press_ganey_id` list
     * @return array{npis: array<string, list<string>>, labels: array<string, string>}
     */
    private function entries(string $collection, string $field, IdentifierMatcher $matcher): array
    {
        /** @var EntryQueryBuilder $query */
        $query = Entry::query();
        /** @var EntryQueryBuilder $query */
        $query = $query->where('collection', $collection);
        /** @var Collection<int, EntryModel> $entries */
        $entries = $query->get();

        $npis = [];
        $labels = [];

        foreach ($entries as $entry) {
            $id = $entry->id();

            if (! \is_string($id)) {
                continue;
            }

            $slug = $entry->slug();
            $npis[$id] = $matcher->extract($entry->get($field));
            $labels[$id] = \is_string($slug) ? $slug : '';
        }

        return ['npis' => $npis, 'labels' => $labels];
    }

    /**
     * Print one entity's counts and lists.
     *
     * @param  MatchReport  $report  The matcher's result
     * @param  array{records: list<array<string, mixed>>, totalCount: int}  $directory  What was read from Press Ganey
     * @param  array<string, string>  $labels  Entry id to slug
     * @param  bool  $npi  Whether the identifier is an NPI (providers) or a Press Ganey record ID (locations)
     */
    private function section(string $title, MatchReport $report, array $directory, array $labels, int $limit, bool $npi): void
    {
        $read = count($directory['records']);
        $name = $npi ? 'NPI' : 'ID';
        $withOne = 'an '.$name;

        $this->newLine();
        $this->info($title);
        $this->line(sprintf('  CMS entries: %d, with %s: %d, distinct %ss: %d', count($labels), $withOne, $report->cmsEntriesWithNpi, $name, $report->cmsDistinctNpis));
        $this->line(sprintf('  Press Ganey records read: %d of %d reported%s, without %s: %d', $read, $directory['totalCount'], $read === $directory['totalCount'] ? '' : ' (MISMATCH)', $withOne, $report->pressGaneyWithoutNpi));
        $this->line(sprintf('  Entries whose every %s Press Ganey holds: %d; entries with %s it does not hold: %d; Press Ganey %ss no entry holds: %d', $name, $report->matchedEntries, $withOne, count($report->unmatchedEntries), $name, count($report->pressGaneyOnly)));

        $this->named(sprintf('Entries with %s Press Ganey does not hold', $withOne), $report->unmatchedEntries, $labels, $limit);
        $this->named(sprintf('%ss held by more than one entry', $name), $report->cmsDuplicated, $labels, $limit);

        // A location ID is not an NPI and has no fixed length, so only an NPI is checked for being 10 digits.
        if ($npi) {
            $this->named('Entries with an NPI that is not 10 digits', $report->cmsMalformed, $labels, $limit);
        }

        $this->listed(sprintf('%ss Press Ganey holds on more than one record', $name), $this->counted($report->pressGaneyDuplicated), $limit);
        $this->listed(sprintf('Press Ganey %ss no entry holds', $name), $report->pressGaneyOnly, $limit);
    }

    /**
     * Name entries against their values, up to the limit.
     *
     * @param  array<string, list<string>>  $rows  Entry id (or NPI) to a list of values
     * @param  array<string, string>  $labels  Entry id to slug
     */
    private function named(string $heading, array $rows, array $labels, int $limit): void
    {
        $lines = [];

        foreach ($rows as $key => $values) {
            $lines[] = sprintf('%s (%s): %s', $key, $labels[$key] ?? '-', implode(', ', $values));
        }

        $this->listed($heading, $lines, $limit);
    }

    /**
     * Identifier to a count, as `identifier xN` lines.
     *
     * @param  array<string, int>  $counts
     * @return list<string>
     */
    private function counted(array $counts): array
    {
        $lines = [];

        foreach ($counts as $npi => $count) {
            $lines[] = $npi.' x'.$count;
        }

        return $lines;
    }

    /**
     * Print a list under its count, up to the limit.
     *
     * @param  list<string>  $lines
     */
    private function listed(string $heading, array $lines, int $limit): void
    {
        $this->line(sprintf('  %s: %d', $heading, count($lines)));

        $shown = $limit < 0 ? $lines : array_slice($lines, 0, $limit);

        foreach ($shown as $line) {
            $this->line('    '.$line);
        }

        if (count($shown) < count($lines)) {
            $this->line(sprintf('    ... %d more (--list=-1 names all)', count($lines) - count($shown)));
        }
    }
}
