<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns;

use DateTimeInterface;
use Statamic\Modifiers\Modifier;

/**
 * A stand-in for the host's `format_civil_date` modifier, which the moved templates call on date-only fields.
 *
 * It formats a date on its own calendar date, with no timezone shift, the one property the template
 * tests read. The host's own tests cover its full behavior.
 */
final class FormatCivilDateStandIn extends Modifier
{
    /**
     * Format the date the way the host does for a date field's value.
     *
     * @param  mixed  $value  The date.
     * @param  array<int|string, mixed>  $params  The date format.
     * @param  array<int|string, mixed>  $context  Unused.
     * @return string The formatted date, or an empty string for anything but a date.
     */
    public function index(mixed $value, array $params, array $context): string
    {
        $format = $params[0] ?? 'Y-m-d';

        return $value instanceof DateTimeInterface && is_string($format) ? $value->format($format) : '';
    }
}
