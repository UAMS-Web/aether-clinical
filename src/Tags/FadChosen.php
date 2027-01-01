<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Fields\Value;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\People\Support\ListNormalizer;

/**
 * The ids an editor chose in a field of a Find-a-Doc block, comma separated, as
 * `{{ fad_chosen:providers }}` (UAMS-Web/aether-clinical#548).
 *
 * The field's own value holds only the entries that can be shown, so a block whose choices are all
 * unpublished or deleted reads the same as one with no choice, and would list everything. This tag
 * reads the stored ids too, so it is empty only when the editor chose nothing.
 */
final class FadChosen extends Tags
{
    /**
     * The chosen ids of the named field: the stored ones, and those of the entries they show as on this site.
     */
    public function wildcard(string $handle): string
    {
        $field = $this->context->get($handle);
        $shown = $field instanceof Value ? $field->value() : $field;
        $stored = $field instanceof Value ? $field->raw() : [];
        $ids = [];

        foreach ([$stored, $shown] as $choices) {
            foreach ((new ListNormalizer)->normalize($choices) as $choice) {
                $id = $this->id($choice);

                // Key by the id, so one that is both stored and shown is named once
                if ($id !== '') {
                    $ids[$id] = $id;
                }
            }
        }

        return implode(',', $ids);
    }

    /**
     * The id of one choice: an id as stored, an entry, a term, or an item with an `id`.
     */
    private function id(mixed $choice): string
    {
        if (\is_object($choice)) {
            $choice = method_exists($choice, 'id') ? $choice->id() : null;
        } elseif (\is_array($choice)) {
            $choice = $choice['id'] ?? null;
        }

        return \is_string($choice) || \is_int($choice) ? (string) $choice : '';
    }
}
