<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Tags;

/**
 * The `locations_distance` tag: the script that sorts the locations archive by distance from the
 * visitor (UAMS-Web/aether-clinical#409).
 */
class LocationsDistance extends Tags
{
    /**
     * The script's source in the package.
     */
    public const string SCRIPT_SOURCE = __DIR__.'/../../resources/frontend/locations-distance.js';

    /**
     * The path, under the public directory, that the add-on publishes the script to.
     */
    public const string SCRIPT_PATH = 'vendor/aether-clinical/frontend/locations-distance.js';

    /**
     * Return the module script tag for `{{ locations_distance:script }}`.
     *
     * The query string changes with the script's content, so a browser does not keep an
     * older copy after the package is updated.
     *
     * @return string The script element
     */
    public function script(): string
    {
        $version = substr((string) md5_file(self::SCRIPT_SOURCE), 0, 8);

        return '<script type="module" src="'.e(asset(self::SCRIPT_PATH).'?v='.$version).'"></script>';
    }
}
