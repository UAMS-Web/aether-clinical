<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Spotlights;

use Illuminate\Support\Collection;
use Statamic\Contracts\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\User as UserFacade;
use Statamic\Fields\Blueprint;
use Statamic\Sites\Site;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Computeds\ProviderSpotlight\ProviderSpotlightComputedValues;
use UAMSWeb\Aether\Clinical\Lenses\Gates\ClinicalProviderLensGate;
use UAMSWeb\Aether\Clinical\Support\ProviderEligibilityIndexRefresher;
use UAMSWeb\Aether\People\Http\Controllers\PeopleLensController;
use UAMSWeb\Aether\People\Support\PeopleCollection;
use UAMSWeb\Aether\People\Support\PersonVisibility;

/**
 * The Provider Spotlights hidden from the public: those whose featured provider has no public
 * clinical profile page.
 *
 * A spotlight is about one provider, so it shows only while that provider's profile page does
 * (#176, #181). Nothing is stored on the spotlight: the answer is read from the provider each
 * time, with the same two checks the profile page makes.
 */
final readonly class HiddenSpotlights
{
    /**
     * The collection that holds spotlights.
     */
    public const string COLLECTION = 'clinical_resources';

    /**
     * Whether an entry is a spotlight whose featured provider has no public profile page.
     */
    public function isHidden(Entry $entry): bool
    {
        $id = $this->featuredProviderId($entry);

        if ($id === null) {
            return false;
        }

        $provider = EntryFacade::find($id);
        $site = $entry->site();

        if (! $provider instanceof Entry || ! $site instanceof Site) {
            return true;
        }

        return ! app(PeopleLensController::class)->isPubliclyRenderable($provider)
            || ! app(ClinicalProviderLensGate::class)->passes($provider, $site);
    }

    /**
     * The id of the provider a spotlight features, or null when the entry is not a spotlight or
     * names nobody.
     */
    private function featuredProviderId(Entry $entry): ?string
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

        return \is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * The featured provider of a hidden spotlight, when there is one to name.
     */
    public function hidingProvider(Entry $entry): ?Entry
    {
        $id = $this->isHidden($entry) ? $this->featuredProviderId($entry) : null;
        $provider = $id === null ? null : EntryFacade::find($id);

        return $provider instanceof Entry ? $provider : null;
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
     * Read from the Stache's indexes, so no spotlight and no provider is loaded
     * (UAMS-Web/aether-clinical#515). The checks are the ones {@see self::isHidden()} makes, so a
     * change to either belongs in both.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);
        $query->where('blueprint', ProviderSpotlightComputedValues::BLUEPRINT);

        $spotlights = $this->column($query, 'id');
        $featured = $this->column($query, 'featured_provider')->map(
            static fn (mixed $id): mixed => \is_array($id) ? ($id[0] ?? null) : $id
        )->filter(static fn (mixed $id): bool => \is_string($id) && $id !== '');
        $public = $this->publicProviders(\array_values($featured->unique()->all()));

        $ids = [];
        foreach ($featured as $key => $provider) {
            $id = $spotlights->get($key);
            if (\is_string($id) && ! \in_array($provider, $public, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Those of the given people who have a public clinical profile page.
     *
     * @param  list<mixed>  $ids  People entry ids.
     * @return list<mixed>
     */
    private function publicProviders(array $ids): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());
        $query->whereIn('id', $ids);
        $query->whereStatus('published');
        $query->where(ProviderEligibilityIndexRefresher::ELIGIBILITY_INDEX, true);

        $editorsOnly = $this->column($query, 'editors_only');
        $protected = $this->column($query, 'password_protected');
        $levels = $this->column($query, 'data->'.PersonVisibility::FIELD);

        return \array_values($this->column($query, 'id')->filter(
            static fn (mixed $id, int|string $key): bool => ! $editorsOnly->get($key)
                && $protected->get($key) !== true
                && PersonVisibility::fromStored($levels->get($key))->hasProfilePage()
        )->all());
    }

    /**
     * One column of a query's entries, read from its index and keyed by entry id.
     *
     * @return Collection<array-key, mixed>
     */
    private function column(
        EntryQueryBuilder $query,
        string $column
    ): Collection {
        /** @var Collection<array-key, mixed> $values */
        $values = $query->pluck($column, 'id');

        return $values;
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
