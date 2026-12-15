<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\PressGaney\LocationProposer;

covers(LocationProposer::class);

/**
 * The name-and-address proposal for locations (UAMS-Web/aether-clinical#218): pure, so arrays in and a report out.
 *
 * @command  vendor/bin/pest tests/Unit/PressGaney/LocationProposerTest.php
 */

/**
 * One entry as the proposer reads it.
 *
 * @param  list<mixed>  $names
 * @param  list<string>  $held
 * @return array{names: list<mixed>, street: string, zip: string, held: list<string>}
 */
function proposalEntry(array $names, string $street = '', string $zip = '', array $held = []): array
{
    return ['names' => $names, 'street' => $street, 'zip' => $zip, 'held' => $held];
}

/**
 * One Press Ganey location record.
 *
 * @return array<string, mixed>
 */
function proposalRecord(int $id, string $name, string $street = '', string $zip = ''): array
{
    return ['id' => $id, 'displayName' => $name, 'internalName' => $name, 'address1' => $street, 'zip' => $zip];
}

it('normalizes case, punctuation, whitespace and street suffixes, and nothing that is not text', function (): void {
    $proposer = new LocationProposer;

    expect($proposer->normalize("  4301 W. Markham  STREET,\tSuite 1 "))->toBe('4301 w markham st suite 1')
        ->and($proposer->normalize('1 Main Avenue'))->toBe('1 main ave')
        ->and($proposer->normalize('Park Boulevard Court Drive'))->toBe('park blvd ct dr')
        ->and($proposer->normalize('Lane Highway Parkway Road'))->toBe('ln hwy pkwy rd')
        ->and($proposer->normalize(null))->toBe('')
        ->and($proposer->normalize(12))->toBe('');
});

it('keeps the first five digits of a postal code', function (): void {
    $proposer = new LocationProposer;

    expect($proposer->zip('72205-1234'))->toBe('72205')
        ->and($proposer->zip(' 7220 5 '))->toBe('72205')
        ->and($proposer->zip('722'))->toBe('722')
        ->and($proposer->zip(null))->toBe('');
});

it('proposes the one record whose name and address both match, naming both signals', function (): void {
    $report = (new LocationProposer)->propose(
        ['e1' => proposalEntry(['Main Campus Clinic'], '4301 W Markham Street', '72205-0001')],
        [proposalRecord(7730702, 'main campus clinic', '4301 W. Markham St', '72205'), proposalRecord(7730691, 'Other', '1 Other Rd', '72000')],
    );

    expect($report->proposed)->toBe(['e1' => ['id' => '7730702', 'signals' => 'name and address']])
        ->and($report->ambiguous)->toBe([])
        ->and($report->missing)->toBe([])
        ->and($report->sharedRecords)->toBe([])
        ->and($report->unclaimedRecords)->toBe(['7730691'])
        ->and($report->labels)->toBe(['7730702' => 'main campus clinic', '7730691' => 'Other'])
        ->and($report->entriesRead)->toBe(1)
        ->and($report->entriesHolding)->toBe(0);
});

it('matches an entry name on its second name and on the record internal name', function (): void {
    $record = ['id' => '5', 'displayName' => 'Shown', 'internalName' => 'Back Office Name', 'address1' => '', 'zip' => ''];

    $report = (new LocationProposer)->propose(['e1' => proposalEntry(['Title', 'Back Office Name'])], [$record]);

    expect($report->proposed)->toBe(['e1' => ['id' => '5', 'signals' => 'name only']]);
});

it('proposes a one-signal match with the weaker signal named', function (): void {
    $report = (new LocationProposer)->propose(
        [
            'byName' => proposalEntry(['Heart Clinic'], '9 Elsewhere Rd'),
            'byAddress' => proposalEntry(['Something Else'], '1 Shared Way', '72205'),
        ],
        [proposalRecord(1, 'Heart Clinic', '2 Heart Ave'), proposalRecord(2, 'Other Name', '1 Shared Way', '72205')],
    );

    expect($report->proposed)->toBe([
        'byName' => ['id' => '1', 'signals' => 'name only'],
        'byAddress' => ['id' => '2', 'signals' => 'address only'],
    ]);
});

it('does not match an address whose postal code differs, but does when either side has none', function (): void {
    $proposer = new LocationProposer;
    $record = proposalRecord(1, 'Other', '1 Main St', '72205');

    expect($proposer->propose(['e' => proposalEntry(['X'], '1 Main Street', '99999')], [$record])->missing)->toBe(['e'])
        ->and($proposer->propose(['e' => proposalEntry(['X'], '1 Main Street', '')], [$record])->proposed)->toHaveKey('e')
        ->and($proposer->propose(['e' => proposalEntry(['X'], '1 Main Street', '72205')], [proposalRecord(1, 'Other', '1 Main St')])->proposed)->toHaveKey('e');
});

it('never matches an entry with no name and no street on an empty value', function (): void {
    $report = (new LocationProposer)->propose(
        ['e' => proposalEntry(['', '  '])],
        [proposalRecord(1, '', ''), ['id' => 2]],
    );

    expect($report->missing)->toBe(['e'])
        ->and($report->proposed)->toBe([]);
});

it('reports more than one two-signal candidate as ambiguous and proposes none', function (): void {
    $report = (new LocationProposer)->propose(
        ['e' => proposalEntry(['Clinic'], '1 Main St')],
        [proposalRecord(1, 'Clinic', '1 Main St'), proposalRecord(2, 'Clinic', '1 Main Street')],
    );

    expect($report->ambiguous)->toBe(['e' => ['1', '2']])
        ->and($report->proposed)->toBe([])
        ->and($report->unclaimedRecords)->toBe([]);
});

it('reports more than one one-signal candidate as ambiguous', function (): void {
    $report = (new LocationProposer)->propose(
        ['e' => proposalEntry(['Clinic'], '')],
        [proposalRecord(1, 'Clinic', '1 A St'), proposalRecord(2, 'Clinic', '2 B St')],
    );

    expect($report->ambiguous)->toBe(['e' => ['1', '2']]);
});

it('prefers the one two-signal candidate over other one-signal candidates', function (): void {
    $report = (new LocationProposer)->propose(
        ['e' => proposalEntry(['Clinic'], '1 Main St')],
        [proposalRecord(1, 'Clinic', '9 Other St'), proposalRecord(2, 'Clinic', '1 Main St'), proposalRecord(3, 'Zed', '1 Main St')],
    );

    expect($report->proposed)->toBe(['e' => ['id' => '2', 'signals' => 'name and address']])
        ->and($report->ambiguous)->toBe([]);
});

it('names an entry no record matches as missing', function (): void {
    $report = (new LocationProposer)->propose(['e' => proposalEntry(['Nowhere'], '0 Void Rd')], [proposalRecord(1, 'Clinic', '1 Main St')]);

    expect($report->missing)->toBe(['e'])
        ->and($report->unclaimedRecords)->toBe(['1']);
});

it('leaves an entry that already holds an ID alone, counts it, and does not list its record as unmatched', function (): void {
    $report = (new LocationProposer)->propose(
        [
            'held' => proposalEntry(['Clinic'], '1 Main St', '', ['1']),
            'open' => proposalEntry(['Nowhere']),
        ],
        [proposalRecord(1, 'Clinic', '1 Main St'), proposalRecord(2, 'Other', '2 Side St')],
    );

    expect($report->entriesHolding)->toBe(1)
        ->and($report->entriesRead)->toBe(2)
        ->and($report->proposed)->toBe([])
        ->and($report->missing)->toBe(['open'])
        ->and($report->unclaimedRecords)->toBe(['2']);
});

it('names a record proposed for more than one entry', function (): void {
    $report = (new LocationProposer)->propose(
        ['a' => proposalEntry(['Clinic'], '1 Main St'), 'b' => proposalEntry(['Clinic'], '1 Main St'), 'c' => proposalEntry(['Other'], '5 Far Rd')],
        [proposalRecord(1, 'Clinic', '1 Main St')],
    );

    expect($report->sharedRecords)->toBe(['1' => ['a', 'b']])
        ->and($report->proposed)->toHaveCount(2);
});

it('reads a record with a string id and skips one with no usable id', function (): void {
    $report = (new LocationProposer)->propose(
        ['e' => proposalEntry(['Clinic'])],
        [['id' => '77', 'displayName' => 'Clinic'], ['id' => null, 'displayName' => 'Clinic'], ['id' => 1.5, 'displayName' => 'Clinic'], ['displayName' => 'Clinic']],
    );

    expect($report->proposed)->toBe(['e' => ['id' => '77', 'signals' => 'name only']]);
});

it('labels a record that has no display name with an empty string', function (): void {
    $report = (new LocationProposer)->propose([], [['id' => 3, 'displayName' => 9]]);

    expect($report->labels)->toBe(['3' => ''])
        ->and($report->unclaimedRecords)->toBe(['3']);
});

it('treats a name, street or postal code that is not text as absent', function (): void {
    $report = (new LocationProposer)->propose(
        ['e' => ['names' => [null, 5, ['x']], 'street' => 12, 'zip' => 72205, 'held' => []]],
        [proposalRecord(1, 'Clinic', '12', '72205')],
    );

    expect($report->missing)->toBe(['e']);
});
