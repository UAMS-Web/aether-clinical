<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Illuminate\Support\Facades\File;
use Statamic\Contracts\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Events\EntrySaving;
use Statamic\Facades\User as UserFacade;
use Statamic\Facades\YAML;
use UAMSWeb\Aether\Clinical\Support\Locations\ProviderQualification;

/**
 * Keep a location's stored "How can providers here qualify?" value through a save by a user who
 * is not a Super Admin.
 *
 * A location such a user creates or duplicates stores none, so it follows the usual rules. A save
 * with no signed-in user (the console) is left as it is.
 */
class KeepProviderQualification
{
    /**
     * Put the stored value back over whatever the save carries.
     *
     * @param  EntrySaving  $event  The save about to be written.
     */
    public function handle(EntrySaving $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || $entry->collectionHandle() !== 'clinical_locations') {
            return;
        }

        $user = UserFacade::current();

        if (! $user instanceof User || $user->isSuper()) {
            return;
        }

        $stored = $this->storedValue($entry);

        if ($stored === null) {
            $entry->remove(ProviderQualification::FIELD);

            return;
        }

        $entry->set(ProviderQualification::FIELD, $stored);
    }

    /**
     * The value the location's file holds, or null when it holds none or is not yet written.
     *
     * The entry's own original values are not used: reading the same entry again during a save
     * resets them to what the save carries.
     *
     * @param  Entry  $entry  The location being saved.
     */
    private function storedValue(Entry $entry): mixed
    {
        $path = $entry->initialPath();

        if (! is_string($path) || ! File::exists($path)) {
            return null;
        }

        return YAML::file($path)->parse()[ProviderQualification::FIELD] ?? null;
    }
}
