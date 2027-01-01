<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns;

use Statamic\Modifiers\Modifier;

/**
 * A modifier that hands its list on unchanged, for a filter another test covers.
 */
final class PassThroughStandIn extends Modifier
{
    /**
     * The value as given.
     *
     * @param  mixed  $value  The list.
     */
    public function index(mixed $value): mixed
    {
        return $value;
    }
}
