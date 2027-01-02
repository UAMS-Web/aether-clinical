<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Providers;

use Statamic\Facades\Compare;

/**
 * The order provider lists are in: last name, then first name, then title.
 *
 * A person's title is typed by hand and is only a Control Panel label, so a list sorted by it puts
 * a provider titled "First Last" under the first name (UAMS-Web/aether-clinical#608).
 */
final class NameOrder
{
    /**
     * What a person sorts by.
     *
     * @param  mixed  $name  The stored `person_name`
     * @param  string  $title  The entry's title, which decides between two people with one name
     * @return array{string, string, string}
     */
    public static function parts(mixed $name, string $title): array
    {
        return [self::text($name, 'last_name'), self::text($name, 'first_name'), $title];
    }

    /**
     * Compare two people by their parts, each as a query's own sort compares it.
     *
     * @param  array{string, string, string}  $one
     * @param  array{string, string, string}  $two
     */
    public static function compare(array $one, array $two): int
    {
        // The first part that differs decides
        return Compare::values($one[0], $two[0])
            ?: Compare::values($one[1], $two[1])
            ?: Compare::values($one[2], $two[2]);
    }

    /**
     * One part of a stored name, or '' when it holds none.
     */
    private static function text(mixed $name, string $part): string
    {
        $text = data_get($name, $part.'.text');

        return \is_string($text) ? \trim($text) : '';
    }
}
