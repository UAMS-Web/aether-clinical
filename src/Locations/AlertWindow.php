<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Locations;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Decides whether an alert's optional start and end leave it out of its window right now
 * (UAMS-Web/uams-statamic#75).
 *
 * Both bounds are optional and inclusive to the minute: an alert ending at 5:00 p.m. still shows
 * during that minute. One bound alone is open on the other side, and no bound means no window, so
 * the alert always shows.
 *
 * The date fields are edited in Central time and stored in the application's timezone, so each
 * stored value is one moment and the comparison needs no timezone or daylight-saving arithmetic.
 */
final readonly class AlertWindow
{
    /**
     * Whether the current minute falls before the start or after the end.
     *
     * @param  mixed  $start  The stored start, or empty for a window open at the start.
     * @param  mixed  $end  The stored end, or empty for a window open at the end.
     */
    public function isOutside(mixed $start, mixed $end): bool
    {
        // Compare whole minutes, the precision the fields store
        $now = Carbon::now()->startOfMinute();

        $opens = $this->moment($start);
        $closes = $this->moment($end);

        return ($opens instanceof Carbon && $now->lt($opens))
            || ($closes instanceof Carbon && $now->gt($closes));
    }

    /**
     * The moment a stored bound names, or null when it is empty or cannot be read.
     *
     * An unreadable bound counts as absent, so a bad value never hides an alert.
     */
    private function moment(mixed $stored): ?Carbon
    {
        if ($stored instanceof DateTimeInterface) {
            return Carbon::instance($stored)->startOfMinute();
        }

        if (! \is_string($stored) || trim($stored) === '') {
            return null;
        }

        try {
            return Carbon::parse($stored, config()->string('app.timezone'))->startOfMinute();
        } catch (Throwable) {
            return null;
        }
    }
}
