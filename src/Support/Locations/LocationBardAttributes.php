<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Locations;

use Closure;
use Statamic\Entries\Entry;
use Statamic\Fieldtypes\Bard;

/**
 * Renders location Bard content that stored empty attributes as a list.
 */
final class LocationBardAttributes
{
    public function register(): void
    {
        $normalize = self::normalizeField(...);

        // Statamic binds the callback to the Bard fieldtype being augmented.
        Bard::hook('augment', fn (mixed $value, Closure $next): mixed => $next($normalize($this, $value)));
    }

    private static function normalizeField(object $fieldtype, mixed $value): mixed
    {
        if (! $fieldtype instanceof Bard || ! \is_array($value)) {
            return $value;
        }

        $entry = $fieldtype->field()?->parent();

        return $entry instanceof Entry && $entry->collectionHandle() === 'clinical_locations'
            ? self::omitEmptyAttributes($value)
            : $value;
    }

    /**
     * Omit an empty attrs list so Tiptap can supply its default attribute object.
     *
     * @param  array<int|string, mixed>  $nodes  Bard nodes or marks
     * @return array<int|string, mixed> The nodes with empty attrs keys omitted
     */
    private static function omitEmptyAttributes(array $nodes): array
    {
        foreach ($nodes as $key => $node) {
            if (! \is_array($node)) {
                continue;
            }

            if (($node['attrs'] ?? null) === []) {
                unset($node['attrs']);
            }

            foreach (['content', 'marks'] as $children) {
                if (\is_array($node[$children] ?? null)) {
                    $node[$children] = self::omitEmptyAttributes($node[$children]);
                }
            }

            $nodes[$key] = $node;
        }

        return $nodes;
    }
}
