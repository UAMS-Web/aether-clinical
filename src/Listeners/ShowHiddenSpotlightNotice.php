<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Statamic\Entries\Entry;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Fields\Blueprint;
use Statamic\Statamic;
use UAMSWeb\Aether\Clinical\Computeds\ProviderSpotlight\ProviderSpotlightComputedValues;
use UAMSWeb\Aether\Clinical\Support\People\ClinicalResourceProviderFilter;
use UAMSWeb\Aether\Clinical\Support\Spotlights\HiddenSpotlights;

/**
 * Says on a hidden spotlight's edit screen why the public cannot see it.
 */
final readonly class ShowHiddenSpotlightNotice
{
    /**
     * The handle of the notice field.
     */
    public const string FIELD = 'editors_only_provider_notice';

    public function __construct(private HiddenSpotlights $spotlights, private ClinicalResourceProviderFilter $providers) {}

    /**
     * Add the notice for a hidden spotlight, and take it out for any other.
     *
     * The blueprint object is shared by every entry of the request, so both are done.
     */
    public function handle(EntryBlueprintFound $event): void
    {
        $blueprint = $event->blueprint;
        $entry = $event->entry;

        if (
            ! $blueprint instanceof Blueprint
            || $blueprint->namespace() !== 'collections.'.HiddenSpotlights::COLLECTION
            || $blueprint->handle() !== ProviderSpotlightComputedValues::BLUEPRINT
        ) {
            return;
        }

        $blueprint->removeField(self::FIELD);

        // Only the edit screen shows the notice, and finding out loads the provider
        if (! Statamic::isCpRoute() || ! $entry instanceof Entry || ! $this->spotlights->isHidden($entry)) {
            return;
        }

        $provider = $this->spotlights->hidingProvider($entry);
        $name = $provider instanceof Entry ? $this->providers->displayName($provider) : 'who no longer exists';

        // Put the notice first in the first tab
        $contents = $blueprint->contents();
        $tabs = \is_array($contents['tabs'] ?? null) ? $contents['tabs'] : [];
        $tab = array_key_first($tabs);

        if ($tab === null || ! \is_array($tabs[$tab])) {
            return;
        }

        $sections = \is_array($tabs[$tab]['sections'] ?? null) ? array_values($tabs[$tab]['sections']) : [];

        array_unshift($sections, ['fields' => [[
            'handle' => self::FIELD,
            'field' => [
                'type' => 'html',
                'display' => 'Hidden from the public',
                'html' => \sprintf(
                    '<p><strong>This spotlight is hidden from the public</strong> because its featured provider, %s, has no public provider profile page. It shows again when that page does.</p>',
                    e($name),
                ),
                'localizable' => false,
            ],
        ]]]);

        $tabs[$tab]['sections'] = $sections;
        $contents['tabs'] = $tabs;

        $blueprint->setContents($contents);
    }
}
