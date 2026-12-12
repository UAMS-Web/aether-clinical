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

        $people = $this->entries('people', $matcher);
        $this->section(
            'Providers (people entries)',
            $matcher->match($people['npis'], array_map($matcher->providerNpi(...), $providers['records'])),
            $providers,
            $people['labels'],
            $limit,
        );

        $places = $this->entries('clinical_locations', $matcher);
        $this->section(
            'Locations (clinical_locations entries)',
            $matcher->match($places['npis'], array_map($matcher->locationNpi(...), $locations['records'])),
            $locations,
            $places['labels'],
            $limit,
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
     * Each entry's NPIs, keyed by entry id, and each entry's slug for naming it.
     *
     * @return array{npis: array<string, list<string>>, labels: array<string, string>}
     */
    private function entries(string $collection, IdentifierMatcher $matcher): array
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
            $npis[$id] = $matcher->extract($entry->get('npi'));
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
     */
    private function section(string $title, MatchReport $report, array $directory, array $labels, int $limit): void
    {
        $read = count($directory['records']);

        $this->newLine();
        $this->info($title);
        $this->line(sprintf('  CMS entries: %d, with an NPI: %d, distinct NPIs: %d', count($labels), $report->cmsEntriesWithNpi, $report->cmsDistinctNpis));
        $this->line(sprintf('  Press Ganey records read: %d of %d reported%s, without an NPI: %d', $read, $directory['totalCount'], $read === $directory['totalCount'] ? '' : ' (MISMATCH)', $report->pressGaneyWithoutNpi));
        $this->line(sprintf('  Entries whose every NPI Press Ganey holds: %d; entries with an NPI it does not hold: %d; Press Ganey NPIs no entry holds: %d', $report->matchedEntries, count($report->unmatchedEntries), count($report->pressGaneyOnly)));

        $this->named('Entries with an NPI Press Ganey does not hold', $report->unmatchedEntries, $labels, $limit);
        $this->named('NPIs held by more than one entry', $report->cmsDuplicated, $labels, $limit);
        $this->named('Entries with an NPI that is not 10 digits', $report->cmsMalformed, $labels, $limit);
        $this->listed('NPIs Press Ganey holds on more than one record', $this->counted($report->pressGaneyDuplicated), $limit);
        $this->listed('Press Ganey NPIs no entry holds', $report->pressGaneyOnly, $limit);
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
     * NPI to a count, as `NPI xN` lines.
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
