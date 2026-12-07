<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\Support\ReplicatorSetFlattener;

/**
 * Behavior of `ReplicatorSetFlattener::flatten`: the trimmed, non-empty string values of the
 * configured handles on each replicator row, joined by the separator, or null when none remain.
 *
 * @command  vendor/bin/pest tests/Unit/Support/ReplicatorSetFlattenerTest.php
 */
covers(ReplicatorSetFlattener::class);

it('returns null for a value that is not a list of rows', function (): void {
    expect(ReplicatorSetFlattener::flatten('text', ['text']))->toBeNull();
});

it('joins the handles of each row in handle order, then row order', function (): void {
    $rows = [
        ['text' => 'first', 'url' => 'https://a.test'],
        ['url' => 'https://b.test', 'text' => 'second'],
    ];

    expect(ReplicatorSetFlattener::flatten($rows, ['text', 'url'], '|'))
        ->toBe('first|https://a.test|second|https://b.test');
});

it('trims each value before joining it', function (): void {
    expect(ReplicatorSetFlattener::flatten([['text' => '  padded  ']], ['text'], '|'))->toBe('padded');
});

it('skips a row that is not an array and keeps reading the rows after it', function (): void {
    expect(ReplicatorSetFlattener::flatten(['not a row', ['text' => 'kept']], ['text']))->toBe('kept');
});

it('skips a value that is not a string and keeps reading the handles after it', function (): void {
    expect(ReplicatorSetFlattener::flatten([['text' => 7, 'url' => 'kept']], ['text', 'url']))->toBe('kept');
});

it('skips a value that is blank once trimmed and keeps reading the handles after it', function (): void {
    expect(ReplicatorSetFlattener::flatten([['text' => '   ', 'url' => 'kept']], ['text', 'url'], '|'))->toBe('kept');
});

it('returns null when no row carries a usable value', function (mixed $rows): void {
    expect(ReplicatorSetFlattener::flatten($rows, ['text']))->toBeNull();
})->with([
    'no rows' => [[]],
    'only blank values' => [[['text' => '  '], ['text' => '']]],
    'no matching handle' => [[['url' => 'elsewhere']]],
]);
