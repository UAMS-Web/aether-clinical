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

it('sorts people by last name, and not by title, when asked to', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('value')->with('editors_only')->andReturn(null);
    $entry->shouldReceive('value')->with('title')->andReturn('Ann Mills');
    $entry->shouldReceive('value')->with('person_name')->andReturn(['last_name' => ['text' => 'Mills'], 'first_name' => ['text' => 'Ann']]);
    $mills = mustBe(Entry::class, $entry, 'the entry double');

    $person = static fn (string $title, string $last, string $first): array => [
        'title' => $title, 'person_name' => ['last_name' => ['text' => $last], 'first_name' => ['text' => $first]],
    ];
    $zoe = $person('Adams, Zoe', 'adams', 'Zoe');
    $bea = $person('Zed Label', 'Adams', 'Bea');
    $unnamed = ['title' => 'Somebody'];

    expect((new WithoutEditorsOnly)->index([$mills, $zoe, $bea, $unnamed], ['name'], []))->toBe([$unnamed, $bea, $zoe, $mills])
        ->and((new WithoutEditorsOnly)->index([$mills, $zoe, $bea], ['title'], []))->toBe([$zoe, $mills, $bea]);
});

it('orders the related providers of an area of expertise and a clinical resource by name', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/clinical_expertise/_related.antlers.html');

    expect($view)->toContain('{{ eligible_providers = clinical_providers | clinical_provider_eligible | without_editors_only:name }}');
});
