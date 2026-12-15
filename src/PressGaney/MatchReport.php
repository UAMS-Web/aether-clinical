<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\PressGaney;

/**
 * The result of matching CMS entries' identifiers against Press Ganey's: NPIs for providers,
 * Press Ganey location record IDs for locations. The property names say NPI for both.
 *
 * Entry ids key the CMS-side lists; an identifier keys the lists that group by identifier.
 */
final readonly class MatchReport
{
    /**
     * @param  int  $cmsEntriesWithNpi  Entries holding at least one NPI
     * @param  int  $cmsDistinctNpis  Distinct NPIs across those entries
     * @param  array<string, list<string>>  $cmsMalformed  Entry id to its identifiers that are not 10 digits (meaningful for NPIs only)
     * @param  array<string, list<string>>  $cmsDuplicated  NPI to the ids of the entries holding it, where more than one does
     * @param  int  $pressGaneyRecords  Press Ganey records compared
     * @param  int  $pressGaneyWithoutNpi  Records carrying no NPI
     * @param  array<string, int>  $pressGaneyDuplicated  NPI to how many records hold it, where more than one does
     * @param  int  $matchedEntries  Entries whose every NPI Press Ganey holds
     * @param  array<string, list<string>>  $unmatchedEntries  Entry id to its NPIs Press Ganey does not hold
     * @param  list<string>  $pressGaneyOnly  NPIs Press Ganey holds that no entry does
     */
    public function __construct(
        public int $cmsEntriesWithNpi,
        public int $cmsDistinctNpis,
        public array $cmsMalformed,
        public array $cmsDuplicated,
        public int $pressGaneyRecords,
        public int $pressGaneyWithoutNpi,
        public array $pressGaneyDuplicated,
        public int $matchedEntries,
        public array $unmatchedEntries,
        public array $pressGaneyOnly,
    ) {}
}
