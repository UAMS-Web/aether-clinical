<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\PressGaney;

/**
 * Proposes a Press Ganey record ID for each location entry that holds none, from the entry's name and
 * street address (UAMS-Web/aether-clinical#218).
 *
 * Pure: it reads arrays and returns a report. It never resolves an ambiguity and never guesses: an entry
 * with more than one candidate, or none, is named as such, and a proposal is a value for an editor to add.
 */
final class LocationProposer
{
    /**
     * Street suffixes folded to one spelling, so `Main Street` and `Main St.` compare equal.
     *
     * @var array<string, string>
     */
    private const array SUFFIXES = [
        'avenue' => 'ave',
        'boulevard' => 'blvd',
        'court' => 'ct',
        'drive' => 'dr',
        'highway' => 'hwy',
        'lane' => 'ln',
        'parkway' => 'pkwy',
        'road' => 'rd',
        'street' => 'st',
    ];

    /**
     * Lowercase text with punctuation removed, whitespace collapsed and street suffixes folded.
     */
    public function normalize(mixed $value): string
    {
        if (! \is_string($value)) {
            return '';
        }

        preg_match_all('/[a-z0-9]+/', strtolower($value), $matches);

        return implode(' ', array_map(static fn (string $word): string => self::SUFFIXES[$word] ?? $word, $matches[0]));
    }

    /**
     * The first five digits of a postal code, or an empty string.
     */
    public function zip(mixed $value): string
    {
        preg_match_all('/\d/', \is_string($value) ? $value : '', $matches);

        return substr(implode('', $matches[0]), 0, 5);
    }

    /**
     * Match entries without a held ID to Press Ganey records.
     *
     * @param  array<string, array{names: list<mixed>, street: mixed, zip: mixed, held: list<string>}>  $entries  Entry id to its names, own street address, postal code and the Press Ganey IDs its `press_ganey_id` list already holds
     * @param  list<array<string, mixed>>  $records  Press Ganey location records
     */
    public function propose(array $entries, array $records): ProposalReport
    {
        $recordSignals = [];

        foreach ($records as $record) {
            $id = $record['id'] ?? null;

            if (! \is_int($id) && ! \is_string($id)) {
                continue;
            }

            $recordSignals[] = [
                'id' => (string) $id,
                'names' => [$this->normalize($record['displayName'] ?? null), $this->normalize($record['internalName'] ?? null)],
                'street' => $this->normalize($record['address1'] ?? null),
                'zip' => $this->zip($record['zip'] ?? null),
                'label' => \is_string($record['displayName'] ?? null) ? $record['displayName'] : '',
            ];
        }

        $held = 0;
        $heldIds = [];
        $proposed = [];
        $ambiguous = [];
        $missing = [];

        foreach ($entries as $entryId => $entry) {
            if ($entry['held'] !== []) {
                $held++;
                array_push($heldIds, ...$entry['held']);

                continue;
            }

            $both = [];
            $one = [];

            foreach ($recordSignals as $signals) {
                $name = $this->nameMatches($entry['names'], $signals['names']);
                $address = $this->addressMatches($entry, $signals);

                if ($name && $address) {
                    $both[] = $signals['id'];
                } elseif ($name || $address) {
                    $one[] = ['id' => $signals['id'], 'signals' => $name ? 'name only' : 'address only'];
                }
            }

            if (count($both) === 1) {
                $proposed[$entryId] = ['id' => $both[0], 'signals' => 'name and address'];
            } elseif ($both !== []) {
                $ambiguous[$entryId] = $both;
            } elseif (count($one) === 1) {
                $proposed[$entryId] = $one[0];
            } elseif ($one !== []) {
                $ambiguous[$entryId] = array_column($one, 'id');
            } else {
                $missing[] = (string) $entryId;
            }
        }

        $sharedRecords = $this->shared($proposed);
        $claimed = array_merge($heldIds, array_column($proposed, 'id'));

        foreach ($ambiguous as $candidates) {
            array_push($claimed, ...$candidates);
        }

        $unclaimed = array_values(array_filter(array_column($recordSignals, 'id'), static fn (string $id): bool => ! \in_array($id, $claimed, true)));

        return new ProposalReport(
            entriesRead: count($entries),
            entriesHolding: $held,
            proposed: $proposed,
            ambiguous: $ambiguous,
            missing: $missing,
            sharedRecords: $sharedRecords,
            unclaimedRecords: $unclaimed,
            labels: array_column($recordSignals, 'label', 'id'),
        );
    }

    /**
     * Whether any entry name equals any record name.
     *
     * @param  list<mixed>  $entryNames
     * @param  list<string>  $recordNames  Already normalized
     */
    private function nameMatches(array $entryNames, array $recordNames): bool
    {
        foreach ($entryNames as $name) {
            $normalized = $this->normalize($name);

            if ($normalized !== '' && \in_array($normalized, $recordNames, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the street matches and, when both sides have one, the postal code does too.
     *
     * @param  array{street: mixed, zip: mixed, ...}  $entry
     * @param  array{street: string, zip: string, ...}  $record
     */
    private function addressMatches(array $entry, array $record): bool
    {
        $street = $this->normalize($entry['street']);
        $zip = $this->zip($entry['zip']);

        return $street !== '' && $street === $record['street'] && ($zip === '' || $record['zip'] === '' || $zip === $record['zip']);
    }

    /**
     * Record IDs proposed for more than one entry, to the ids of those entries.
     *
     * @param  array<string, array{id: string, signals: string}>  $proposed
     * @return array<string, list<string>>
     */
    private function shared(array $proposed): array
    {
        $byRecord = [];

        foreach ($proposed as $entryId => $proposal) {
            $byRecord[$proposal['id']][] = (string) $entryId;
        }

        return array_filter($byRecord, static fn (array $entryIds): bool => count($entryIds) > 1);
    }
}
