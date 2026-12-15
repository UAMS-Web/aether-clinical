<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Search;

use Statamic\Entries\Entry;
use UAMSWeb\Aether\Clinical\Support\Spotlights\HiddenSpotlights;
use UAMSWeb\Aether\Search\Contracts\EntryVisibility;

/**
 * Adds the "Editors Only" provider's spotlights to what the host's search suggestions leave out.
 */
final readonly class HidesEditorsOnlySpotlightSuggestions implements EntryVisibility
{
    /**
     * @param  EntryVisibility  $inner  The visibility the host bound
     * @param  HiddenSpotlights  $spotlights  Which spotlights are hidden
     */
    public function __construct(private EntryVisibility $inner, private HiddenSpotlights $spotlights) {}

    /**
     * {@inheritDoc}
     */
    public function canView(Entry $entry): bool
    {
        if ($this->spotlights->isHidden($entry) && ! $this->spotlights->mayOpen()) {
            return false;
        }

        return $this->inner->canView($entry);
    }
}
