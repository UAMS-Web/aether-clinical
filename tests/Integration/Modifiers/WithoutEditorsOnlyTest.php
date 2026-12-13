<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Modifiers\WithoutEditorsOnly;

covers(WithoutEditorsOnly::class);

/**
 * The `without_editors_only` modifier, over entries and already augmented arrays.
 *
 * @command  vendor/bin/pest tests/Integration/Modifiers/WithoutEditorsOnlyTest.php
 */

/**
 * An entry double answering only the "Editors Only" switch.
 */
function withoutEditorsOnlyEntry(mixed $editorsOnly): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('value')->with('editors_only')->andReturn($editorsOnly);

    return mustBe(Entry::class, $entry, 'the entry double');
}

it('drops the "Editors Only" entries and keeps the rest in order', function (): void {
    $first = withoutEditorsOnlyEntry(null);
    $staff = withoutEditorsOnlyEntry(true);
    $last = withoutEditorsOnlyEntry(false);

    expect((new WithoutEditorsOnly)->index([$first, $staff, $last], [], []))->toBe([$first, $last]);
});

it('drops an augmented array that carries the switch', function (): void {
    $open = ['title' => 'Open'];

    expect((new WithoutEditorsOnly)->index([['title' => 'Staff', 'editors_only' => true], $open], [], []))->toBe([$open]);
});

it('is an empty list for an empty relation', function (): void {
    expect((new WithoutEditorsOnly)->index(null, [], []))->toBe([]);
});

it('is registered as the without_editors_only Antlers modifier', function (): void {
    $out = (string) Antlers::parse('{{ list | without_editors_only | length }}', ['list' => [['editors_only' => true], ['title' => 'a']]], true);

    expect($out)->toBe('1');
});

it('sorts by title, ignoring case, when asked to', function (): void {
    $listed = (new WithoutEditorsOnly)->index([['title' => 'Zoology'], ['title' => 'eConsult']], ['title'], []);

    expect(array_column($listed, 'title'))->toBe(['eConsult', 'Zoology']);
});
