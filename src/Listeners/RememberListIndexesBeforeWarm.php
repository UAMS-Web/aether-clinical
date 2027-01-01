<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Illuminate\Console\Events\CommandStarting;
use UAMSWeb\Aether\Clinical\Support\ListIndexes;

/**
 * Names the indexes the clinical lists read before a command warms the Stache, so the warm builds
 * them and no visitor waits for one (UAMS-Web/aether-clinical#498).
 */
final class RememberListIndexesBeforeWarm
{
    /**
     * The commands that warm the Stache.
     *
     * @var list<string>
     */
    private const array COMMANDS = ['statamic:stache:warm', 'statamic:stache:refresh'];

    /**
     * @param  ListIndexes  $indexes  The indexes the lists read.
     */
    public function __construct(private readonly ListIndexes $indexes) {}

    /**
     * Name the indexes when one of the commands starts.
     */
    public function handle(CommandStarting $event): void
    {
        if (array_any(self::COMMANDS, static fn (string $name): bool => $name === $event->command)) {
            $this->indexes->remember();
        }
    }
}
