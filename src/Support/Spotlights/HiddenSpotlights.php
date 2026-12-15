<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Spotlights;

use Illuminate\Support\Collection;
use Statamic\Contracts\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\User as UserFacade;
use Statamic\Fields\Blueprint;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Computeds\ProviderSpotlight\ProviderSpotlightComputedValues;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * The Provider Spotlights hidden from the public because their featured provider is "Editors Only".
 *
 * A spotlight is about one provider, so hiding the provider hides the page about them (#176,
 * #181). Nothing is stored on the spotlight: the answer is read from the provider each time, so
 * turning the provider's switch off restores it.
 */
final readonly class HiddenSpotlights
{
    /**
     * The collection that holds spotlights.
     */
    public const string COLLECTION = 'clinical_resources';

    /**
     * Whether an entry is a spotlight whose featured provider is "Editors Only".
     */
    public function isHidden(Entry $entry): bool
    {
        return $this->hidingProvider($entry) instanceof Entry;
    }

    /**
     * The "Editors Only" provider that hides a spotlight, or null when nothing does.
     */
    public function hidingProvider(Entry $entry): ?Entry
    {
        if ($entry->collectionHandle() !== self::COLLECTION) {
            return null;
        }

        $blueprint = $entry->blueprint();

        if (! $blueprint instanceof Blueprint || $blueprint->handle() !== ProviderSpotlightComputedValues::BLUEPRINT) {
            return null;
        }

        // `value()`, so a localization reads the provider its origin names
        $id = $entry->value('featured_provider');
        $id = \is_array($id) ? ($id[0] ?? null) : $id;

        if (! \is_string($id) || $id === '') {
            return null;
        }

        $provider = EntryFacade::find($id);

        return $provider instanceof Entry && $provider->value('editors_only') === true ? $provider : null;
    }

    /**
     * Whether the current user may still open a hidden spotlight: a super user, or one who may
     * publish clinical resources.
     */
    public function mayOpen(): bool
    {
        $user = UserFacade::current();

        return $user instanceof User && ($user->isSuper() || $user->hasPermission('publish '.self::COLLECTION.' entries'));
    }

    /**
     * The ids of every hidden spotlight, localizations included.
     *
     * The query starts from the "Editors Only" providers, so it does not read every clinical
     * resource.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());
        $query->where('editors_only', true);

        $ids = [];
        foreach ($this->entries($query) as $provider) {
            $providerId = $provider->id();

            foreach (\is_string($providerId) ? $this->featuring($providerId) : [] as $spotlight) {
                foreach ($this->withLocalizations($spotlight) as $localization) {
                    if (\is_string($id = $localization->id()) && $this->isHidden($localization)) {
                        $ids[] = $id;
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * An entry and its localizations.
     *
     * @return list<Entry>
     */
    private function withLocalizations(Entry $entry): array
    {
        $descendants = $entry->descendants();
        $entries = [$entry];

        foreach ($descendants instanceof Collection ? $descendants->all() : [] as $localization) {
            if ($localization instanceof Entry) {
                $entries[] = $localization;
            }
        }

        return $entries;
    }

    /**
     * The clinical resources that name a provider as their featured provider.
     *
     * @return list<Entry>
     */
    public function featuring(string $providerId): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);
        $query->where('featured_provider', $providerId);

        return $this->entries($query);
    }

    /**
     * The entries a query finds.
     *
     * @return list<Entry>
     */
    private function entries(EntryQueryBuilder $query): array
    {
        $found = $query->get();
        $entries = [];

        foreach (\is_iterable($found) ? $found : [] as $entry) {
            if ($entry instanceof Entry) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }
}
