<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Statamic\Contracts\Auth\User;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\User as UserFacade;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Clinical\Support\Locations\ProviderQualification;

/**
 * Hide a location's "How can providers here qualify?" field from a user who is not a Super Admin.
 *
 * Without a signed-in user (the public site, the console) the blueprint is left whole.
 * {@see KeepProviderQualification} holds the stored value whatever a save carries.
 */
class HideProviderQualificationField
{
    /**
     * Take the field off the location blueprint for a signed-in user who is not a Super Admin.
     *
     * @param  EntryBlueprintFound  $event  The event Statamic dispatches when it finds an entry blueprint.
     */
    public function handle(EntryBlueprintFound $event): void
    {
        $blueprint = $event->blueprint;

        if (! $blueprint instanceof Blueprint || $blueprint->namespace() !== 'collections.clinical_locations' || $blueprint->handle() !== 'location') {
            return;
        }

        $user = UserFacade::current();

        if ($user instanceof User && ! $user->isSuper()) {
            $blueprint->removeField(ProviderQualification::FIELD);
        }
    }
}
