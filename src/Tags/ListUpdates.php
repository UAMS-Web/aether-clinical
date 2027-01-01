<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Tags;

/**
 * The `list_updates` tag: the script that updates the provider, location and clinical resource
 * lists in place (UAMS-Web/aether-clinical#500).
 */
class ListUpdates extends Tags
{
    /**
     * The script's source in the package.
     */
    public const string SCRIPT_SOURCE = __DIR__.'/../../resources/frontend/list-updates.js';

    /**
     * The path, under the public directory, that the add-on publishes the script to.
     */
    public const string SCRIPT_PATH = 'vendor/aether-clinical/frontend/list-updates.js';

    /**
     * Return the module script tag for `{{ list_updates:script }}`.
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
