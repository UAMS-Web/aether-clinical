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
use UAMSWeb\Aether\Clinical\PressGaney\LocationProposer;
use UAMSWeb\Aether\Clinical\PressGaney\PressGaneyDirectory;
use UAMSWeb\Aether\Clinical\PressGaney\PressGaneyException;

/**
 * Read-only proposal of a `press_ganey_id` for each `clinical_locations` entry that holds none
 * (UAMS-Web/aether-clinical#218). It compares the entry's title and generic name with each Press Ganey
 * record's display name, and the entry's own street address with the record's, and names the matches.
 *
 * It writes nothing to either side, resolves no ambiguity, and never prints the credential, a token or a
 * request URL. Run it where the credential is set.
 */
#[Description('Propose a Press Ganey record ID for each location entry that holds none, from its name and address (read-only)')]
#[Signature('press-ganey:propose-location-ids {--list=25 : How many entries to name in each list (0 names none, -1 names all)}')]
class ProposePressGaneyLocationIds extends Command
{
    /**
     * Read both sides, propose and print the report.
     */
    public function handle(PressGaneyDirectory $directory, IdentifierMatcher $matcher, LocationProposer $proposer): int
    {
        if (! $directory->hasCredentials()) {
            $this->error('Set PRESS_GANEY_APP_ID and PRESS_GANEY_APP_SECRET in this environment; nothing was called.');

            return self::FAILURE;
        }

        try {
            $locations = $directory->locations($directory->token());
        } catch (PressGaneyException $pressGaneyException) {
            $this->error($pressGaneyException->getMessage());

            return self::FAILURE;
        }

        $limit = (int) $this->option('list');

        $entries = [];
        $slugs = [];

        foreach ($this->locationEntries() as $entry) {
            $id = $entry->id();

            if (! \is_string($id)) {
                continue;
            }

            $address = $entry->get('address');
            $address = \is_array($address) ? $address : [];
            $slug = $entry->slug();
            $slugs[$id] = \is_string($slug) && $slug !== '' ? $slug : '-';
            $entries[$id] = [
                'names' => [$entry->get('title'), $entry->get('generic_name')],
                'street' => $address['street_address'] ?? null,
                'zip' => $address['postal_code'] ?? null,
                'held' => $matcher->extract($entry->get('press_ganey_id')),
            ];
        }

        $report = $proposer->propose($entries, $locations['records']);
        $read = count($locations['records']);

        $this->newLine();
        $this->info('Press Ganey ID proposals for locations');
        $this->line(sprintf('  CMS entries: %d, already holding an ID (left alone): %d', $report->entriesRead, $report->entriesHolding));
        $this->line(sprintf('  Press Ganey records read: %d of %d reported%s', $read, $locations['totalCount'], $read === $locations['totalCount'] ? '' : ' (MISMATCH)'));
        $this->line(sprintf('  Entries proposed: %d; ambiguous: %d; missing: %d; Press Ganey records no entry matches: %d', count($report->proposed), count($report->ambiguous), count($report->missing), count($report->unclaimedRecords)));

        $this->listed('Proposed (add the ID to the entry)', array_map(
            static fn (string $entryId, array $proposal): string => sprintf('%s (%s): %s %s (%s)', $entryId, $slugs[$entryId], $proposal['id'], $report->labels[$proposal['id']] ?? '', $proposal['signals']),
            array_keys($report->proposed),
            $report->proposed,
        ), $limit);
        $this->listed('Ambiguous (more than one candidate, none proposed)', array_map(
            static fn (string $entryId, array $candidates): string => sprintf('%s (%s): %s', $entryId, $slugs[$entryId], implode(', ', array_map(static fn (string $id): string => $id.' '.($report->labels[$id] ?? ''), $candidates))),
            array_keys($report->ambiguous),
            $report->ambiguous,
        ), $limit);
        $this->listed('Missing (no candidate)', array_map(static fn (string $entryId): string => sprintf('%s (%s)', $entryId, $slugs[$entryId]), $report->missing), $limit);
        $this->listed('Press Ganey IDs proposed for more than one entry', array_map(
            static fn (string $id, array $entryIds): string => sprintf('%s: %s', $id, implode(', ', $entryIds)),
            array_keys($report->sharedRecords),
            $report->sharedRecords,
        ), $limit);
        $this->listed('Press Ganey records no entry matches', array_map(static fn (string $id): string => $id.' '.($report->labels[$id] ?? ''), $report->unclaimedRecords), $limit);

        return self::SUCCESS;
    }

    /**
     * Every `clinical_locations` entry.
     *
     * @return Collection<int, EntryModel>
     */
    private function locationEntries(): Collection
    {
        /** @var EntryQueryBuilder $query */
        $query = Entry::query();
        /** @var EntryQueryBuilder $query */
        $query = $query->where('collection', 'clinical_locations');
        /** @var Collection<int, EntryModel> $entries */
        $entries = $query->get();

        return $entries;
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
