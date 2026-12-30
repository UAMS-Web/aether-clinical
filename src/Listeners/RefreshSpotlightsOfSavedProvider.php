<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Statamic\Entries\Entry;
use Statamic\Events\EntrySaved;
use Statamic\StaticCaching\Invalidator;
use UAMSWeb\Aether\Clinical\Support\Spotlights\HiddenSpotlights;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Clears a provider's spotlights from the static cache when the provider is saved, so switching
 * a change to the provider's profile page takes effect on a page already cached.
 */
final readonly class RefreshSpotlightsOfSavedProvider
{
    public function __construct(private HiddenSpotlights $spotlights, private Invalidator $invalidator) {}

    /**
     * Invalidate each spotlight that features the saved person.
     */
    public function handle(EntrySaved $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || $entry->collectionHandle() !== PeopleCollection::handle() || ! \is_string($id = $entry->id())) {
            return;
        }

        foreach ($this->spotlights->featuring($id) as $spotlight) {
            $this->invalidator->invalidate($spotlight);
        }
    }
}
