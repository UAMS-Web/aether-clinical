<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Context;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Locations\OpeningState;

/**
 * Antlers tag: say where the location in scope stands before its opening date
 * (UAMS-Web/uams-statamic#73, UAMS-Web/aether-clinical#431).
 *
 * Every view that shows the opening notice or a way to book reads this one answer, so they cannot
 * disagree. It reads `opening_query`, `opening_date` and `opening_appointments` from the scope it
 * is called in, which is the location's own on a profile, a card, a table row and a provider's
 * primary location. {@see OpeningState} works the answer out.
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
        return OpeningState::isAhead($this->context->value('opening_query'), $this->context->value('opening_date'));
    }

    /**
     * Whether the location is not open yet and not accepting appointments, so its booking
     * details are not shown.
     */
    public function bookingClosed(): bool
    {
        return OpeningState::isBookingClosed(
            $this->context->value('opening_query'),
            $this->context->value('opening_date'),
            $this->context->value('opening_appointments')
        );
    }
}
