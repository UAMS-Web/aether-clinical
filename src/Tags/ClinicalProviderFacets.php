<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderList;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderListFilter;

/**
 * What the provider list's filter form shows (UAMS-Web/aether-clinical#458): how many providers
 * each checkbox would list, which options no provider has, and the chosen filters.
 *
 * ```
 * {{ clinical_provider_facets :url="url" }} ... {{ /clinical_provider_facets }}
 * ```
 */
final class ClinicalProviderFacets extends Tags
{
    /**
     * The filters drawn as checkboxes, which show a number.
     *
     * @var list<string>
     */
    private const array COUNTED = ['primary_care', 'accepting_patients', 'patient_types', 'gender', 'language', 'region'];

    /**
     * @return array<string, mixed>
     */
    public function index(): array
    {
        // The query string, from the `get` variable the list's own tag is handed.
        $get = $this->context->raw('get');
        /** @var array<string, mixed> $query */
        $query = \is_array($get) ? $get : [];
        $filter = ProviderListFilter::from($query);

        $list = app(ProviderList::class);
        $wanted = $list->wanted($filter);

        $counts = \array_fill_keys(self::COUNTED, []);
        $used = \array_fill_keys(ProviderListFilter::KEYS, []);
        $letters = [];
        foreach ($list->rows() as $row) {
            foreach ($row['values'] as $key => $values) {
                foreach ($values as $value) {
                    $used[$key][$value] = true;
                }
            }

            if ($row['alpha'] !== '') {
                $letters[$row['alpha']] = $row['alpha'];
            }

            // A group's numbers ignore its own choices, so a second one can still be added.
            foreach (self::COUNTED as $key) {
                if (! $list->matches($row, $filter, $wanted, $key)) {
                    continue;
                }

                foreach (\array_unique($row['values'][$key]) as $value) {
                    $counts[$key][$value] = ($counts[$key][$value] ?? 0) + 1;
                }
            }
        }

        // Patient types are stored as ids and chosen by slug
        $patientTypes = $list->slugs(ProviderListFilter::RELATIONS['patient_types']);
        $typeCounts = [];
        foreach ($counts['patient_types'] as $id => $count) {
            if (isset($patientTypes[$id])) {
                $typeCounts[$patientTypes[$id]] = $count;
            }
        }

        $counts['patient_types'] = $typeCounts;

        // The options no listed provider has; a chosen one stays, so it can be seen and removed
        $unused = [];
        foreach (ProviderListFilter::RELATIONS as $key => $collection) {
            $slugs = \array_diff_key($list->slugs($collection), $used[$key]);
            $unused[$key] = \array_fill_keys(\array_diff($slugs, $filter->chosen[$key] ?? []), true);
        }

        $checked = [];
        foreach ($filter->chosen as $key => $values) {
            $checked[$key] = \array_fill_keys($values, true);
        }

        \sort($letters);
        $sort = $query['sort'] ?? null;

        return [
            'counts' => $counts,
            'unused' => $unused,
            'checked' => $checked,
            'letters' => \array_map(
                static fn (string $letter): array => ['letter' => $letter, 'chosen' => $letter === $filter->alpha],
                \array_values(\array_unique($filter->alpha === '' ? $letters : [...$letters, $filter->alpha]))
            ),
            'sort_key' => $sort === 'name-desc' ? 'name-desc' : 'name-asc',
            'search_term' => \trim(ProviderListFilter::decode($query['q'] ?? null)),
            'first_page_url' => $this->address(\array_diff_key($query, ['page' => true])),
            'selections' => $this->selections($query, $filter),
            'filtering' => $filter->filtering(),
        ];
    }

    /**
     * The list's address with a query string, its values decoded so they are not encoded twice.
     *
     * @param  array<string, mixed>  $query
     */
    private function address(array $query): string
    {
        array_walk_recursive($query, static function (mixed &$value): void {
            $value = \is_string($value) ? ProviderListFilter::decode($value) : $value;
        });

        $url = $this->params->get('url');
        $url = \is_string($url) ? $url : '';

        $string = \http_build_query($query);

        return $string === '' ? $url : $url.'?'.$string;
    }

    /**
     * The chosen filters, each with the address of the list without it.
     *
     * @param  array<string, mixed>  $query  The query string.
     * @return list<array{kind: string, value: string, remove_url: string}>
     */
    private function selections(
        array $query,
        ProviderListFilter $filter
    ): array {
        // The query string without one value, and back on the first page.
        $without = function (string $key, array $remaining = []) use ($query): string {
            $rest = $query;
            unset($rest['page'], $rest[$key]);
            if ($remaining !== []) {
                $rest[$key] = \array_values($remaining);
            }

            return $this->address($rest);
        };

        $selections = [];
        if ($filter->term !== '') {
            $selections[] = ['kind' => 'search', 'value' => \trim(ProviderListFilter::decode($query['q'] ?? null)), 'remove_url' => $without('q')];
        }

        if ($filter->alpha !== '') {
            $selections[] = ['kind' => 'alpha', 'value' => $filter->alpha, 'remove_url' => $without('alpha')];
        }

        foreach ($filter->chosen as $key => $values) {
            foreach ($values as $value) {
                $selections[] = ['kind' => $key, 'value' => $value, 'remove_url' => $without($key, \array_diff($values, [$value]))];
            }
        }

        return $selections;
    }
}
