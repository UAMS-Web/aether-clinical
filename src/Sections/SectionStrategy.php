<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Sections;

use Statamic\Entries\Entry;
use UAMSWeb\Aether\Clinical\Http\Controllers\EntrySectionController;

/**
 * How one kind of entry gives its relationship lists pages of their own at `/{entry}/{section}`.
 *
 * {@see EntrySectionController} owns what every kind shares: the route, the publish and
 * visibility gate, the rendering and the fallback to the front end. A strategy owns its
 * sections, how an address names an entry, and the view (UAMS-Web/uams-statamic#160).
 */
interface SectionStrategy
{
    /**
     * The last URL segments this strategy answers to, in display order.
     *
     * @return list<string>
     */
    public static function tokens(): array;

    /**
     * Find the entry an address names.
     *
     * The controller applies the publish and visibility gate, so this does not.
     *
     * @param  string  $path  The address before the section, with or without a leading slash.
     * @param  string  $site  The handle of the site the request is for.
     */
    public function find(string $path, string $site): ?Entry;

    /**
     * The data for one section's page, or null when the entry has no such page.
     *
     * @param  Entry  $entry  The entry {@see self::find()} returned.
     * @param  string  $section  The section's token.
     * @return array<string, mixed>|null The view data, with the id of the entry to cascade under `load`.
     */
    public function resolve(Entry $entry, string $section): ?array;

    /**
     * The view that renders a section's page.
     */
    public function template(): string;
}
