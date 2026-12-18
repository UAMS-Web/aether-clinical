<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns;

use Statamic\Modifiers\Modifier;

/**
 * A stand-in for the host's `format_phone` modifier, which the moved templates call on a stored number.
 *
 * It renders a stored E.164 number such as `+15015550100` as `501-555-0100`, the one property the template
 * tests read, and passes anything else through. The host's own tests cover its full behavior.
 */
final class FormatPhoneStandIn extends Modifier
{
    /**
     * Format the number the way the host does for a US number.
     *
     * @param  mixed  $value  The stored number.
     * @param  array<int|string, mixed>  $params  Unused.
     * @param  array<int|string, mixed>  $context  Unused.
     * @return string The formatted number.
     */
    public function index(mixed $value, array $params, array $context): string
    {
        $number = is_scalar($value) ? (string) $value : '';

        return preg_match('/^\+1(\d{3})(\d{3})(\d{4})$/', $number, $parts) === 1
            ? $parts[1].'-'.$parts[2].'-'.$parts[3]
            : $number;
    }
}
