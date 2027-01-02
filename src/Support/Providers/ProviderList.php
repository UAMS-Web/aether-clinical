<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Providers;

use Illuminate\Support\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\AppointmentMode;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * The providers as the list filters them (UAMS-Web/aether-clinical#458).
 *
 * Every value is read from the Stache indexes, so no person is built.
 */
final class ProviderList
{
    /**
     * Keep a `people` query to the providers the list shows: eligible for a clinical profile,
     * searchable, not "Editors Only", and on the one site people are kept on.
     */
    public static function listed(EntryQueryBuilder $query): void
    {
        $site = config('people_lenses.canonical_site', 'default');

        $query->where('published', true);
        $query->where('clinical_provider_profile_eligible_query', true);
        $query->where('searchable', true);
        $query->where('editors_only', '!=', true);
        $query->where('site', \is_string($site) ? $site : 'default');
    }

    /**
     * Each listed provider's filter values, keyed by id.
     *
     * @return array<string, array{name: string, alpha: string, values: array<string, list<string>>}>
     */
    public function rows(): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());
        self::listed($query);

        // The id is read as a column too, because a numeric id does not survive as an array key
        $columns = [];
        foreach ([
            'id' => 'id',
            'title' => 'data->title',
            'person' => 'data->person_name',
            'expertise' => 'data->expertise',
            'conditions' => 'data->conditions',
            'treatments' => 'data->treatments',
            'patient_types' => 'data->patient_types',
            'location' => 'data->clinical_locations',
            'gender' => 'data->gender',
            'language' => 'data->language',
            'region' => 'regions',
            'primary_care' => 'data->primary_care_query',
            'accepting_patients' => 'data->accepting_patients_query',
            'appointment_mode' => 'data->appointment_mode',
        ] as $name => $column) {
            /** @var Collection<array-key, mixed> $values */
            $values = $query->pluck($column, 'id');
            $columns[$name] = $values;
        }

        $rows = [];
        foreach ($columns['id'] as $key => $id) {
            if (! \is_string($id)) {
                continue;
            }

            $values = [];
            foreach (ProviderListFilter::KEYS as $filter) {
                $values[$filter] = $this->strings($columns[$filter]->get($key));
            }

            $values['gender'] = \array_map(\mb_strtolower(...), $values['gender']);
            // A taxonomy value can carry its `regions::` prefix
            $values['region'] = \array_map(
                static fn (string $region): string => \str_replace('regions::', '', $region),
                $values['region']
            );
            foreach (['primary_care', 'accepting_patients'] as $toggle) {
                $values[$toggle] = $columns[$toggle]->get($key) === true ? ['yes'] : [];
            }

            // A provider nobody can book is not offered as accepting new patients
            $mode = $columns['appointment_mode']->get($key);
            if (\is_string($mode) && AppointmentMode::tryFrom($mode)?->offersNoBooking() === true) {
                $values['accepting_patients'] = [];
            }

            $title = $columns['title']->get($key);
            $rows[$id] = [
                'name' => \is_string($title) ? \mb_strtolower($title) : '',
                'alpha' => $this->initial($columns['person']->get($key)),
                'values' => $values,
            ];
        }

        return $rows;
    }

    /**
     * The values each chosen filter accepts: entry ids where the filter names slugs, so a slug
     * naming no entry matches nothing.
     *
     * @return array<string, list<string>>
     */
    public function wanted(ProviderListFilter $filter): array
    {
        $wanted = [];
        foreach ($filter->chosen as $key => $values) {
            $collection = ProviderListFilter::RELATIONS[$key] ?? null;
            $wanted[$key] = $collection === null ? $values : \array_keys(\array_intersect($this->slugs($collection), $values));
        }

        return $wanted;
    }

    /**
     * Whether a row matches every filter, leaving out the one named. A row matches a filter
     * when it has any of its chosen values.
     *
     * @param  array{name: string, alpha: string, values: array<string, list<string>>}  $row
     * @param  array<string, list<string>>  $wanted  The result of `wanted()`.
     * @param  string  $except  A filter to ignore, or ''.
     */
    public function matches(
        array $row,
        ProviderListFilter $filter,
        array $wanted,
        string $except = ''
    ): bool {
        if ($filter->term !== '' && ! \str_contains($row['name'], $filter->term)) {
            return false;
        }

        if ($filter->alpha !== '' && $row['alpha'] !== $filter->alpha) {
            return false;
        }

        return array_all($wanted, fn (array $values, $key): bool => $key === $except || \array_intersect($row['values'][$key] ?? [], $values) !== []);
    }

    /**
     * The slug of each entry in a collection, keyed by id.
     *
     * @return array<string, string>
     */
    public function slugs(string $collection): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', $collection);

        /** @var Collection<array-key, mixed> $values */
        $values = $query->pluck('slug', 'id');

        $slugs = [];
        foreach ($values as $id => $slug) {
            if (\is_string($slug)) {
                $slugs[(string) $id] = $slug;
            }
        }

        return $slugs;
    }

    /**
     * The first letter of a stored person name's last name, in upper case, or ''.
     */
    private function initial(mixed $name): string
    {
        $last = data_get($name, 'last_name.text');

        return \is_string($last) ? \mb_strtoupper(\mb_substr(\trim($last), 0, 1)) : '';
    }

    /**
     * The non-blank strings in a stored value, which is a scalar or a list, nested or not.
     *
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        $strings = [];
        foreach (\is_array($value) ? $value : [$value] as $item) {
            if (\is_array($item)) {
                $strings = [...$strings, ...$this->strings($item)];
            } elseif ((\is_string($item) || \is_int($item)) && \trim((string) $item) !== '') {
                $strings[] = \trim((string) $item);
            }
        }

        return $strings;
    }
}
