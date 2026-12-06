<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Fixtures\ArchViolations;

/**
 * A known violation of the debug-function rule in `tests/Unit/ArchitectureTest.php`. Never called.
 */
final class CallsDebugFunction
{
    public function leak(mixed $value): void
    {
        var_dump($value);
    }
}
