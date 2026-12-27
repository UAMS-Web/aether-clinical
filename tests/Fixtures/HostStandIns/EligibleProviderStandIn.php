<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns;

use Statamic\Modifiers\Modifier;

/**
 * A stand-in for the `clinical_provider_eligible` modifier over plain arrays, for tests of the
 * markup around it. The modifier's own tests cover who is eligible.
 */
final class EligibleProviderStandIn extends Modifier
{
    /**
     * Keep the people whose `eligible` key is true.
     *
     * @param  mixed  $value  The people, as arrays.
     * @param  array<int|string, mixed>  $params  Unused.
     * @param  array<int|string, mixed>  $context  Unused.
     * @return list<array<mixed>> The people kept.
     */
    public function index(mixed $value, array $params, array $context): array
    {
        return array_values(array_filter(
            is_array($value) ? $value : [],
            fn (mixed $person): bool => is_array($person) && ($person['eligible'] ?? false) === true,
        ));
    }
}
