<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\Support\Providers\NameOrder;

covers(NameOrder::class);

/**
 * The order of a provider list (UAMS-Web/aether-clinical#608).
 *
 * @command  vendor/bin/pest tests/Integration/Support/Providers/NameOrderTest.php
 */
it('puts last name before first name before title, whatever the title says', function (): void {
    $person = static fn (string $last, string $first, string $title): array => NameOrder::parts(
        ['last_name' => ['text' => $last], 'first_name' => ['text' => $first]],
        $title,
    );
    $people = [
        'smithson' => $person('Smithson', 'Amy', 'Amy Smithson'),
        'smith-zoe' => $person(' Smith', 'Zoe', 'Smith, Zoe'),
        'smith-ann-b' => $person('smith', 'Ann ', 'Smith, Ann B.'),
        'smith-ann-a' => $person('Smith', 'Ann', 'Smith, Ann A.'),
        'adams' => $person('Adams', 'Will', 'Will Adams'),
    ];
    uasort($people, NameOrder::compare(...));

    expect(array_keys($people))->toBe(['adams', 'smith-ann-a', 'smith-ann-b', 'smith-zoe', 'smithson']);
});

it('sorts by title alone when no name is stored', function (mixed $nothing): void {
    expect(NameOrder::parts($nothing, 'Kirk, James'))->toBe(['', '', 'Kirk, James']);
})->with(['null' => [null], 'a text' => ['Kirk'], 'blank parts' => [['last_name' => ['text' => ' '], 'first_name' => ['text' => null]]]]);
