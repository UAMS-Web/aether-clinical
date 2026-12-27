<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use UAMSWeb\Aether\Clinical\Locations\AlertWindow;

covers(AlertWindow::class);

/**
 * When an alert with an optional start and end is outside its window (UAMS-Web/uams-statamic#75).
 *
 * @command  vendor/bin/pest tests/Integration/Services/Locations/AlertWindowTest.php
 */
beforeEach(function (): void {
    config(['app.timezone' => 'UTC']);
});

it('compares the current minute with inclusive, optional bounds', function (string $now, mixed $start, mixed $end, bool $outside): void {
    $this->travelTo(Carbon::parse($now, 'UTC'));

    expect(new AlertWindow()->isOutside($start, $end))->toBe($outside);
})->with([
    'no window' => ['2026-07-11 15:00:00', null, null, false],
    'empty strings are no window' => ['2026-07-11 15:00:00', '', ' ', false],
    'inside both bounds' => ['2026-07-11 15:00:00', '2026-07-11 14:00', '2026-07-11 16:00', false],
    'the minute before the start' => ['2026-07-11 13:59:59', '2026-07-11 14:00', '2026-07-11 16:00', true],
    'the start itself' => ['2026-07-11 14:00:00', '2026-07-11 14:00', '2026-07-11 16:00', false],
    'the last second of the end minute' => ['2026-07-11 16:00:59', '2026-07-11 14:00', '2026-07-11 16:00', false],
    'the minute after the end' => ['2026-07-11 16:01:00', '2026-07-11 14:00', '2026-07-11 16:00', true],
    'start alone, before it' => ['2026-07-11 13:00:00', '2026-07-11 14:00', null, true],
    'start alone, long after it' => ['2030-01-01 00:00:00', '2026-07-11 14:00', null, false],
    'end alone, long before it' => ['2020-01-01 00:00:00', null, '2026-07-11 16:00', false],
    'end alone, after it' => ['2026-07-11 17:00:00', null, '2026-07-11 16:00', true],
    'an end before the start' => ['2026-07-11 15:00:00', '2026-07-11 16:00', '2026-07-11 14:00', true],
    'unreadable bounds never hide the alert' => ['2026-07-11 15:00:00', 'Stardate 41153.7', ['2026'], false],
    'date objects, the seconds dropped' => ['2026-07-11 14:00:10', new DateTimeImmutable('2026-07-11 14:00:30 UTC'), new DateTimeImmutable('2026-07-11 14:00:05 UTC'), false],
]);

it('reads a stored value in the application timezone', function (): void {
    config(['app.timezone' => 'America/Chicago']);
    $this->travelTo(Carbon::parse('2026-07-11 18:30:00', 'UTC'));

    // 1:30 p.m. Central: before 2:00 p.m. and after 1:00 p.m.
    expect(new AlertWindow()->isOutside('2026-07-11 14:00', null))->toBeTrue()
        ->and(new AlertWindow()->isOutside('2026-07-11 13:00', null))->toBeFalse();
});
