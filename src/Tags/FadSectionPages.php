<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Tags;

/**
 * Whether the site has section pages for areas of expertise, as `{fad_section_pages}`
 * (`aether-clinical.expertise_section_pages`, UAMS-Web/aether-clinical#590).
 */
final class FadSectionPages extends Tags
{
    public function index(): bool
    {
        return config('aether-clinical.expertise_section_pages') === true;
    }
}
