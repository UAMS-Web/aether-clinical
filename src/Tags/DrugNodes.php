<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Fields\LabeledValue;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;
use Statamic\Taxonomies\LocalizedTerm;

/**
 * Antlers tag: the chosen `drugs` terms as schema.org `Drug` nodes, for the `drug`, `affectedBy`,
 * `possibleTreatment` and `secondaryPrevention` properties (UAMS-Web/aether-clinical#414, #415, #416).
 *
 * The tag is not named after a field: Antlers reads a name that is a variable as that variable.
 *
 * Pass the terms field as `terms`: `{{ drug_nodes :terms="schema_drugs" }}`. The output is a JSON
 * array, or empty when no term is chosen, so the property is left out. An empty value of a term
 * is left out of its node.
 */
final class DrugNodes extends Tags
{
    /**
     * Term field handle to `Drug` property, in emit order.
     *
     * @var array<string, string>
     */
    private const array PROPERTIES = [
        'proprietary_name' => 'proprietaryName',
        'non_proprietary_name' => 'nonProprietaryName',
        'drug_prescription_status' => 'prescriptionStatus',
        'rxcui' => 'rxcui',
    ];

    /**
     * The JSON array of `Drug` nodes.
     */
    public function index(): string
    {
        $nodes = [];

        foreach ($this->terms($this->params->get('terms')) as $term) {
            $node = $this->node($term);

            if ($node !== null) {
                $nodes[] = $node;
            }
        }

        if ($nodes === []) {
            return '';
        }

        return json_encode(
            $nodes,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    /**
     * The terms behind a bound field value.
     *
     * @return array<mixed>
     */
    private function terms(mixed $value): array
    {
        if ($value instanceof Value) {
            $value = $value->value();
        }

        // A terms field augments to a query builder
        if (\is_object($value) && ! is_iterable($value) && method_exists($value, 'get')) {
            $value = $value->get();
        }

        return is_iterable($value) ? iterator_to_array($value, false) : [];
    }

    /**
     * One term's `Drug` node, or null when it has no name to give.
     *
     * @return array<string, mixed>|null
     */
    private function node(mixed $term): ?array
    {
        if (! $term instanceof LocalizedTerm && ! \is_array($term)) {
            return null;
        }

        $field = fn (string $handle): mixed => \is_array($term) ? ($term[$handle] ?? null) : $term->value($handle);

        $name = $this->texts($field('name') ?? $field('title'));

        if ($name === []) {
            return null;
        }

        $node = ['@type' => 'Drug', 'name' => $name[0]];

        foreach (self::PROPERTIES as $handle => $property) {
            $texts = $this->texts($field($handle));

            // The stored `false` means neither prescription nor over the counter
            if ($property === 'prescriptionStatus') {
                $texts = array_map(
                    static fn (string $key): string => 'https://schema.org/'.$key,
                    array_values(array_diff($texts, ['false']))
                );
            }

            if ($texts !== []) {
                $node[$property] = \count($texts) === 1 ? $texts[0] : $texts;
            }
        }

        return $node;
    }

    /**
     * The non-empty strings of a value that holds one or a list of them.
     *
     * @return list<string>
     */
    private function texts(mixed $value): array
    {
        if ($value instanceof Value) {
            $value = $value->value();
        }

        if ($value instanceof LabeledValue) {
            $value = $value->value();
        }

        $texts = [];

        foreach (\is_array($value) ? $value : [$value] as $item) {
            if (\is_string($item) && trim($item) !== '') {
                $texts[] = trim($item);
            }
        }

        return $texts;
    }
}
