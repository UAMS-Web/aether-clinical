<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Locations;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Statamic\Fields\LabeledValue;

/**
 * Says where a location stands before its opening date (UAMS-Web/uams-statamic#73,
 * UAMS-Web/aether-clinical#431), from its `opening_query`, `opening_date` and
 * `opening_appointments` answers.
 *
 * The location views and the provider profile both ask here, so they cannot disagree. The values may
 * be augmented, as a view holds them, or stored, as an entry holds them.
 *
 * The date is a calendar date, compared with today in the display timezone.
 */
final readonly class OpeningState
{
    /**
     * Whether the location is announced for a date after today.
     *
     * @param  mixed  $announced  The answer to whether the location opens on a future date.
     * @param  mixed  $date  The opening date, as a date, a timestamp or a stored `Y-m-d` string.
     */
    public static function isAhead(mixed $announced, mixed $date): bool
    {
        // The question has to be answered Yes before the date counts
        if (! $announced) {
            return false;
        }

        // An unquoted date written by hand or by an import parses from YAML as a timestamp
        if (is_int($date)) {
            $date = Carbon::createFromTimestamp($date, 'UTC');
        }

        if ($date instanceof DateTimeInterface) {
            $opens = $date->format('Y-m-d');
        } else {
            $opens = is_string($date) ? substr($date, 0, 10) : '';
        }

        $timezone = config('statamic.system.display_timezone') ?: config('app.timezone');

        // `Y-m-d` strings order as their dates do, and an empty one is before every date
        return $opens > Carbon::now(is_string($timezone) ? $timezone : null)->format('Y-m-d');
    }

    /**
     * Whether the location is not open yet and not accepting appointments, so it takes no bookings.
     *
     * @param  mixed  $announced  The answer to whether the location opens on a future date.
     * @param  mixed  $date  The opening date.
     * @param  mixed  $answer  The appointments answer.
     */
    public static function isBookingClosed(mixed $announced, mixed $date, mixed $answer): bool
    {
        // An augmented button group carries the stored key inside its labeled value
        if ($answer instanceof LabeledValue) {
            $answer = $answer->value();
        }

        return $answer === 'not_accepting' && self::isAhead($announced, $date);
    }
}
