<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Support;

use Statamic\Entries\Entry;
use Statamic\Facades\User;
use UAMSWeb\Aether\Search\Contracts\EntryVisibility;

/**
 * Stands in for the host's visibility binding: an entry marked `private` is shown only to a super user.
 *
 * The host site binds its own {@see EntryVisibility}; the suggestion tests need one that hides a
 * private entry so they can assert the add-on's presenter honors it.
 */
final class HidesPrivateEntries implements EntryVisibility
{
    /**
     * Whether the current visitor may see the entry.
     *
     * @param  Entry  $entry  The entry a search hit resolved to.
     * @return bool False for a private entry unless the visitor is a super user.
     */
    public function canView(Entry $entry): bool
    {
        // A localization inherits the visibility of the entry it was made from
        if ($entry->get('status_and_visibility') !== 'private') {
            return true;
        }

        return (bool) User::current()?->isSuper();
    }
}
