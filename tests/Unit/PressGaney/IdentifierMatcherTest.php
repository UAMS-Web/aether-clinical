<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\PressGaney\IdentifierMatcher;

covers(IdentifierMatcher::class);

/**
 * The NPI reconciliation behind `press-ganey:map-identifiers` (UAMS-Web/aether-clinical#134).
 * Pure arrays in and out, so nothing boots.
 *
 * @command  vendor/bin/pest tests/Unit/PressGaney/IdentifierMatcherTest.php
 */
it('compares an NPI without whitespace or case and rejects what is not a string or integer', function (): void {
    $matcher = new IdentifierMatcher;

    expect($matcher->normalize(' 1841 276169 '))->toBe('1841276169')
        ->and($matcher->normalize(1841276169))->toBe('1841276169')
        ->and($matcher->normalize('ab12'))->toBe('AB12')
        ->and($matcher->normalize('   '))->toBeNull()
        ->and($matcher->normalize(null))->toBeNull()
        ->and($matcher->normalize(['1841276169']))->toBeNull();
});

it('reads a plain value or every set of a replicator', function (): void {
    $matcher = new IdentifierMatcher;

    expect($matcher->extract('1841276169'))->toBe(['1841276169'])
        ->and($matcher->extract(null))->toBe([])
        ->and($matcher->extract([
            ['type' => 'new_set', 'item' => '1111111111'],
            ['type' => 'new_set', 'item' => ' '],
            ['type' => 'new_set'],
            ['type' => 'new_set', 'item' => '2222222222'],
        ]))->toBe(['1111111111', '2222222222'])
        ->and($matcher->extract(['3333333333']))->toBe(['3333333333']);
});

it('reads a provider NPI from its npi field, else from its NPI mapping in any case', function (): void {
    $matcher = new IdentifierMatcher;

    expect($matcher->providerNpi(['npi' => '1841276169', 'entityMappings' => ['NPI' => '9999999999']]))->toBe('1841276169')
        ->and($matcher->providerNpi(['entityMappings' => ['CLIENT' => 'PRV-1', 'npi' => '2222222222']]))->toBe('2222222222')
        ->and($matcher->providerNpi(['entityMappings' => ['CLIENT' => 'PRV-1']]))->toBeNull()
        ->and($matcher->providerNpi(['entityMappings' => 'none']))->toBeNull()
        ->and($matcher->providerNpi([]))->toBeNull();
});

it('reads a location code from its code under any code type, and nothing from a mapping', function (): void {
    $matcher = new IdentifierMatcher;

    expect($matcher->locationCode(['code' => '15_49385_7', 'codeType' => 'PX_ID']))->toBe('15_49385_7')
        ->and($matcher->locationCode(['code' => ' 2_2184_49 ', 'codeType' => 'client']))->toBe('2_2184_49')
        ->and($matcher->locationCode(['code' => '74261l']))->toBe('74261L')
        ->and($matcher->locationCode(['code' => 6987863]))->toBe('6987863')
        ->and($matcher->locationCode(['code' => '  ']))->toBeNull()
        ->and($matcher->locationCode(['code' => null, 'entityMappings' => ['NPI' => '1234567890', 'CLIENT' => '6987863']]))->toBeNull()
        ->and($matcher->locationCode(['entityMappings' => ['PX_ID' => '15_49385_7']]))->toBeNull()
        ->and($matcher->locationCode([]))->toBeNull();
});

it('counts matches and names the unmatched, the duplicated and the malformed without resolving them', function (): void {
    $report = (new IdentifierMatcher)->match(
        [
            'a' => ['1111111111'],
            'b' => ['2222222222', '3333333333'],
            'c' => ['4444444444'],
            'd' => [],
            'e' => ['4444444444'],
            'f' => ['12345'],
        ],
        ['1111111111', '2222222222', '2222222222', null, '9999999999'],
    );

    expect($report->cmsEntriesWithNpi)->toBe(5)
        ->and($report->cmsDistinctNpis)->toBe(5)
        ->and($report->matchedEntries)->toBe(1)
        ->and($report->unmatchedEntries)->toBe(['b' => ['3333333333'], 'c' => ['4444444444'], 'e' => ['4444444444'], 'f' => ['12345']])
        ->and($report->cmsDuplicated)->toBe(['4444444444' => ['c', 'e']])
        ->and($report->cmsMalformed)->toBe(['f' => ['12345']])
        ->and($report->pressGaneyRecords)->toBe(5)
        ->and($report->pressGaneyWithoutNpi)->toBe(1)
        ->and($report->pressGaneyDuplicated)->toBe(['2222222222' => 2])
        ->and($report->pressGaneyOnly)->toBe(['9999999999']);
});

it('does not report an identifier that is not 10 digits when told it is not an NPI', function (): void {
    $report = (new IdentifierMatcher)->match(['a' => ['15_49385_7'], 'b' => ['12345']], ['15_49385_7'], false);

    expect($report->cmsMalformed)->toBe([])
        ->and($report->matchedEntries)->toBe(1)
        ->and($report->unmatchedEntries)->toBe(['b' => ['12345']]);
});

it('does not call one entry holding an NPI twice a duplicate', function (): void {
    $report = (new IdentifierMatcher)->match(['a' => ['1111111111', '1111111111']], ['1111111111']);

    expect($report->cmsDuplicated)->toBe([])
        ->and($report->matchedEntries)->toBe(1);
});

it('reports an empty comparison as zeros', function (): void {
    $report = (new IdentifierMatcher)->match([], []);

    expect($report->cmsEntriesWithNpi)->toBe(0)
        ->and($report->matchedEntries)->toBe(0)
        ->and($report->pressGaneyOnly)->toBe([]);
});

it('lists the entries that share an NPI as a plain list even when one entry holds it twice', function (): void {
    $report = (new IdentifierMatcher)->match(['a' => ['1111111111', '1111111111'], 'b' => ['1111111111']], []);

    expect($report->cmsDuplicated)->toBe(['1111111111' => ['a', 'b']]);
});

it('reads an NPI mapping held in a list, whose keys are integers', function (): void {
    $matcher = new IdentifierMatcher;

    expect($matcher->providerNpi(['entityMappings' => ['1841276169']]))->toBeNull()
        ->and($matcher->providerNpi(['entityMappings' => [0 => 'x', 'npi' => '1841276169']]))->toBe('1841276169');
});
