<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Fixtures\ArchViolations;

/**
 * A known violation of the network and filesystem rule in `tests/Unit/ArchitectureTest.php`. Never called.
 */
final class CallsFilesystemFunction
{
    public function read(string $path): string|false
    {
        return file_get_contents($path);
    }
}
