<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\PressGaney;

/**
 * The result of proposing Press Ganey record IDs for location entries (UAMS-Web/aether-clinical#218).
 *
 * Entry ids key the CMS-side lists; a Press Ganey record ID keys the lists that group by record.
 */
final readonly class ProposalReport
{
    /**
     * @param  int  $entriesRead  Location entries read
     * @param  int  $entriesHolding  Entries whose `press_ganey_id` list already holds a value, left alone
     * @param  array<string, array{id: string, signals: string}>  $proposed  Entry id to the one record it matches and the signals that agreed
     * @param  array<string, list<string>>  $ambiguous  Entry id to every candidate record ID, none proposed
     * @param  list<string>  $missing  Ids of entries no record matches
     * @param  array<string, list<string>>  $sharedRecords  Record ID proposed for more than one entry to those entries' ids
     * @param  list<string>  $unclaimedRecords  Record IDs no entry proposes or lists as a candidate
     * @param  array<string, string>  $labels  Record ID to its display name
     */
    public function __construct(
        public int $entriesRead,
        public int $entriesHolding,
        public array $proposed,
        public array $ambiguous,
        public array $missing,
        public array $sharedRecords,
        public array $unclaimedRecords,
        public array $labels,
    ) {}
}
