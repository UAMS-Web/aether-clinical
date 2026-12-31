<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Resources;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Support\People\ClinicalResourceProviderFilter;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * The clinical resources as the list filters them (UAMS-Web/aether-clinical#459).
 *
 * Every value is read from the Stache indexes, so no resource is built
 * (UAMS-Web/aether-clinical#383).
 */
final readonly class ResourceList
{
    /**
     * The row key each related filter matches, and the collection its slug names.
     *
     * @var array<string, string>
     */
    public const array RELATIONS = [
        'location' => 'clinical_locations',
        'expertise' => 'clinical_expertise',
        'condition' => 'clinical_conditions',
        'treatment' => 'clinical_services',
    ];

    public function __construct(
        private ClinicalResourceProviderFilter $providers
    ) {}

    /**
     * The resources as the values the filters read, every one whatever its status unless narrowed.
     * A provider relates to a resource from either side.
     *
     * @param  (\Closure(EntryQueryBuilder): void)|null  $narrow  Further constraints on the query.
     * @return array<string, array{title: string, type: string, provider: list<string>, location: list<string>, expertise: list<string>, condition: list<string>, treatment: list<string>}>
     */
    public function rows(?\Closure $narrow = null): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', 'clinical_resources');
        if ($narrow instanceof \Closure) {
            $narrow($query);
        }

        // The id is read as a column too, because a numeric id does not survive as an array key
        $columns = [];
        foreach (['id' => 'id', 'title' => 'data->title', 'type' => 'blueprint', 'provider' => 'data->clinical_providers', 'location' => 'data->clinical_locations', 'expertise' => 'data->clinical_expertise', 'condition' => 'data->clinical_conditions', 'treatment' => 'data->clinical_services'] as $name => $column) {
            /** @var Collection<array-key, mixed> $values */
            $values = $query->pluck($column, 'id');
            $columns[$name] = $values;
        }

        $listedBy = $this->listedByPerson();
        $rows = [];
        foreach ($columns['id'] as $key => $id) {
            if (! \is_string($id)) {
                continue;
            }

            $title = $columns['title']->get($key);
            $type = $columns['type']->get($key);
            $rows[$id] = [
                'title' => \is_string($title) ? $title : '',
                'type' => \is_string($type) ? $type : '',
                'provider' => \array_values(\array_unique([...$this->ids($columns['provider']->get($key)), ...($listedBy[$id] ?? [])])),
                'location' => $this->ids($columns['location']->get($key)),
                'expertise' => $this->ids($columns['expertise']->get($key)),
                'condition' => $this->ids($columns['condition']->get($key)),
                'treatment' => $this->ids($columns['treatment']->get($key)),
            ];
        }

        return $rows;
    }

    /**
     * The entry id each chosen relation must match: null when its slug names no entry, so
     * nothing matches. A provider slug naming nobody with a public page is no filter.
     *
     * @return array<string, string|null>
     */
    public function wanted(ResourceListFilter $filter): array
    {
        $wanted = [];
        $provider = $filter->provider === '' ? null : $this->providers->find($filter->provider);
        if ($provider instanceof Entry) {
            $wanted['provider'] = $this->ids($provider->id())[0] ?? null;
        }

        $slugs = ['location' => $filter->location, 'expertise' => $filter->expertise, 'condition' => $filter->condition, 'treatment' => $filter->treatment];
        foreach ($slugs as $key => $slug) {
            if ($slug !== '') {
                $wanted[$key] = $this->entryId(self::RELATIONS[$key], $slug);
            }
        }

        return $wanted;
    }

    /**
     * Whether a row matches every filter, leaving out the one named.
     *
     * @param  array{title: string, type: string, provider: list<string>, location: list<string>, expertise: list<string>, condition: list<string>, treatment: list<string>}  $row
     * @param  array<string, string|null>  $wanted  The result of `wanted()`.
     * @param  string  $except  'type' to ignore the chosen types, or ''.
     */
    public function matches(
        array $row,
        ResourceListFilter $filter,
        array $wanted,
        string $except = ''
    ): bool {
        if ($filter->term !== '' && ! \str_contains(\mb_strtolower($row['title']), $filter->term)) {
            return false;
        }

        if ($except !== 'type' && $filter->types !== [] && ! \in_array($row['type'], $filter->types, true)) {
            return false;
        }

        foreach ($wanted as $key => $id) {
            $related = match ($key) {
                'provider' => $row['provider'],
                'location' => $row['location'],
                'expertise' => $row['expertise'],
                'condition' => $row['condition'],
                default => $row['treatment'],
            };
            // A slug that names no entry is null, which no stored id equals
            if (! \in_array($id, $related, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The ids of the people relating each resource through their own `clinical_resources` field.
     *
     * @return array<string, list<string>>
     */
    private function listedByPerson(): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());

        /** @var Collection<array-key, mixed> $ids */
        $ids = $query->pluck('id', 'id');
        /** @var Collection<array-key, mixed> $resources */
        $resources = $query->pluck('data->clinical_resources', 'id');

        $listed = [];
        foreach ($ids as $key => $person) {
            if (! \is_string($person)) {
                continue;
            }

            foreach ($this->ids($resources->get($key)) as $resource) {
                $listed[$resource][] = $person;
            }
        }

        return $listed;
    }

    /**
     * The id of the entry with the given slug in a collection, or null when none has it.
     */
    private function entryId(
        string $collection,
        string $slug
    ): ?string {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', $collection);
        $query->where('slug', $slug);

        $entry = $query->first();

        return $entry instanceof Entry ? ($this->ids($entry->id())[0] ?? null) : null;
    }

    /**
     * The entry ids in a stored value, which is a bare id or a list.
     *
     * @return list<string>
     */
    private function ids(mixed $value): array
    {
        $ids = [];
        foreach (\is_array($value) ? $value : [$value] as $item) {
            if (! \is_string($item) && ! \is_int($item)) {
                continue;
            }

            $trimmed = \trim((string) $item);
            if ($trimmed !== '') {
                $ids[] = $trimmed;
            }
        }

        return $ids;
    }
}
