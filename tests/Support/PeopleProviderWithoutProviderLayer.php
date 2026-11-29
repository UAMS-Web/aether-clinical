<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Support;

use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\People\ServiceProvider as PeopleServiceProvider;

/**
 * The people add-on as its release without the provider layer boots: it does not register the
 * Find-a-Doc providers block, which this add-on owns.
 *
 * The installed release still registers that block, and the page builder's registry refuses a second
 * registration of a handle under another fieldset, so a test boots this provider in its place. The
 * add-on's own boot work, other than the page-builder entries, is the people provider's.
 */
final class PeopleProviderWithoutProviderLayer extends PeopleServiceProvider
{
    /**
     * Boot as the addon provider base does, without the people add-on's page-builder registration.
     */
    #[\Override]
    public function boot(): void
    {
        // Skip the people provider's own boot, which registers its page-builder entries
        AddonServiceProvider::boot();
    }
}
