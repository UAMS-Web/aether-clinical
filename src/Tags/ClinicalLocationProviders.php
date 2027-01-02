<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Value;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Support\Providers\NameOrder;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderList;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * The providers of a location profile, in the order their cards print (UAMS-Web/aether-clinical#486).
 *
 * A location can list hundreds of providers, and building one person is slow. Who is listed and
 * their order are read from the Stache indexes; the card list builds and stores each card
 * (UAMS-Web/aether-clinical#533, UAMS-Web/aether-clinical#630).
 *
 * ```
 * {{ clinical_location_providers :providers="physician_locations | raw" }} ... {{ /clinical_location_providers }}
 * ```
 *
 * `providers` is the stored value of the location's provider field, a list of `people` ids. A person
 * who is not on the provider list, or has no display name, is left out; `total` is 0 when nobody is left.
 */
final class ClinicalLocationProviders extends Tags
{
    /**
     * The providers in order of last name, and how many there are.
     *
     * @return array<string, mixed>
     */
    public function index(): array
    {
        $entries = $this->entries(\array_column($this->providers(), 'id'));

        return ['providers' => $entries, 'total' => \count($entries)];
    }

    /**
     * The listed providers in order of last name, read from the indexes.
     *
     * @return list<array{id: string, order: array{string, string, string}}>
     */
    private function providers(): array
    {
        $ids = $this->linkedIds();
        if ($ids === []) {
            return [];
        }

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());
        $query->whereIn('id', $ids);
        ProviderList::listed($query);

        /** @var Collection<array-key, mixed> $titles */
        $titles = $query->pluck('title', 'id');
        /** @var Collection<array-key, mixed> $personNames */
        $personNames = $query->pluck('data->person_name', 'id');
        /** @var Collection<array-key, mixed> $names */
        $names = $query->pluck('display_name_full_with_clinical_credentials', 'id');
        // From the linked ids, so two people with one name and title keep the order an editor gave them
        $providers = [];
        foreach ($ids as $id) {
            // A person the query left out has no name here either
            $name = data_get($names->get($id), 'text');
            if (! \is_string($name) || \trim($name) === '') {
                continue;
            }

            $title = $titles->get($id);
            $providers[] = [
                'id' => $id,
                'order' => NameOrder::parts($personNames->get($id), \is_scalar($title) ? (string) $title : ''),
            ];
        }

        \usort($providers, static fn (array $a, array $b): int => NameOrder::compare($a['order'], $b['order']));

        return $providers;
    }

    /**
     * The people ids the location's field holds, each once.
     *
     * @return list<string>
     */
    private function linkedIds(): array
    {
        $linked = $this->params->get('providers');
        $linked = $linked instanceof Value ? $linked->raw() : $linked;

        return \array_values(\array_unique(\array_filter(\is_array($linked) ? $linked : [$linked], \is_string(...))));
    }

    /**
     * Build the people with these ids, in this order.
     *
     * @param  list<string>  $ids
     * @return list<Entry>
     */
    private function entries(array $ids): array
    {
        return \array_values(\array_filter(
            \array_map(EntryFacade::find(...), $ids),
            static fn (mixed $entry): bool => $entry instanceof Entry
        ));
    }
}
