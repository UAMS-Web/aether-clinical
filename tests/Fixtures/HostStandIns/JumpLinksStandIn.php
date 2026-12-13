<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns;

use Statamic\Tags\Tags;

/**
 * The host's `{{ jump_links }}` wrapper, rendering its content and nothing more.
 */
class JumpLinksStandIn extends Tags
{
    /**
     * The wrapped content, parsed.
     */
    public function index(): string
    {
        return (string) $this->parse();
    }
}
