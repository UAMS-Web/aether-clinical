<?php

declare(strict_types=1);

use Carbon\Carbon;
use UAMSWeb\Aether\Clinical\Modifiers\ApStyleTime;

/**
 * The `ap_style_time` modifier: a time value as AP Style copy.
 *
 * "Now" is frozen at 9:41 a.m. so a value the modifier cannot parse, which
 * Carbon reads as the current time, renders one known string.
 *
 * @command  vendor/bin/pest tests/Unit/Modifiers/ApStyleTimeTest.php
 */
beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-07-11 09:41:00'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Run the modifier over one value.
 */
function apStyleTime(mixed $value): string
{
    return new ApStyleTime()->index($value, [], []);
}

it('renders an empty value as an empty string', function (mixed $value): void {
    expect(apStyleTime($value))->toBe('');
})->with([
    'empty string' => '',
    'null' => null,
]);

it('formats a time string as AP Style', function (string $value, string $expected): void {
    expect(apStyleTime($value))->toBe($expected);
})->with([
    'noon' => ['12:00', 'noon'],
    'midnight' => ['00:00', 'midnight'],
    'half past midnight' => ['00:30', "12:30\u{00A0}a.m."],
    'half past noon' => ['12:30', "12:30\u{00A0}p.m."],
    'on the hour, morning' => ['09:00', "9\u{00A0}a.m."],
    'on the hour, afternoon' => ['15:00', "3\u{00A0}p.m."],
    'with minutes' => ['15:15', "3:15\u{00A0}p.m."],
]);

it('formats a DateTimeInterface value by its own time, not the current one', function (): void {
    expect(apStyleTime(new DateTimeImmutable('2026-01-01 15:15:00')))->toBe("3:15\u{00A0}p.m.");
});

it('reads a value of a type Carbon cannot parse as the current time', function (): void {
    // An array is neither a date nor a scalar, so it is narrowed to null before parsing
    expect(apStyleTime(['15:15']))->toBe("9:41\u{00A0}a.m.");
});
