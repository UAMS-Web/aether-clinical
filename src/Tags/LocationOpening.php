<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Statamic\Fields\LabeledValue;
use Statamic\Tags\Context;
use Statamic\Tags\Tags;

/**
 * Antlers tag: say where the location in scope stands before its opening date
 * (UAMS-Web/uams-statamic#73, UAMS-Web/aether-clinical#431).
 *
 * Every view that shows the opening notice or a way to book reads this one answer, so they cannot
 * disagree. It reads `opening_query`, `opening_date` and `opening_appointments` from the scope it
 * is called in, which is the location's own on a profile, a card, a table row and a provider's
 * primary location.
 *
 * The date is a calendar date, compared with today in the display timezone.
 *
 * Example:
 *   {{ $booking_closed = {location_opening:booking_closed} }}
 *
 * @property Context $context
 */
class LocationOpening extends Tags
{
    /**
     * Registered Antlers handle `{{ location_opening }}`.
     *
     * @var string
     */
    protected static $handle = 'location_opening';

    /**
     * Whether the location is announced for a date after today.
     */
    public function ahead(): bool
    {
        // The question has to be answered Yes before the date counts
        if (! $this->context->value('opening_query')) {
            return false;
        }

        // A date field augments to a date, or to null when it is empty
        $date = $this->context->value('opening_date');

        if (! $date instanceof DateTimeInterface) {
            return false;
        }

        $timezone = config('statamic.system.display_timezone') ?: config('app.timezone');

        return $date->format('Ymd') > Carbon::now(is_string($timezone) ? $timezone : null)->format('Ymd');
    }

    /**
     * Whether the location is not open yet and not accepting appointments, so its booking
     * details are not shown.
     */
    public function bookingClosed(): bool
    {
        $answer = $this->context->value('opening_appointments');

        // An augmented button group carries the stored key inside its labeled value
        if ($answer instanceof LabeledValue) {
            $answer = $answer->value();
        }

        return $answer === 'not_accepting' && $this->ahead();
    }
}
